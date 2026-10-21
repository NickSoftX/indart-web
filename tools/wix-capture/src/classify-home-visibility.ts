import fs from "node:fs";
import path from "node:path";
import { fileURLToPath } from "node:url";
import { chromium, type Page } from "playwright";
import { SOURCE_BASE_URL, SOURCE_PREFIX } from "./config.js";
import { hideWixBanner, markAndGetSections, navigateWithRetries } from "./playwright-helpers.js";
import { ensureDir, writeJson } from "./utils.js";

type VisibilityState = "visible" | "reveal-on-scroll" | "hover-only" | "hidden-at-breakpoint" | "lazy-image";

type ContentJson = {
  sections?: Array<{
    index: number;
    id: string;
    texts?: Array<{ text: string; headingLevel: number | null; visibility?: string | Record<string, string> }>;
    links?: Array<{ label: string; href: string }>;
    images?: Array<{ slot: string; mediaId: string; url: string; visibility?: string | Record<string, string> }>;
  }>;
};

type CandidateItem = {
  id: string;
  type: "text" | "image";
  sectionIndex: number;
  value: string;
  mediaId?: string;
  filename?: string;
};

type Mapping = {
  itemId: string;
  selector: string | null;
  matchedSectionIndex: number;
  matchKind: string;
};

type ElementState = {
  exists: boolean;
  visible: boolean;
  loaded?: boolean;
  complete?: boolean;
  naturalWidth?: number;
  bbox?: { x: number; y: number; width: number; height: number };
  computed?: {
    display: string;
    visibility: string;
    opacity: string;
    transform: string;
    clipPath: string;
    overflow: string;
    width: string;
    height: string;
    effectiveOpacity: number;
  };
  ancestors: Array<{
    tag: string;
    display: string;
    visibility: string;
    opacity: string;
    transform: string;
    clipPath: string;
    overflow: string;
    width: string;
    height: string;
  }>;
};

type ItemAudit = {
  id: string;
  type: "text" | "image";
  sectionIndex: number;
  value: string;
  mapping: Mapping;
  visibility: Record<string, VisibilityState>;
  evidence: Record<string, Record<string, ElementState>>;
};

const TOOL_ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), "..");
const PROJECT_ROOT = path.resolve(TOOL_ROOT, "..", "..");
const CAPTURE_DIR = path.join(PROJECT_ROOT, "capture");
const HOME_DIR = path.join(CAPTURE_DIR, "pages", "home");
const CONTENT_PATH = path.join(HOME_DIR, "content.json");
const AUDIT_PATH = path.join(HOME_DIR, "visibility-audit.json");

const WIX_URL = `${SOURCE_BASE_URL}${SOURCE_PREFIX}`;

const VIEWPORTS = {
  desktop: { width: 1440, height: 900 },
  mobile: { width: 390, height: 844 },
};

const USP_ICON_MEDIA_IDS = [
  "362318_db905a6f3b95484799f317e2b3ecd55e~mv2.png",
  "362318_503ff9be31eb441683d43d426411a9ed~mv2.png",
  "362318_5fdd79e45aaa4c7280b890ede4c2d5d5~mv2.png",
  "362318_6965b49f655f489eaecfd59a0ffcf7f5~mv2.png",
];

function normalize(value: string): string {
  return value.replace(/\s+/g, " ").replace(/\u00a0/g, " ").trim();
}

function filenameFromUrl(url: string): string {
  try {
    return path.basename(new URL(url).pathname);
  } catch {
    return path.basename(url);
  }
}

function buildCandidates(content: ContentJson): CandidateItem[] {
  const out: CandidateItem[] = [];
  const sections = (content.sections ?? []).sort((a, b) => a.index - b.index);
  for (const section of sections) {
    (section.texts ?? []).forEach((item, index) => {
      out.push({
        id: `section:${section.index}:text:${index}`,
        type: "text",
        sectionIndex: section.index,
        value: normalize(item.text),
      });
    });
    (section.images ?? []).forEach((item, index) => {
      out.push({
        id: `section:${section.index}:image:${index}`,
        type: "image",
        sectionIndex: section.index,
        value: item.url,
        mediaId: item.mediaId,
        filename: filenameFromUrl(item.url),
      });
    });
  }
  return out;
}

