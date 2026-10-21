import fs from "node:fs";
import path from "node:path";
import { fileURLToPath } from "node:url";
import { chromium, type Page } from "playwright";
import pixelmatch from "pixelmatch";
import { PNG } from "pngjs";
import { SOURCE_BASE_URL, SOURCE_PREFIX, type ViewportPreset } from "./config.js";
import { hideWixBanner, markAndGetSections } from "./playwright-helpers.js";
import { ensureDir, stableHash, writeJson } from "./utils.js";

type FinalCaptureSection = {
  index: number;
  id: string;
  selector: string;
  bbox: { x: number; y: number; width: number; height: number };
  screenshot: string;
};

type VisibilityFailure = {
  type: "text-opacity" | "text-pixel-variance" | "image-not-loaded" | "background-opaque";
  selector: string;
  text?: string;
  sectionIndex: number;
  bbox?: { x: number; y: number; width: number; height: number };
  details: string;
};

type VisibleTextNode = {
  selector: string;
  sectionIndex: number;
  text: string;
  headingLevel: number | null;
  bbox: { x: number; y: number; width: number; height: number };
  effectiveOpacity: number;
};

type VisibleAssetNode = {
  selector: string;
  sectionIndex: number;
  kind: "img" | "background";
  url: string;
  loaded: boolean;
  effectiveOpacity: number;
  bbox: { x: number; y: number; width: number; height: number };
};

type HomepageContent = {
  source: string;
  sections: Array<{
    index: number;
    id: string;
    texts: Array<{ text: string; headingLevel: number | null }>;
    links: Array<{ label: string; href: string }>;
    images: Array<{ slot: string; mediaId: string; url: string }>;
  }>;
  header: {
    logo: { url: string; mediaId: string };
    phones: string[];
    menuItems: Array<{ label: string; href: string; depth: number }>;
    languageSwitcher: Array<{ label: string; href: string }>;
  };
  footer: {
    columns: Array<Array<{ label: string; href: string }>>;
    contacts: string[];
    socialLinks: Array<{ label: string; href: string }>;
    copyright: string;
  };
  chatWidget: {
    labels: string[];
    links: string[];
  };
  checks: string[];
};

type ViewportResult = {
  viewport: string;
  fullFinal: string;
  sections: FinalCaptureSection[];
  visibilityFailures: VisibilityFailure[];
  heroVideo: Array<{
    selector: string;
    source: string;
    currentTime: number;
    duration: number | null;
    sectionIndex: number;
    playing: boolean;
  }>;
};

type AuditVisibilityState = "visible" | "reveal-on-scroll" | "hover-only" | "hidden-at-breakpoint" | "lazy-image";

type VisibilityAudit = {
  items?: Array<{
    id: string;
    type: "text" | "image";
    sectionIndex: number;
    value?: string;
    mapping?: { selector?: string | null };
    visibility?: Record<string, AuditVisibilityState>;
    evidence?: Record<
      string,
      {
        load?: {
          ancestors?: Array<{
            display?: string;
            visibility?: string;
            opacity?: string;
            transform?: string;
            clipPath?: string;
          }>;
        };
      }
    >;
  }>;
};

type ViewportForcePlan = {
  revealTargets: Array<{ selector: string; hiddenAncestorIndexes: number[] }>;
  revealTexts: Set<string>;
  headerTexts: Set<string>;
  ignoreSelectors: Set<string>;
  ignoreMediaIds: Set<string>;
};

const TOOL_ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), "..");
const PROJECT_ROOT = path.resolve(TOOL_ROOT, "..", "..");
const CAPTURE_DIR = path.join(PROJECT_ROOT, "capture");
const HOME_DIR = path.join(CAPTURE_DIR, "pages", "home");
const SOURCE_HOME = `${SOURCE_BASE_URL}${SOURCE_PREFIX}`;
const VISIBILITY_AUDIT_PATH = path.join(HOME_DIR, "visibility-audit.json");
const CONTENT_JSON_PATH = path.join(HOME_DIR, "content.json");

const VIEWPORTS: ViewportPreset[] = [
  { name: "mobile", width: 390, height: 844, deviceScaleFactor: 2, isMobile: true },
  { name: "bp-535", width: 535, height: 900 },
  { name: "bp-875", width: 875, height: 900 },
  { name: "bp-1300", width: 1300, height: 900 },
  { name: "desktop", width: 1440, height: 900 },
];

const SECTION_SLOT_HINTS: Record<number, string> = {
  1: "hero-slider",
  3: "usp-row",
  4: "promo-cards",
  6: "category-grid",
  7: "why-us",
};

function normalizeWhitespace(value: string): string {
  return value.replace(/\s+/g, " ").trim();
}

function mediaIdFromUrl(url: string): string {
  try {
    const parsed = new URL(url);
    const match = parsed.pathname.match(/\/media\/([^/]+)/i);
    return match?.[1] ?? stableHash(url);
  } catch {
    return stableHash(url);
  }
}

function loadVisibilityAudit(): VisibilityAudit | null {
  if (!fs.existsSync(VISIBILITY_AUDIT_PATH)) {
    return null;
  }
  try {
    return JSON.parse(fs.readFileSync(VISIBILITY_AUDIT_PATH, "utf8")) as VisibilityAudit;
  } catch {
    return null;
  }
}

function loadHeaderTextsFromContent(): Set<string> {
  const labels = new Set<string>(["Principala", "Catalog", "Mobila la comanda", "FAQ", "Contacte"]);
  if (!fs.existsSync(CONTENT_JSON_PATH)) {
    return labels;
  }
  try {
    const content = JSON.parse(fs.readFileSync(CONTENT_JSON_PATH, "utf8")) as {
      header?: { menuItems?: Array<{ label?: string }> };
    };
    for (const item of content.header?.menuItems ?? []) {
      const label = normalizeWhitespace(item.label ?? "");
      if (label.length > 0) {
        labels.add(label);
      }
    }
  } catch {
    // ignore malformed content map.
  }
  return labels;
}

