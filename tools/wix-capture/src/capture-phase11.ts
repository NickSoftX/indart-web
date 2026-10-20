import path from "node:path";
import fs from "node:fs";
import { copyFile, readdir, readFile, stat, writeFile } from "node:fs/promises";
import { fileURLToPath } from "node:url";
import { chromium, type Browser, type BrowserContext, type Page } from "playwright";
import pLimit from "p-limit";
import { PNG } from "pngjs";
import pixelmatch from "pixelmatch";
import { converter, differenceCiede2000, formatHex, parse as parseColor } from "culori";
import { imageSize } from "image-size";
import { SEED_SLUGS, SOURCE_BASE_URL, type ViewportPreset, NAVIGATION_DELAY_MS, MAX_CONCURRENT_PAGES } from "./config.js";
import {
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
const COMPONENTS_DIR = path.join(CAPTURE_DIR, "components");
const DIFF_DIR = path.join(CAPTURE_DIR, "diff");

const DYNAMIC_MASK_SELECTORS = [
  "video",
  "iframe",
  '[class*="slider"]',
  '[class*="carousel"]',
  '[class*="gallery"]',
  '[data-testid*="slider"]',
  '[data-testid*="carousel"]'
];

const EFFECT_KEYWORDS = /(motion|anim|effect|parallax|reveal|hover|sticky|slider|carousel|gallery|accordion|tabs|menu)/i;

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
  "border-top-color",
  "border-right-color",
  "border-bottom-color",
  "border-left-color",
  "border-top-width",
  "border-right-width",
  "border-bottom-width",
  "border-left-width",
  "border-style",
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
  "transition-property",
  "transition-duration",
  "transition-delay",
  "transition-timing-function",
  "animation-name",
  "animation-duration",
  "animation-delay",
  "animation-timing-function",
  "z-index",
  "position",
  "fill",
  "stroke",
  "text-decoration",
  "text-decoration-color"
] as const;

type PageRecord = {
  slug: string;
  url: string;
  title: string;
  h1: string;
  status: number;
  fromSeed: boolean;
};

type BreakpointEntry = {
  value: number;
  ruleCount: number;
  sampleSelectors: string[];
};

type BreakpointOutput = {
  ranked: BreakpointEntry[];
  chosen: number[];
};

type ExclusionReason =
  | "wix-banner"
  | "wix-overlay"
  | "cookie-consent"
  | "hidden-iframe"
  | "decorative-svg-internal"
  | "zero-area"
  | "opacity-zero"
  | "visibility-hidden"
  | "offscreen"
  | "wrapper-covered";

type DesignElement = {
  selector: string;
  parentSelector: string;
  sectionIndex: number;
  tag: string;
  className: string;
  text: string;
  directText: string;
  charCount: number;
  hasImageLike: boolean;
  hasBackgroundLike: boolean;
  hasBorderLike: boolean;
  hasShadowLike: boolean;
  bbox: { x: number; y: number; width: number; height: number };
  computed: Record<string, string>;
  attrs: Array<{ name: string; value: string }>;
};

type SectionStructure = {
  sectionIndex: number;
  headings: number;
  images: number;
  buttons: number;
  textBlocks: number;
  gridColumns: number;
  keywordSample: string;
};

type DesignSnapshot = {
  elements: DesignElement[];
  excluded: Record<ExclusionReason, number>;
  excludedFonts: Record<string, number>;
  structures: SectionStructure[];
};

type SectionMeta = {
  index: number;
  id: string;
  selector: string;
  bbox: { x: number; y: number; width: number; height: number };
  screenshot: string;
};

type EffectsOutput = {
  transitions: Array<{
    sectionIndex: number;
    selector: string;
    signature: string;
    durationMs: number;
    delayMs: number;
    easing: string;
  }>;
  entrance: Array<{
    sectionIndex: number;
    selector: string;
    from: { opacity: string; transform: string };
    to: { opacity: string; transform: string };
    durationMs: number;
    delayMs: number;
    easing: string;
    signature: string;
  }>;
  sticky: Array<{
    sectionIndex: number;
    selector: string;
    before: { y: number; position: string; backgroundColor: string; boxShadow: string };
    after: { y: number; position: string; backgroundColor: string; boxShadow: string };
    signature: string;
  }>;
  widgets: Array<{
    sectionIndex: number;
    selector: string;
    type: "slider" | "gallery" | "accordion" | "tabs" | "menu" | "unknown";
    itemCount: number;
    autoplayIntervalMs: number | null;
    transitionType: string;
    signature: string;
  }>;
};

type FontUsage = {
  family: string;
  class: "google-ok" | "licensed-do-not-use" | "unknown";
  usedInDesignCount: number;
  exampleText: string;
  onlyExcluded: boolean;
  alternative: string | null;
};

type MediaRecord = {
  mediaId: string;
  originalUrl: string;
  localPath?: string;
  width?: number | null;
  height?: number | null;
  bytes?: number | null;
  pages: Array<{ slug: string; sectionIndex: number; altText?: string }>;
  manual: boolean;
};

type SectionInstance = {
  slug: string;
  sectionIndex: number;
  sectionId: string;
  screenshot: string;
  structure: SectionStructure;
  keywordSample: string;
  effects: string[];
  tokenHints: string[];
};

type ComponentCluster = {
  id: string;
  name: string;
  instances: SectionInstance[];
  variants: string[];
  effects: string[];
  tokens: string[];
  sheet: string;
};

type CaptureState = {
  exclusionStats: Record<ExclusionReason, number>;
  tokens: {
    colors: Map<string, { area: number; components: Set<string> }>;
    typography: Map<
      string,
      { usageCount: number; totalChars: number; exampleText: string; page: string; sectionIndex: number; family: string }
    >;
    spacing: Map<number, number>;
    containers: Array<{
      page: string;
      viewport: string;
      sectionIndex: number;
      sectionWidth: number;
      contentWidth: number;
      centered: boolean;
      fullBleed: boolean;
    }>;
    sectionTokenHints: Map<string, Set<string>>;
  };
  fonts: {
    designUsage: Map<string, { count: number; exampleText: string }>;
    excludedUsage: Map<string, number>;
    loadedUrls: Set<string>;
    fontFaces: Array<{ family: string; weight: string; style: string; src: string }>;
  };
  media: Map<string, MediaRecord>;
  sections: SectionInstance[];
  effects: Map<string, EffectsOutput>;
  pageErrors: Array<{ slug: string; viewport: string; error: string }>;
  navLinks: Set<string>;
  pages: PageRecord[];
  viewports: ViewportPreset[];
};

function buildState(): CaptureState {
  return {
    exclusionStats: {
      "wix-banner": 0,
      "wix-overlay": 0,
      "cookie-consent": 0,
      "hidden-iframe": 0,
      "decorative-svg-internal": 0,
      "zero-area": 0,
      "opacity-zero": 0,
      "visibility-hidden": 0,
      "offscreen": 0,
      "wrapper-covered": 0
    },
    tokens: {
      colors: new Map(),
      typography: new Map(),
      spacing: new Map(),
      containers: [],
      sectionTokenHints: new Map()
    },
    fonts: {
      designUsage: new Map(),
      excludedUsage: new Map(),
      loadedUrls: new Set(),
      fontFaces: []
    },
    media: new Map(),
    sections: [],
    effects: new Map(),
    pageErrors: [],
    navLinks: new Set(),
    pages: [],
    viewports: []
  };
}

function parseDurationToMs(raw: string): number {
  if (!raw) {
    return 0;
  }
  const parts = raw.split(",").map((item) => item.trim());
  let max = 0;
  for (const part of parts) {
    if (part.endsWith("ms")) {
      max = Math.max(max, Number.parseFloat(part.replace("ms", "")));
    } else if (part.endsWith("s")) {
      max = Math.max(max, Number.parseFloat(part.replace("s", "")) * 1000);
    }
  }
  return Number.isFinite(max) ? max : 0;
}