function ensureUspIcons(content: ContentJson): void {
  const sections = content.sections ?? [];
  const usp = sections.find((section) => section.id.includes("mptxi14p") || (section.texts ?? []).some((item) => item.text.includes("20 DE ANI")));
  if (!usp) {
    return;
  }
  usp.images = usp.images ?? [];
  const existing = new Set(usp.images.map((item) => item.mediaId));
  for (const mediaId of USP_ICON_MEDIA_IDS) {
    if (!existing.has(mediaId)) {
      usp.images.push({
        slot: "usp-icon-hidden",
        mediaId,
        url: `https://static.wixstatic.com/media/${mediaId}`,
      });
    }
  }
}

async function preparePage(page: Page, viewport: { width: number; height: number }): Promise<void> {
  await page.setViewportSize(viewport);
  await navigateWithRetries(page, WIX_URL, { waitForNetworkIdle: false });
  await page.waitForLoadState("networkidle", { timeout: 8000 }).catch(() => undefined);
  await hideWixBanner(page);
  await markAndGetSections(page);
}

async function mapItems(page: Page, items: CandidateItem[]): Promise<Mapping[]> {
  return page.evaluate((rawItems) => {
    const selectorOf = (node: Element): string => {
      if ((node as HTMLElement).id) {
        return `#${CSS.escape((node as HTMLElement).id)}`;
      }
      const parts: string[] = [];
      let current: Element | null = node;
      while (current && parts.length < 8) {
        const parentEl: Element | null = current.parentElement;
        const tag = current.tagName.toLowerCase();
        if (!parentEl) {
          parts.unshift(tag);
          break;
        }
        const siblings = Array.from(parentEl.children as HTMLCollectionOf<Element>).filter(
          (item: Element) => item.tagName === current?.tagName
        );
        parts.unshift(`${tag}:nth-of-type(${siblings.indexOf(current) + 1})`);
        current = parentEl;
      }
      return parts.join(" > ");
    };

    const normalized = (value: string) => value.replace(/\s+/g, " ").replace(/\u00a0/g, " ").trim();
    const mappings: Mapping[] = [];

    for (const item of rawItems) {
      const candidates: Array<{ node: Element; score: number; sectionIndex: number; kind: string }> = [];
      if (item.type === "text") {
        const textCandidates = Array.from(document.querySelectorAll<HTMLElement>("h1,h2,h3,h4,h5,h6,p,li,span,a,button,div"));
        for (const node of textCandidates) {
          const text = normalized(node.textContent || "");
          if (!text) {
            continue;
          }
          let score = -1;
          if (text === item.value) {
            score = 4;
          } else if (text.includes(item.value) || item.value.includes(text)) {
            score = 2;
          }
          if (score < 0) {
            continue;
          }
          const rect = node.getBoundingClientRect();
          const sectionIndex = Number.parseInt(node.closest("[data-capture-section-index]")?.getAttribute("data-capture-section-index") || "-1", 10);
          if (sectionIndex === item.sectionIndex) {
            score += 3;
          }
          score += Math.min(2, Math.round((rect.width * rect.height) / 120000));
          candidates.push({ node, score, sectionIndex: Number.isNaN(sectionIndex) ? -1 : sectionIndex, kind: score >= 4 ? "exact" : "contains" });
        }
      } else {
        const mediaId = item.mediaId || "";
        const filename = item.filename || "";
        for (const img of Array.from(document.querySelectorAll<HTMLImageElement>("img"))) {
          const src = img.currentSrc || img.src || "";
          if (!src) {
            continue;
          }
          if (!src.includes(mediaId) && !src.includes(filename)) {
            continue;
          }
          const sectionIndex = Number.parseInt(img.closest("[data-capture-section-index]")?.getAttribute("data-capture-section-index") || "-1", 10);
          let score = 3;
          if (sectionIndex === item.sectionIndex) {
            score += 3;
          }
          const rect = img.getBoundingClientRect();
          score += Math.min(2, Math.round((rect.width * rect.height) / 120000));
          candidates.push({ node: img, score, sectionIndex: Number.isNaN(sectionIndex) ? -1 : sectionIndex, kind: "img-src" });
        }
      }

      candidates.sort((a, b) => b.score - a.score);
      const best = candidates[0];
      mappings.push({
        itemId: item.id,
        selector: best ? selectorOf(best.node) : null,
        matchedSectionIndex: best?.sectionIndex ?? -1,
        matchKind: best?.kind ?? "none",
      });
    }

    return mappings;
  }, items);
}

