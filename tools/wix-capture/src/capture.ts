import path from "node:path";
import { copyFile, readdir, stat, writeFile } from "node:fs/promises";
import fs from "node:fs";
import { fileURLToPath } from "node:url";
import { chromium, type Browser, type BrowserContext, type Page } from "playwright";
import pLimit from "p-limit";
import { converter, differenceCiede2000, formatHex, parse as parseColor } from "culori";
import { imageSize } from "image-size";
import {
  BASE_VIEWPORTS,
  MAX_CONCURRENT_PAGES,
  NAVIGATION_DELAY_MS,
  SEED_SLUGS,
  SOURCE_BASE_URL,
  SOURCE_PREFIX,
  type ViewportPreset
} from "./config.js";
import type {
  BreakpointResult,
  EffectsRecord,
  ElementStyleRecord,
  FontUsageRecord,
  MediaRecord,
  PageRecord,
  SectionMeta
} from "./types.js";
import {
  absoluteUrlToSlug,
  clamp,
  ensureDir,
  normalizeSlug,
  parseArgs,
  sleep,
  slugToAbsoluteUrl,
  slugToFileId,
  stableHash,
  unique,
  writeJson
} from "./utils.js";
import {
  collectInternalLinks,
  collectPageIdentity,
  hideWixBanner,
  injectNoAnimationCss,
  markAndGetSections,
  navigateWithRetries,
  retry,
  runPageHygiene
} from "./playwright-helpers.js";

const TOOL_ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), "..");
const PROJECT_ROOT = path.resolve(TOOL_ROOT, "..", "..");
const CAPTURE_DIR = path.join(PROJECT_ROOT, "capture");
const PAGES_DIR = path.join(CAPTURE_DIR, "pages");
const MEDIA_DIR = path.join(CAPTURE_DIR, "media");
const FONTS_DIR = path.join(CAPTURE_DIR, "fonts");

const STYLE_PROPS = [
  "font-family",
  "font-size",
  "font-weight",
  "line-height",
  "letter-spacing",
  "text-transform",
  "color",
  "background-color",
  "background-image",
  "border",
  "border-radius",
  "box-shadow",
  "opacity",
  "padding",
  "margin",
  "gap",
  "display",
  "flex-direction",
  "flex-wrap",
  "justify-content",
  "align-items",
  "grid-template-columns",
  "grid-template-rows",
  "object-fit",
  "transform",
  "filter",
  "transition",
  "animation",
  "z-index",
  "position"
] as const;

const HOVER_PROPS = [
  "color",
  "background-color",
  "border-color",
  "box-shadow",
  "transform",
  "opacity",
  "filter",
  "text-decoration-color",
  "text-decoration-thickness"
] as const;

type CaptureState = {
  tokens: {
    colors: Map<string, number>;
    typography: Map<string, { count: number; exampleText: string; page: string }>;
    spacing: Map<string, number>;
    radii: Map<string, number>;
    shadows: Map<string, number>;
    containerWidths: Map<string, number[]>;
  };
  fonts: {
    loadedUrls: Set<string>;
    fontFaces: Map<string, { family: string; weight: string; style: string; src: string }>;
  };
  media: Map<string, MediaRecord>;
  pageSections: Map<string, SectionMeta[]>;
  contentIssues: Map<string, string[]>;
  effectsSummary: Map<string, EffectsRecord>;
  pageErrors: Array<{ slug: string; viewport: string; error: string }>;
};

function buildCaptureState(): CaptureState {
  return {
    tokens: {
      colors: new Map<string, number>(),
      typography: new Map<string, { count: number; exampleText: string; page: string }>(),
      spacing: new Map<string, number>(),
      radii: new Map<string, number>(),
      shadows: new Map<string, number>(),
      containerWidths: new Map<string, number[]>()
    },
    fonts: {
      loadedUrls: new Set<string>(),
      fontFaces: new Map<string, { family: string; weight: string; style: string; src: string }>()
    },
    media: new Map<string, MediaRecord>(),
    pageSections: new Map<string, SectionMeta[]>(),
    contentIssues: new Map<string, string[]>(),
    effectsSummary: new Map<string, EffectsRecord>(),
    pageErrors: []
  };
}

function normalizeBaseForDiff(base: string): string {
  return base.endsWith("/") ? base.slice(0, -1) : base;
}

function buildViewportsFromBreakpoints(breakpoints: number[]): ViewportPreset[] {
  const dynamic: ViewportPreset[] = [];
  for (const bp of breakpoints) {
    const below = clamp(bp - 1, 320, 1600);
    const above = clamp(bp + 1, 320, 1600);
    dynamic.push({ name: `bp-${bp}-below`, width: below, height: 900 });
    dynamic.push({ name: `bp-${bp}-above`, width: above, height: 900 });
  }
  const dedup = new Map<string, ViewportPreset>();
  for (const viewport of [...BASE_VIEWPORTS, ...dynamic]) {
    const key = `${viewport.width}x${viewport.height}@${viewport.deviceScaleFactor ?? 1}`;
    if (!dedup.has(key)) {
      dedup.set(key, viewport);
    }
  }
  return [...dedup.values()];
}

async function discoverPages(browser: Browser, selectedPage?: string): Promise<PageRecord[]> {
  const seed = selectedPage ? [normalizeSlug(selectedPage)] : [...SEED_SLUGS];
  const seedSet = new Set(seed);
  const pages = new Map<string, PageRecord>();
  const discoveredFrom = new Map<string, Set<string>>();
  const queue = [...seed];
  const queued = new Set(queue);

  const context = await browser.newContext({
    viewport: { width: 1440, height: 900 },
    locale: "ro-RO"
  });
  const page = await context.newPage();

  while (queue.length > 0) {
    const slug = normalizeSlug(queue.shift() ?? "/");
    queued.delete(slug);
    if (pages.has(slug)) {
      continue;
    }
    console.log(`[discover] visiting ${slug} (queue=${queue.length})`);

    const url = slugToAbsoluteUrl(slug);
    let status = 0;
    let title = "";
    let h1 = "";
    const errors: string[] = [];

    try {
      status = await navigateWithRetries(page, url, { waitForNetworkIdle: false });
      const identity = await collectPageIdentity(page);
      title = identity.title;
      h1 = identity.h1;

      if (!selectedPage) {
        const links = await collectInternalLinks(page);
        for (const absolute of links) {
          const foundSlug = absoluteUrlToSlug(absolute);
          if (!foundSlug) {
            continue;
          }
          if (!discoveredFrom.has(foundSlug)) {
            discoveredFrom.set(foundSlug, new Set<string>());
          }
          discoveredFrom.get(foundSlug)?.add(slug);
          if (!pages.has(foundSlug) && !queued.has(foundSlug)) {
            queue.push(foundSlug);
            queued.add(foundSlug);
          }
        }
      }
    } catch (error) {
      errors.push(error instanceof Error ? error.message : String(error));
    }

    pages.set(slug, {
      slug,
      url,
      title,
      h1,
      status,
      fromSeed: seedSet.has(slug),
      discoveredFrom: [...(discoveredFrom.get(slug) ?? new Set<string>())],
      errors: errors.length > 0 ? errors : undefined
    });

    await sleep(NAVIGATION_DELAY_MS);
  }

  await context.close();

  const all = [...pages.values()];
  const seedOrder = new Map<string, number>();
  seed.forEach((slug, index) => seedOrder.set(slug, index));
  all.sort((a, b) => {
    const aSeed = seedOrder.has(a.slug);
    const bSeed = seedOrder.has(b.slug);
    if (aSeed && bSeed) {
      return (seedOrder.get(a.slug) ?? 0) - (seedOrder.get(b.slug) ?? 0);
    }
    if (aSeed) {
      return -1;
    }
    if (bSeed) {
      return 1;
    }
    return a.slug.localeCompare(b.slug);
  });
  return all;
}