function normalizeFamily(raw: string): string {
  return raw
    .split(",")[0]
    .replace(/['"]/g, "")
    .trim();
}

function normalizeHex(raw: string): string | null {
  const parsed = parseColor(raw);
  if (!parsed) {
    return null;
  }
  const alpha = typeof parsed.alpha === "number" ? parsed.alpha : 1;
  if (alpha <= 0.02) {
    return null;
  }
  return formatHex(parsed);
}

function colorAreaAccumulate(
  state: CaptureState,
  colorRaw: string,
  area: number,
  componentKey: string,
  ignoreBlueDefault: boolean = false
): void {
  if (area <= 0) {
    return;
  }
  const hex = normalizeHex(colorRaw);
  if (!hex) {
    return;
  }
  if (ignoreBlueDefault && hex.toLowerCase() === "#0000ee") {
    return;
  }
  if (!state.tokens.colors.has(hex)) {
    state.tokens.colors.set(hex, { area: 0, components: new Set<string>() });
  }
  const entry = state.tokens.colors.get(hex) as { area: number; components: Set<string> };
  entry.area += area;
  entry.components.add(componentKey);
}

function addSpacingValue(state: CaptureState, px: number): void {
  const rounded = Math.round(px);
  if (rounded < 2 || !Number.isFinite(rounded)) {
    return;
  }
  state.tokens.spacing.set(rounded, (state.tokens.spacing.get(rounded) ?? 0) + 1);
}

function makeComponentKey(slug: string, sectionIndex: number): string {
  return `${slug}#${String(sectionIndex).padStart(2, "0")}`;
}

async function detectBreakpointsFromCss(browser: Browser): Promise<{ output: BreakpointOutput; viewports: ViewportPreset[] }> {
  const context = await browser.newContext({
    viewport: { width: 1440, height: 900 },
    locale: "ro-RO"
  });
  const page = await context.newPage();
  await navigateWithRetries(page, slugToAbsoluteUrl("/"), { waitForNetworkIdle: false });
  await page.waitForLoadState("domcontentloaded");

  const ranked = await page.evaluate(() => {
    type Bucket = { value: number; ruleCount: number; sampleSelectors: Set<string> };
    const map = new Map<number, Bucket>();

    const widthRegex = /(min-width|max-width)\s*:\s*([0-9.]+)px/gi;
    const mediaRegex = /@media[^{]*\((min-width|max-width)\s*:\s*([0-9.]+)px\)[^{]*\{([\s\S]*?)\}/gi;

    const addValue = (value: number, selectors: string[], countIncrement: number) => {
      if (!map.has(value)) {
        map.set(value, { value, ruleCount: 0, sampleSelectors: new Set<string>() });
      }
      const bucket = map.get(value) as Bucket;
      bucket.ruleCount += countIncrement;
      for (const selector of selectors) {
        if (bucket.sampleSelectors.size < 8) {
          bucket.sampleSelectors.add(selector);
        }
      }
    };

    const walkRules = (rules: CSSRuleList | undefined): void => {
      if (!rules) {
        return;
      }
      for (const rule of Array.from(rules)) {
        if (rule instanceof CSSMediaRule) {
          const values: number[] = [];
          for (const match of rule.conditionText.matchAll(widthRegex)) {
            values.push(Math.round(Number.parseFloat(match[2])));
          }
          const selectorSamples: string[] = [];
          let innerCount = 0;
          for (const innerRule of Array.from(rule.cssRules)) {
            if (innerRule instanceof CSSStyleRule) {
              innerCount += 1;
              if (selectorSamples.length < 8) {
                selectorSamples.push(innerRule.selectorText);
              }
            }
          }
          for (const value of values) {
            addValue(value, selectorSamples, Math.max(innerCount, 1));
          }
          walkRules(rule.cssRules);
        }
      }
    };

    for (const sheet of Array.from(document.styleSheets)) {
      try {
        walkRules(sheet.cssRules);
      } catch {
        continue;
      }
    }

    for (const styleTag of Array.from(document.querySelectorAll("style"))) {
      const cssText = styleTag.textContent || "";
      for (const mediaMatch of cssText.matchAll(mediaRegex)) {
        const value = Math.round(Number.parseFloat(mediaMatch[2]));
        const block = mediaMatch[3] || "";
        const selectors = Array.from(block.matchAll(/([^{]+)\{/g))
          .map((m) => m[1].trim())
          .filter(Boolean)
          .slice(0, 8);
        addValue(value, selectors, Math.max(selectors.length, 1));
      }
    }

    return [...map.values()]
      .map((item) => ({
        value: item.value,
        ruleCount: item.ruleCount,
        sampleSelectors: [...item.sampleSelectors]
      }))
      .sort((a, b) => b.ruleCount - a.ruleCount || a.value - b.value);
  });

  await context.close();

  const chosen = ranked
    .filter((entry) => entry.ruleCount > 0)
    .slice(0, 3)
    .map((entry) => entry.value)
    .sort((a, b) => a - b);

  const minWidth = 320;
  const maxWidth = 1600;
  const boundaries = [minWidth, ...chosen, maxWidth + 1];
  const widths = new Set<number>([390, 1440]);
  for (let i = 0; i < boundaries.length - 1; i += 1) {
    const start = boundaries[i];
    const end = boundaries[i + 1] - 1;
    if (end < start) {
      continue;
    }
    widths.add(Math.round((start + end) / 2));
  }
  const viewportWidths = [...widths].filter((width) => width >= 320 && width <= 1600).sort((a, b) => a - b);
  const viewports: ViewportPreset[] = viewportWidths.map((width) => {
    if (width === 1440) {
      return { name: "desktop", width: 1440, height: 900 };
    }
    if (width === 390) {
      return { name: "mobile", width: 390, height: 844, deviceScaleFactor: 2, isMobile: true };
    }
    if (width <= 480) {
      return { name: `bp-${width}`, width, height: 844, deviceScaleFactor: 2, isMobile: true };
    }
    return { name: `bp-${width}`, width, height: 900 };
  });

  return {
    output: {
      ranked: ranked.slice(0, 20),
      chosen
    },
    viewports
  };
}

async function discoverSeedPages(browser: Browser, selectedPage?: string): Promise<PageRecord[]> {
  const slugs = selectedPage ? [normalizeSlug(selectedPage)] : [...SEED_SLUGS];
  const context = await browser.newContext({ viewport: { width: 1440, height: 900 }, locale: "ro-RO" });
  const page = await context.newPage();
  const out: PageRecord[] = [];

  for (const slug of slugs) {
    const url = slugToAbsoluteUrl(slug);
    let status = 0;
    let title = "";
    let h1 = "";
    try {
      status = await navigateWithRetries(page, url, { waitForNetworkIdle: false });
      const identity = await collectPageIdentity(page);
      title = identity.title;
      h1 = identity.h1;
    } catch {
      status = 0;
    }
    out.push({
      slug,
      url,
      title,
      h1,
      status,
      fromSeed: true
    });
    await sleep(NAVIGATION_DELAY_MS);
  }
  await context.close();
  return out;
}

async function collectDesignSnapshot(page: Page): Promise<DesignSnapshot> {
  return page.evaluate((styleProps) => {
    const props = styleProps as string[];
    const reasons = {
      "wix-banner": 0,
      "wix-overlay": 0,
      "cookie-consent": 0,
      "hidden-iframe": 0,
      "decorative-svg-internal": 0,
      "zero-area": 0,
      "opacity-zero": 0,
      "visibility-hidden": 0,
      "offscreen": 0,
      "wrapper-covered": 0
    } as Record<ExclusionReason, number>;

    const excludedFonts: Record<string, number> = {};
    const selectorCache = new WeakMap<Element, string>();

    const wixBannerSelectors = [
      '[class*="wix"][class*="badge"]',
      '[id*="wix"][id*="badge"]',
      '[aria-label*="Wix"]',
      'a[href*="wix.com"]'
    ];
    const overlaySelectors = [
      '[id*="wix"][class*="overlay"]',
      '[class*="wix"][class*="overlay"]',
      '[class*="editor"]',
      '[data-hook*="wix"]',
      '[class*="ReactModal"]'
    ];
    const consentSelectors = [
      '[id*="cookie"]',
      '[class*="cookie"]',
      '[id*="consent"]',
      '[class*="consent"]'
    ];

    const bannerRoots = Array.from(document.querySelectorAll<HTMLElement>(wixBannerSelectors.join(",")));
    const overlayRoots = Array.from(document.querySelectorAll<HTMLElement>(overlaySelectors.join(",")));
    const consentRoots = Array.from(document.querySelectorAll<HTMLElement>(consentSelectors.join(",")));
    const docW = Math.max(document.documentElement.scrollWidth, document.body.scrollWidth, window.innerWidth);
    const docH = Math.max(document.documentElement.scrollHeight, document.body.scrollHeight, window.innerHeight);

    const makeSelector = (element: Element): string => {
      if (selectorCache.has(element)) {
        return selectorCache.get(element) as string;
      }
      const htmlElement = element as HTMLElement;
      if (htmlElement.id) {
        const value = `#${CSS.escape(htmlElement.id)}`;
        selectorCache.set(element, value);
        return value;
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
        const siblings = Array.from(parent.children).filter((item: Element) => item.tagName === node?.tagName);
        const nth = siblings.indexOf(node) + 1;
        parts.unshift(`${tag}:nth-of-type(${nth})`);
        node = parent;
      }
      const value = parts.join(" > ");
      selectorCache.set(element, value);
      return value;
    };

    const hasDirectText = (element: Element): string => {
      let text = "";
      for (const node of Array.from(element.childNodes)) {
        if (node.nodeType === Node.TEXT_NODE) {
          text += (node.textContent || "") + " ";
        }
      }
      return text.replace(/\s+/g, " ").trim();
    };

    const isTransparent = (value: string): boolean => {
      const trimmed = value.trim().toLowerCase();
      return trimmed === "transparent" || trimmed === "rgba(0, 0, 0, 0)" || trimmed === "none";
    };

    type Candidate = {
      element: HTMLElement;
      sectionIndex: number;
      selector: string;
      parentSelector: string;
      rect: DOMRect;
      computed: CSSStyleDeclaration;
      directText: string;
      fullText: string;
      hasImageLike: boolean;
      hasBackgroundLike: boolean;
      hasBorderLike: boolean;
      hasShadowLike: boolean;
    };

    const candidates: Candidate[] = [];
    const candidateMap = new Map<HTMLElement, Candidate>();

    for (const element of Array.from(document.querySelectorAll<HTMLElement>("body *"))) {
      const rect = element.getBoundingClientRect();
      const computed = window.getComputedStyle(element);
      const sectionIndex = Number.parseInt(element.closest("[data-capture-section-index]")?.getAttribute("data-capture-section-index") || "-1", 10);
      const directText = hasDirectText(element);
      const fullText = (element.textContent || "").replace(/\s+/g, " ").trim();
      const family = computed.getPropertyValue("font-family");
      const familyHead = family.split(",")[0]?.replace(/['"]/g, "").trim() || "unknown";

      const exclude = (reason: ExclusionReason) => {
        reasons[reason] += 1;
        if (fullText.length > 0) {
          excludedFonts[familyHead] = (excludedFonts[familyHead] ?? 0) + 1;
        }
      };

      if (bannerRoots.some((root) => root.contains(element) || root === element)) {
        exclude("wix-banner");
        continue;
      }
      if (overlayRoots.some((root) => root.contains(element) || root === element)) {
        exclude("wix-overlay");
        continue;
      }
      if (consentRoots.some((root) => root.contains(element) || root === element)) {
        exclude("cookie-consent");
        continue;
      }
      if (element.tagName.toLowerCase() === "iframe") {
        const iframeHidden =
          rect.width < 4 ||
          rect.height < 4 ||
          computed.display === "none" ||
          computed.visibility === "hidden" ||
          element.getAttribute("aria-hidden") === "true";
        if (iframeHidden) {
          exclude("hidden-iframe");
          continue;
        }
      }
      const svgRoot = element.closest("svg");
      if (svgRoot && element.tagName.toLowerCase() !== "svg") {
        const decorative =
          svgRoot.getAttribute("aria-hidden") === "true" ||
          element.getAttribute("aria-hidden") === "true" ||
          ["path", "g", "defs", "clipPath", "mask", "linearGradient", "stop", "use"].includes(element.tagName);
        if (decorative) {
          exclude("decorative-svg-internal");
          continue;
        }
      }
      if (rect.width <= 0 || rect.height <= 0) {
        exclude("zero-area");
        continue;
      }
      if (Number.parseFloat(computed.opacity || "1") === 0) {
        exclude("opacity-zero");
        continue;
      }
      if (computed.visibility === "hidden" || computed.display === "none") {
        exclude("visibility-hidden");
        continue;
      }
      const absLeft = rect.left + window.scrollX;
      const absTop = rect.top + window.scrollY;
      const absRight = absLeft + rect.width;
      const absBottom = absTop + rect.height;
      if (absRight < 0 || absBottom < 0 || absLeft > docW || absTop > docH) {
        exclude("offscreen");
        continue;
      }

      const hasImageLike =
        ["img", "video", "canvas", "svg"].includes(element.tagName.toLowerCase()) ||
        element.querySelector("img,video,canvas,svg") !== null;
      const hasBackgroundLike = !isTransparent(computed.backgroundColor) || computed.backgroundImage !== "none";
      const borderWidths = [
        Number.parseFloat(computed.borderTopWidth || "0"),
        Number.parseFloat(computed.borderRightWidth || "0"),
        Number.parseFloat(computed.borderBottomWidth || "0"),
        Number.parseFloat(computed.borderLeftWidth || "0")
      ];
      const hasBorderLike =
        computed.borderStyle !== "none" &&
        borderWidths.some((value) => value > 0) &&
        !isTransparent(computed.borderTopColor) &&
        !isTransparent(computed.borderRightColor) &&
        !isTransparent(computed.borderBottomColor) &&
        !isTransparent(computed.borderLeftColor);
      const hasShadowLike = computed.boxShadow !== "none";

      const candidate: Candidate = {
        element,
        sectionIndex,
        selector: makeSelector(element),
        parentSelector: element.parentElement ? makeSelector(element.parentElement) : "body",
        rect,
        computed,
        directText,
        fullText,
        hasImageLike,
        hasBackgroundLike,
        hasBorderLike,
        hasShadowLike
      };
      candidates.push(candidate);
      candidateMap.set(element, candidate);
    }

    const finalElements: DesignElement[] = [];
    for (const candidate of candidates) {
      const meaningful =
        candidate.directText.length > 0 ||
        candidate.hasImageLike ||
        candidate.hasBackgroundLike ||
        candidate.hasBorderLike ||
        candidate.hasShadowLike;

      const sameBoxChild = Array.from(candidate.element.children)
        .map((child) => candidateMap.get(child as HTMLElement))
        .filter((child): child is Candidate => Boolean(child))
        .find((child) => {
          const sameWidth = Math.abs(child.rect.width - candidate.rect.width) <= 1;
          const sameHeight = Math.abs(child.rect.height - candidate.rect.height) <= 1;
          const sameX = Math.abs(child.rect.left - candidate.rect.left) <= 1;
          const sameY = Math.abs(child.rect.top - candidate.rect.top) <= 1;
          return sameWidth && sameHeight && sameX && sameY;
        });

      if (sameBoxChild) {
        const childMeaningful =
          sameBoxChild.directText.length > 0 ||
          sameBoxChild.hasImageLike ||
          sameBoxChild.hasBackgroundLike ||
          sameBoxChild.hasBorderLike ||
          sameBoxChild.hasShadowLike;
        if (!meaningful && childMeaningful) {
          reasons["wrapper-covered"] += 1;
          continue;
        }
      }

      const computed: Record<string, string> = {};
      for (const prop of props) {
        computed[prop] = candidate.computed.getPropertyValue(prop);
      }
      const attrs = Array.from(candidate.element.attributes).map((attr) => ({
        name: attr.name,
        value: attr.value.slice(0, 140)
      }));
      finalElements.push({
        selector: candidate.selector,
        parentSelector: candidate.parentSelector,
        sectionIndex: Number.isNaN(candidate.sectionIndex) ? -1 : candidate.sectionIndex,
        tag: candidate.element.tagName.toLowerCase(),
        className:
          typeof candidate.element.className === "string"
            ? candidate.element.className
            : candidate.element.getAttribute("class") || "",
        text: candidate.fullText.slice(0, 160),
        directText: candidate.directText.slice(0, 160),
        charCount: candidate.fullText.length,
        hasImageLike: candidate.hasImageLike,
        hasBackgroundLike: candidate.hasBackgroundLike,
        hasBorderLike: candidate.hasBorderLike,
        hasShadowLike: candidate.hasShadowLike,
        bbox: {
          x: Math.round(candidate.rect.left + window.scrollX),
          y: Math.round(candidate.rect.top + window.scrollY),
          width: Math.round(candidate.rect.width),
          height: Math.round(candidate.rect.height)
        },
        computed,
        attrs
      });
    }

    const structures: SectionStructure[] = Array.from(document.querySelectorAll<HTMLElement>("[data-capture-section-index]")).map((section) => {
      const index = Number.parseInt(section.getAttribute("data-capture-section-index") || "-1", 10);
      const text = (section.textContent || "").replace(/\s+/g, " ").trim();
      let maxGridCols = 0;
      for (const node of Array.from(section.querySelectorAll<HTMLElement>("*"))) {
        const display = window.getComputedStyle(node).display;
        if (display === "grid") {
          const cols = window
            .getComputedStyle(node)
            .gridTemplateColumns.split(" ")
            .map((item) => item.trim())
            .filter(Boolean).length;
          maxGridCols = Math.max(maxGridCols, cols);
        }
      }
      return {
        sectionIndex: Number.isNaN(index) ? -1 : index,
        headings: section.querySelectorAll("h1,h2,h3,h4,h5,h6").length,
        images: section.querySelectorAll("img,svg,video").length,
        buttons: section.querySelectorAll("button,a[role='button'],a[class*='btn'],a[class*='button']").length,
        textBlocks: section.querySelectorAll("p,li,blockquote,span").length,
        gridColumns: maxGridCols,
        keywordSample: text.slice(0, 120)
      };
    });

    return {
      elements: finalElements,
      excluded: reasons,
      excludedFonts,
      structures
    };
  }, [...STYLE_PROPS]);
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

async function collectInternalNavLinks(page: Page): Promise<string[]> {
  return page.evaluate(() => {
    const out = new Set<string>();
    for (const anchor of Array.from(document.querySelectorAll<HTMLAnchorElement>("header a[href], nav a[href]"))) {
      const href = anchor.getAttribute("href");
      if (!href) {
        continue;
      }
      try {
        out.add(new URL(href, window.location.href).toString());
      } catch {
        continue;
      }
    }
    return [...out];
  });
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

function normalizeMediaUrl(url: string): string {
  try {
    const parsed = new URL(url);
    const marker = "/v1/";
    const idx = parsed.pathname.indexOf(marker);
    if (idx >= 0) {
      parsed.pathname = parsed.pathname.slice(0, idx);
      parsed.search = "";
      parsed.hash = "";
    }
    return parsed.toString();
  } catch {
    return url;
  }
}

async function collectMediaRefs(page: Page): Promise<Array<{ url: string; sectionIndex: number; altText?: string }>> {
  return page.evaluate(() => {
    const out: Array<{ url: string; sectionIndex: number; altText?: string }> = [];
    const push = (raw: string, element: Element, altText?: string) => {
      if (!raw) {
        return;
      }
      try {
        const absolute = new URL(raw, window.location.href).toString();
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
        return;
      }
    };
    for (const image of Array.from(document.querySelectorAll<HTMLImageElement>("img"))) {
      if (image.src) {
        push(image.src, image, image.alt);
      }
      if (image.srcset) {
        for (const chunk of image.srcset.split(",")) {
          const [url] = chunk.trim().split(" ");
          if (url) {
            push(url, image, image.alt);
          }
        }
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

function ingestSnapshotTokens(
  state: CaptureState,
  slug: string,
  viewport: ViewportPreset,
  snapshot: DesignSnapshot,
  sections: SectionMeta[]
): void {
  const sectionBounds = new Map<number, { x: number; y: number; width: number; height: number }>();
  for (const section of sections) {
    sectionBounds.set(section.index, section.bbox);
  }

  for (const [reason, count] of Object.entries(snapshot.excluded)) {
    state.exclusionStats[reason as ExclusionReason] += count;
  }
  for (const [family, count] of Object.entries(snapshot.excludedFonts)) {
    state.fonts.excludedUsage.set(family, (state.fonts.excludedUsage.get(family) ?? 0) + count);
  }

  const bySection = new Map<number, DesignElement[]>();
  const byParent = new Map<string, DesignElement[]>();
  for (const element of snapshot.elements) {
    const sectionKey = element.sectionIndex;
    if (!bySection.has(sectionKey)) {
      bySection.set(sectionKey, []);
    }
    bySection.get(sectionKey)?.push(element);
    if (!byParent.has(element.parentSelector)) {
      byParent.set(element.parentSelector, []);
    }
    byParent.get(element.parentSelector)?.push(element);
  }

  for (const element of snapshot.elements) {
    const componentKey = makeComponentKey(slug, element.sectionIndex);
    const area = Math.max(1, element.bbox.width * element.bbox.height);
    const family = normalizeFamily(element.computed["font-family"] || "");

    if (element.directText.trim().length > 0) {
      const ignoreBlueDefault =
        element.tag === "a" &&
        normalizeHex(element.computed.color || "") === "#0000ee" &&
        (element.computed["text-decoration"] || "").includes("underline");
      colorAreaAccumulate(state, element.computed.color || "", area, componentKey, ignoreBlueDefault);

      const typographyKey = [
        element.computed["font-family"] || "",
        element.computed["font-size"] || "",
        element.computed["font-weight"] || "",
        element.computed["line-height"] || "",
        element.computed["letter-spacing"] || "",
        element.computed["text-transform"] || ""
      ].join("|");
      if (!state.tokens.typography.has(typographyKey)) {
        state.tokens.typography.set(typographyKey, {
          usageCount: 0,
          totalChars: 0,
          exampleText: element.directText || element.text,
          page: slug,
          sectionIndex: element.sectionIndex,
          family
        });
      }
      const typeEntry = state.tokens.typography.get(typographyKey) as {
        usageCount: number;
        totalChars: number;
        exampleText: string;
        page: string;
        sectionIndex: number;
        family: string;
      };
      typeEntry.usageCount += 1;
      typeEntry.totalChars += element.charCount;

      if (!state.fonts.designUsage.has(family)) {
        state.fonts.designUsage.set(family, {
          count: 0,
          exampleText: element.directText || element.text
        });
      }
      const fontEntry = state.fonts.designUsage.get(family) as { count: number; exampleText: string };
      fontEntry.count += 1;
    }

    colorAreaAccumulate(state, element.computed["background-color"] || "", area, componentKey, false);

    const borderWidths = [
      Number.parseFloat(element.computed["border-top-width"] || "0"),
      Number.parseFloat(element.computed["border-right-width"] || "0"),
      Number.parseFloat(element.computed["border-bottom-width"] || "0"),
      Number.parseFloat(element.computed["border-left-width"] || "0")
    ];
    const borderArea = (element.bbox.width * 2 + element.bbox.height * 2) * (borderWidths.reduce((a, b) => a + b, 0) / 4);
    if (borderArea > 0) {
      colorAreaAccumulate(state, element.computed["border-top-color"] || "", borderArea, componentKey, false);
      colorAreaAccumulate(state, element.computed["border-right-color"] || "", borderArea, componentKey, false);
      colorAreaAccumulate(state, element.computed["border-bottom-color"] || "", borderArea, componentKey, false);
      colorAreaAccumulate(state, element.computed["border-left-color"] || "", borderArea, componentKey, false);
    }

    if (element.tag === "svg") {
      colorAreaAccumulate(state, element.computed.fill || "", area, componentKey, false);
      colorAreaAccumulate(state, element.computed.stroke || "", area, componentKey, false);
    }
  }

  for (const [parentSelector, siblings] of byParent.entries()) {
    const ordered = [...siblings].sort((a, b) => a.bbox.y - b.bbox.y || a.bbox.x - b.bbox.x);
    for (let i = 0; i < ordered.length - 1; i += 1) {
      const current = ordered[i];
      const next = ordered[i + 1];
      const gap = next.bbox.y - (current.bbox.y + current.bbox.height);
      addSpacingValue(state, gap);
    }

    const rowBuckets = new Map<number, DesignElement[]>();
    for (const sibling of siblings) {
      const key = Math.round(sibling.bbox.y / 8) * 8;
      if (!rowBuckets.has(key)) {
        rowBuckets.set(key, []);
      }
      rowBuckets.get(key)?.push(sibling);
    }
    for (const row of rowBuckets.values()) {
      const orderedRow = [...row].sort((a, b) => a.bbox.x - b.bbox.x);
      for (let i = 0; i < orderedRow.length - 1; i += 1) {
        const gap = orderedRow[i + 1].bbox.x - (orderedRow[i].bbox.x + orderedRow[i].bbox.width);
        addSpacingValue(state, gap);
      }
    }

    void parentSelector;
  }

  for (const [sectionIndex, elements] of bySection.entries()) {
    const section = sectionBounds.get(sectionIndex);
    if (!section || elements.length === 0) {
      continue;
    }
    const minY = Math.min(...elements.map((item) => item.bbox.y));
    const maxBottom = Math.max(...elements.map((item) => item.bbox.y + item.bbox.height));
    const minX = Math.min(...elements.map((item) => item.bbox.x));
    const maxRight = Math.max(...elements.map((item) => item.bbox.x + item.bbox.width));
    const topOffset = minY - section.y;
    const bottomOffset = section.y + section.height - maxBottom;
    const leftInset = minX - section.x;
    const rightInset = section.x + section.width - maxRight;
    addSpacingValue(state, topOffset);
    addSpacingValue(state, bottomOffset);
    addSpacingValue(state, leftInset);
    addSpacingValue(state, rightInset);

    const contentWidth = Math.max(1, maxRight - minX);
    const centered = Math.abs(leftInset - rightInset) <= 8 && contentWidth < section.width * 0.98;
    const fullBleed = contentWidth >= section.width * 0.95;
    state.tokens.containers.push({
      page: slug,
      viewport: viewport.name,
      sectionIndex,
      sectionWidth: section.width,
      contentWidth,
      centered,
      fullBleed
    });
  }
}

function componentStyleSignature(structure: SectionStructure): string {
  return `h${structure.headings}-i${structure.images}-b${structure.buttons}-t${structure.textBlocks}-g${structure.gridColumns}`;
}

function effectSignatureFromElement(element: DesignElement): { signature: string; durationMs: number; delayMs: number; easing: string } | null {
  const transitionDuration = parseDurationToMs(element.computed["transition-duration"] || "");
  const animationDuration = parseDurationToMs(element.computed["animation-duration"] || "");
  const duration = Math.max(transitionDuration, animationDuration);
  if (duration <= 0) {
    return null;
  }
  const delay = Math.max(parseDurationToMs(element.computed["transition-delay"] || ""), parseDurationToMs(element.computed["animation-delay"] || ""));
  const easing = element.computed["transition-timing-function"] || element.computed["animation-timing-function"] || "ease";
  const mode =
    animationDuration > transitionDuration
      ? `anim:${element.computed["animation-name"] || "none"}`
      : `trans:${element.computed["transition-property"] || "all"}`;
  return {
    signature: `${mode}|${Math.round(duration)}|${Math.round(delay)}|${easing}`,
    durationMs: duration,
    delayMs: delay,
    easing
  };
}

async function sampleEntranceEffects(
  page: Page,
  baseline: DesignSnapshot,
  sectionStructureByIndex: Map<number, SectionStructure>
): Promise<EffectsOutput> {
  const transitions: EffectsOutput["transitions"] = [];
  const entrance: EffectsOutput["entrance"] = [];
  const sticky: EffectsOutput["sticky"] = [];
  const widgets: EffectsOutput["widgets"] = [];

  const baselineBySelector = new Map<string, DesignElement>();
  for (const item of baseline.elements) {
    baselineBySelector.set(item.selector, item);
    const sig = effectSignatureFromElement(item);
    if (sig) {
      transitions.push({
        sectionIndex: item.sectionIndex,
        selector: item.selector,
        signature: `${componentStyleSignature(sectionStructureByIndex.get(item.sectionIndex) || { sectionIndex: -1, headings: 0, images: 0, buttons: 0, textBlocks: 0, gridColumns: 0, keywordSample: "" })}|${sig.signature}`,
        durationMs: sig.durationMs,
        delayMs: sig.delayMs,
        easing: sig.easing
      });
    }
  }

  const entranceCandidates = baseline.elements
    .filter((item) => {
      const sig = effectSignatureFromElement(item);
      return Boolean(sig) || EFFECT_KEYWORDS.test(`${item.className} ${item.attrs.map((attr) => `${attr.name}:${attr.value}`).join(" ")}`);
    })
    .slice(0, 20);

  for (const candidate of entranceCandidates) {
    const locator = page.locator(candidate.selector).first();
    try {
      await locator.scrollIntoViewIfNeeded();
      const samples: Array<{ opacity: string; transform: string }> = [];
      for (let i = 0; i < 8; i += 1) {
        const sample = await page.evaluate((selector) => {
          const node = document.querySelector(selector);
          if (!node) {
            return { opacity: "0", transform: "none" };
          }
          const computed = window.getComputedStyle(node);
          return {
            opacity: computed.opacity,
            transform: computed.transform
          };
        }, candidate.selector);
        samples.push(sample);
        await sleep(50);
      }
      const from = {
        opacity: baselineBySelector.get(candidate.selector)?.computed.opacity || samples[0]?.opacity || "1",
        transform: baselineBySelector.get(candidate.selector)?.computed.transform || samples[0]?.transform || "none"
      };
      const to = samples[samples.length - 1] || { opacity: "1", transform: "none" };
      if (from.opacity !== to.opacity || from.transform !== to.transform) {
        const sig = effectSignatureFromElement(candidate);
        const durationMs = sig?.durationMs ?? 0;
        const delayMs = sig?.delayMs ?? 0;
        const easing = sig?.easing ?? "ease";
        entrance.push({
          sectionIndex: candidate.sectionIndex,
          selector: candidate.selector,
          from,
          to,
          durationMs,
          delayMs,
          easing,
          signature: `${componentStyleSignature(sectionStructureByIndex.get(candidate.sectionIndex) || { sectionIndex: -1, headings: 0, images: 0, buttons: 0, textBlocks: 0, gridColumns: 0, keywordSample: "" })}|${from.opacity}|${to.opacity}|${from.transform}|${to.transform}|${Math.round(durationMs)}|${easing}`
        });
      }
    } catch {
      continue;
    }
  }

  const stickyCandidates = baseline.elements
    .filter((item) => {
      const position = (item.computed.position || "").toLowerCase();
      return position === "fixed" || position === "sticky" || /header|menu|sticky/.test(item.className.toLowerCase());
    })
    .slice(0, 30);

  await page.evaluate(() => window.scrollTo({ top: 0, behavior: "auto" }));
  const stickyBefore = await page.evaluate((selectors) => {
    const out: Record<string, { y: number; position: string; backgroundColor: string; boxShadow: string }> = {};
    for (const selector of selectors) {
      const node = document.querySelector(selector);
      if (!node) {
        continue;
      }
      const rect = node.getBoundingClientRect();
      const computed = window.getComputedStyle(node);
      out[selector] = {
        y: Math.round(rect.y),
        position: computed.position,
        backgroundColor: computed.backgroundColor,
        boxShadow: computed.boxShadow
      };
    }
    return out;
  }, stickyCandidates.map((item) => item.selector));

  await page.evaluate(() => window.scrollTo({ top: 600, behavior: "auto" }));
  await sleep(180);

  const stickyAfter = await page.evaluate((selectors) => {
    const out: Record<string, { y: number; position: string; backgroundColor: string; boxShadow: string }> = {};
    for (const selector of selectors) {
      const node = document.querySelector(selector);
      if (!node) {
        continue;
      }
      const rect = node.getBoundingClientRect();
      const computed = window.getComputedStyle(node);
      out[selector] = {
        y: Math.round(rect.y),
        position: computed.position,
        backgroundColor: computed.backgroundColor,
        boxShadow: computed.boxShadow
      };
    }
    return out;
  }, stickyCandidates.map((item) => item.selector));

  await page.evaluate(() => window.scrollTo({ top: 0, behavior: "auto" }));

  for (const item of stickyCandidates) {
    const before = stickyBefore[item.selector];
    const after = stickyAfter[item.selector];
    if (!before || !after) {
      continue;
    }
    const changed = before.y !== after.y || before.position !== after.position || before.backgroundColor !== after.backgroundColor || before.boxShadow !== after.boxShadow;
    if (changed) {
      sticky.push({
        sectionIndex: item.sectionIndex,
        selector: item.selector,
        before,
        after,
        signature: `${componentStyleSignature(sectionStructureByIndex.get(item.sectionIndex) || { sectionIndex: -1, headings: 0, images: 0, buttons: 0, textBlocks: 0, gridColumns: 0, keywordSample: "" })}|${before.position}->${after.position}|${before.y}->${after.y}`
      });
    }
  }

  const widgetCandidates = baseline.elements
    .filter((item) => EFFECT_KEYWORDS.test(`${item.className} ${item.attrs.map((attr) => `${attr.name}:${attr.value}`).join(" ")}`))
    .filter((item) => /(slider|carousel|gallery|accordion|tabs|menu|tablist|dropdown)/i.test(`${item.className} ${item.attrs.map((attr) => `${attr.name}:${attr.value}`).join(" ")}`))
    .slice(0, 8);

  const uniqueWidgetSelectors = unique(widgetCandidates.map((item) => item.selector)).slice(0, 8);
  const widgetProbe = await page.evaluate(async (selectors) => {
    const detectType = (raw: string): "slider" | "gallery" | "accordion" | "tabs" | "menu" | "unknown" => {
      if (/slider|carousel/.test(raw)) return "slider";
      if (/gallery/.test(raw)) return "gallery";
      if (/accordion/.test(raw)) return "accordion";
      if (/tabs|tablist/.test(raw)) return "tabs";
      if (/menu|dropdown/.test(raw)) return "menu";
      return "unknown";
    };
    const detectActiveIndex = (root: Element): number => {
      const candidates = Array.from(
        root.querySelectorAll<HTMLElement>(
          "[aria-current='true'], [aria-selected='true'], [aria-hidden='false'], .active, .is-active, .current"
        )
      );
      if (candidates.length === 0) {
        return 0;
      }
      return Math.max(0, candidates[0].parentElement ? Array.from(candidates[0].parentElement.children).indexOf(candidates[0]) : 0);
    };

    const results: Array<{
      selector: string;
      type: "slider" | "gallery" | "accordion" | "tabs" | "menu" | "unknown";
      itemCount: number;
      autoplayIntervalMs: number | null;
      transitionType: string;
    }> = [];

    const tracked: Array<{
      selector: string;
      root: Element;
      type: "slider" | "gallery" | "accordion" | "tabs" | "menu" | "unknown";
      itemCount: number;
      transitionType: string;
      timeline: Array<{ t: number; index: number }>;
    }> = [];

    for (const selector of selectors) {
      const root = document.querySelector(selector);
      if (!root) {
        continue;
      }
      const key = `${root.tagName} ${root.id} ${root.className} ${Array.from(root.attributes)
        .map((attr) => `${attr.name}:${attr.value}`)
        .join(" ")}`.toLowerCase();
      const type = detectType(key);
      const items =
        root.querySelectorAll("[class*='slide'], [data-slide], [role='tabpanel'], [role='tab'], li, .item, .card").length || root.children.length;
      const style = window.getComputedStyle(root);
      tracked.push({
        selector,
        root,
        type,
        itemCount: items,
        transitionType: `${style.transitionProperty || "none"}|${style.animationName || "none"}`,
        timeline: []
      });
    }

    if (tracked.length === 0) {
      return results;
    }

    const start = performance.now();
    while (performance.now() - start < 15000) {
      for (const item of tracked) {
        item.timeline.push({
          t: performance.now() - start,
          index: detectActiveIndex(item.root)
        });
      }
      await new Promise((resolve) => setTimeout(resolve, 500));
    }

    for (const item of tracked) {
      const changeTimes: number[] = [];
      for (let i = 1; i < item.timeline.length; i += 1) {
        if (item.timeline[i].index !== item.timeline[i - 1].index) {
          changeTimes.push(item.timeline[i].t);
        }
      }
      let autoplayIntervalMs: number | null = null;
      if (changeTimes.length >= 2) {
        const intervals: number[] = [];
        for (let i = 1; i < changeTimes.length; i += 1) {
          intervals.push(changeTimes[i] - changeTimes[i - 1]);
        }
        autoplayIntervalMs = Math.round(intervals.reduce((a, b) => a + b, 0) / intervals.length);
      }

      results.push({
        selector: item.selector,
        type: item.type,
        itemCount: item.itemCount,
        autoplayIntervalMs,
        transitionType: item.transitionType
      });
    }
    return results;
  }, uniqueWidgetSelectors);

  for (const widget of widgetProbe) {
    const source = widgetCandidates.find((item) => item.selector === widget.selector);
    widgets.push({
      sectionIndex: source?.sectionIndex ?? -1,
      selector: widget.selector,
      type: widget.type,
      itemCount: widget.itemCount,
      autoplayIntervalMs: widget.autoplayIntervalMs,
      transitionType: widget.transitionType,
      signature: `${widget.type}|${widget.itemCount}|${widget.autoplayIntervalMs ?? "manual"}|${widget.transitionType}`
    });
  }

  const dedupeBy = <T extends { signature: string }>(items: T[]): T[] => {
    const seen = new Set<string>();
    const out: T[] = [];
    for (const item of items) {
      if (seen.has(item.signature)) {
        continue;
      }
      seen.add(item.signature);
      out.push(item);
    }
    return out;
  };

  return {
    transitions: dedupeBy(transitions),
    entrance: dedupeBy(entrance),
    sticky: dedupeBy(sticky),
    widgets: dedupeBy(widgets)
  };
}

async function stabilizeDynamicContent(page: Page): Promise<{ masks: Array<{ x: number; y: number; width: number; height: number }> }> {
  return page.evaluate((maskSelectors) => {
    for (const video of Array.from(document.querySelectorAll<HTMLVideoElement>("video"))) {
      try {
        video.pause();
        video.currentTime = 0;
        video.removeAttribute("autoplay");
        video.muted = true;
      } catch {
        continue;
      }
    }

    for (const element of Array.from(document.querySelectorAll<HTMLElement>(maskSelectors.join(",")))) {
      if (/slider|carousel|gallery/i.test(`${element.className} ${element.id}`)) {
        const firstIndicator = element.querySelector<HTMLElement>(
          "[data-slide-index='0'], [aria-label='1'], [aria-label='slide 1'], [aria-label='Slide 1']"
        );
        firstIndicator?.click();
      }
    }

    const masks: Array<{ x: number; y: number; width: number; height: number }> = [];
    for (const frame of Array.from(document.querySelectorAll<HTMLIFrameElement>("iframe"))) {
      const src = frame.src || "";
      if (/autoplay|youtube|vimeo/i.test(src)) {
        const rect = frame.getBoundingClientRect();
        masks.push({
          x: Math.max(0, Math.round(rect.left + window.scrollX)),
          y: Math.max(0, Math.round(rect.top + window.scrollY)),
          width: Math.round(rect.width),
          height: Math.round(rect.height)
        });
        frame.style.setProperty("visibility", "hidden", "important");
      }
    }
    return { masks };
  }, DYNAMIC_MASK_SELECTORS);
}

async function capturePageViewport(
  browser: Browser,
  pageRecord: PageRecord,
  viewport: ViewportPreset,
  state: CaptureState
): Promise<void> {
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
    const url = response.url();
    const type = request.resourceType();
    if (type === "font" || /\.(woff2?|ttf|otf|eot)(\?|$)/i.test(url)) {
      loadedFontUrls.add(url);
    }
    if (/static\.wixstatic\.com\/media\//i.test(url)) {
      loadedMediaUrls.add(url);
    }
    if (type === "media" || /\.(mp4|webm|m3u8)(\?|$)/i.test(url)) {
      loadedVideoUrls.add(url);
    }
  });

  const pageVideo = page.video() ?? null;
  try {
    await navigateWithRetries(page, pageRecord.url, { waitForNetworkIdle: false });
    const navLinks = await collectInternalNavLinks(page);
    for (const link of navLinks) {
      try {
        const parsed = new URL(link);
        if (parsed.host !== new URL(SOURCE_BASE_URL).host) {
          continue;
        }
        const slug = normalizeSlug(parsed.pathname.replace(/^\/dnt-concept/, "") || "/");
        state.navLinks.add(slug);
      } catch {
        continue;
      }
    }

    const baselineSnapshot = await collectDesignSnapshot(page);
    await runPageHygiene(page);
    await stabilizeDynamicContent(page);
    const banner = await hideWixBanner(page);

    await page.screenshot({ path: path.join(viewportDir, "full.png"), fullPage: true });
    await injectNoAnimationCss(page);
    await hideWixBanner(page);
    await page.screenshot({ path: path.join(viewportDir, "full-noanim.png"), fullPage: true });

    const sectionsRaw = await markAndGetSections(page);
    const sections: SectionMeta[] = [];
    for (const section of sectionsRaw) {
      const safeId = section.id.replace(/[^a-zA-Z0-9_-]/g, "_");
      const outputPath = path.join(viewportDir, "sections", `${String(section.index + 1).padStart(2, "0")}-${safeId}.png`);
      await page
        .locator(`[data-capture-section-index="${section.index}"]`)
        .first()
        .screenshot({ path: outputPath })
        .catch(async () => {
          await page.screenshot({
            path: outputPath,
            clip: {
              x: section.bbox.x,
              y: section.bbox.y,
              width: section.bbox.width,
              height: section.bbox.height
            }
          });
        });
      sections.push({
        index: section.index,
        id: section.id,
        selector: section.selector,
        bbox: section.bbox,
        screenshot: path.relative(CAPTURE_DIR, outputPath)
      });
    }

    const snapshot = await collectDesignSnapshot(page);
    const stylesJson = snapshot.elements.map((element) => ({
      sectionIndex: element.sectionIndex,
      tag: element.tag,
      selector: element.selector,
      text: element.text.slice(0, 80),
      bbox: element.bbox,
      computed: element.computed
    }));
    await writeJson(path.join(viewportDir, "styles.json"), stylesJson);
    ingestSnapshotTokens(state, pageRecord.slug, viewport, snapshot, sections);

    for (const face of await extractFontFaces(page)) {
      state.fonts.fontFaces.push(face);
    }
    for (const url of loadedFontUrls) {
      state.fonts.loadedUrls.add(url);
    }

    const mediaRefs = await collectMediaRefs(page);
    for (const mediaRef of mediaRefs) {
      if (!/static\.wixstatic\.com\/media\//i.test(mediaRef.url)) {
        continue;
      }
      const normalized = normalizeMediaUrl(mediaRef.url);
      const mediaId = extractMediaId(normalized);
      if (!state.media.has(mediaId)) {
        state.media.set(mediaId, {
          mediaId,
          originalUrl: normalized,
          pages: [],
          manual: /\.(m3u8)(\?|$)/i.test(normalized)
        });
      }
      state.media.get(mediaId)?.pages.push({
        slug: pageRecord.slug,
        sectionIndex: mediaRef.sectionIndex,
        altText: mediaRef.altText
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
    for (const videoUrl of loadedVideoUrls) {
      if (!/wixstatic/.test(videoUrl)) {
        continue;
      }
      const normalized = normalizeMediaUrl(videoUrl);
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

    const structureByIndex = new Map<number, SectionStructure>();
    for (const structure of snapshot.structures) {
      structureByIndex.set(structure.sectionIndex, structure);
    }

    const effects = viewport.name === "desktop" ? await sampleEntranceEffects(page, baselineSnapshot, structureByIndex) : { transitions: [], entrance: [], sticky: [], widgets: [] };
    await writeJson(path.join(viewportDir, "effects.json"), effects);
    state.effects.set(`${pageRecord.slug}::${viewport.name}`, effects);

    for (const section of sections) {
      if (viewport.name !== "desktop") {
        continue;
      }
      const componentKey = makeComponentKey(pageRecord.slug, section.index);
      const hints = new Set<string>();
      for (const [color, payload] of state.tokens.colors.entries()) {
        if (payload.components.has(componentKey)) {
          hints.add(color);
        }
      }
      state.tokens.sectionTokenHints.set(componentKey, hints);
      const effectsForSection = [
        ...effects.transitions.filter((item) => item.sectionIndex === section.index).map((item) => item.signature),
        ...effects.entrance.filter((item) => item.sectionIndex === section.index).map((item) => item.signature),
        ...effects.sticky.filter((item) => item.sectionIndex === section.index).map((item) => item.signature),
        ...effects.widgets.filter((item) => item.sectionIndex === section.index).map((item) => item.signature)
      ];
      const structure = structureByIndex.get(section.index) || {
        sectionIndex: section.index,
        headings: 0,
        images: 0,
        buttons: 0,
        textBlocks: 0,
        gridColumns: 0,
        keywordSample: ""
      };
      state.sections.push({
        slug: pageRecord.slug,
        sectionIndex: section.index,
        sectionId: section.id,
        screenshot: section.screenshot,
        structure,
        keywordSample: structure.keywordSample,
        effects: unique(effectsForSection),
        tokenHints: [...hints].slice(0, 8)
      });
    }

    await writeJson(path.join(viewportDir, "meta.json"), {
      slug: pageRecord.slug,
      viewport,
      banner,
      sections,
      exclusion: snapshot.excluded
    });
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
        const source = await pageVideo.path();
        await copyFile(source, path.join(viewportDir, "scroll.webm"));
      } catch {
        // Ignore video copy errors.
      }
    }
  }
}

function computeAverageHash(filePath: string): string {
  const image = PNG.sync.read(fs.readFileSync(filePath));
  const width = image.width;
  const height = image.height;
  const target = 8;
  const values: number[] = [];
  for (let y = 0; y < target; y += 1) {
    for (let x = 0; x < target; x += 1) {
      const srcX = Math.min(width - 1, Math.floor((x / target) * width));
      const srcY = Math.min(height - 1, Math.floor((y / target) * height));
      const idx = (srcY * width + srcX) * 4;
      const r = image.data[idx];
      const g = image.data[idx + 1];
      const b = image.data[idx + 2];
      const gray = 0.299 * r + 0.587 * g + 0.114 * b;
      values.push(gray);
    }
  }
  const avg = values.reduce((a, b) => a + b, 0) / values.length;
  return values.map((value) => (value >= avg ? "1" : "0")).join("");
}

function hammingDistance(a: string, b: string): number {
  const length = Math.min(a.length, b.length);
  let diff = Math.abs(a.length - b.length);
  for (let i = 0; i < length; i += 1) {
    if (a[i] !== b[i]) {
      diff += 1;
    }
  }
  return diff;
}

function buildVariantLabels(structures: SectionStructure[]): string[] {
  const variants = new Set<string>();
  for (const structure of structures) {
    if (structure.gridColumns >= 4) variants.add("4-col");
    else if (structure.gridColumns === 3) variants.add("3-col");
    else if (structure.gridColumns === 2) variants.add("2-col");
    if (structure.headings > 0 && structure.images > 0) variants.add("mixed-media");
    if (structure.images === 0 && structure.textBlocks > 3) variants.add("text-heavy");
  }
  return [...variants];
}

function nameCluster(instances: SectionInstance[]): string {
  const text = instances.map((item) => `${item.sectionId} ${item.keywordSample}`).join(" ").toLowerCase();
  const avgImages = instances.reduce((sum, item) => sum + item.structure.images, 0) / Math.max(1, instances.length);
  const avgButtons = instances.reduce((sum, item) => sum + item.structure.buttons, 0) / Math.max(1, instances.length);
  const avgGrid = instances.reduce((sum, item) => sum + item.structure.gridColumns, 0) / Math.max(1, instances.length);
  if (/(faq|intrebari|întrebări|frequently)/.test(text)) return "faq-tabs-accordion";
  if (/(contact|telefon|email|adresa|adresă|formular)/.test(text)) return "contact-form";
  if (/(despre|about)/.test(text)) return "about-content";
  if (/(termeni|garan|livrare|plata|plată)/.test(text)) return "policy-legal-content";
  if (/(catalog|produse|produse|toate produsele|category)/.test(text) && avgGrid >= 2) return "category-card-grid";
  if (/(pat|saltele|materiale|tapi|fabric)/.test(text) && avgImages >= 3) return "product-showcase-grid";
  if (avgButtons >= 2 && avgImages >= 1) return "cta-media-section";
  if (avgGrid >= 3) return "usp-icon-row";
  if (instances.some((item) => item.sectionIndex === 0)) return "hero-slider";
  if (/(footer|copyright|sitemap)/.test(text)) return "site-footer";
  return "content-section";
}

function resizeNearest(src: PNG, targetWidth: number, targetHeight: number): PNG {
  const dst = new PNG({ width: targetWidth, height: targetHeight });
  for (let y = 0; y < targetHeight; y += 1) {
    for (let x = 0; x < targetWidth; x += 1) {
      const srcX = Math.min(src.width - 1, Math.floor((x / targetWidth) * src.width));
      const srcY = Math.min(src.height - 1, Math.floor((y / targetHeight) * src.height));
      const srcIdx = (srcY * src.width + srcX) * 4;
      const dstIdx = (y * targetWidth + x) * 4;
      dst.data[dstIdx] = src.data[srcIdx];
      dst.data[dstIdx + 1] = src.data[srcIdx + 1];
      dst.data[dstIdx + 2] = src.data[srcIdx + 2];
      dst.data[dstIdx + 3] = src.data[srcIdx + 3];
    }
  }
  return dst;
}

async function buildContactSheet(clusterDir: string, images: string[]): Promise<string> {
  await ensureDir(clusterDir);
  const thumbs: PNG[] = [];
  const thumbWidth = 280;
  const thumbHeight = 160;
  for (const filePath of images) {
    const source = PNG.sync.read(fs.readFileSync(filePath));
    thumbs.push(resizeNearest(source, thumbWidth, thumbHeight));
  }
  const columns = 4;
  const rows = Math.max(1, Math.ceil(thumbs.length / columns));
  const sheet = new PNG({ width: columns * thumbWidth, height: rows * thumbHeight });
  for (let i = 0; i < thumbs.length; i += 1) {
    const row = Math.floor(i / columns);
    const col = i % columns;
    PNG.bitblt(thumbs[i], sheet, 0, 0, thumbWidth, thumbHeight, col * thumbWidth, row * thumbHeight);
  }
  const outputPath = path.join(clusterDir, "sheet.png");
  fs.writeFileSync(outputPath, PNG.sync.write(sheet));
  return outputPath;
}

async function buildComponents(state: CaptureState): Promise<ComponentCluster[]> {
  const clusters: Array<{
    id: string;
    hash: string;
    structureKey: string;
    instances: SectionInstance[];
  }> = [];

  for (const section of state.sections) {
    const filePath = path.join(CAPTURE_DIR, section.screenshot);
    if (!fs.existsSync(filePath)) {
      continue;
    }
    const hash = computeAverageHash(filePath);
    const structureKey = componentStyleSignature(section.structure);
    const existing = clusters.find(
      (cluster) => cluster.structureKey === structureKey && hammingDistance(cluster.hash, hash) <= 10
    );
    if (existing) {
      existing.instances.push(section);
      if (hammingDistance(existing.hash, hash) < 4) {
        existing.hash = hash;
      }
      continue;
    }
    clusters.push({
      id: `cluster-${String(clusters.length + 1).padStart(2, "0")}`,
      hash,
      structureKey,
      instances: [section]
    });
  }

  const output: ComponentCluster[] = [];
  const usedNames = new Map<string, number>();
  for (const cluster of clusters) {
    const baseName = nameCluster(cluster.instances);
    const nextCount = (usedNames.get(baseName) ?? 0) + 1;
    usedNames.set(baseName, nextCount);
    const finalName = nextCount === 1 ? baseName : `${baseName}-${nextCount}`;

    const clusterDir = path.join(COMPONENTS_DIR, cluster.id);
    const imagePaths = cluster.instances.map((instance) => path.join(CAPTURE_DIR, instance.screenshot));
    const sheet = await buildContactSheet(clusterDir, imagePaths);
    const effects = unique(cluster.instances.flatMap((instance) => instance.effects));
    const tokens = unique(cluster.instances.flatMap((instance) => instance.tokenHints)).slice(0, 8);
    output.push({
      id: cluster.id,
      name: finalName,
      instances: cluster.instances,
      variants: buildVariantLabels(cluster.instances.map((instance) => instance.structure)),
      effects,
      tokens,
      sheet: path.relative(CAPTURE_DIR, sheet)
    });
  }
  return output;
}

function classifyFontLicense(familyRaw: string): { class: FontUsage["class"]; alternative: string | null } {
  const family = familyRaw.toLowerCase();
  if (/(montserrat|poppins|wix-madefor-display|wix-madefor-text|madefor)/.test(family)) {
    return { class: "google-ok", alternative: null };
  }
  if (/(helvetica.*w0[0-9]|din next|din-next|w01)/.test(family)) {
    if (/helvetica/.test(family)) {
      return { class: "licensed-do-not-use", alternative: "Inter (OFL)" };
    }
    if (/din/.test(family)) {
      return { class: "licensed-do-not-use", alternative: "Barlow (OFL)" };
    }
    return { class: "licensed-do-not-use", alternative: "Source Sans 3 (OFL)" };
  }
  return { class: "unknown", alternative: null };
}

async function downloadToFile(url: string, filePath: string): Promise<number> {
  const response = await retry(async () => {
    const result = await fetch(url);
    if (!result.ok) {
      throw new Error(`Download failed ${result.status}`);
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
    const ext = path.extname(new URL(url).pathname).replace(/[^.a-zA-Z0-9]/g, "");
    return ext || ".bin";
  } catch {
    return ".bin";
  }
}

async function buildFontsJson(state: CaptureState): Promise<FontUsage[]> {
  await ensureDir(FONTS_DIR);
  for (const fontUrl of state.fonts.loadedUrls) {
    const targetPath = path.join(FONTS_DIR, `${stableHash(fontUrl)}${getUrlExtension(fontUrl)}`);
    await downloadToFile(fontUrl, targetPath).catch(() => undefined);
  }

  const families = unique([
    ...[...state.fonts.designUsage.keys()],
    ...[...state.fonts.excludedUsage.keys()],
    ...state.fonts.fontFaces.map((face) => normalizeFamily(face.family))
  ]);

  const fonts: FontUsage[] = families
    .filter(Boolean)
    .map((family) => {
      const designUsage = state.fonts.designUsage.get(family) ?? { count: 0, exampleText: "" };
      const excluded = state.fonts.excludedUsage.get(family) ?? 0;
      const license = classifyFontLicense(family);
      return {
        family,
        class: license.class,
        usedInDesignCount: designUsage.count,
        exampleText: designUsage.exampleText,
        onlyExcluded: designUsage.count === 0 && excluded > 0,
        alternative: license.alternative
      };
    })
    .sort((a, b) => b.usedInDesignCount - a.usedInDesignCount || a.family.localeCompare(b.family));

  return fonts;
}

async function buildMediaJson(state: CaptureState): Promise<MediaRecord[]> {
  await ensureDir(MEDIA_DIR);
  const records = [...state.media.values()].sort((a, b) => a.mediaId.localeCompare(b.mediaId));
  for (const record of records) {
    if (record.manual) {
      continue;
    }
    const filePath = path.join(MEDIA_DIR, `${record.mediaId}${getUrlExtension(record.originalUrl)}`);
    try {
      const bytes = await downloadToFile(record.originalUrl, filePath);
      record.bytes = bytes;
      record.localPath = path.relative(CAPTURE_DIR, filePath);
      if (/\.(png|jpe?g|webp|gif|avif)$/i.test(filePath)) {
        const dims = imageSize(fs.readFileSync(filePath));
        record.width = dims.width ?? null;
        record.height = dims.height ?? null;
      } else {
        record.width = null;
        record.height = null;
      }
    } catch {
      record.manual = true;
    }
  }
  return records;
}

function buildColorsSummary(state: CaptureState): Array<{ hex: string; area: number; components: string[] }> {
  const toLab = converter("lab");
  const diff = differenceCiede2000();
  const entries = [...state.tokens.colors.entries()]
    .map(([hex, data]) => ({
      hex,
      area: data.area,
      components: [...data.components],
      parsed: parseColor(hex)
    }))
    .filter((item) => Boolean(item.parsed))
    .sort((a, b) => b.area - a.area);

  const clusters: Array<{ hex: string; area: number; components: Set<string>; lab: any }> = [];
  for (const entry of entries) {
    const lab = toLab(entry.parsed);
    let merged = false;
    for (const cluster of clusters) {
      if (diff(cluster.lab, lab) < 3) {
        cluster.area += entry.area;
        for (const component of entry.components) {
          cluster.components.add(component);
        }
        merged = true;
        break;
      }
    }
    if (!merged) {
      clusters.push({
        hex: formatHex(entry.parsed),
        area: entry.area,
        components: new Set(entry.components),
        lab
      });
    }
  }
  return clusters
    .map((cluster) => ({
      hex: cluster.hex,
      area: Math.round(cluster.area),
      components: [...cluster.components].slice(0, 10)
    }))
    .sort((a, b) => b.area - a.area)
    .slice(0, 12);
}

function buildTypographySummary(state: CaptureState): Array<{
  key: string;
  usageCount: number;
  totalChars: number;
  exampleText: string;
  page: string;
  sectionIndex: number;
  family: string;
}> {
  return [...state.tokens.typography.entries()]
    .map(([key, value]) => ({
      key,
      usageCount: value.usageCount,
      totalChars: value.totalChars,
      exampleText: value.exampleText,
      page: value.page,
      sectionIndex: value.sectionIndex,
      family: value.family
    }))
    .sort((a, b) => b.totalChars - a.totalChars)
    .slice(0, 24);
}

function buildSpacingSummary(state: CaptureState): { histogram: Array<{ px: number; count: number }>; scale: number[] } {
  const histogram = [...state.tokens.spacing.entries()]
    .map(([px, count]) => ({ px, count }))
    .sort((a, b) => b.count - a.count)
    .slice(0, 24);
  const scale = unique(histogram.map((item) => item.px)).slice(0, 10).sort((a, b) => a - b);
  return { histogram, scale };
}

function summarizeContainers(state: CaptureState): Array<{
  viewport: string;
  avgContentWidth: number;
  fullBleedCount: number;
  centeredCount: number;
}> {
  const map = new Map<string, Array<{ contentWidth: number; fullBleed: boolean; centered: boolean }>>();
  for (const item of state.tokens.containers) {
    if (!map.has(item.viewport)) {
      map.set(item.viewport, []);
    }
    map.get(item.viewport)?.push({ contentWidth: item.contentWidth, fullBleed: item.fullBleed, centered: item.centered });
  }
  return [...map.entries()].map(([viewport, rows]) => ({
    viewport,
    avgContentWidth: Math.round(rows.reduce((sum, row) => sum + row.contentWidth, 0) / Math.max(1, rows.length)),
    fullBleedCount: rows.filter((row) => row.fullBleed).length,
    centeredCount: rows.filter((row) => row.centered).length
  }));
}

function classifyStoresAndCatalog(pages: PageRecord[], navLinks: Set<string>): Array<{
  slug: string;
  type: "custom-catalog" | "wix-store-product" | "wix-store-category";
  name: string;
  placeholder: boolean;
  navLinked: boolean;
}> {
  const out: Array<{
    slug: string;
    type: "custom-catalog" | "wix-store-product" | "wix-store-category";
    name: string;
    placeholder: boolean;
    navLinked: boolean;
  }> = [];
  for (const page of pages) {
    if (!page.slug.startsWith("/catalog") && !page.slug.startsWith("/product-page/") && !page.slug.startsWith("/category/")) {
      continue;
    }
    const type: "custom-catalog" | "wix-store-product" | "wix-store-category" = page.slug.startsWith("/catalog")
      ? "custom-catalog"
      : page.slug.startsWith("/product-page/")
        ? "wix-store-product"
        : "wix-store-category";
    const name = page.h1 || page.title.replace(/\s*\|\s*My Site 2$/i, "").trim();
    const placeholder = /(ваш товар|test|тест|sample|placeholder)/i.test(`${page.title} ${page.h1}`);
    out.push({
      slug: page.slug,
      type,
      name: name || "(empty)",
      placeholder,
      navLinked: navLinks.has(page.slug)
    });
  }
  return out.sort((a, b) => a.slug.localeCompare(b.slug));
}

async function captureDeterministicForDiff(
  browser: Browser,
  url: string,
  viewport: ViewportPreset,
  outputPath: string,
  sectionDir: string
): Promise<{ masks: Array<{ x: number; y: number; width: number; height: number }>; sections: SectionMeta[] }> {
  const context = await browser.newContext({
    viewport: { width: viewport.width, height: viewport.height },
    deviceScaleFactor: viewport.deviceScaleFactor ?? 1,
    isMobile: viewport.isMobile ?? false
  });
  const page = await context.newPage();
  try {
    try {
      await page.clock.install({ time: new Date("2026-01-01T10:00:00Z") });
    } catch {
      // Fallback silently if clock is unavailable.
    }
    await navigateWithRetries(page, url, { waitForNetworkIdle: false });
    await runPageHygiene(page);
    const dynamic = await stabilizeDynamicContent(page);
    await hideWixBanner(page);
    await injectNoAnimationCss(page);
    await hideWixBanner(page);
    await page.screenshot({ path: outputPath, fullPage: true });
    const sectionsRaw = await markAndGetSections(page);
    await ensureDir(sectionDir);
    const sections: SectionMeta[] = [];
    for (const section of sectionsRaw) {
      const filePath = path.join(sectionDir, `${String(section.index + 1).padStart(2, "0")}.png`);
      await page
        .locator(`[data-capture-section-index="${section.index}"]`)
        .first()
        .screenshot({ path: filePath })
        .catch(async () => {
          await page.screenshot({
            path: filePath,
            clip: {
              x: section.bbox.x,
              y: section.bbox.y,
              width: section.bbox.width,
              height: section.bbox.height
            }
          });
        });
      sections.push({
        index: section.index,
        id: section.id,
        selector: section.selector,
        bbox: section.bbox,
        screenshot: filePath
      });
    }
    return { masks: dynamic.masks, sections };
  } finally {
    await context.close();
  }
}

function comparePngWithMasks(
  leftPath: string,
  rightPath: string,
  diffPath: string,
  masks: Array<{ x: number; y: number; width: number; height: number }>
): { mismatchPercent: number; mismatchedPixels: number; width: number; height: number } {
  const left = PNG.sync.read(fs.readFileSync(leftPath));
  const right = PNG.sync.read(fs.readFileSync(rightPath));
  const width = Math.min(left.width, right.width);
  const height = Math.min(left.height, right.height);
  const imgLeft = new PNG({ width, height });
  const imgRight = new PNG({ width, height });
  PNG.bitblt(left, imgLeft, 0, 0, width, height, 0, 0);
  PNG.bitblt(right, imgRight, 0, 0, width, height, 0, 0);
  for (const mask of masks) {
    const startX = Math.max(0, mask.x);
    const startY = Math.max(0, mask.y);
    const endX = Math.min(width, mask.x + mask.width);
    const endY = Math.min(height, mask.y + mask.height);
    for (let y = startY; y < endY; y += 1) {
      for (let x = startX; x < endX; x += 1) {
        const idx = (y * width + x) * 4;
        imgLeft.data[idx + 3] = 0;
        imgRight.data[idx + 3] = 0;
      }
    }
  }
  const diff = new PNG({ width, height });
  const mismatchedPixels = pixelmatch(imgLeft.data, imgRight.data, diff.data, width, height, {
    threshold: 0.08,
    includeAA: false
  });
  fs.writeFileSync(diffPath, PNG.sync.write(diff));
  return {
    mismatchPercent: Number(((mismatchedPixels / (width * height)) * 100).toFixed(4)),
    mismatchedPixels,
    width,
    height
  };
}

async function runSelfDiffChecks(viewports: ViewportPreset[]): Promise<Array<{ page: string; viewport: string; mismatchPercent: number }>> {
  const targets = ["/", "/blank-11", "/catalog", "/blank-3"];
  const checkViewports = viewports.filter((viewport) => viewport.name === "desktop" || viewport.name === "mobile");
  const browser = await chromium.launch({ headless: true });
  const results: Array<{ page: string; viewport: string; mismatchPercent: number }> = [];
  try {
    for (const slug of targets) {
      for (const viewport of checkViewports) {
        const pageId = slugToFileId(slug);
        const baseline = path.join(PAGES_DIR, pageId, viewport.name, "full-noanim.png");
        if (!fs.existsSync(baseline)) {
          continue;
        }
        const runDir = path.join(DIFF_DIR, pageId, viewport.name);
        await ensureDir(runDir);
        const targetPath = path.join(runDir, "target-noanim.png");
        const sectionDir = path.join(runDir, "sections");
        const deterministic = await captureDeterministicForDiff(browser, slugToAbsoluteUrl(slug), viewport, targetPath, sectionDir);
        const diffPath = path.join(runDir, "full-diff.png");
        const result = comparePngWithMasks(baseline, targetPath, diffPath, deterministic.masks);
        results.push({
          page: slug,
          viewport: viewport.name,
          mismatchPercent: result.mismatchPercent
        });
      }
    }
  } finally {
    await browser.close();
  }
  return results;
}

async function generateCompactReport(params: {
  breakpoints: BreakpointOutput;
  pages: PageRecord[];
  state: CaptureState;
  colors: Array<{ hex: string; area: number; components: string[] }>;
  typography: Array<{
    key: string;
    usageCount: number;
    totalChars: number;
    exampleText: string;
    page: string;
    sectionIndex: number;
    family: string;
  }>;
  spacing: { histogram: Array<{ px: number; count: number }>; scale: number[] };
  containers: Array<{ viewport: string; avgContentWidth: number; fullBleedCount: number; centeredCount: number }>;
  fonts: FontUsage[];
  components: ComponentCluster[];
  selfDiff: Array<{ page: string; viewport: string; mismatchPercent: number }>;
  stores: Array<{ slug: string; type: string; name: string; placeholder: boolean; navLinked: boolean }>;
}): Promise<string> {
  const { breakpoints, pages, state, colors, typography, spacing, containers, fonts, components, selfDiff, stores } = params;
  const transitions = unique(
    [...state.effects.values()].flatMap((effect) => effect.transitions.map((item) => item.signature))
  ).slice(0, 30);
  const entrance = unique([...state.effects.values()].flatMap((effect) => effect.entrance.map((item) => item.signature))).slice(0, 30);
  const sticky = unique([...state.effects.values()].flatMap((effect) => effect.sticky.map((item) => item.signature)).slice(0, 10));
  const widgets = unique([...state.effects.values()].flatMap((effect) => effect.widgets.map((item) => item.signature))).slice(0, 20);

  const lines: string[] = [];
  lines.push("# INDART Capture Report (Phase 1.1)");
  lines.push("");
  lines.push("## Scope");
  lines.push("- Seed-only run: 23 seed pages, no crawl expansion");
  lines.push(`- Captured pages: ${pages.length}`);
  lines.push(`- Viewports: ${state.viewports.map((item) => `${item.name}:${item.width}`).join(", ")}`);
  lines.push("");
  lines.push("## Breakpoints (from CSS media rules)");
  for (const row of breakpoints.ranked.slice(0, 12)) {
    lines.push(`- ${row.value}px | rules=${row.ruleCount} | selectors=${row.sampleSelectors.slice(0, 2).join(" || ")}`);
  }
  lines.push(`- Selected breakpoints: ${breakpoints.chosen.join(", ")}`);
  lines.push("");
  lines.push("## Exclusion stats");
  for (const [reason, count] of Object.entries(state.exclusionStats)) {
    lines.push(`- ${reason}: ${count}`);
  }
  lines.push("");
  lines.push("## Top 12 colors by area");
  for (const color of colors) {
    lines.push(`- ${color.hex} | area=${color.area} | components=${color.components.slice(0, 3).join(", ")}`);
  }
  lines.push("");
  lines.push("## Type scale (design text only)");
  for (const row of typography.slice(0, 14)) {
    const [family, size, weight, lineHeight, letterSpacing, transform] = row.key.split("|");
    lines.push(
      `- ${family} | ${size} ${weight} lh:${lineHeight} ls:${letterSpacing} tt:${transform} | usage=${row.usageCount} chars=${row.totalChars} | ex="${row.exampleText.slice(0, 40)}" @ ${row.page}#${row.sectionIndex + 1}`
    );
  }
  lines.push("");
  lines.push("## Spacing scale (geometry-derived)");
  lines.push(`- Proposed scale: ${spacing.scale.join(", ")} px`);
  for (const item of spacing.histogram.slice(0, 14)) {
    lines.push(`- ${item.px}px: ${item.count}`);
  }
  lines.push("");
  lines.push("## Containers");
  for (const item of containers) {
    lines.push(
      `- ${item.viewport}: avg-content=${item.avgContentWidth}px, centered-sections=${item.centeredCount}, full-bleed-sections=${item.fullBleedCount}`
    );
  }
  lines.push("");
  lines.push("## Fonts (license class + alternatives)");
  for (const font of fonts) {
    lines.push(
      `- ${font.family} | class=${font.class} | design-usage=${font.usedInDesignCount} | excluded-only=${font.onlyExcluded} | alt=${font.alternative ?? "-"} | ex="${font.exampleText.slice(0, 36)}"`
    );
  }
  lines.push("");
  lines.push("## Effects (deduplicated)");
  lines.push(`- transitions: ${transitions.length}`);
  for (const item of transitions.slice(0, 12)) lines.push(`  - ${item}`);
  lines.push(`- entrance: ${entrance.length}`);
  for (const item of entrance.slice(0, 12)) lines.push(`  - ${item}`);
  lines.push(`- sticky: ${sticky.length}`);
  for (const item of sticky.slice(0, 8)) lines.push(`  - ${item}`);
  lines.push(`- widgets: ${widgets.length}`);
  for (const item of widgets.slice(0, 12)) lines.push(`  - ${item}`);
  lines.push("");
  lines.push("## Component inventory");
  for (const component of components) {
    lines.push(
      `- ${component.name} | instances=${component.instances.length} | variants=${component.variants.join(", ") || "-"} | effects=${component.effects.length} | tokens=${component.tokens.join(", ") || "-"}`
    );
  }
  lines.push("");
  lines.push("## Deterministic self-diff (Wix vs Wix)");
  for (const item of selfDiff) {
    lines.push(`- ${item.page} @ ${item.viewport}: ${item.mismatchPercent}%`);
  }
  lines.push("");
  lines.push("## Wix Stores vs custom catalog");
  for (const item of stores) {
    lines.push(
      `- ${item.slug} | ${item.type} | name="${item.name}" | placeholder=${item.placeholder ? "yes" : "no"} | nav-linked=${item.navLinked ? "yes" : "no"}`
    );
  }
  lines.push("");
  lines.push("## Errors");
  if (state.pageErrors.length === 0) {
    lines.push("- none");
  } else {
    for (const error of state.pageErrors) {
      lines.push(`- ${error.slug} @ ${error.viewport}: ${error.error}`);
    }
  }
  return lines.join("\n");
}

async function run(): Promise<void> {
  await ensureDir(CAPTURE_DIR);
  await ensureDir(PAGES_DIR);
  await ensureDir(MEDIA_DIR);
  await ensureDir(FONTS_DIR);
  await ensureDir(COMPONENTS_DIR);
  await ensureDir(DIFF_DIR);

  const args = parseArgs(process.argv.slice(2));
  const selectedPage = typeof args.page === "string" ? normalizeSlug(args.page) : undefined;
  const selectedViewport = typeof args.viewport === "string" ? args.viewport : undefined;

  const browser = await chromium.launch({ headless: true });
  const state = buildState();

  try {
    const pages = await discoverSeedPages(browser, selectedPage);
    state.pages = pages;
    await writeJson(path.join(CAPTURE_DIR, "pages.json"), pages);

    const bp = await detectBreakpointsFromCss(browser);
    await writeJson(path.join(CAPTURE_DIR, "breakpoints.json"), bp.output);

    const viewports = bp.viewports.filter((viewport) => !selectedViewport || viewport.name === selectedViewport);
    state.viewports = viewports;
    await writeJson(path.join(CAPTURE_DIR, "viewports.json"), viewports);

    const limit = pLimit(MAX_CONCURRENT_PAGES);
    await Promise.all(
      pages.map((pageRecord) =>
        limit(async () => {
          for (const viewport of viewports) {
            console.log(`[capture-phase11] ${pageRecord.slug} @ ${viewport.name}`);
            await capturePageViewport(browser, pageRecord, viewport, state);
            await sleep(NAVIGATION_DELAY_MS);
          }
        })
      )
    );

    const colors = buildColorsSummary(state);
    const typography = buildTypographySummary(state);
    const spacing = buildSpacingSummary(state);
    const containers = summarizeContainers(state);
    const fonts = await buildFontsJson(state);
    const media = await buildMediaJson(state);
    const components = await buildComponents(state);
    const stores = classifyStoresAndCatalog(pages, state.navLinks);
    const selfDiff = selectedPage || selectedViewport ? [] : await runSelfDiffChecks(viewports);

    await writeJson(path.join(CAPTURE_DIR, "tokens.json"), {
      colors,
      typography,
      spacing,
      containers
    });
    await writeJson(path.join(CAPTURE_DIR, "fonts.json"), {
      disclaimer: "Verify font licensing before production use.",
      fonts
    });
    await writeJson(path.join(CAPTURE_DIR, "media.json"), media);
    await writeJson(path.join(CAPTURE_DIR, "effects-summary.json"), {
      transitions: unique([...state.effects.values()].flatMap((effect) => effect.transitions.map((item) => item.signature))),
      entrance: unique([...state.effects.values()].flatMap((effect) => effect.entrance.map((item) => item.signature))),
      sticky: unique([...state.effects.values()].flatMap((effect) => effect.sticky.map((item) => item.signature))),
      widgets: unique([...state.effects.values()].flatMap((effect) => effect.widgets.map((item) => item.signature)))
    });
    await writeJson(path.join(CAPTURE_DIR, "components.json"), components.map((component) => ({
      name: component.name,
      instances: component.instances.map((instance) => ({
        page: instance.slug,
        sectionIndex: instance.sectionIndex,
        screenshot: instance.screenshot
      })),
      variants: component.variants,
      effects: component.effects,
      tokens: component.tokens,
      sheet: component.sheet
    })));
    await writeJson(path.join(CAPTURE_DIR, "stores-vs-catalog.json"), stores);
    await writeJson(path.join(CAPTURE_DIR, "exclusion-stats.json"), state.exclusionStats);
    await writeJson(path.join(CAPTURE_DIR, "capture-errors.json"), state.pageErrors);
    await writeJson(path.join(CAPTURE_DIR, "self-diff-summary.json"), selfDiff);

    const report = await generateCompactReport({
      breakpoints: bp.output,
      pages,
      state,
      colors,
      typography,
      spacing,
      containers,
      fonts,
      components,
      selfDiff,
      stores
    });
    await writeFile(path.join(CAPTURE_DIR, "report.md"), report, "utf8");

    const mediaBytes = media.reduce((sum, item) => sum + (item.bytes ?? 0), 0);
    const videoCount = await (async () => {
      let count = 0;
      async function walk(dirPath: string): Promise<void> {
        const entries = await readdir(dirPath, { withFileTypes: true }).catch(() => []);
        for (const entry of entries) {
          const full = path.join(dirPath, entry.name);
          if (entry.isDirectory()) {
            await walk(full);
          } else if (entry.isFile() && full.endsWith(".webm")) {
            count += 1;
          }
        }
      }
      await walk(CAPTURE_DIR);
      return count;
    })();
    await writeJson(path.join(CAPTURE_DIR, "summary.json"), {
      capturedAt: new Date().toISOString(),
      pages: pages.length,
      viewports: viewports.map((item) => item.name),
      mediaBytes,
      videos: videoCount
    });
  } finally {
    await browser.close();
  }
}

run().catch((error) => {
  console.error(error);
  process.exitCode = 1;
});