async function snapshotStates(page: Page, mappings: Mapping[]): Promise<Record<string, ElementState>> {
  return page.evaluate((rawMappings) => {
    const out: Record<string, ElementState> = {};
    for (const mapping of rawMappings) {
      if (!mapping.selector) {
        out[mapping.itemId] = { exists: false, visible: false, ancestors: [] };
        continue;
      }
      const node = document.querySelector(mapping.selector);
      if (!node) {
        out[mapping.itemId] = { exists: false, visible: false, ancestors: [] };
        continue;
      }
      const rect = node.getBoundingClientRect();
      const chain: ElementState["ancestors"] = [];
      let current: Element | null = node;
      let effectiveOpacity = 1;
      while (current && chain.length < 16) {
        const cs = window.getComputedStyle(current);
        effectiveOpacity *= Number.parseFloat(cs.opacity || "1");
        chain.push({
          tag: current.tagName.toLowerCase(),
          display: cs.display,
          visibility: cs.visibility,
          opacity: cs.opacity,
          transform: cs.transform,
          clipPath: cs.clipPath,
          overflow: cs.overflow,
          width: cs.width,
          height: cs.height,
        });
        current = current.parentElement;
      }
      const computed = window.getComputedStyle(node);
      const visible =
        rect.width > 1 &&
        rect.height > 1 &&
        rect.bottom > 0 &&
        rect.right > 0 &&
        rect.top < window.innerHeight &&
        rect.left < window.innerWidth &&
        computed.display !== "none" &&
        computed.visibility !== "hidden" &&
        effectiveOpacity > 0.02;

      const isImage = node instanceof HTMLImageElement;
      out[mapping.itemId] = {
        exists: true,
        visible,
        loaded: isImage ? node.complete && node.naturalWidth > 0 : undefined,
        complete: isImage ? node.complete : undefined,
        naturalWidth: isImage ? node.naturalWidth : undefined,
        bbox: {
          x: Math.round(rect.left + window.scrollX),
          y: Math.round(rect.top + window.scrollY),
          width: Math.round(rect.width),
          height: Math.round(rect.height),
        },
        computed: {
          display: computed.display,
          visibility: computed.visibility,
          opacity: computed.opacity,
          transform: computed.transform,
          clipPath: computed.clipPath,
          overflow: computed.overflow,
          width: computed.width,
          height: computed.height,
          effectiveOpacity: Number(effectiveOpacity.toFixed(4)),
        },
        ancestors: chain,
      };
    }
    return out;
  }, mappings);
}

function classify(item: CandidateItem, states: Record<string, ElementState>): VisibilityState {
  const load = states.load;
  const s05 = states.scroll_0_5s;
  const s2 = states.scroll_2s;
  const s5 = states.scroll_5s;
  const hover = states.hover;

  const visibleLoad = Boolean(load?.visible);
  const visibleScroll = Boolean(s05?.visible || s2?.visible || s5?.visible);
  const visibleHover = Boolean(hover?.visible);

  if (item.type === "image") {
    const loadedLater = (load?.loaded === false || load?.loaded === undefined) && Boolean(s05?.loaded || s2?.loaded || s5?.loaded || hover?.loaded);
    if (loadedLater) {
      return "lazy-image";
    }
  }

  if (visibleLoad) {
    return "visible";
  }
  if (!visibleLoad && visibleScroll) {
    return "reveal-on-scroll";
  }
  if (!visibleLoad && !visibleScroll && visibleHover) {
    return "hover-only";
  }
  return "hidden-at-breakpoint";
}