async function detectBreakpoints(browser: Browser): Promise<BreakpointResult> {
  const context = await browser.newContext({ viewport: { width: 1440, height: 900 } });
  const page = await context.newPage();
  await navigateWithRetries(page, slugToAbsoluteUrl("/"), { waitForNetworkIdle: false });
  await runPageHygiene(page);
  await hideWixBanner(page);
  await injectNoAnimationCss(page);

  const cache = new Map<number, string>();

  const getSignature = async (width: number): Promise<string> => {
    if (cache.has(width)) {
      return cache.get(width) as string;
    }
    await page.setViewportSize({ width, height: 900 });
    await page.evaluate(() => window.scrollTo({ top: 0, behavior: "auto" }));
    await sleep(280);
    const signature = await page.evaluate(() => {
      const selector = [
        "main section",
        "section",
        '[data-testid*="section"]',
        '[class*="section"]',
        '[class*="Section"]',
        '[id^="comp-"]'
      ].join(",");
      const all = Array.from(document.querySelectorAll<HTMLElement>(selector))
        .filter((el) => {
          const rect = el.getBoundingClientRect();
          if (rect.width < 120 || rect.height < 80) {
            return false;
          }
          const style = window.getComputedStyle(el);
          if (style.display === "none" || style.visibility === "hidden" || Number.parseFloat(style.opacity || "1") === 0) {
            return false;
          }
          return true;
        })
        .map((el) => el.getBoundingClientRect());
      const viewportWidth = Math.max(window.innerWidth || 1, 1);
      const pageHeight = Math.max(document.documentElement.scrollHeight || 1, 1);
      const data = all
        .slice(0, 18)
        .map((rect) => [
          Math.round((rect.x / viewportWidth) * 20),
          Math.round((rect.y / pageHeight) * 40),
          Math.round((rect.width / viewportWidth) * 20),
          Math.round((rect.height / pageHeight) * 40)
        ]);
      return JSON.stringify({ count: all.length, data });
    });
    cache.set(width, signature);
    return signature;
  };

  const widthsScanned: number[] = [];
  for (let width = 320; width <= 1600; width += 40) {
    widthsScanned.push(width);
    await getSignature(width);
  }

  const breakpoints: number[] = [];
  for (let i = 1; i < widthsScanned.length; i += 1) {
    const leftWidth = widthsScanned[i - 1];
    const rightWidth = widthsScanned[i];
    const leftSig = cache.get(leftWidth) as string;
    const rightSig = cache.get(rightWidth) as string;
    if (leftSig === rightSig) {
      continue;
    }

    let low = leftWidth;
    let high = rightWidth;
    while (high - low > 1) {
      const mid = Math.floor((low + high) / 2);
      const midSig = await getSignature(mid);
      if (midSig === leftSig) {
        low = mid;
      } else {
        high = mid;
      }
    }
    breakpoints.push(high);
  }

  await context.close();
  const sortedBreakpoints = unique(breakpoints).sort((a, b) => a - b);
  const compressedBreakpoints: number[] = [];
  for (const breakpoint of sortedBreakpoints) {
    const previous = compressedBreakpoints[compressedBreakpoints.length - 1];
    if (previous === undefined || breakpoint - previous >= 250) {
      compressedBreakpoints.push(breakpoint);
    }
  }
  const dynamicViewports = buildViewportsFromBreakpoints(compressedBreakpoints).filter(
    (viewport) => !BASE_VIEWPORTS.some((base) => base.name === viewport.name)
  );

  return {
    widthsScanned,
    signatures: Object.fromEntries([...cache.entries()].sort((a, b) => a[0] - b[0])),
    breakpoints: compressedBreakpoints,
    dynamicViewports
  };
}

async function evaluateStyles(page: Page): Promise<ElementStyleRecord[]> {
  return page.evaluate((styleProps) => {
    const props = styleProps as string[];
    const elements = Array.from(document.querySelectorAll<HTMLElement>("body *"));
    const makeSelector = (element: Element): string => {
      if ((element as HTMLElement).id) {
        return `#${CSS.escape((element as HTMLElement).id)}`;
      }
      const parts: string[] = [];
      let node: Element | null = element;
      while (node && node.nodeType === 1 && parts.length < 8) {
        const parent: HTMLElement | null = node.parentElement;
        const tag = node.tagName.toLowerCase();
        if (!parent) {
          parts.unshift(tag);
          break;
        }
        const siblings = Array.from(parent.children).filter((sibling: Element) => sibling.tagName === node?.tagName);
        const nth = siblings.indexOf(node) + 1;
        parts.unshift(`${tag}:nth-of-type(${nth})`);
        node = parent;
      }
      return parts.join(" > ");
    };
    const records: ElementStyleRecord[] = [];
    for (const element of elements) {
      const rect = element.getBoundingClientRect();
      if (rect.width < 1 || rect.height < 1) {
        continue;
      }
      const computed = window.getComputedStyle(element);
      if (computed.display === "none" || computed.visibility === "hidden" || Number.parseFloat(computed.opacity || "1") === 0) {
        continue;
      }
      const sectionNode = element.closest<HTMLElement>("[data-capture-section-index]");
      const sectionIndex = Number.parseInt(sectionNode?.getAttribute("data-capture-section-index") || "-1", 10);
      const text = (element.textContent || "").trim().replace(/\s+/g, " ").slice(0, 80);
      const style: Record<string, string> = {};
      for (const prop of props) {
        style[prop] = computed.getPropertyValue(prop);
      }
      records.push({
        sectionIndex: Number.isNaN(sectionIndex) ? -1 : sectionIndex,
        tag: element.tagName.toLowerCase(),
        selector: makeSelector(element),
        text,
        bbox: {
          x: Math.round(rect.left + window.scrollX),
          y: Math.round(rect.top + window.scrollY),
          width: Math.round(rect.width),
          height: Math.round(rect.height)
        },
        computed: style
      });
    }
    return records;
  }, [...STYLE_PROPS]);
}

async function evaluateEffects(page: Page, viewportDir: string): Promise<EffectsRecord> {
  return evaluateEffectsWithMode(page, viewportDir, "full");
}