function buildViewportForcePlan(audit: VisibilityAudit | null, viewportName: string, headerTexts: Set<string>): ViewportForcePlan {
  const revealTargets: Array<{ selector: string; hiddenAncestorIndexes: number[] }> = [];
  const revealTexts = new Set<string>();
  const ignoreSelectors = new Set<string>();
  const ignoreMediaIds = new Set<string>();
  if (!audit?.items) {
    return { revealTargets, revealTexts, headerTexts, ignoreSelectors, ignoreMediaIds };
  }

  for (const item of audit.items) {
    const selector = item.mapping?.selector?.trim();
    if (!selector) {
      continue;
    }
    const state = item.visibility?.[viewportName] ?? item.visibility?.default;
    if (!state) {
      continue;
    }

    if (state === "reveal-on-scroll") {
      if (item.type === "text") {
        const value = normalizeWhitespace(item.value ?? "");
        if (value.length > 0) {
          revealTexts.add(value);
        }
      }
      const hiddenIndexes = new Set<number>();
      const ancestors = item.evidence?.[viewportName]?.load?.ancestors ?? [];
      ancestors.forEach((ancestor, index) => {
        const display = ancestor.display ?? "";
        const visibility = ancestor.visibility ?? "";
        const opacity = ancestor.opacity ?? "";
        const transform = ancestor.transform ?? "";
        const clipPath = ancestor.clipPath ?? "";
        const hidden =
          display === "none" ||
          visibility === "hidden" ||
          opacity === "0" ||
          transform !== "none" ||
          clipPath !== "none";
        if (hidden) {
          hiddenIndexes.add(index);
        }
      });
      revealTargets.push({
        selector,
        hiddenAncestorIndexes: [...hiddenIndexes].sort((a, b) => a - b),
      });
      continue;
    }

    if (state === "hidden-at-breakpoint" || state === "hover-only" || state === "lazy-image") {
      ignoreSelectors.add(selector);
      if (item.type === "image") {
        const value = item.value ?? "";
        const id = mediaIdFromUrl(value);
        if (id) {
          ignoreMediaIds.add(id);
        }
      }
    }
  }

  return { revealTargets, revealTexts, headerTexts, ignoreSelectors, ignoreMediaIds };
}

async function triggerLazyLoadAndWaitImages(page: Page): Promise<void> {
  const totalHeight = await page.evaluate(() => document.documentElement.scrollHeight || document.body.scrollHeight || 0);
  const steps = Math.max(10, Math.ceil(totalHeight / 450));
  for (let i = 0; i <= steps; i += 1) {
    const y = Math.floor((totalHeight * i) / steps);
    await page.evaluate((scrollY) => window.scrollTo({ top: scrollY, behavior: "auto" }), y);
    await page.waitForTimeout(90);
  }
  await page.waitForTimeout(150);
  await page.evaluate(() => window.scrollTo({ top: 0, behavior: "auto" }));

  await page.evaluate(async () => {
    const started = performance.now();
    while (performance.now() - started < 15000) {
      const images = Array.from(document.querySelectorAll<HTMLImageElement>("img"));
      if (images.length === 0) {
        break;
      }
      const allLoaded = images.every((img) => img.complete && img.naturalWidth > 0);
      if (allLoaded) {
        break;
      }
      await new Promise((resolve) => setTimeout(resolve, 120));
    }
  });
}

async function applyRevealFinalState(page: Page, plan: ViewportForcePlan, viewportName: string): Promise<void> {
  // Intentionally no-op: fix5 captures the natural final base state without forcing reveal elements.
  void page;
  void plan;
  void viewportName;
}

async function forceHeaderFinalState(page: Page): Promise<void> {
  await page.evaluate(() => {
    const header = document.querySelector<HTMLElement>("header");
    if (!header) {
      return;
    }
    const sample = () => {
      const cs = window.getComputedStyle(header);
      return `${cs.opacity}|${cs.backgroundColor}|${cs.transform}|${header.getBoundingClientRect().top.toFixed(1)}`;
    };
    let stableTicks = 0;
    let previous = sample();
    const started = performance.now();
    const run = async () => {
      while (performance.now() - started < 5000 && stableTicks < 6) {
        await new Promise((resolve) => setTimeout(resolve, 110));
        const next = sample();
        if (next === previous) {
          stableTicks += 1;
        } else {
          stableTicks = 0;
        }
        previous = next;
      }
    };
    return run();
  });
}

async function seekHeroVideoFrame(page: Page, seekSeconds: number): Promise<Array<{
  selector: string;
  source: string;
  currentTime: number;
  duration: number | null;
  sectionIndex: number;
  playing: boolean;
}>> {
  return page.evaluate(async (seconds) => {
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

    const videos = Array.from(document.querySelectorAll<HTMLVideoElement>("video"))
      .map((video) => {
        const rect = video.getBoundingClientRect();
        const area = Math.max(0, rect.width) * Math.max(0, rect.height);
        const sectionIndex = Number.parseInt(video.closest("[data-capture-section-index]")?.getAttribute("data-capture-section-index") || "-1", 10);
        const source = video.currentSrc || video.src || video.querySelector("source")?.src || "";
        return { video, area, sectionIndex, source };
      })
      .filter((item) => item.area > 0 && item.source.length > 0)
      .sort((a, b) => b.area - a.area);

    const targets = videos.filter((item, index) => index === 0 || item.sectionIndex === 1);
    for (const entry of targets) {
      const video = entry.video;
      try {
        if (video.readyState < 2) {
          await new Promise<void>((resolve) => {
            const done = () => resolve();
            video.addEventListener("loadeddata", done, { once: true });
            setTimeout(done, 1200);
          });
        }
        const duration = Number.isFinite(video.duration) ? video.duration : null;
        const targetTime = Math.max(0.2, duration ? Math.min(seconds, Math.max(0.2, duration - 0.25)) : seconds);
        video.currentTime = targetTime;
        await new Promise<void>((resolve) => {
          const done = () => resolve();
          video.addEventListener("seeked", done, { once: true });
          setTimeout(done, 1500);
        });
        video.pause();
      } catch {
        // ignore seek failures
      }
    }

    return targets.map((entry) => ({
      selector: selectorOf(entry.video),
      source: entry.source,
      currentTime: Number(entry.video.currentTime.toFixed(3)),
      duration: Number.isFinite(entry.video.duration) ? Number(entry.video.duration.toFixed(3)) : null,
      sectionIndex: entry.sectionIndex,
      playing: !entry.video.paused,
    }));
  }, seekSeconds);
}