async function hoverItem(page: Page, mapping: Mapping): Promise<void> {
  if (!mapping.selector) {
    return;
  }
  const hoverSelector = await page.evaluate((selector) => {
    const selectorOf = (node: Element): string => {
      if ((node as HTMLElement).id) {
        return `#${CSS.escape((node as HTMLElement).id)}`;
      }
      const parts: string[] = [];
      let current: Element | null = node;
      while (current && parts.length < 8) {
        const parentEl: Element | null = current.parentElement;
        const tag = current.tagName.toLowerCase();
        if (!parentEl) {
          parts.unshift(tag);
          break;
        }
        const siblings = Array.from(parentEl.children as HTMLCollectionOf<Element>).filter(
          (item: Element) => item.tagName === current?.tagName
        );
        parts.unshift(`${tag}:nth-of-type(${siblings.indexOf(current) + 1})`);
        current = parentEl;
      }
      return parts.join(" > ");
    };

    const node = document.querySelector(selector);
    if (!node) {
      return "";
    }
    let current: Element | null = node;
    while (current) {
      const rect = current.getBoundingClientRect();
      const cs = window.getComputedStyle(current);
      const interactive =
        ["a", "button"].includes(current.tagName.toLowerCase()) ||
        current.getAttribute("role") === "button" ||
        cs.cursor === "pointer" ||
        /(card|item|link|button|tile)/i.test(current.className || "");
      if (interactive && rect.width > 10 && rect.height > 10) {
        return selectorOf(current);
      }
      current = current.parentElement;
    }
    return "";
  }, mapping.selector);

  if (!hoverSelector) {
    return;
  }
  await page.locator(hoverSelector).first().hover({ force: true }).catch(() => undefined);
  await page.waitForTimeout(220);
}

async function captureViewportAudit(page: Page, viewportKey: "desktop" | "mobile", items: CandidateItem[]): Promise<Record<string, Record<string, ElementState>>> {
  await preparePage(page, VIEWPORTS[viewportKey]);
  const mappings = await mapItems(page, items);

  const statesByItem: Record<string, Record<string, ElementState>> = {};
  const mappingById = new Map(mappings.map((mapping) => [mapping.itemId, mapping]));

  const loadStates = await snapshotStates(page, mappings);
  for (const item of items) {
    statesByItem[item.id] = { load: loadStates[item.id] };
  }

  const sections = [...new Set(items.map((item) => item.sectionIndex))];
  for (const sectionIndex of sections) {
    await page.locator(`[data-capture-section-index="${sectionIndex}"]`).first().scrollIntoViewIfNeeded().catch(() => undefined);
    await page.waitForTimeout(500);
    const perSectionMappings = mappings.filter((mapping) => mapping.matchedSectionIndex === sectionIndex && mapping.selector);
    const s05 = await snapshotStates(page, perSectionMappings);
    for (const [itemId, state] of Object.entries(s05)) {
      statesByItem[itemId].scroll_0_5s = state;
    }

    await page.waitForTimeout(1500);
    const s2 = await snapshotStates(page, perSectionMappings);
    for (const [itemId, state] of Object.entries(s2)) {
      statesByItem[itemId].scroll_2s = state;
    }

    await page.waitForTimeout(3000);
    const s5 = await snapshotStates(page, perSectionMappings);
    for (const [itemId, state] of Object.entries(s5)) {
      statesByItem[itemId].scroll_5s = state;
    }
  }

  for (const item of items) {
    const mapping = mappingById.get(item.id);
    if (!mapping) {
      continue;
    }
    await hoverItem(page, mapping);
    const hover = await snapshotStates(page, [mapping]);
    statesByItem[item.id].hover = hover[item.id];
  }

  return statesByItem;
}