async function evaluateEffectsWithMode(
  page: Page,
  viewportDir: string,
  mode: "full" | "basic" | "minimal"
): Promise<EffectsRecord> {
  await ensureDir(path.join(viewportDir, "effects", "hovers"));
  await ensureDir(path.join(viewportDir, "effects", "widgets"));

  const base = await page.evaluate(() => {
    const keyword = /(motion|anim|effect|parallax|reveal|hover|sticky)/i;
    const makeSelector = (element: Element): string => {
      if ((element as HTMLElement).id) {
        return `#${CSS.escape((element as HTMLElement).id)}`;
      }
      const parts: string[] = [];
      let node: Element | null = element;
      while (node && parts.length < 8) {
        const parent: HTMLElement | null = node.parentElement;
        const tag = node.tagName.toLowerCase();
        if (!parent) {
          parts.unshift(tag);
          break;
        }
        const siblings = Array.from(parent.children).filter((sibling: Element) => sibling.tagName === node?.tagName);
        const nth = siblings.indexOf(node) + 1;
        parts.unshift(`${tag}:nth-of-type(${nth})`);
        node = parent;
      }
      return parts.join(" > ");
    };
    const elements = Array.from(document.querySelectorAll<HTMLElement>("body *"));

    const transitionOrAnimation: Array<{ selector: string; transition: string; animation: string; sectionIndex: number }> = [];
    const motionLikeAttributes: Array<{ selector: string; attribute: string; value: string; sectionIndex: number }> = [];
    const hoverCandidates: Array<{ selector: string; sectionIndex: number }> = [];
    const widgetCandidates: Array<{ selector: string; type: "slider" | "gallery" | "accordion" | "tabs" | "menu" | "unknown"; slideCount?: number; autoplayHint?: string; notes: string }> = [];

    for (const element of elements) {
      const rect = element.getBoundingClientRect();
      if (rect.width < 6 || rect.height < 6) {
        continue;
      }
      const style = window.getComputedStyle(element);
      if (style.display === "none" || style.visibility === "hidden") {
        continue;
      }
      const sectionIndex = Number.parseInt(element.closest("[data-capture-section-index]")?.getAttribute("data-capture-section-index") || "-1", 10);
      const selector = makeSelector(element);

      if (style.transition !== "all 0s ease 0s" || style.animationName !== "none") {
        transitionOrAnimation.push({
          selector,
          transition: style.transition,
          animation: `${style.animationName} ${style.animationDuration} ${style.animationTimingFunction}`,
          sectionIndex
        });
      }

      for (const attr of Array.from(element.attributes)) {
        const candidate = `${attr.name}=${attr.value}`;
        if (keyword.test(candidate)) {
          motionLikeAttributes.push({
            selector,
            attribute: attr.name,
            value: attr.value.slice(0, 120),
            sectionIndex
          });
        }
      }
      const className = element.className || "";
      if (keyword.test(String(className))) {
        motionLikeAttributes.push({
          selector,
          attribute: "class",
          value: String(className).slice(0, 120),
          sectionIndex
        });
      }

      const isHoverTarget =
        element.matches("a, button, [role='button']") ||
        style.cursor === "pointer" ||
        /\b(card|tile|product|menu-item)\b/i.test(element.className || "");
      if (isHoverTarget) {
        hoverCandidates.push({ selector, sectionIndex });
      }

      const widgetHint = `${element.tagName} ${element.id} ${element.className} ${Array.from(element.attributes)
        .map((attr) => `${attr.name}:${attr.value}`)
        .join(" ")}`.toLowerCase();
      if (/(slider|carousel|gallery|accordion|tabs|tablist|menu|dropdown)/.test(widgetHint)) {
        const type: "slider" | "gallery" | "accordion" | "tabs" | "menu" | "unknown" = /slider|carousel/.test(widgetHint)
          ? "slider"
          : /gallery/.test(widgetHint)
            ? "gallery"
            : /accordion/.test(widgetHint)
              ? "accordion"
              : /tabs|tablist/.test(widgetHint)
                ? "tabs"
                : /menu|dropdown/.test(widgetHint)
                  ? "menu"
                  : "unknown";
        const slideCount = element.querySelectorAll("[class*='slide'], [data-slide], [aria-roledescription='slide']").length;
        const autoplayAttr = Array.from(element.attributes).find((attr) => /auto(play|slide|rotate)/i.test(attr.name + attr.value));
        widgetCandidates.push({
          selector,
          type,
          slideCount: slideCount > 0 ? slideCount : undefined,
          autoplayHint: autoplayAttr ? `${autoplayAttr.name}=${autoplayAttr.value}` : undefined,
          notes: widgetHint.slice(0, 180)
        });
      }
    }

    return {
      transitionOrAnimation,
      motionLikeAttributes,
      hoverCandidates,
      widgetCandidates
    };
  });

  const hoverDiffs: EffectsRecord["hoverDiffs"] = [];
  if (mode === "full") {
    const hoverCandidates = unique(base.hoverCandidates.map((candidate) => candidate.selector))
      .slice(0, 25)
      .map((selector) => base.hoverCandidates.find((candidate) => candidate.selector === selector))
      .filter((candidate): candidate is { selector: string; sectionIndex: number } => Boolean(candidate));

    for (let index = 0; index < hoverCandidates.length; index += 1) {
      const candidate = hoverCandidates[index];
      const beforePath = path.join(viewportDir, "effects", "hovers", `${String(index + 1).padStart(2, "0")}-before.png`);
      const afterPath = path.join(viewportDir, "effects", "hovers", `${String(index + 1).padStart(2, "0")}-after.png`);
      try {
        const locator = page.locator(candidate.selector).first();
        await locator.scrollIntoViewIfNeeded();
        const before = await page.evaluate(
          ({ selector, props }) => {
            const node = document.querySelector(selector);
            if (!node) {
              return null;
            }
            const computed = window.getComputedStyle(node);
            const out: Record<string, string> = {};
            for (const prop of props) {
              out[prop] = computed.getPropertyValue(prop);
            }
            return out;
          },
          { selector: candidate.selector, props: HOVER_PROPS as unknown as string[] }
        );
        if (!before) {
          continue;
        }

        await locator.screenshot({ path: beforePath });
        await locator.hover({ force: true });
        await sleep(180);
        await locator.screenshot({ path: afterPath });

        const after = await page.evaluate(
          ({ selector, props }) => {
            const node = document.querySelector(selector);
            if (!node) {
              return null;
            }
            const computed = window.getComputedStyle(node);
            const out: Record<string, string> = {};
            for (const prop of props) {
              out[prop] = computed.getPropertyValue(prop);
            }
            return out;
          },
          { selector: candidate.selector, props: HOVER_PROPS as unknown as string[] }
        );
        await page.mouse.move(1, 1);
        if (!after) {
          continue;
        }
        const changed: Record<string, { before: string; after: string }> = {};
        for (const prop of HOVER_PROPS) {
          if ((before[prop] ?? "") !== (after[prop] ?? "")) {
            changed[prop] = { before: before[prop] ?? "", after: after[prop] ?? "" };
          }
        }
        if (Object.keys(changed).length > 0) {
          hoverDiffs.push({
            selector: candidate.selector,
            sectionIndex: candidate.sectionIndex,
            before,
            after,
            changed,
            screenshots: {
              before: path.relative(CAPTURE_DIR, beforePath),
              after: path.relative(CAPTURE_DIR, afterPath)
            }
          });
        }
      } catch {
        continue;
      }
    }
  }

  const captureStickySnapshot = async (scrollY: number) => {
    await page.evaluate((target) => window.scrollTo({ top: target, behavior: "auto" }), scrollY);
    await sleep(120);
    return page.evaluate(() => {
      const makeSelector = (element: Element): string => {
        if ((element as HTMLElement).id) {
          return `#${CSS.escape((element as HTMLElement).id)}`;
        }
        const parts: string[] = [];
        let node: Element | null = element;
        while (node && parts.length < 8) {
          const parent: HTMLElement | null = node.parentElement;
          const tag = node.tagName.toLowerCase();
          if (!parent) {
            parts.unshift(tag);
            break;
          }
          const siblings = Array.from(parent.children).filter((sibling: Element) => sibling.tagName === node?.tagName);
          const nth = siblings.indexOf(node) + 1;
          parts.unshift(`${tag}:nth-of-type(${nth})`);
          node = parent;
        }
        return parts.join(" > ");
      };
      const data: Record<string, { sectionIndex: number; x: number; y: number; position: string; zIndex: string }> = {};
      for (const element of Array.from(document.querySelectorAll<HTMLElement>("body *"))) {
        const style = window.getComputedStyle(element);
        const stickyHint = /(sticky|fixed|header|menu)/i.test(`${element.className} ${element.id} ${style.position}`);
        if (!stickyHint) {
          continue;
        }
        const rect = element.getBoundingClientRect();
        if (rect.width < 10 || rect.height < 10) {
          continue;
        }
        const selector = makeSelector(element);
        const sectionIndex = Number.parseInt(element.closest("[data-capture-section-index]")?.getAttribute("data-capture-section-index") || "-1", 10);
        data[selector] = {
          sectionIndex,
          x: Math.round(rect.x),
          y: Math.round(rect.y),
          position: style.position,
          zIndex: style.zIndex
        };
      }
      return data;
    });
  };

  const stickyOrFixed: EffectsRecord["stickyOrFixed"] = [];
  if (mode !== "minimal") {
    const stickyTop = await captureStickySnapshot(0);
    const stickyScrolled = await captureStickySnapshot(600);
    await page.evaluate(() => window.scrollTo({ top: 0, behavior: "auto" }));

    const selectors = unique([...Object.keys(stickyTop), ...Object.keys(stickyScrolled)]);
    for (const selector of selectors) {
      const before = stickyTop[selector];
      const after = stickyScrolled[selector];
      if (!before || !after) {
        continue;
      }
      const changed: string[] = [];
      if (before.position !== after.position) {
        changed.push("position");
      }
      if (before.zIndex !== after.zIndex) {
        changed.push("z-index");
      }
      if (Math.abs(before.y - after.y) > 2) {
        changed.push("y");
      }
      if (Math.abs(before.x - after.x) > 2) {
        changed.push("x");
      }
      if (changed.length > 0) {
        stickyOrFixed.push({
          selector,
          sectionIndex: before.sectionIndex,
          before,
          after,
          changed
        });
      }
    }
  }

  const interactiveWidgets: EffectsRecord["interactiveWidgets"] = [];
  const widgets = unique(base.widgetCandidates.map((candidate) => candidate.selector))
    .slice(0, 20)
    .map((selector) => base.widgetCandidates.find((candidate) => candidate.selector === selector))
    .filter((candidate): candidate is NonNullable<typeof candidate> => Boolean(candidate));

  for (let index = 0; index < widgets.length; index += 1) {
    const widget = widgets[index];
    const screenshots: string[] = [];
    if (mode === "full") {
      try {
        const locator = page.locator(widget.selector).first();
        await locator.scrollIntoViewIfNeeded();
        const beforePath = path.join(viewportDir, "effects", "widgets", `${String(index + 1).padStart(2, "0")}-before.png`);
        await locator.screenshot({ path: beforePath });
        screenshots.push(path.relative(CAPTURE_DIR, beforePath));
        if (widget.type === "accordion" || widget.type === "tabs" || widget.type === "menu") {
          await locator.click({ force: true, timeout: 1500 }).catch(() => undefined);
          await sleep(150);
          const afterPath = path.join(viewportDir, "effects", "widgets", `${String(index + 1).padStart(2, "0")}-after.png`);
          await locator.screenshot({ path: afterPath }).catch(() => undefined);
          screenshots.push(path.relative(CAPTURE_DIR, afterPath));
        }
      } catch {
        // Ignore individual widget screenshot errors.
      }
    }
    interactiveWidgets.push({
      ...widget,
      screenshots: screenshots.length > 0 ? screenshots : undefined
    });
  }

  return {
    transitionOrAnimation: base.transitionOrAnimation,
    motionLikeAttributes: base.motionLikeAttributes,
    hoverDiffs,
    stickyOrFixed,
    interactiveWidgets
  };
}