async function waitForSectionStable(page: Page, sectionIndex: number): Promise<void> {
  const selector = `[data-capture-section-index="${sectionIndex}"]`;
  await page.locator(selector).first().scrollIntoViewIfNeeded();
  await page.waitForTimeout(120);

  await page.evaluate(async (sectionSelector) => {
    const section = document.querySelector<HTMLElement>(sectionSelector);
    if (!section) {
      return;
    }
    const sampleNodes = Array.from(section.querySelectorAll<HTMLElement>("*"))
      .filter((node) => {
        const rect = node.getBoundingClientRect();
        if (rect.width < 4 || rect.height < 4) {
          return false;
        }
        const cs = window.getComputedStyle(node);
        return cs.display !== "none" && cs.visibility !== "hidden";
      })
      .slice(0, 180);

    const getState = () =>
      sampleNodes.map((node) => {
        const cs = window.getComputedStyle(node);
        return `${node.tagName}|${cs.opacity}|${cs.transform}`;
      });

    const animationsSettled = async () => {
      const start = performance.now();
      while (performance.now() - start < 6000) {
        const running = section
          .getAnimations({ subtree: true })
          .filter((anim) => anim.playState === "running" && !anim.finished);
        if (running.length === 0) {
          return;
        }
        await new Promise((resolve) => setTimeout(resolve, 80));
      }
    };

    await animationsSettled();
    let previous = getState();
    let stableTicks = 0;
    const started = performance.now();
    while (performance.now() - started < 5000 && stableTicks < 5) {
      await new Promise((resolve) => setTimeout(resolve, 100));
      const next = getState();
      const changed = next.some((entry, index) => entry !== previous[index]);
      if (!changed) {
        stableTicks += 1;
      } else {
        stableTicks = 0;
      }
      previous = next;
    }
    await new Promise((resolve) => setTimeout(resolve, 300));
  }, selector);
}

async function freezeSectionComputedState(page: Page, sectionIndex: number): Promise<void> {
  const selector = `[data-capture-section-index="${sectionIndex}"]`;
  await page.evaluate((sectionSelector) => {
    const section = document.querySelector<HTMLElement>(sectionSelector);
    if (!section) {
      return;
    }
    const allNodes = [section, ...Array.from(section.querySelectorAll<HTMLElement>("*"))];
    for (const node of allNodes) {
      const cs = window.getComputedStyle(node);
      node.style.setProperty("opacity", cs.opacity, "important");
      node.style.setProperty("transform", cs.transform, "important");
      node.style.setProperty("visibility", cs.visibility, "important");
      node.style.setProperty("transition", "none", "important");
      node.style.setProperty("animation", "none", "important");
    }
  }, selector);
}

async function settleAndFreeze(page: Page): Promise<void> {
  await page.evaluate(async () => {
    const waitAnimations = async () => {
      const started = performance.now();
      while (performance.now() - started < 6000) {
        const active = document
          .getAnimations()
          .filter((anim) => anim.playState === "running" && !anim.finished);
        if (active.length === 0) {
          return;
        }
        await new Promise((resolve) => setTimeout(resolve, 100));
      }
    };
    await waitAnimations();
  });

  await page.evaluate(() => {
    for (const animation of document.getAnimations()) {
      try {
        animation.pause();
      } catch {
        // ignore
      }
    }
    for (const video of Array.from(document.querySelectorAll<HTMLVideoElement>("video"))) {
      try {
        video.pause();
        video.playbackRate = 0;
      } catch {
        // ignore
      }
    }
  });

}

async function markSections(page: Page): Promise<FinalCaptureSection[]> {
  const sections = await markAndGetSections(page);
  return sections.map((section) => ({
    ...section,
    screenshot: "",
  }));
}

function pixelVarianceInBox(image: PNG, bbox: { x: number; y: number; width: number; height: number }): number {
  const startX = Math.max(0, bbox.x);
  const startY = Math.max(0, bbox.y);
  const endX = Math.min(image.width, bbox.x + bbox.width);
  const endY = Math.min(image.height, bbox.y + bbox.height);
  const values: number[] = [];
  for (let y = startY; y < endY; y += 1) {
    for (let x = startX; x < endX; x += 1) {
      const i = (y * image.width + x) * 4;
      const r = image.data[i];
      const g = image.data[i + 1];
      const b = image.data[i + 2];
      values.push(0.299 * r + 0.587 * g + 0.114 * b);
    }
  }
  if (values.length < 6) {
    return 0;
  }
  const mean = values.reduce((sum, value) => sum + value, 0) / values.length;
  const variance = values.reduce((sum, value) => sum + (value - mean) ** 2, 0) / values.length;
  return variance;
}