async function run(): Promise<void> {
  if (!fs.existsSync(CONTENT_PATH)) {
    throw new Error(`Missing content map: ${CONTENT_PATH}`);
  }

  const content = JSON.parse(fs.readFileSync(CONTENT_PATH, "utf8")) as ContentJson;
  ensureUspIcons(content);
  const items = buildCandidates(content);

  const browser = await chromium.launch({ headless: true });
  const context = await browser.newContext();
  const page = await context.newPage();

  const audit: ItemAudit[] = [];
  try {
    const desktopStates = await captureViewportAudit(page, "desktop", items);
    const mobileStates = await captureViewportAudit(page, "mobile", items);

    const mappings = await mapItems(page, items);
    const mappingById = new Map(mappings.map((mapping) => [mapping.itemId, mapping]));

    for (const item of items) {
      const evidence = {
        desktop: desktopStates[item.id] ?? {},
        mobile: mobileStates[item.id] ?? {},
      };
      const classificationDesktop = classify(item, evidence.desktop);
      const classificationMobile = classify(item, evidence.mobile);
      audit.push({
        id: item.id,
        type: item.type,
        sectionIndex: item.sectionIndex,
        value: item.value,
        mapping: mappingById.get(item.id) ?? { itemId: item.id, selector: null, matchedSectionIndex: -1, matchKind: "none" },
        visibility: {
          desktop: classificationDesktop,
          mobile: classificationMobile,
        },
        evidence,
      });
    }

    const auditById = new Map(audit.map((entry) => [entry.id, entry]));
    const sections = (content.sections ?? []).sort((a, b) => a.index - b.index);
    for (const section of sections) {
      (section.texts ?? []).forEach((item, index) => {
        const id = `section:${section.index}:text:${index}`;
        const state = auditById.get(id);
        if (!state) {
          return;
        }
        item.visibility = state.visibility;
      });
      (section.images ?? []).forEach((item, index) => {
        const id = `section:${section.index}:image:${index}`;
        const state = auditById.get(id);
        if (!state) {
          return;
        }
        item.visibility = state.visibility;
      });
    }

    fs.writeFileSync(CONTENT_PATH, `${JSON.stringify(content, null, 2)}\n`, "utf8");
    await ensureDir(HOME_DIR);
    await writeJson(AUDIT_PATH, {
      generatedAt: new Date().toISOString(),
      source: WIX_URL,
      viewportKeys: ["desktop", "mobile"],
      items: audit,
    });
  } finally {
    await context.close();
    await browser.close();
  }

  const counts = {
    desktop: {
      visible: audit.filter((item) => item.visibility.desktop === "visible").length,
      reveal: audit.filter((item) => item.visibility.desktop === "reveal-on-scroll").length,
      hover: audit.filter((item) => item.visibility.desktop === "hover-only").length,
      hidden: audit.filter((item) => item.visibility.desktop === "hidden-at-breakpoint").length,
      lazy: audit.filter((item) => item.visibility.desktop === "lazy-image").length,
    },
    mobile: {
      visible: audit.filter((item) => item.visibility.mobile === "visible").length,
      reveal: audit.filter((item) => item.visibility.mobile === "reveal-on-scroll").length,
      hover: audit.filter((item) => item.visibility.mobile === "hover-only").length,
      hidden: audit.filter((item) => item.visibility.mobile === "hidden-at-breakpoint").length,
      lazy: audit.filter((item) => item.visibility.mobile === "lazy-image").length,
    },
  };

  console.log(JSON.stringify({ contentPath: CONTENT_PATH, auditPath: AUDIT_PATH, counts }, null, 2));
}

run().catch((error) => {
  console.error(error);
  process.exitCode = 1;
});