async function extractFontFaces(page: Page): Promise<Array<{ family: string; weight: string; style: string; src: string }>> {
  return page.evaluate(() => {
    const out: Array<{ family: string; weight: string; style: string; src: string }> = [];
    for (const sheet of Array.from(document.styleSheets)) {
      let rules: CSSRuleList;
      try {
        rules = sheet.cssRules;
      } catch {
        continue;
      }
      for (const rule of Array.from(rules)) {
        if (!(rule instanceof CSSFontFaceRule)) {
          continue;
        }
        out.push({
          family: rule.style.getPropertyValue("font-family").replace(/['"]/g, "").trim(),
          weight: rule.style.getPropertyValue("font-weight") || "400",
          style: rule.style.getPropertyValue("font-style") || "normal",
          src: rule.style.getPropertyValue("src")
        });
      }
    }
    return out;
  });
}

function extractUrlsFromSrcset(srcset: string): string[] {
  return srcset
    .split(",")
    .map((chunk) => chunk.trim().split(" ")[0]?.trim())
    .filter((value): value is string => Boolean(value));
}

function normalizeMediaUrl(url: string): string {
  try {
    const parsed = new URL(url);
    const marker = "/v1/";
    const index = parsed.pathname.indexOf(marker);
    if (index >= 0) {
      parsed.pathname = parsed.pathname.slice(0, index);
      parsed.search = "";
      parsed.hash = "";
    }
    return parsed.toString();
  } catch {
    return url;
  }
}

function extractMediaId(url: string): string {
  try {
    const pathname = new URL(url).pathname;
    const match = pathname.match(/\/media\/([^/]+)/i);
    return match?.[1] ?? stableHash(url);
  } catch {
    return stableHash(url);
  }
}

async function extractMediaRefs(page: Page): Promise<Array<{ url: string; sectionIndex: number; altText?: string }>> {
  return page.evaluate(() => {
    const out: Array<{ url: string; sectionIndex: number; altText?: string }> = [];
    const push = (url: string, element: Element, altText?: string) => {
      if (!url) {
        return;
      }
      try {
        const absolute = new URL(url, window.location.href).toString();
        const sectionIndex = Number.parseInt(
          element.closest("[data-capture-section-index]")?.getAttribute("data-capture-section-index") || "-1",
          10
        );
        out.push({
          url: absolute,
          sectionIndex: Number.isNaN(sectionIndex) ? -1 : sectionIndex,
          altText
        });
      } catch {
        // Ignore malformed URLs.
      }
    };

    for (const img of Array.from(document.querySelectorAll<HTMLImageElement>("img"))) {
      if (img.src) {
        push(img.src, img, img.alt);
      }
      if (img.srcset) {
        for (const candidate of img.srcset.split(",")) {
          const [url] = candidate.trim().split(" ");
          if (url) {
            push(url, img, img.alt);
          }
        }
      }
    }
    for (const source of Array.from(document.querySelectorAll<HTMLSourceElement>("source"))) {
      if (source.srcset) {
        for (const candidate of source.srcset.split(",")) {
          const [url] = candidate.trim().split(" ");
          if (url) {
            push(url, source);
          }
        }
      }
      if (source.src) {
        push(source.src, source);
      }
    }
    for (const element of Array.from(document.querySelectorAll<HTMLElement>("body *"))) {
      const bg = window.getComputedStyle(element).backgroundImage;
      if (!bg || bg === "none") {
        continue;
      }
      const matches = bg.match(/url\((['"]?)(.*?)\1\)/g) || [];
      for (const match of matches) {
        const url = match.replace(/^url\((['"]?)/, "").replace(/(['"]?)\)$/, "");
        push(url, element);
      }
    }
    return out;
  });
}

async function detectContentIssues(page: Page): Promise<string[]> {
  return page.evaluate(() => {
    const issues = new Set<string>();
    const placeholderPattern = /(lorem ipsum|placeholder|ваш товар|your text|sample text)/i;
    for (const element of Array.from(document.querySelectorAll<HTMLElement>("h1, h2, h3, p, span, a"))) {
      const text = (element.textContent || "").trim();
      if (!text) {
        continue;
      }
      if (placeholderPattern.test(text)) {
        issues.add(`Placeholder-like text: "${text.slice(0, 80)}"`);
      }
      if (/[A-Za-z]/.test(text) && /[А-Яа-яЁё]/.test(text)) {
        issues.add(`Mixed Latin/Cyrillic text: "${text.slice(0, 80)}"`);
      }
    }
    for (const anchor of Array.from(document.querySelectorAll<HTMLAnchorElement>("a[href]"))) {
      const href = anchor.getAttribute("href") || "";
      if (href === "#" || href.startsWith("javascript:")) {
        issues.add(`Potential placeholder/broken link: ${href}`);
      }
    }
    return [...issues];
  });
}

function inferSectionDescriptor(section: SectionMeta): { description: string; componentName: string } {
  const normalizedId = section.id.toLowerCase();
  if (/hero|intro|welcome/.test(normalizedId)) {
    return { description: "Hero block", componentName: "HeroSection" };
  }
  if (/footer/.test(normalizedId)) {
    return { description: "Footer section", componentName: "SiteFooter" };
  }
  if (/header|menu|nav/.test(normalizedId)) {
    return { description: "Header/navigation area", componentName: "SiteHeaderNav" };
  }
  if (/gallery|slider|carousel/.test(normalizedId)) {
    return { description: "Gallery/slider section", componentName: "MediaCarousel" };
  }
  if (/product|catalog|item/.test(normalizedId)) {
    return { description: "Product listing/detail section", componentName: "ProductSection" };
  }
  return { description: "Content section", componentName: "ContentSection" };
}

function ingestStyles(
  styles: ElementStyleRecord[],
  state: CaptureState["tokens"],
  slug: string,
  viewportName: string,
  sections: SectionMeta[]
): void {
  const toLab = converter("lab");
  void toLab;
  const colorProps = ["color", "background-color", "border"] as const;
  for (const item of styles) {
    const typographyKey = [
      item.computed["font-family"] ?? "",
      item.computed["font-size"] ?? "",
      item.computed["font-weight"] ?? "",
      item.computed["line-height"] ?? "",
      item.computed["letter-spacing"] ?? "",
      item.computed["text-transform"] ?? ""
    ].join("|");
    const existingType = state.typography.get(typographyKey);
    if (existingType) {
      existingType.count += 1;
    } else {
      state.typography.set(typographyKey, {
        count: 1,
        exampleText: item.text || item.tag,
        page: slug
      });
    }

    for (const prop of colorProps) {
      const value = item.computed[prop] ?? "";
      const matches = value.match(/#[\da-fA-F]{3,8}|rgba?\(([^)]+)\)/g) ?? [];
      for (const token of matches) {
        const parsed = parseColor(token);
        const hex = parsed ? formatHex(parsed) : token;
        state.colors.set(hex, (state.colors.get(hex) ?? 0) + 1);
      }
    }

    const spacingValues = [item.computed.padding, item.computed.margin, item.computed.gap]
      .filter(Boolean)
      .join(" ")
      .match(/-?\d+(\.\d+)?px/g);
    for (const value of spacingValues ?? []) {
      state.spacing.set(value, (state.spacing.get(value) ?? 0) + 1);
    }

    const radius = item.computed["border-radius"];
    if (radius && radius !== "0px") {
      state.radii.set(radius, (state.radii.get(radius) ?? 0) + 1);
    }

    const shadow = item.computed["box-shadow"];
    if (shadow && shadow !== "none") {
      state.shadows.set(shadow, (state.shadows.get(shadow) ?? 0) + 1);
    }
  }

  const widths = sections.map((section) => section.bbox.width).filter((width) => width > 0);
  if (widths.length > 0) {
    if (!state.containerWidths.has(viewportName)) {
      state.containerWidths.set(viewportName, []);
    }
    state.containerWidths.get(viewportName)?.push(Math.max(...widths));
  }
}

async function capturePageViewport(
  browser: Browser,
  pageRecord: PageRecord,
  viewport: ViewportPreset,
  state: CaptureState
): Promise<void> {
  console.log(`[capture] ${pageRecord.slug} @ ${viewport.name}`);
  const pageId = slugToFileId(pageRecord.slug);
  const viewportDir = path.join(PAGES_DIR, pageId, viewport.name);
  await ensureDir(viewportDir);
  await ensureDir(path.join(viewportDir, "sections"));

  const shouldRecordVideo = viewport.name === "desktop" || viewport.name === "mobile";
  const context = await browser.newContext({
    viewport: { width: viewport.width, height: viewport.height },
    deviceScaleFactor: viewport.deviceScaleFactor ?? 1,
    isMobile: viewport.isMobile ?? false,
    locale: "ro-RO",
    recordVideo: shouldRecordVideo ? { dir: path.join(viewportDir, "tmp-video"), size: { width: viewport.width, height: viewport.height } } : undefined
  });
  const page = await context.newPage();
  const loadedFontUrls = new Set<string>();
  const loadedMediaUrls = new Set<string>();
  const loadedVideoUrls = new Set<string>();

  context.on("response", (response) => {
    const request = response.request();
    const resourceType = request.resourceType();
    const responseUrl = response.url();
    if (resourceType === "font" || /\.(woff2?|ttf|otf|eot)(\?|$)/i.test(responseUrl)) {
      loadedFontUrls.add(responseUrl);
    }
    if (/static\.wixstatic\.com\/media\//i.test(responseUrl)) {
      loadedMediaUrls.add(responseUrl);
    }
    if (resourceType === "media" || /\.(mp4|webm|m3u8)(\?|$)/i.test(responseUrl)) {
      loadedVideoUrls.add(responseUrl);
    }
  });

  let pageVideo = page.video() ?? null;
  try {
    await navigateWithRetries(page, pageRecord.url);
    await runPageHygiene(page);
    const banner = await hideWixBanner(page);
    await page.screenshot({ path: path.join(viewportDir, "full.png"), fullPage: true });
    await injectNoAnimationCss(page);
    await hideWixBanner(page);
    await page.screenshot({ path: path.join(viewportDir, "full-noanim.png"), fullPage: true });

    const sectionSnapshots = await markAndGetSections(page);
    const sectionMeta: SectionMeta[] = [];
    for (const section of sectionSnapshots) {
      const sectionName = `${String(section.index + 1).padStart(2, "0")}-${section.id.replace(/[^a-zA-Z0-9_-]/g, "_")}`;
      const shotPath = path.join(viewportDir, "sections", `${sectionName}.png`);
      await page
        .locator(`[data-capture-section-index="${section.index}"]`)
        .first()
        .screenshot({ path: shotPath })
        .catch(async () => {
          const clip = {
            x: section.bbox.x,
            y: section.bbox.y,
            width: section.bbox.width,
            height: section.bbox.height
          };
          await page.screenshot({ path: shotPath, clip });
        });

      const descriptor = inferSectionDescriptor({
        ...section,
        screenshot: path.relative(CAPTURE_DIR, shotPath)
      });
      sectionMeta.push({
        ...section,
        screenshot: path.relative(CAPTURE_DIR, shotPath),
        description: descriptor.description,
        componentSuggestion: descriptor.componentName
      });
    }

    const isBaseViewport = BASE_VIEWPORTS.some((base) => base.name === viewport.name);
    const styles = isBaseViewport ? await evaluateStyles(page) : [];
    await writeJson(path.join(viewportDir, "styles.json"), styles);
    ingestStyles(styles, state.tokens, pageRecord.slug, viewport.name, sectionMeta);

    const effectsMode: "full" | "basic" | "minimal" =
      viewport.name === "desktop" || viewport.name === "mobile"
        ? "full"
        : isBaseViewport
          ? "basic"
          : "minimal";
    const effects = await evaluateEffectsWithMode(page, viewportDir, effectsMode);
    await writeJson(path.join(viewportDir, "effects.json"), effects);
    state.effectsSummary.set(`${pageRecord.slug}::${viewport.name}`, effects);

    const fontFaces = await extractFontFaces(page);
    for (const font of fontFaces) {
      const key = `${font.family}|${font.weight}|${font.style}|${font.src}`;
      state.fonts.fontFaces.set(key, font);
    }
    for (const url of loadedFontUrls) {
      state.fonts.loadedUrls.add(url);
    }

    const mediaRefs = await extractMediaRefs(page);
    for (const entry of mediaRefs) {
      if (!/static\.wixstatic\.com\/media\//i.test(entry.url)) {
        continue;
      }
      const normalized = normalizeMediaUrl(entry.url);
      const mediaId = extractMediaId(normalized);
      const manual = /\.(m3u8)(\?|$)/i.test(normalized);
      if (!state.media.has(mediaId)) {
        state.media.set(mediaId, {
          mediaId,
          originalUrl: normalized,
          pages: [],
          manual
        });
      }
      state.media.get(mediaId)?.pages.push({
        slug: pageRecord.slug,
        sectionIndex: entry.sectionIndex,
        altText: entry.altText
      });
    }
    for (const mediaUrl of loadedMediaUrls) {
      const normalized = normalizeMediaUrl(mediaUrl);
      const mediaId = extractMediaId(normalized);
      if (!state.media.has(mediaId)) {
        state.media.set(mediaId, {
          mediaId,
          originalUrl: normalized,
          pages: [],
          manual: false
        });
      }
    }
    for (const mediaUrl of loadedVideoUrls) {
      if (!/wixstatic/i.test(mediaUrl)) {
        continue;
      }
      const normalized = normalizeMediaUrl(mediaUrl);
      const mediaId = extractMediaId(normalized);
      if (!state.media.has(mediaId)) {
        state.media.set(mediaId, {
          mediaId,
          originalUrl: normalized,
          pages: [],
          manual: true
        });
      }
    }

    const contentIssues = await detectContentIssues(page);
    if (contentIssues.length > 0) {
      const existing = state.contentIssues.get(pageRecord.slug) ?? [];
      state.contentIssues.set(pageRecord.slug, unique([...existing, ...contentIssues]));
    }

    await writeJson(path.join(viewportDir, "meta.json"), {
      slug: pageRecord.slug,
      viewport,
      banner,
      sections: sectionMeta
    });

    if (viewport.name === "desktop") {
      state.pageSections.set(pageRecord.slug, sectionMeta);
    }
  } catch (error) {
    state.pageErrors.push({
      slug: pageRecord.slug,
      viewport: viewport.name,
      error: error instanceof Error ? error.message : String(error)
    });
  } finally {
    await context.close();
    if (shouldRecordVideo && pageVideo) {
      try {
        const sourcePath = await pageVideo.path();
        const targetPath = path.join(viewportDir, "scroll.webm");
        await copyFile(sourcePath, targetPath);
      } catch {
        // Ignore video copy failures.
      }
    }
  }
}

function classifyFontSource(url: string): "google" | "wix" | "custom" {
  const lower = url.toLowerCase();
  if (lower.includes("fonts.googleapis.com") || lower.includes("fonts.gstatic.com")) {
    return "google";
  }
  if (lower.includes("wixstatic")) {
    return "wix";
  }
  return "custom";
}

async function downloadToFile(url: string, filePath: string): Promise<number> {
  const response = await retry(async () => {
    const result = await fetch(url);
    if (!result.ok) {
      throw new Error(`Download failed ${result.status} ${url}`);
    }
    return result;
  }, 3);
  const buffer = Buffer.from(await response.arrayBuffer());
  await ensureDir(path.dirname(filePath));
  await writeFile(filePath, buffer);
  return buffer.length;
}

function getUrlExtension(url: string): string {
  try {
    const pathname = new URL(url).pathname;
    const ext = path.extname(pathname).replace(/[^.a-zA-Z0-9]/g, "");
    return ext || ".bin";
  } catch {
    return ".bin";
  }
}

async function buildFontsJson(state: CaptureState): Promise<FontUsageRecord[]> {
  await ensureDir(FONTS_DIR);
  const fontUrlToLocal = new Map<string, string>();
  for (const fontUrl of state.fonts.loadedUrls) {
    const ext = getUrlExtension(fontUrl);
    const fileName = `${stableHash(fontUrl)}${ext}`;
    const filePath = path.join(FONTS_DIR, fileName);
    await downloadToFile(fontUrl, filePath).catch(() => undefined);
    fontUrlToLocal.set(fontUrl, path.relative(CAPTURE_DIR, filePath));
  }

  const records: FontUsageRecord[] = [];
  for (const fontFace of state.fonts.fontFaces.values()) {
    const sourceUrls = Array.from(fontFace.src.matchAll(/url\((['"]?)(.*?)\1\)/g)).map((entry) => entry[2]);
    const loadedUrls = sourceUrls.filter((url) => state.fonts.loadedUrls.has(url));
    const sourceType = classifyFontSource(sourceUrls[0] || loadedUrls[0] || "");
    records.push({
      family: fontFace.family,
      weight: fontFace.weight,
      style: fontFace.style,
      sources: sourceUrls.map((url) => fontUrlToLocal.get(url) ?? url),
      loadedUrls,
      sourceType
    });
  }

  const seen = new Set<string>();
  const uniqueRecords = records.filter((record) => {
    const key = `${record.family}|${record.weight}|${record.style}|${record.sources.join(",")}`;
    if (seen.has(key)) {
      return false;
    }
    seen.add(key);
    return true;
  });
  uniqueRecords.sort((a, b) => a.family.localeCompare(b.family));
  return uniqueRecords;
}

async function buildMediaJson(state: CaptureState): Promise<MediaRecord[]> {
  await ensureDir(MEDIA_DIR);
  const records = [...state.media.values()];
  for (const record of records) {
    if (record.manual) {
      continue;
    }
    const ext = getUrlExtension(record.originalUrl);
    const fileName = `${record.mediaId}${ext}`;
    const filePath = path.join(MEDIA_DIR, fileName);
    try {
      const bytes = await downloadToFile(record.originalUrl, filePath);
      record.bytes = bytes;
      record.localPath = path.relative(CAPTURE_DIR, filePath);
      if (/\.(png|jpg|jpeg|webp|gif|avif)$/i.test(ext)) {
        const fileBuffer = fs.readFileSync(filePath);
        const size = imageSize(fileBuffer);
        record.width = size.width ?? null;
        record.height = size.height ?? null;
      } else {
        record.width = null;
        record.height = null;
      }
    } catch {
      record.manual = true;
    }
  }
  records.sort((a, b) => a.mediaId.localeCompare(b.mediaId));
  return records;
}

function clusterColors(colorMap: Map<string, number>): Array<{ hex: string; usage: number; merged: string[] }> {
  const colors = [...colorMap.entries()]
    .map(([hex, usage]) => ({ hex, usage, parsed: parseColor(hex) }))
    .filter((entry) => Boolean(entry.parsed))
    .sort((a, b) => b.usage - a.usage);
  const toLab = converter("lab");
  const diff = differenceCiede2000();

  const clusters: Array<{ hex: string; usage: number; merged: string[]; lab: ReturnType<typeof toLab> }> = [];
  for (const color of colors) {
    const lab = toLab(color.parsed);
    let merged = false;
    for (const cluster of clusters) {
      const distance = diff(cluster.lab, lab);
      if (distance < 2) {
        cluster.usage += color.usage;
        cluster.merged.push(color.hex);
        merged = true;
        break;
      }
    }
    if (!merged) {
      clusters.push({ hex: formatHex(color.parsed), usage: color.usage, merged: [color.hex], lab });
    }
  }
  return clusters
    .map(({ lab: _lab, ...rest }) => rest)
    .sort((a, b) => b.usage - a.usage);
}

function topHistogram(map: Map<string, number>, limit = 20): Array<{ value: string; count: number }> {
  return [...map.entries()]
    .sort((a, b) => b[1] - a[1])
    .slice(0, limit)
    .map(([value, count]) => ({ value, count }));
}

function proposeSpacingScale(spacing: Map<string, number>): string[] {
  const values = [...spacing.entries()]
    .map(([value, count]) => ({ value, count, px: Number.parseFloat(value.replace("px", "")) }))
    .filter((entry) => Number.isFinite(entry.px))
    .sort((a, b) => b.count - a.count);
  const scale = unique(values.map((entry) => `${entry.px}px`)).slice(0, 10);
  return scale;
}

function proposeTypeScale(typography: Map<string, { count: number; exampleText: string; page: string }>): Array<Record<string, string | number>> {
  const out = [...typography.entries()].map(([key, info]) => {
    const [family, size, weight, lineHeight, letterSpacing, transform] = key.split("|");
    return {
      family,
      size,
      weight,
      lineHeight,
      letterSpacing,
      transform,
      usage: info.count,
      exampleText: info.exampleText,
      page: info.page
    };
  });
  out.sort((a, b) => Number.parseFloat(String(b.usage)) - Number.parseFloat(String(a.usage)));
  return out.slice(0, 30);
}

function buildTokensJson(state: CaptureState): Record<string, unknown> {
  const clusteredColors = clusterColors(state.tokens.colors);
  const typography = proposeTypeScale(state.tokens.typography);
  const spacingScale = proposeSpacingScale(state.tokens.spacing);
  const containerWidths = [...state.tokens.containerWidths.entries()].map(([viewport, widths]) => {
    const sorted = [...widths].sort((a, b) => a - b);
    const mid = sorted[Math.floor(sorted.length / 2)] ?? 0;
    const max = sorted[sorted.length - 1] ?? 0;
    return { viewport, median: Math.round(mid), max: Math.round(max) };
  });
  return {
    colors: clusteredColors,
    typography,
    spacing: {
      histogram: topHistogram(state.tokens.spacing, 30),
      proposedScale: spacingScale
    },
    radii: topHistogram(state.tokens.radii, 20),
    shadows: topHistogram(state.tokens.shadows, 20),
    containerWidths
  };
}

function summarizeEffects(state: CaptureState): Record<string, unknown> {
  const transitions = [];
  const hovers = [];
  const sticky = [];
  const widgets = [];
  for (const [pageViewport, effects] of state.effectsSummary.entries()) {
    transitions.push({
      pageViewport,
      count: effects.transitionOrAnimation.length,
      sample: effects.transitionOrAnimation.slice(0, 10)
    });
    hovers.push({
      pageViewport,
      count: effects.hoverDiffs.length,
      sample: effects.hoverDiffs.slice(0, 10).map((item) => ({
        selector: item.selector,
        changed: Object.keys(item.changed)
      }))
    });
    sticky.push({
      pageViewport,
      count: effects.stickyOrFixed.length,
      sample: effects.stickyOrFixed.slice(0, 10)
    });
    widgets.push({
      pageViewport,
      count: effects.interactiveWidgets.length,
      sample: effects.interactiveWidgets.slice(0, 10)
    });
  }
  return { transitions, hovers, sticky, widgets };
}

async function computeCaptureTotals(): Promise<{ mediaBytes: number; videoCount: number }> {
  let mediaBytes = 0;
  let videoCount = 0;
  async function walk(currentPath: string): Promise<void> {
    const entries = await readdir(currentPath, { withFileTypes: true }).catch(() => []);
    for (const entry of entries) {
      const fullPath = path.join(currentPath, entry.name);
      if (entry.isDirectory()) {
        await walk(fullPath);
      } else if (entry.isFile()) {
        const info = await stat(fullPath).catch(() => null);
        if (!info) {
          continue;
        }
        if (fullPath.endsWith(".webm")) {
          videoCount += 1;
        }
        if (fullPath.includes(`${path.sep}media${path.sep}`)) {
          mediaBytes += info.size;
        }
      }
    }
  }
  await walk(CAPTURE_DIR);
  return { mediaBytes, videoCount };
}

async function generateReport(params: {
  pages: PageRecord[];
  breakpoints: BreakpointResult;
  fonts: FontUsageRecord[];
  tokens: Record<string, unknown>;
  media: MediaRecord[];
  state: CaptureState;
  selfDiffResult: Record<string, unknown> | null;
}): Promise<string> {
  const { pages, breakpoints, fonts, tokens, media, state, selfDiffResult } = params;
  const seedSet = new Set<string>(SEED_SLUGS as unknown as string[]);
  const foundFromSeed = pages.filter((page) => seedSet.has(page.slug)).length;
  const discoveredExtra = pages.filter((page) => !seedSet.has(page.slug));
  const errors = pages.filter((page) => page.status >= 400 || (page.errors?.length ?? 0) > 0);

  const colors = (tokens.colors as Array<{ hex: string; usage: number }> | undefined) ?? [];
  const typography = (tokens.typography as Array<Record<string, string | number>> | undefined) ?? [];
  const spacingScale = ((tokens.spacing as { proposedScale?: string[] } | undefined)?.proposedScale ?? []) as string[];
  const containerWidths = (tokens.containerWidths as Array<{ viewport: string; median: number; max: number }> | undefined) ?? [];

  const pageSectionBlocks: string[] = [];
  const componentInventory = new Map<string, Array<{ page: string; section: number; variant: string }>>();
  for (const page of pages) {
    const sections = state.pageSections.get(page.slug) ?? [];
    const sectionLines = sections.map((section) => {
      const componentName = section.componentSuggestion ?? "ContentSection";
      if (!componentInventory.has(componentName)) {
        componentInventory.set(componentName, []);
      }
      componentInventory.get(componentName)?.push({
        page: page.slug,
        section: section.index + 1,
        variant: section.id
      });
      return `- ${String(section.index + 1).padStart(2, "0")} - ${section.description ?? "Content section"} -> \`${componentName}\``;
    });
    pageSectionBlocks.push(`### ${page.slug}\n${sectionLines.length > 0 ? sectionLines.join("\n") : "- No sections captured"}`);
  }

  const componentInventoryLines = [...componentInventory.entries()]
    .sort((a, b) => a[0].localeCompare(b[0]))
    .map(([component, refs]) => {
      const locations = refs.map((ref) => `${ref.page}#${String(ref.section).padStart(2, "0")} (${ref.variant})`).join(", ");
      return `- \`${component}\`: ${locations}`;
    });

  const effectStats = summarizeEffects(state);
  const mediaTotal = media.reduce((acc, item) => acc + (item.bytes ?? 0), 0);
  const manualMedia = media.filter((item) => item.manual);
  const issuesList = [...state.contentIssues.entries()].flatMap(([slug, issues]) => issues.map((issue) => `- ${slug}: ${issue}`));

  const report = `# INDART Wix Capture Report

## 1) Page list (found vs seed), errors/404
- Seed pages requested: ${SEED_SLUGS.length}
- Seed pages found: ${foundFromSeed}/${SEED_SLUGS.length}
- Total pages discovered (seed + crawled): ${pages.length}
- Extra pages discovered via crawl: ${discoveredExtra.length}

### Pages
${pages
  .map((page) => `- ${page.slug} | status: ${page.status} | title: ${page.title || "(empty)"} | h1: ${page.h1 || "(empty)"}`)
  .join("\n")}

### Errors/404
${errors.length > 0 ? errors.map((page) => `- ${page.slug}: status ${page.status} ${page.errors?.join("; ") ?? ""}`).join("\n") : "- None detected"}

## 2) Detected breakpoints
- Breakpoints (layout switches): ${breakpoints.breakpoints.join(", ") || "none detected"}
- Dynamic viewports added: ${breakpoints.dynamicViewports.map((viewport) => `${viewport.name} (${viewport.width}x${viewport.height})`).join(", ") || "none"}

## 3) Fonts found + source
${fonts
  .map((font) => `- ${font.family} ${font.weight}${font.style ? ` ${font.style}` : ""} | source: ${font.sourceType} | loaded URLs: ${font.loadedUrls.length}`)
  .join("\n")}

> Licensing note: downloaded font files are for audit/reference only; confirm licensing before production use.

## 4) Proposed tokens
### Top colors (~12)
${colors
  .slice(0, 12)
  .map((color) => `- ${color.hex}: ${color.usage}`)
  .join("\n")}

### Type scale (top usage)
${typography
  .slice(0, 12)
  .map(
    (row) =>
      `- ${String(row.family)} | ${String(row.size)} | ${String(row.weight)} | lh ${String(row.lineHeight)} | ls ${String(row.letterSpacing)} | ${String(row.transform)} | usage ${String(row.usage)}`
  )
  .join("\n")}

### Spacing scale
- ${spacingScale.join(", ") || "No spacing values detected"}

### Container widths
${containerWidths.map((item) => `- ${item.viewport}: median ${item.median}px, max ${item.max}px`).join("\n")}

## 5) Per page sections + reusable component suggestions
${pageSectionBlocks.join("\n\n")}

### Deduplicated component inventory
${componentInventoryLines.join("\n")}

## 6) Effects summary
- Transition/animation candidates: ${effectStats.transitions instanceof Array ? effectStats.transitions.reduce((acc: number, item: any) => acc + item.count, 0) : 0}
- Hover diffs captured: ${effectStats.hovers instanceof Array ? effectStats.hovers.reduce((acc: number, item: any) => acc + item.count, 0) : 0}
- Sticky/fixed changes on scroll: ${effectStats.sticky instanceof Array ? effectStats.sticky.reduce((acc: number, item: any) => acc + item.count, 0) : 0}
- Interactive widgets detected: ${effectStats.widgets instanceof Array ? effectStats.widgets.reduce((acc: number, item: any) => acc + item.count, 0) : 0}

Manual check recommended in Wix editor for:
- Exact entrance animation trigger thresholds and sequence timing.
- Slider autoplay timing when not encoded in attributes.
- Any interaction inside embedded iframes or Wix app widgets.

## 7) Media stats
- Media records: ${media.length}
- Total downloaded bytes: ${mediaTotal}
- Manual media/video entries: ${manualMedia.length}
${manualMedia.slice(0, 20).map((item) => `- ${item.originalUrl}`).join("\n")}

## 8) Wix-self diff sanity check
${selfDiffResult ? `- Page: ${String(selfDiffResult.page)} | viewport: ${String(selfDiffResult.viewport)} | mismatch: ${String(selfDiffResult.mismatchPercent)}%` : "- Diff not run"}

## 9) Content issues noticed
${issuesList.length > 0 ? issuesList.join("\n") : "- None flagged automatically"}
`;
  return report;
}

async function runSelfDiffSanity(slug: string, viewportName: string): Promise<Record<string, unknown> | null> {
  const pageId = slugToFileId(slug);
  const viewportDir = path.join(PAGES_DIR, pageId, viewportName);
  const baseImage = path.join(viewportDir, "full-noanim.png");
  const targetImage = path.join(viewportDir, "full-noanim.png");
  try {
    const [{ PNG }, pixelmatchModule] = await Promise.all([import("pngjs"), import("pixelmatch")]);
    const pixelmatch = pixelmatchModule.default;
    const fs = await import("node:fs");
    const imgA = PNG.sync.read(fs.readFileSync(baseImage));
    const imgB = PNG.sync.read(fs.readFileSync(targetImage));
    const width = Math.min(imgA.width, imgB.width);
    const height = Math.min(imgA.height, imgB.height);
    const diff = new PNG({ width, height });
    const mismatched = pixelmatch(imgA.data, imgB.data, diff.data, width, height, { threshold: 0.1 });
    const mismatchPercent = ((mismatched / (width * height)) * 100).toFixed(4);
    const diffPath = path.join(viewportDir, "self-diff.png");
    fs.writeFileSync(diffPath, PNG.sync.write(diff));
    return {
      page: slug,
      viewport: viewportName,
      mismatchedPixels: mismatched,
      mismatchPercent
    };
  } catch {
    return null;
  }
}

async function run(): Promise<void> {
  await ensureDir(CAPTURE_DIR);
  await ensureDir(PAGES_DIR);
  await ensureDir(MEDIA_DIR);
  await ensureDir(FONTS_DIR);

  const args = parseArgs(process.argv.slice(2));
  const selectedPage = typeof args.page === "string" ? normalizeSlug(args.page) : undefined;
  const selectedViewport = typeof args.viewport === "string" ? args.viewport : undefined;

  const browser = await chromium.launch({ headless: true });
  const state = buildCaptureState();

  try {
    const pages = await discoverPages(browser, selectedPage);
    console.log(`[capture] discovered pages: ${pages.length}`);
    await writeJson(path.join(CAPTURE_DIR, "pages.json"), pages);

    const breakpoints = await detectBreakpoints(browser);
    console.log(`[capture] breakpoints: ${breakpoints.breakpoints.join(", ")}`);
    await writeJson(path.join(CAPTURE_DIR, "breakpoints.json"), breakpoints);

    const viewports = buildViewportsFromBreakpoints(breakpoints.breakpoints).filter(
      (viewport) => !selectedViewport || viewport.name === selectedViewport
    );
    if (viewports.length === 0) {
      throw new Error(`No matching viewport found for "${selectedViewport}"`);
    }

    const pagesToCapture = selectedPage ? pages.filter((page) => page.slug === selectedPage) : pages;
    const coreViewportNames = new Set(BASE_VIEWPORTS.map((viewport) => viewport.name));
    const coreViewports = viewports.filter((viewport) => coreViewportNames.has(viewport.name));
    const liteViewports = coreViewports.filter((viewport) => viewport.name === "desktop" || viewport.name === "mobile");
    const capturedViewportNames = new Set<string>();
    const limit = pLimit(MAX_CONCURRENT_PAGES);
    await Promise.all(
      pagesToCapture.map((pageRecord) =>
        limit(async () => {
          const pageViewports =
            selectedViewport
              ? viewports
              : pageRecord.slug === "/"
                ? viewports
                : pageRecord.fromSeed
                  ? coreViewports
                  : liteViewports;
          for (const viewport of pageViewports) {
            capturedViewportNames.add(viewport.name);
            await capturePageViewport(browser, pageRecord, viewport, state);
            await sleep(NAVIGATION_DELAY_MS);
          }
        })
      )
    );

    const tokens = buildTokensJson(state);
    await writeJson(path.join(CAPTURE_DIR, "tokens.json"), tokens);

    const fonts = await buildFontsJson(state);
    await writeJson(path.join(CAPTURE_DIR, "fonts.json"), {
      disclaimer: "Verify font licensing before production use.",
      fonts
    });

    const media = await buildMediaJson(state);
    await writeJson(path.join(CAPTURE_DIR, "media.json"), media);
    await writeJson(path.join(CAPTURE_DIR, "effects-summary.json"), summarizeEffects(state));
    await writeJson(path.join(CAPTURE_DIR, "capture-errors.json"), state.pageErrors);

    const sanityPage = selectedPage ?? "/";
    const sanityViewport = selectedViewport ?? "desktop";
    const selfDiffResult = await runSelfDiffSanity(sanityPage, sanityViewport);
    if (selfDiffResult) {
      await writeJson(path.join(CAPTURE_DIR, "self-diff.json"), selfDiffResult);
    }

    const report = await generateReport({
      pages,
      breakpoints,
      fonts: fonts,
      tokens,
      media,
      state,
      selfDiffResult
    });
    await writeFile(path.join(CAPTURE_DIR, "report.md"), report, "utf8");

    const totals = await computeCaptureTotals();
    await writeJson(path.join(CAPTURE_DIR, "summary.json"), {
      capturedAt: new Date().toISOString(),
      pages: pagesToCapture.length,
      viewports: [...capturedViewportNames].sort(),
      mediaBytes: totals.mediaBytes,
      videos: totals.videoCount
    });
  } finally {
    await browser.close();
  }
}

run().catch((error) => {
  console.error(error);
  process.exitCode = 1;
});