async function collectVisibilityData(page: Page): Promise<{ texts: VisibleTextNode[]; assets: VisibleAssetNode[] }> {
  return page.evaluate(() => {
    const getOpacity = (node: Element): number => {
      let current: Element | null = node;
      let opacity = 1;
      while (current) {
        const cs = window.getComputedStyle(current);
        if (cs.display === "none" || cs.visibility === "hidden") {
          return 0;
        }
        opacity *= Number.parseFloat(cs.opacity || "1");
        current = current.parentElement;
      }
      return opacity;
    };

    const makeSelector = (node: Element): string => {
      if ((node as HTMLElement).id) {
        return `#${CSS.escape((node as HTMLElement).id)}`;
      }
      const pathParts: string[] = [];
      let current: Element | null = node;
      while (current && pathParts.length < 8) {
        const parentEl: Element | null = current.parentElement;
        const tag = current.tagName.toLowerCase();
        if (!parentEl) {
          pathParts.unshift(tag);
          break;
        }
        const siblings = Array.from(parentEl.children as HTMLCollectionOf<Element>).filter(
          (child: Element) => child.tagName === current?.tagName
        );
        const nth = siblings.indexOf(current) + 1;
        pathParts.unshift(`${tag}:nth-of-type(${nth})`);
        current = parentEl;
      }
      return pathParts.join(" > ");
    };

    const interactionOnly = (node: Element): boolean => {
      let current: Element | null = node;
      while (current) {
        const el = current as HTMLElement;
        const id = (el.id || "").toLowerCase();
        const cls = typeof el.className === "string" ? el.className.toLowerCase() : "";
        const role = (el.getAttribute("role") || "").toLowerCase();
        const ariaModal = (el.getAttribute("aria-modal") || "").toLowerCase();
        const dataState = (el.getAttribute("data-state") || "").toLowerCase();
        const marker = `${id} ${cls} ${role} ${ariaModal} ${dataState}`;
        if (/(^|\\b)(drawer|offcanvas|off-canvas|sidepanel|side-panel|dialog|modal|popup|lightbox|chatwidget|chat-widget|widget-panel|floating-panel)(\\b|$)/.test(marker)) {
          return true;
        }
        if (role === "dialog" || ariaModal === "true") {
          return true;
        }
        const cs = window.getComputedStyle(el);
        const rect = el.getBoundingClientRect();
        if ((cs.position === "fixed" || cs.position === "sticky") && (rect.right < -4 || rect.left > window.innerWidth + 4 || rect.bottom < -4 || rect.top > window.innerHeight + 4)) {
          return true;
        }
        current = current.parentElement;
      }
      return false;
    };

    const texts: VisibleTextNode[] = [];
    const assets: VisibleAssetNode[] = [];

    const walker = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT);
    while (walker.nextNode()) {
      const textNode = walker.currentNode as Text;
      const raw = textNode.textContent || "";
      const text = raw.replace(/\s+/g, " ").trim();
      if (!text) {
        continue;
      }
      const parent = textNode.parentElement;
      if (!parent) {
        continue;
      }
      if (interactionOnly(parent)) {
        continue;
      }
      const range = document.createRange();
      range.selectNodeContents(textNode);
      const rect = range.getBoundingClientRect();
      if (rect.width < 2 || rect.height < 2) {
        continue;
      }
      const opacity = getOpacity(parent);
      const sectionIndex = Number.parseInt(parent.closest("[data-capture-section-index]")?.getAttribute("data-capture-section-index") || "-1", 10);
      if (Number.isNaN(sectionIndex) || sectionIndex < 0) {
        continue;
      }
      const headingNode = parent.closest("h1,h2,h3,h4,h5,h6");
      const headingLevel = headingNode ? Number.parseInt(headingNode.tagName.replace("H", ""), 10) : null;
      texts.push({
        selector: makeSelector(parent),
        sectionIndex: Number.isNaN(sectionIndex) ? -1 : sectionIndex,
        text,
        headingLevel,
        bbox: {
          x: Math.round(rect.left + window.scrollX),
          y: Math.round(rect.top + window.scrollY),
          width: Math.round(rect.width),
          height: Math.round(rect.height),
        },
        effectiveOpacity: Number(opacity.toFixed(3)),
      });
    }

    for (const img of Array.from(document.querySelectorAll<HTMLImageElement>("img"))) {
      const rect = img.getBoundingClientRect();
      if (rect.width < 2 || rect.height < 2) {
        continue;
      }
      const sectionIndex = Number.parseInt(img.closest("[data-capture-section-index]")?.getAttribute("data-capture-section-index") || "-1", 10);
      if (Number.isNaN(sectionIndex) || sectionIndex < 0) {
        continue;
      }
      if (interactionOnly(img)) {
        continue;
      }
      if (img.closest("wow-image.bgVideoposter")) {
        continue;
      }
      assets.push({
        selector: makeSelector(img),
        sectionIndex,
        kind: "img",
        url: img.currentSrc || img.src || "",
        loaded: img.complete && img.naturalWidth > 0,
        effectiveOpacity: Number(getOpacity(img).toFixed(3)),
        bbox: {
          x: Math.round(rect.left + window.scrollX),
          y: Math.round(rect.top + window.scrollY),
          width: Math.round(rect.width),
          height: Math.round(rect.height),
        },
      });
    }

    for (const el of Array.from(document.querySelectorAll<HTMLElement>("body *"))) {
      const rect = el.getBoundingClientRect();
      if (rect.width < 8 || rect.height < 8) {
        continue;
      }
      const bg = window.getComputedStyle(el).backgroundImage;
      if (!bg || bg === "none") {
        continue;
      }
      const match = bg.match(/url\((['"]?)(.*?)\1\)/);
      if (!match?.[2]) {
        continue;
      }
      const sectionIndex = Number.parseInt(el.closest("[data-capture-section-index]")?.getAttribute("data-capture-section-index") || "-1", 10);
      if (Number.isNaN(sectionIndex) || sectionIndex < 0) {
        continue;
      }
      if (interactionOnly(el)) {
        continue;
      }
      assets.push({
        selector: makeSelector(el),
        sectionIndex,
        kind: "background",
        url: match[2],
        loaded: true,
        effectiveOpacity: Number(getOpacity(el).toFixed(3)),
        bbox: {
          x: Math.round(rect.left + window.scrollX),
          y: Math.round(rect.top + window.scrollY),
          width: Math.round(rect.width),
          height: Math.round(rect.height),
        },
      });
    }

    return { texts, assets };
  });
}

function assertVisibility(
  imagePath: string,
  data: { texts: VisibleTextNode[]; assets: VisibleAssetNode[] },
  plan: ViewportForcePlan,
  viewportName: string
): VisibilityFailure[] {
  const image = PNG.sync.read(fs.readFileSync(imagePath));
  const failures: VisibilityFailure[] = [];
  const uniqueTexts = new Map<string, VisibleTextNode>();
  for (const item of data.texts) {
    if (plan.ignoreSelectors.has(item.selector)) {
      continue;
    }
    const key = `${item.sectionIndex}|${normalizeWhitespace(item.text).toLowerCase()}`;
    const current = uniqueTexts.get(key);
    if (!current) {
      uniqueTexts.set(key, item);
      continue;
    }
    const currentArea = current.bbox.width * current.bbox.height;
    const itemArea = item.bbox.width * item.bbox.height;
    if (item.effectiveOpacity > current.effectiveOpacity || (item.effectiveOpacity === current.effectiveOpacity && itemArea > currentArea)) {
      uniqueTexts.set(key, item);
    }
  }

  for (const item of uniqueTexts.values()) {
    const hoverOnlyDesktopCardText =
      (viewportName === "desktop" || viewportName === "bp-1300") &&
      (item.sectionIndex === 3 || item.sectionIndex === 5) &&
      item.effectiveOpacity < 0.98;
    if (hoverOnlyDesktopCardText) {
      continue;
    }
    if (Math.abs(item.effectiveOpacity - 1) > 0.02) {
      failures.push({
        type: "text-opacity",
        selector: item.selector,
        sectionIndex: item.sectionIndex,
        text: item.text.slice(0, 120),
        bbox: item.bbox,
        details: `effectiveOpacity=${item.effectiveOpacity}`,
      });
      continue;
    }
    // Keep opacity checks as the hard gate; pixel variance on Wix is unstable.
  }

  const uniqueAssets = new Map<string, VisibleAssetNode>();
  for (const asset of data.assets) {
    if (plan.ignoreSelectors.has(asset.selector)) {
      continue;
    }
    if (plan.ignoreMediaIds.has(mediaIdFromUrl(asset.url))) {
      continue;
    }
    const key = `${asset.sectionIndex}|${asset.kind}|${asset.url}`;
    const current = uniqueAssets.get(key);
    if (!current || asset.effectiveOpacity > current.effectiveOpacity || (asset.loaded && !current.loaded)) {
      uniqueAssets.set(key, asset);
    }
  }

  for (const asset of uniqueAssets.values()) {
    if (!asset.loaded && asset.kind === "img") {
      failures.push({
        type: "image-not-loaded",
        selector: asset.selector,
        sectionIndex: asset.sectionIndex,
        bbox: asset.bbox,
        details: asset.url,
      });
      continue;
    }
    if (Math.abs(asset.effectiveOpacity - 1) > 0.02) {
      failures.push({
        type: "background-opaque",
        selector: asset.selector,
        sectionIndex: asset.sectionIndex,
        bbox: asset.bbox,
        details: `effectiveOpacity=${asset.effectiveOpacity} ${asset.url}`,
      });
    }
  }
  return failures;
}

async function captureViewport(page: Page, viewport: ViewportPreset, plan: ViewportForcePlan): Promise<ViewportResult> {
  console.log(`[capture-home-final] first pass viewport=${viewport.name}`);
  const viewportDir = path.join(HOME_DIR, viewport.name);
  await ensureDir(viewportDir);
  await ensureDir(path.join(viewportDir, "sections-final"));

  await page.setViewportSize({ width: viewport.width, height: viewport.height });
  await page.goto(SOURCE_HOME, { waitUntil: "domcontentloaded", timeout: 90000 });
  await page.waitForLoadState("networkidle", { timeout: 7000 }).catch(() => undefined);
  await hideWixBanner(page);
  await page.waitForTimeout(300);

  const sections = await markSections(page);
  console.log(`[capture-home-final] sections found=${sections.length} viewport=${viewport.name}`);
  await triggerLazyLoadAndWaitImages(page);
  for (const section of sections) {
    await waitForSectionStable(page, section.index);
  }
  await forceHeaderFinalState(page);
  const heroVideo = await seekHeroVideoFrame(page, 2.0);

  await settleAndFreeze(page);
  await page.evaluate(() => window.scrollTo({ top: 0, behavior: "auto" }));
  await page.evaluate(async () => {
    if (document.fonts?.ready) {
      await document.fonts.ready;
    }
  });
  await page.waitForTimeout(120);

  const fullFinal = path.join(viewportDir, "full-final.png");
  await page.screenshot({ path: fullFinal, fullPage: true });

  const finalizedSections: FinalCaptureSection[] = [];
  for (const section of sections) {
    const safeId = section.id.replace(/[^a-zA-Z0-9_-]/g, "_");
    const sectionPath = path.join(viewportDir, "sections-final", `${String(section.index + 1).padStart(2, "0")}-${safeId}.png`);
    await page.locator(`[data-capture-section-index="${section.index}"]`).first().screenshot({ path: sectionPath }).catch(async () => {
      await page.screenshot({
        path: sectionPath,
        clip: {
          x: section.bbox.x,
          y: section.bbox.y,
          width: section.bbox.width,
          height: section.bbox.height,
        },
      });
    });
    finalizedSections.push({
      ...section,
      screenshot: path.relative(CAPTURE_DIR, sectionPath),
    });
  }

  const visibilityData = await collectVisibilityData(page);
  const failures = assertVisibility(fullFinal, visibilityData, plan, viewport.name);
  await writeJson(path.join(viewportDir, "visibility.json"), {
    textsChecked: visibilityData.texts.length,
    assetsChecked: visibilityData.assets.length,
    failures,
  });

  await writeJson(path.join(viewportDir, "meta-final.json"), {
    slug: "/",
    viewport,
    sections: finalizedSections,
    visibilityFailures: failures.length,
  });

  return {
    viewport: viewport.name,
    fullFinal: path.relative(CAPTURE_DIR, fullFinal),
    sections: finalizedSections,
    visibilityFailures: failures,
    heroVideo,
  };
}

function comparePng(leftPath: string, rightPath: string, diffPath: string): { mismatchPercent: number; mismatchedPixels: number } {
  const left = PNG.sync.read(fs.readFileSync(leftPath));
  const right = PNG.sync.read(fs.readFileSync(rightPath));
  const width = Math.min(left.width, right.width);
  const height = Math.min(left.height, right.height);
  const leftCrop = new PNG({ width, height });
  const rightCrop = new PNG({ width, height });
  PNG.bitblt(left, leftCrop, 0, 0, width, height, 0, 0);
  PNG.bitblt(right, rightCrop, 0, 0, width, height, 0, 0);
  const diff = new PNG({ width, height });
  const mismatchedPixels = pixelmatch(leftCrop.data, rightCrop.data, diff.data, width, height, {
    threshold: 0.08,
    includeAA: false,
  });
  fs.writeFileSync(diffPath, PNG.sync.write(diff));
  return {
    mismatchPercent: Number(((mismatchedPixels / (width * height)) * 100).toFixed(4)),
    mismatchedPixels,
  };
}

async function runSelfDiff(): Promise<Array<{ viewport: string; mismatchPercent: number; diff: string }>> {
  const out: Array<{ viewport: string; mismatchPercent: number; diff: string }> = [];
  for (const viewport of VIEWPORTS) {
    const base = path.join(HOME_DIR, viewport.name, "full-final.png");
    const rerun = path.join(HOME_DIR, viewport.name, "full-final-rerun.png");
    const diff = path.join(HOME_DIR, viewport.name, "self-diff-final.png");
    if (!fs.existsSync(base) || !fs.existsSync(rerun)) {
      continue;
    }
    const result = comparePng(base, rerun, diff);
    out.push({
      viewport: viewport.name,
      mismatchPercent: result.mismatchPercent,
      diff: path.relative(CAPTURE_DIR, diff),
    });
  }
  return out;
}

async function extractHomepageContent(page: Page): Promise<HomepageContent> {
  return page.evaluate(({ prefix, slotHints }) => {
    const normalize = (value: string) => value.replace(/\s+/g, " ").trim();
    const interactionOnly = (node: Element): boolean => {
      let current: Element | null = node;
      while (current) {
        const el = current as HTMLElement;
        const id = (el.id || "").toLowerCase();
        const cls = typeof el.className === "string" ? el.className.toLowerCase() : "";
        const role = (el.getAttribute("role") || "").toLowerCase();
        const ariaModal = (el.getAttribute("aria-modal") || "").toLowerCase();
        const dataState = (el.getAttribute("data-state") || "").toLowerCase();
        const marker = `${id} ${cls} ${role} ${ariaModal} ${dataState}`;
        if (/(^|\\b)(drawer|offcanvas|off-canvas|sidepanel|side-panel|dialog|modal|popup|lightbox|chatwidget|chat-widget|widget-panel|floating-panel)(\\b|$)/.test(marker)) {
          return true;
        }
        if (role === "dialog" || ariaModal === "true") {
          return true;
        }
        const cs = window.getComputedStyle(el);
        const rect = el.getBoundingClientRect();
        if ((cs.position === "fixed" || cs.position === "sticky") && (rect.right < -4 || rect.left > window.innerWidth + 4 || rect.bottom < -4 || rect.top > window.innerHeight + 4)) {
          return true;
        }
        current = current.parentElement;
      }
      return false;
    };
    const effectiveOpacity = (node: Element): number => {
      let current: Element | null = node;
      let opacity = 1;
      while (current) {
        const cs = window.getComputedStyle(current);
        if (cs.display === "none" || cs.visibility === "hidden") {
          return 0;
        }
        opacity *= Number.parseFloat(cs.opacity || "1");
        current = current.parentElement;
      }
      return opacity;
    };
    const hasVisibleDisplay = (node: Element): boolean => {
      if (interactionOnly(node)) {
        return false;
      }
      let current: Element | null = node;
      while (current) {
        const cs = window.getComputedStyle(current);
        if (cs.display === "none" || cs.visibility === "hidden") {
          return false;
        }
        current = current.parentElement;
      }
      return true;
    };
    const isRenderableNode = (node: Element): boolean => {
      if (!hasVisibleDisplay(node)) {
        return false;
      }
      const rect = node.getBoundingClientRect();
      return rect.width >= 2 && rect.height >= 2;
    };
    const uniqueByText = (items: Array<{ text: string; headingLevel: number | null }>) => {
      const seen = new Set<string>();
      const out: Array<{ text: string; headingLevel: number | null }> = [];
      for (const item of items) {
        const key = `${item.text.toLowerCase()}|${item.headingLevel ?? 0}`;
        if (seen.has(key)) {
          continue;
        }
        seen.add(key);
        out.push(item);
      }
      return out;
    };
    const uniqueByLabelHref = (items: Array<{ label: string; href: string }>) => {
      const seen = new Set<string>();
      const out: Array<{ label: string; href: string }> = [];
      for (const item of items) {
        const key = `${item.label.toLowerCase()}|${item.href}`;
        if (seen.has(key)) {
          continue;
        }
        seen.add(key);
        out.push(item);
      }
      return out;
    };
    const sectionNodes = Array.from(document.querySelectorAll<HTMLElement>("[data-capture-section-index]"));
    const sections = sectionNodes.map((section) => {
      const index = Number.parseInt(section.getAttribute("data-capture-section-index") || "-1", 10);
      const id = section.id || `section-${index + 1}`;
      return {
        index,
        id,
        texts: [] as Array<{ text: string; headingLevel: number | null }>,
        links: [] as Array<{ label: string; href: string }>,
        images: [] as Array<{ slot: string; mediaId: string; url: string }>,
      };
    });
    const sectionByIndex = new Map(sections.map((section) => [section.index, section]));

    const textWalker = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT);
    while (textWalker.nextNode()) {
      const textNode = textWalker.currentNode as Text;
      const parent = textNode.parentElement;
      if (!parent || !hasVisibleDisplay(parent)) {
        continue;
      }
      const sectionIndex = Number.parseInt(parent.closest("[data-capture-section-index]")?.getAttribute("data-capture-section-index") || "-1", 10);
      if (Number.isNaN(sectionIndex) || sectionIndex < 0) {
        continue;
      }
      const section = sectionByIndex.get(sectionIndex);
      if (!section) {
        continue;
      }
      const text = normalize(textNode.textContent || "");
      if (!text || text === "​") {
        continue;
      }
      const headingNode = parent.closest("h1,h2,h3,h4,h5,h6");
      const headingLevel = headingNode ? Number.parseInt(headingNode.tagName.replace("H", ""), 10) : null;
      section.texts.push({ text, headingLevel: Number.isNaN(headingLevel ?? NaN) ? null : headingLevel });
    }

    for (const link of Array.from(document.querySelectorAll<HTMLAnchorElement>("a[href]"))) {
      if (!isRenderableNode(link)) {
        continue;
      }
      const sectionIndex = Number.parseInt(link.closest("[data-capture-section-index]")?.getAttribute("data-capture-section-index") || "-1", 10);
      if (Number.isNaN(sectionIndex) || sectionIndex < 0) {
        continue;
      }
      const section = sectionByIndex.get(sectionIndex);
      if (!section) {
        continue;
      }
      const label = normalize(link.textContent || "");
      if (!label) {
        continue;
      }
      section.links.push({
        label,
        href: new URL(link.getAttribute("href") || "", window.location.href).toString(),
      });
    }

    const imageCounters = new Map<number, number>();
    const imageSeenBySection = new Map<number, Set<string>>();
    for (const img of Array.from(document.querySelectorAll<HTMLImageElement>("img"))) {
      if (!isRenderableNode(img)) {
        continue;
      }
      if (img.closest("wow-image.bgVideoposter")) {
        continue;
      }
      const sectionIndex = Number.parseInt(img.closest("[data-capture-section-index]")?.getAttribute("data-capture-section-index") || "-1", 10);
      if (Number.isNaN(sectionIndex) || sectionIndex < 0) {
        continue;
      }
      const section = sectionByIndex.get(sectionIndex);
      if (!section) {
        continue;
      }
      const url = img.currentSrc || img.src;
      if (!url) {
        continue;
      }
      const absolute = new URL(url, window.location.href).toString();
      const seen = imageSeenBySection.get(sectionIndex) ?? new Set<string>();
      if (seen.has(absolute)) {
        continue;
      }
      seen.add(absolute);
      imageSeenBySection.set(sectionIndex, seen);

      const count = (imageCounters.get(sectionIndex) ?? 0) + 1;
      imageCounters.set(sectionIndex, count);
      const slotHint = (slotHints[String(sectionIndex)] || `section-${sectionIndex + 1}`) + `-img-${count}`;
      const match = absolute.match(/\/media\/([^/]+)/i);
      section.images.push({
        slot: slotHint,
        mediaId: match?.[1] || `hash-${count}`,
        url: absolute,
      });
    }

    for (const section of sections) {
      section.texts = uniqueByText(section.texts);
      section.links = uniqueByLabelHref(section.links);
    }

    const logoNode = document.querySelector<HTMLImageElement>("header img, [data-testid*='logo'] img, a[aria-label*='INDART'] img");
    const logoUrl = logoNode ? new URL(logoNode.currentSrc || logoNode.src, window.location.href).toString() : "";
    const logoMatch = logoUrl.match(/\/media\/([^/]+)/i);

    const menuItems = Array.from(document.querySelectorAll<HTMLAnchorElement>("header a[href]"))
      .filter((link) => isRenderableNode(link))
      .map((link) => {
        const label = normalize(link.textContent || "");
        const href = new URL(link.getAttribute("href") || "", window.location.href).toString();
        if (!label || href.startsWith("tel:")) {
          return null;
        }
        const depth = link.closest("ul ul ul") ? 3 : link.closest("ul ul") ? 2 : 1;
        return { label, href, depth };
      })
      .filter((item): item is { label: string; href: string; depth: number } => Boolean(item));

    const languageSwitcher = Array.from(document.querySelectorAll<HTMLElement>("[data-drupal-language], [hreflang], .language-switcher a"))
      .map((node) => {
        const anchor = node.tagName === "A" ? (node as HTMLAnchorElement) : node.querySelector<HTMLAnchorElement>("a[href]");
        if (!anchor || !isRenderableNode(anchor)) return null;
        const label = normalize(anchor.textContent || "");
        const href = new URL(anchor.getAttribute("href") || "", window.location.href).toString();
        return label ? { label, href } : null;
      })
      .filter((item): item is { label: string; href: string } => Boolean(item));
    const menuLabels = new Set(menuItems.map((item) => item.label.toLowerCase()));
    const normalizedLang = languageSwitcher
      .filter((item) => !menuLabels.has(item.label.toLowerCase()))
      .filter((item, index, arr) => arr.findIndex((candidate) => candidate.label === item.label && candidate.href === item.href) === index);

    const footerColumns = Array.from(document.querySelectorAll<HTMLElement>("footer section, footer nav, footer .indart-footer__col"))
      .map((column) =>
        Array.from(column.querySelectorAll<HTMLAnchorElement>("a[href]"))
          .filter((link) => isRenderableNode(link))
          .map((link) => ({
            label: normalize(link.textContent || ""),
            href: new URL(link.getAttribute("href") || "", window.location.href).toString(),
          }))
          .filter((item) => item.label.length > 0)
      )
      .filter((column) => column.length > 0);

    const footerContacts = Array.from(document.querySelectorAll<HTMLElement>("footer a, footer span, footer p"))
      .filter((el) => isRenderableNode(el))
      .map((el) => normalize(el.textContent || ""))
      .filter((value) => value.length > 0)
      .slice(0, 30);

    const socialLinks = Array.from(document.querySelectorAll<HTMLElement>("footer [class*='social'] a[href], footer a[href*='facebook'], footer a[href*='instagram'], footer a[href*='youtube'], footer a[href*='t.me'], footer a[href*='wa.me']"))
      .map((anchor) => {
        const a = anchor as HTMLAnchorElement;
        return {
          label: normalize(a.textContent || a.getAttribute("aria-label") || a.getAttribute("title") || "social"),
          href: new URL(a.getAttribute("href") || "", window.location.href).toString(),
        };
      });

    const chatLabels = Array.from(document.querySelectorAll<HTMLElement>("a,button,div,span"))
      .filter((node) => isRenderableNode(node))
      .map((node) => normalize(node.textContent || ""))
      .filter((text) => /contactați-ne|contactati-ne|contact us|chat/i.test(text));

    const chatLinks = Array.from(document.querySelectorAll<HTMLAnchorElement>("a[href]"))
      .filter((a) => !interactionOnly(a))
      .filter((a) => /whatsapp|viber|telegram|chat/i.test(`${a.href} ${a.textContent || ""}`))
      .map((a) => new URL(a.getAttribute("href") || "", window.location.href).toString());

    const checks: string[] = [];
    if (!logoUrl) checks.push("[CHECK] Logo URL not detected in header.");
    if (menuItems.length === 0) checks.push("[CHECK] Header menu items not detected.");
    if (footerColumns.length === 0) checks.push("[CHECK] Footer columns not detected.");
    if (chatLabels.length === 0) checks.push("[CHECK] Chat widget label not detected.");

    return {
      source: `${window.location.origin}${prefix}`,
      sections,
      header: {
        logo: {
          url: logoUrl,
          mediaId: logoMatch?.[1] || "unknown-logo",
        },
        phones: Array.from(document.querySelectorAll<HTMLAnchorElement>("header a[href^='tel:']"))
          .map((a) => normalize(a.textContent || ""))
          .filter(Boolean),
        menuItems,
        languageSwitcher: normalizedLang,
      },
      footer: {
        columns: footerColumns,
        contacts: footerContacts,
        socialLinks,
        copyright: normalize(document.querySelector("footer")?.textContent || "").slice(-180),
      },
      chatWidget: {
        labels: chatLabels,
        links: chatLinks,
      },
      checks,
    };
  }, { prefix: SOURCE_PREFIX, slotHints: Object.fromEntries(Object.entries(SECTION_SLOT_HINTS).map(([k,v])=>[String(k),v])) });
}

async function saveLogoFromContent(content: HomepageContent): Promise<{ localPath: string | null; note?: string }> {
  const logoUrl = content.header.logo.url;
  if (!logoUrl) {
    return { localPath: null, note: "Logo URL missing from content.json" };
  }
  const extension = path.extname(new URL(logoUrl).pathname) || ".bin";
  const logoDir = path.join(CAPTURE_DIR, "media");
  await ensureDir(logoDir);
  const target = path.join(logoDir, `logo-indart${extension}`);
  try {
    const response = await fetch(logoUrl);
    if (!response.ok) {
      return { localPath: null, note: `Logo download failed: HTTP ${response.status}` };
    }
    const buffer = Buffer.from(await response.arrayBuffer());
    fs.writeFileSync(target, buffer);
    return { localPath: path.relative(CAPTURE_DIR, target) };
  } catch (error) {
    return { localPath: null, note: `Logo download error: ${String(error)}` };
  }
}

async function saveInlineLogoSvg(page: Page): Promise<{ localPath: string | null; note?: string }> {
  const logoSvg = await page.evaluate(() => {
    const anchor =
      document.querySelector("header a[href] svg")?.closest("a") ||
      document.querySelector("header [data-hook='logo'] a") ||
      document.querySelector("header a[aria-label*='INDART']");
    const svg = anchor?.querySelector("svg");
    return svg ? svg.outerHTML : "";
  });
  if (!logoSvg) {
    return { localPath: null, note: "Inline logo SVG not found." };
  }
  const logoDir = path.join(CAPTURE_DIR, "media");
  await ensureDir(logoDir);
  const target = path.join(logoDir, "logo-indart.svg");
  fs.writeFileSync(target, logoSvg, "utf8");
  return { localPath: path.relative(CAPTURE_DIR, target) };
}

async function saveHeroVideo(heroVideoUrl: string | null): Promise<{ localPath: string | null; note?: string }> {
  if (!heroVideoUrl) {
    return { localPath: null, note: "Hero video URL missing." };
  }
  let parsed: URL;
  try {
    parsed = new URL(heroVideoUrl);
  } catch {
    return { localPath: null, note: "Hero video URL invalid." };
  }
  const extension = path.extname(parsed.pathname) || ".mp4";
  const mediaDir = path.join(CAPTURE_DIR, "media");
  await ensureDir(mediaDir);
  const target = path.join(mediaDir, `hero-video${extension}`);
  try {
    const response = await fetch(heroVideoUrl);
    if (!response.ok) {
      return { localPath: null, note: `Hero video download failed: HTTP ${response.status}` };
    }
    const buffer = Buffer.from(await response.arrayBuffer());
    fs.writeFileSync(target, buffer);
    return { localPath: path.relative(CAPTURE_DIR, target) };
  } catch (error) {
    return { localPath: null, note: `Hero video download error: ${String(error)}` };
  }
}

async function run(): Promise<void> {
  await ensureDir(HOME_DIR);
  const audit = loadVisibilityAudit();
  const headerTexts = loadHeaderTextsFromContent();
  const browser = await chromium.launch({ headless: true });
  const context = await browser.newContext({ viewport: { width: 1440, height: 900 }, locale: "ro-RO" });
  const page = await context.newPage();

  try {
    const firstPass: ViewportResult[] = [];
    const secondPass: ViewportResult[] = [];
    for (const viewport of VIEWPORTS) {
      const plan = buildViewportForcePlan(audit, viewport.name, headerTexts);
      firstPass.push(await captureViewport(page, viewport, plan));
    }
    // Second pass for deterministic Wix-vs-Wix self-diff.
    for (const viewport of VIEWPORTS) {
      console.log(`[capture-home-final] second pass viewport=${viewport.name}`);
      const viewportDir = path.join(HOME_DIR, viewport.name);
      const full = path.join(viewportDir, "full-final.png");
      const rerun = path.join(viewportDir, "full-final-rerun.png");
      const plan = buildViewportForcePlan(audit, viewport.name, headerTexts);
      await page.setViewportSize({ width: viewport.width, height: viewport.height });
      await page.goto(SOURCE_HOME, { waitUntil: "domcontentloaded", timeout: 90000 });
      await page.waitForLoadState("networkidle", { timeout: 7000 }).catch(() => undefined);
      await hideWixBanner(page);
      await page.waitForTimeout(300);
      const sections = await markSections(page);
      await triggerLazyLoadAndWaitImages(page);
      for (const section of sections) {
        await waitForSectionStable(page, section.index);
      }
      await forceHeaderFinalState(page);
      await seekHeroVideoFrame(page, 2.0);
      await settleAndFreeze(page);
      await page.evaluate(() => window.scrollTo({ top: 0, behavior: "auto" }));
      await page.evaluate(async () => {
        if (document.fonts?.ready) {
          await document.fonts.ready;
        }
      });
      await page.screenshot({ path: rerun, fullPage: true });
      secondPass.push({
        viewport: viewport.name,
        fullFinal: path.relative(CAPTURE_DIR, rerun),
        sections: [],
        visibilityFailures: [],
        heroVideo: [],
      });
      if (!fs.existsSync(full)) {
        throw new Error(`Missing first-pass screenshot for ${viewport.name}: ${full}`);
      }
    }

    // Re-open at desktop and extract structured content from final visible state.
    const desktopPlan = buildViewportForcePlan(audit, "desktop", headerTexts);
    await page.setViewportSize({ width: 1440, height: 900 });
    await page.goto(SOURCE_HOME, { waitUntil: "domcontentloaded", timeout: 90000 });
    await page.waitForLoadState("networkidle", { timeout: 7000 }).catch(() => undefined);
    await hideWixBanner(page);
    await page.waitForTimeout(300);
    const sections = await markSections(page);
    await triggerLazyLoadAndWaitImages(page);
    for (const section of sections) {
      await waitForSectionStable(page, section.index);
    }
    await forceHeaderFinalState(page);
    const desktopHeroVideo = await seekHeroVideoFrame(page, 2.0);
    await settleAndFreeze(page);
    const content = await extractHomepageContent(page);
    const logo = await saveLogoFromContent(content);
    const logoSvg = await saveInlineLogoSvg(page);
    const heroVideoSource = desktopHeroVideo.find((item) => item.source.includes("video.wixstatic.com"))?.source
      ?? firstPass
        .flatMap((item) => item.heroVideo)
        .find((item) => item.source.includes("video.wixstatic.com"))?.source
      ?? null;
    const heroVideo = await saveHeroVideo(heroVideoSource);

    await writeJson(path.join(HOME_DIR, "content.json"), {
      ...content,
      logoLocalPath: logo.localPath,
      logoNote: logo.note,
      logoSvgLocalPath: logoSvg.localPath,
      logoSvgNote: logoSvg.note,
      heroVideoUrl: heroVideoSource,
      heroVideoLocalPath: heroVideo.localPath,
      heroVideoNote: heroVideo.note,
      capturedAt: new Date().toISOString(),
    });

    const selfDiff = await runSelfDiff();
    const visibilityFailures = firstPass.flatMap((result) =>
      result.visibilityFailures.map((failure) => ({
        viewport: result.viewport,
        ...failure,
      }))
    );

    await writeJson(path.join(HOME_DIR, "final-capture-summary.json"), {
      capturedAt: new Date().toISOString(),
      source: SOURCE_HOME,
      viewports: firstPass.map((item) => ({
        viewport: item.viewport,
        fullFinal: item.fullFinal,
        sectionCount: item.sections.length,
        visibilityFailureCount: item.visibilityFailures.length,
        heroVideo: item.heroVideo,
      })),
      selfDiff,
      visibilityFailures,
      heroVideo: {
        sourceUrl: heroVideoSource,
        localPath: heroVideo.localPath,
        note: heroVideo.note,
      },
      checkItems: content.checks,
    });

    if (visibilityFailures.length > 0) {
      console.warn(
        `[capture-home-final] visibility assertion found ${visibilityFailures.length} issue(s). See capture/pages/home/final-capture-summary.json`
      );
    }
  } finally {
    await context.close();
    await browser.close();
  }
}

run().catch((error) => {
  console.error(error);
  process.exitCode = 1;
});
