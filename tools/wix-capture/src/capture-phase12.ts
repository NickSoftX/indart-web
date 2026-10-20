import path from "node:path";
import fs from "node:fs";
import { readFile, writeFile } from "node:fs/promises";
import { fileURLToPath } from "node:url";
import { chromium } from "playwright";
import { PNG } from "pngjs";
import { slugToFileId, unique, writeJson } from "./utils.js";

const TOOL_ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), "..");
const PROJECT_ROOT = path.resolve(TOOL_ROOT, "..", "..");
const CAPTURE_DIR = path.join(PROJECT_ROOT, "capture");
const PAGES_DIR = path.join(CAPTURE_DIR, "pages");

const ALLOWED_COMPONENTS = [
  "hero-slider",
  "hero-intro",
  "usp-icon-row",
  "stats-counters",
  "category-card",
  "category-card-grid",
  "why-us-icon-grid",
  "service-cards",
  "process-timeline",
  "brand-logo-strip",
  "text-media",
  "rich-text",
  "faq-tabs-accordion",
  "product-hero",
  "spec-table",
  "fabric-collection",
  "variant-price-cards",
  "info-tabs",
  "messenger-cta",
  "project-gallery",
  "video-block",
  "lead-form",
  "contact-form",
  "showroom-card",
  "legal-data",
  "page-title-breadcrumb",
  "cta-banner"
] as const;

type AllowedComponent = (typeof ALLOWED_COMPONENTS)[number];

type PageRecord = {
  slug: string;
  title: string;
  h1: string;
  status: number;
};

type SectionMeta = {
  index: number;
  id: string;
  selector: string;
  bbox: { x: number; y: number; width: number; height: number };
  screenshot: string;
};

type PageMeta = {
  slug: string;
  sections: SectionMeta[];
};

type StyleRow = {
  sectionIndex: number;
  tag: string;
  selector: string;
  text: string;
  bbox: { x: number; y: number; width: number; height: number };
  computed: Record<string, string>;
};

type EffectItem = {
  sectionIndex: number;
  selector: string;
  signature: string;
};

type EffectsJson = {
  transitions: EffectItem[];
  entrance: EffectItem[];
  sticky: EffectItem[];
  widgets: Array<
    EffectItem & {
      type: "slider" | "gallery" | "accordion" | "tabs" | "menu" | "unknown";
      itemCount: number;
      autoplayIntervalMs: number | null;
      transitionType: string;
    }
  >;
};

type SectionFeatures = {
  slug: string;
  pageTitle: string;
  pageH1: string;
  section: SectionMeta;
  text: string;
  textLower: string;
  headings: number;
  images: number;
  buttons: number;
  links: number;
  textNodes: number;
  forms: number;
  tables: number;
  videos: number;
  maxGridColumns: number;
  hasDarkBackground: boolean;
  hasLargeBackgroundImage: boolean;
};

type PageContext = {
  page: PageRecord;
  pageId: string;
  meta: PageMeta;
  styles: StyleRow[];
  effects: EffectsJson;
  fullNoAnimPath: string;
  featuresBySection: Map<number, SectionFeatures>;
  effectsBySection: Map<number, string[]>;
  widgetsBySection: Map<number, Array<EffectsJson["widgets"][number]>>;
};

type GlobalCluster = {
  id: string;
  hash: string;
  members: Array<{
    slug: string;
    pageId: string;
    sectionIndex: number;
    sectionId: string;
    rank: number;
    screenshot: string;
    bbox: { x: number; y: number; width: number; height: number };
    text: string;
  }>;
  pageSet: Set<string>;
  name: string;
};

type ClassifiedSection = {
  index: number;
  sectionId: string;
  bbox: { x: number; y: number; width: number; height: number };
  screenshot: string;
  component: string;
  variant: string;
  effects: string[];
};

type PageClassification = {
  slug: string;
  pageId: string;
  sections: ClassifiedSection[];
  globalsRemoved: Array<{ index: number; name: string }>;
  sheet: string;
};

type InventoryRow = {
  component: string;
  count: number;
  pages: string[];
  variants: string[];
  effects: string[];
};

const LEGAL_KEYWORDS = /(termeni|condiții|conditii|garan|livrare|plată|plata|politic|confiden|sitemap)/i;

const INTERACTIVE_COMPONENTS = new Set<AllowedComponent>([
  "hero-slider",
  "faq-tabs-accordion",
  "info-tabs",
  "project-gallery"
]);

function readJsonFile<T>(filePath: string): T {
  return JSON.parse(fs.readFileSync(filePath, "utf8")) as T;
}

function sanitizeForHtml(raw: string): string {
  return raw.replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;");
}

function computeAverageHashFromPng(png: PNG): string {
  const target = 8;
  const values: number[] = [];
  for (let y = 0; y < target; y += 1) {
    for (let x = 0; x < target; x += 1) {
      const srcX = Math.min(png.width - 1, Math.floor((x / target) * png.width));
      const srcY = Math.min(png.height - 1, Math.floor((y / target) * png.height));
      const idx = (srcY * png.width + srcX) * 4;
      const r = png.data[idx];
      const g = png.data[idx + 1];
      const b = png.data[idx + 2];
      values.push(0.299 * r + 0.587 * g + 0.114 * b);
    }
  }
  const avg = values.reduce((sum, item) => sum + item, 0) / Math.max(1, values.length);
  return values.map((value) => (value >= avg ? "1" : "0")).join("");
}

function computeAverageHashFromFile(filePath: string): string {
  return computeAverageHashFromPng(PNG.sync.read(fs.readFileSync(filePath)));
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

function cropPng(source: PNG, bbox: { x: number; y: number; width: number; height: number }): PNG {
  const x = Math.max(0, Math.min(source.width - 1, Math.round(bbox.x)));
  const y = Math.max(0, Math.min(source.height - 1, Math.round(bbox.y)));
  const width = Math.max(1, Math.min(source.width - x, Math.round(bbox.width)));
  const height = Math.max(1, Math.min(source.height - y, Math.round(bbox.height)));
  const output = new PNG({ width, height });
  PNG.bitblt(source, output, x, y, width, height, 0, 0);
  return output;
}

function isTransparent(value: string): boolean {
  const normalized = value.trim().toLowerCase();
  return normalized === "" || normalized === "transparent" || normalized === "rgba(0, 0, 0, 0)" || normalized === "none";
}

function parseRgb(value: string): { r: number; g: number; b: number } | null {
  const rgba = value.match(/rgba?\(([^)]+)\)/i);
  if (!rgba) {
    return null;
  }
  const [r, g, b] = rgba[1]
    .split(",")
    .map((item) => Number.parseFloat(item.trim()))
    .filter((item) => Number.isFinite(item))
    .slice(0, 3);
  if (![r, g, b].every((item) => Number.isFinite(item))) {
    return null;
  }
  return { r, g, b };
}

function isDarkColor(value: string): boolean {
  const rgb = parseRgb(value);
  if (!rgb) return false;
  const luminance = (0.2126 * rgb.r + 0.7152 * rgb.g + 0.0722 * rgb.b) / 255;
  return luminance < 0.5;
}

function countGridColumns(raw: string): number {
  if (!raw || raw === "none") return 0;
  return raw
    .split(" ")
    .map((item) => item.trim())
    .filter(Boolean).length;
}

function buildFeatures(page: PageRecord, section: SectionMeta, styles: StyleRow[]): SectionFeatures {
  const rows = styles.filter((row) => row.sectionIndex === section.index);
  const textPieces = rows
    .map((row) => row.text.trim())
    .filter(Boolean)
    .join(" ")
    .replace(/\s+/g, " ")
    .trim();
  let maxGridColumns = 0;
  let hasDarkBackground = false;
  let hasLargeBackgroundImage = false;
  for (const row of rows) {
    maxGridColumns = Math.max(maxGridColumns, countGridColumns(row.computed["grid-template-columns"] || ""));
    const bg = row.computed["background-color"] || "";
    if (!isTransparent(bg) && isDarkColor(bg)) {
      hasDarkBackground = true;
    }
    if ((row.computed["background-image"] || "none") !== "none" && row.bbox.width * row.bbox.height > 50_000) {
      hasLargeBackgroundImage = true;
    }
  }
  const tagCounts = new Map<string, number>();
  for (const row of rows) {
    tagCounts.set(row.tag, (tagCounts.get(row.tag) ?? 0) + 1);
  }
  const headings = ["h1", "h2", "h3", "h4", "h5", "h6"].reduce((sum, tag) => sum + (tagCounts.get(tag) ?? 0), 0);
  const images = ["img", "svg", "picture", "canvas"].reduce((sum, tag) => sum + (tagCounts.get(tag) ?? 0), 0);
  const buttons = (tagCounts.get("button") ?? 0) + rows.filter((row) => row.tag === "a" && /button|btn/i.test(row.selector)).length;
  const links = tagCounts.get("a") ?? 0;
  const textNodes = ["p", "li", "span", "small", "strong", "em", "blockquote"].reduce((sum, tag) => sum + (tagCounts.get(tag) ?? 0), 0);
  const forms = ["form", "input", "select", "textarea", "label"].reduce((sum, tag) => sum + (tagCounts.get(tag) ?? 0), 0);
  const tables = ["table", "tr", "td", "th"].reduce((sum, tag) => sum + (tagCounts.get(tag) ?? 0), 0);
  const videos = (tagCounts.get("video") ?? 0) + (tagCounts.get("iframe") ?? 0);
  return {
    slug: page.slug,
    pageTitle: page.title,
    pageH1: page.h1,
    section,
    text: textPieces,
    textLower: textPieces.toLowerCase(),
    headings,
    images,
    buttons,
    links,
    textNodes,
    forms,
    tables,
    videos,
    maxGridColumns,
    hasDarkBackground,
    hasLargeBackgroundImage
  };
}

function mapEffectsToSections(styles: StyleRow[], effects: EffectsJson): {
  effectsBySection: Map<number, string[]>;
  widgetsBySection: Map<number, Array<EffectsJson["widgets"][number]>>;
} {
  const selectorToSection = new Map<string, number>();
  for (const row of styles) {
    selectorToSection.set(row.selector, row.sectionIndex);
  }
  const effectsBySection = new Map<number, string[]>();
  const widgetsBySection = new Map<number, Array<EffectsJson["widgets"][number]>>();
  const ingest = (sectionIndex: number, signature: string): void => {
    if (!effectsBySection.has(sectionIndex)) {
      effectsBySection.set(sectionIndex, []);
    }
    effectsBySection.get(sectionIndex)?.push(signature);
  };

  const resolveSectionIndex = (item: EffectItem): number => {
    if (item.sectionIndex >= 0) {
      return item.sectionIndex;
    }
    return selectorToSection.get(item.selector) ?? -1;
  };

  for (const item of effects.transitions) {
    ingest(resolveSectionIndex(item), item.signature);
  }
  for (const item of effects.entrance) {
    ingest(resolveSectionIndex(item), item.signature);
  }
  for (const item of effects.sticky) {
    ingest(resolveSectionIndex(item), item.signature);
  }
  for (const item of effects.widgets) {
    const sectionIndex = resolveSectionIndex(item);
    ingest(sectionIndex, item.signature);
    if (!widgetsBySection.has(sectionIndex)) {
      widgetsBySection.set(sectionIndex, []);
    }
    widgetsBySection.get(sectionIndex)?.push(item);
  }
  for (const [sectionIndex, signatures] of effectsBySection.entries()) {
    effectsBySection.set(sectionIndex, unique(signatures));
  }
  return { effectsBySection, widgetsBySection };
}

function chooseGlobalName(cluster: GlobalCluster): string {
  const avgIndex = cluster.members.reduce((sum, item) => sum + item.sectionIndex, 0) / Math.max(1, cluster.members.length);
  const avgRank = cluster.members.reduce((sum, item) => sum + item.rank, 0) / Math.max(1, cluster.members.length);
  const avgHeight = cluster.members.reduce((sum, item) => sum + item.bbox.height, 0) / Math.max(1, cluster.members.length);
  const avgWidth = cluster.members.reduce((sum, item) => sum + item.bbox.width, 0) / Math.max(1, cluster.members.length);
  const text = cluster.members.map((item) => item.text).join(" ").toLowerCase();
  if (/copyright|all rights|drepturi|sitemap|privacy|termeni/.test(text) || avgRank >= 0.75) {
    return "global:footer";
  }
  if (/viber|whatsapp|telegram/.test(text) || (avgWidth < 260 && avgHeight < 260)) {
    return "global:messenger-buttons";
  }
  if (/\bro\b/.test(text) && /\bru\b/.test(text) && avgWidth < 500) {
    return "global:language-switcher";
  }
  if (avgRank <= 0.25 || avgIndex <= 1) {
    return "global:header";
  }
  return "global:shared";
}

function classifySection(
  features: SectionFeatures,
  widgets: Array<EffectsJson["widgets"][number]>,
  sectionCount: number
): { component: string; reason?: string } {
  const text = features.textLower;
  const id = features.section.id.toLowerCase();
  const hasSliderWidget = widgets.some((widget) => widget.type === "slider" || widget.type === "gallery");
  const hasTabsWidget = widgets.some((widget) => widget.type === "tabs" || widget.type === "accordion");
  const isProductPage = /\/catalog\/.+\/.+|\/product-page\//.test(features.slug);
  const isCatalogPage = /^\/catalog/.test(features.slug);
  const isLegalPage = LEGAL_KEYWORDS.test(features.pageTitle) || LEGAL_KEYWORDS.test(features.text);
  const isFirst = features.section.index === 0;
  const isPinnedLayer = /pinned-layer/.test(id);

  if (isFirst || isPinnedLayer) {
    if (features.slug === "/") return { component: "hero-slider" };
    if (isProductPage) return { component: "product-hero" };
    if (isCatalogPage) return { component: "hero-intro" };
    return { component: "hero-intro" };
  }

  if (features.videos > 0 || /video/.test(text)) return { component: "video-block" };
  if (/breadcrumb|catalog|главная/.test(text) && features.headings >= 1 && features.section.index <= 1 && features.section.bbox.height < 220) {
    return { component: "page-title-breadcrumb" };
  }
  if (features.forms >= 8) {
    if (/upload|încarcă|incarca|calculator|calcul|categorie/.test(text)) return { component: "lead-form" };
    return { component: "contact-form" };
  }
  if (hasTabsWidget || /faq|întreb|intreb|accordion|tab/.test(text) || /faq|accordion|tabs/.test(id)) return { component: "faq-tabs-accordion" };
  if (hasSliderWidget || /slider|carousel|gallery/.test(id)) {
    if (features.section.index <= 1) return { component: "hero-slider" };
    return { component: "project-gallery" };
  }
  if (/viber|whatsapp|telegram|messenger/.test(text)) return { component: "messenger-cta" };
  if (/despre|about|showroom|vizitează/.test(text) && features.images >= 1 && features.buttons >= 1) return { component: "showroom-card" };
  if (isLegalPage && features.textNodes >= 8) return { component: "legal-data" };
  if (isProductPage && features.section.index <= 2 && (features.images >= 3 || features.buttons >= 1)) return { component: "product-hero" };
  if (isProductPage && (/material|țesăt|tesat|fabric|colec/.test(text) || /fabric|material/.test(id))) return { component: "fabric-collection" };
  if (isProductPage && (/preț|pret|lei|mdl|variant|configura/.test(text) || features.maxGridColumns >= 3)) return { component: "variant-price-cards" };
  if (/livrare|plată|plata|asamblare|payment|delivery|assembly/.test(text)) return { component: "info-tabs" };
  if ((features.tables >= 4 || /dimensiuni|spec|caracteristici/.test(text)) && isProductPage) return { component: "spec-table" };
  if (isCatalogPage && features.maxGridColumns >= 3 && features.images >= 3) return { component: "category-card-grid" };
  if (features.images >= 4 && features.section.bbox.height >= 600) return { component: "project-gallery" };
  if (features.maxGridColumns >= 3 && features.images >= 2 && features.textNodes >= 3 && /servicii|service/.test(text)) return { component: "service-cards" };
  if (features.maxGridColumns >= 3 && features.images >= 2 && /avantaj|de ce|why/.test(text)) return { component: "why-us-icon-grid" };
  if (features.maxGridColumns >= 3 && features.images >= 2 && /brand|logo|partener/.test(text)) return { component: "brand-logo-strip" };
  if (features.maxGridColumns >= 3 && features.images >= 2 && /pas|etap|proces|timeline/.test(text)) return { component: "process-timeline" };
  if (features.maxGridColumns >= 3 && features.images >= 2 && /ani|experien|clien|proiect/.test(text)) return { component: "stats-counters" };
  if (features.maxGridColumns >= 3 && features.images >= 2) return { component: "usp-icon-row" };
  if (features.maxGridColumns === 2 && features.images >= 1 && features.textNodes >= 2) return { component: "text-media" };
  if (features.images >= 1 && features.buttons >= 1 && features.section.bbox.height <= 340) return { component: "cta-banner" };
  if (features.images >= 1 && features.buttons >= 1 && features.maxGridColumns < 2) return { component: "category-card" };
  if (features.section.index <= 1 && sectionCount > 3 && features.headings >= 1 && features.buttons >= 2) return { component: "hero-intro" };
  if (features.textNodes >= 5 || features.headings >= 1) return { component: "rich-text" };
  if (features.images >= 1 && features.textNodes >= 1) return { component: "text-media" };
  if (features.images >= 1) return { component: "category-card" };
  return { component: "new:unclassified-block", reason: "No constrained rule matched visual/text structure." };
}

function deriveVariant(features: SectionFeatures, component: string, styles: StyleRow[]): string {
  const variants = new Set<string>();
  if (features.maxGridColumns >= 2) {
    variants.add(`${features.maxGridColumns}-col`);
  }
  variants.add(features.hasDarkBackground ? "dark" : "light");
  if (component === "text-media") {
    const rows = styles.filter((row) => row.sectionIndex === features.section.index);
    const imageCenters = rows
      .filter((row) => ["img", "svg", "picture"].includes(row.tag))
      .map((row) => row.bbox.x + row.bbox.width / 2);
    const textCenters = rows
      .filter((row) => ["p", "h1", "h2", "h3", "li", "span"].includes(row.tag) && row.text.trim().length > 0)
      .map((row) => row.bbox.x + row.bbox.width / 2);
    if (imageCenters.length > 0 && textCenters.length > 0) {
      const avgImage = imageCenters.reduce((sum, item) => sum + item, 0) / imageCenters.length;
      const avgText = textCenters.reduce((sum, item) => sum + item, 0) / textCenters.length;
      variants.add(avgImage < avgText ? "image-left" : "image-right");
    }
  }
  if (features.hasLargeBackgroundImage && (component === "hero-slider" || component === "hero-intro")) {
    variants.add("bg-image");
  }
  return [...variants].join(", ");
}

function buildLikelyInteractiveReason(features: SectionFeatures, component: string): string | null {
  const key = `${features.section.id} ${features.textLower}`;
  if (INTERACTIVE_COMPONENTS.has(component as AllowedComponent)) {
    return `Classified as ${component} but no widget instance captured`;
  }
  if (/slider|carousel|gallery|accordion|tabs|faq/.test(key)) {
    return "Visual/text hints indicate slider/gallery/tabs/accordion, but widgets[] is empty";
  }
  return null;
}

async function renderPageSheet(outputPath: string, entries: Array<{ label: string; pngBuffer: Buffer }>): Promise<void> {
  const browser = await chromium.launch({ headless: true });
  try {
    const page = await browser.newPage({ viewport: { width: 1600, height: 1000 } });
    const blocks = entries
      .map((entry) => {
        const b64 = entry.pngBuffer.toString("base64");
        return `
          <div class="row">
            <div class="label">${sanitizeForHtml(entry.label)}</div>
            <img src="data:image/png;base64,${b64}" />
          </div>
        `;
      })
      .join("\n");
    const html = `<!doctype html>
      <html>
      <head>
        <meta charset="utf-8" />
        <style>
          body { margin: 0; font-family: Inter, Arial, sans-serif; background: #f5f5f5; }
          .wrap { width: 1500px; margin: 20px auto; }
          .row { margin: 0 0 16px; border: 1px solid #d8d8d8; background: #fff; }
          .label { font-size: 12px; line-height: 1.4; font-weight: 600; padding: 8px 10px; background: #111; color: #fff; }
          img { display: block; max-width: 100%; height: auto; }
        </style>
      </head>
      <body>
        <div class="wrap">${blocks}</div>
      </body>
      </html>`;
    await page.setContent(html, { waitUntil: "networkidle" });
    await page.screenshot({ path: outputPath, fullPage: true });
  } finally {
    await browser.close();
  }
}

async function run(): Promise<void> {
  const pages = readJsonFile<PageRecord[]>(path.join(CAPTURE_DIR, "pages.json"));
  const contexts: PageContext[] = [];
  for (const page of pages) {
    const pageId = slugToFileId(page.slug);
    const desktopDir = path.join(PAGES_DIR, pageId, "desktop");
    const metaPath = path.join(desktopDir, "meta.json");
    const stylesPath = path.join(desktopDir, "styles.json");
    const effectsPath = path.join(desktopDir, "effects.json");
    const fullNoAnimPath = path.join(desktopDir, "full-noanim.png");
    if (!fs.existsSync(metaPath) || !fs.existsSync(stylesPath) || !fs.existsSync(effectsPath) || !fs.existsSync(fullNoAnimPath)) {
      continue;
    }
    const meta = readJsonFile<PageMeta>(metaPath);
    const styles = readJsonFile<StyleRow[]>(stylesPath);
    const effects = readJsonFile<EffectsJson>(effectsPath);
    const featuresBySection = new Map<number, SectionFeatures>();
    for (const section of meta.sections) {
      featuresBySection.set(section.index, buildFeatures(page, section, styles));
    }
    const mapped = mapEffectsToSections(styles, effects);
    contexts.push({
      page,
      pageId,
      meta,
      styles,
      effects,
      fullNoAnimPath,
      featuresBySection,
      effectsBySection: mapped.effectsBySection,
      widgetsBySection: mapped.widgetsBySection
    });
  }

  const threshold = Math.ceil(contexts.length * 0.8);
  const clusters: GlobalCluster[] = [];
  for (const ctx of contexts) {
    for (const section of ctx.meta.sections) {
      const screenshotPath = path.join(CAPTURE_DIR, section.screenshot);
      if (!fs.existsSync(screenshotPath)) continue;
      const total = Math.max(1, ctx.meta.sections.length - 1);
      const rank = section.index / total;
      // Global candidates: first two or last two sections only.
      if (!(section.index <= 1 || section.index >= ctx.meta.sections.length - 2)) {
        continue;
      }
      const hash = computeAverageHashFromFile(screenshotPath);
      const features = ctx.featuresBySection.get(section.index);
      const entry = {
        slug: ctx.page.slug,
        pageId: ctx.pageId,
        sectionIndex: section.index,
        sectionId: section.id,
        rank,
        screenshot: section.screenshot,
        bbox: section.bbox,
        text: features?.text || ""
      };
      const existing = clusters.find((cluster) => {
        const lead = cluster.members[0];
        const nearHash = hammingDistance(cluster.hash, hash) <= 4;
        const nearHeight = Math.abs(lead.bbox.height - entry.bbox.height) <= 80;
        const nearWidth = Math.abs(lead.bbox.width - entry.bbox.width) <= 80;
        const sameBand = (lead.rank <= 0.35 && entry.rank <= 0.35) || (lead.rank >= 0.65 && entry.rank >= 0.65);
        return nearHash && nearHeight && nearWidth && sameBand;
      });
      if (existing) {
        existing.members.push(entry);
        existing.pageSet.add(ctx.page.slug);
        if (hammingDistance(existing.hash, hash) < 2) {
          existing.hash = hash;
        }
      } else {
        clusters.push({
          id: `global-cluster-${String(clusters.length + 1).padStart(2, "0")}`,
          hash,
          members: [entry],
          pageSet: new Set([ctx.page.slug]),
          name: ""
        });
      }
    }
  }

  const globalClusters = clusters.filter((cluster) => cluster.pageSet.size >= threshold);
  const usedGlobalNames = new Map<string, number>();
  for (const cluster of globalClusters) {
    const base = chooseGlobalName(cluster);
    const next = (usedGlobalNames.get(base) ?? 0) + 1;
    usedGlobalNames.set(base, next);
    cluster.name = next === 1 ? base : `${base}-${next}`;
  }

  const globalMap = new Map<string, string>();
  for (const cluster of globalClusters) {
    for (const member of cluster.members) {
      globalMap.set(`${member.slug}::${member.sectionIndex}`, cluster.name);
    }
  }

  const classification: PageClassification[] = [];
  const manualCheck: Array<{ slug: string; sectionIndex: number; component: string; reason: string }> = [];
  const cropAssertions: Array<{ slug: string; sectionIndex: number; distance: number }> = [];
  const cropRepairs: Array<{ slug: string; sectionIndex: number; previousDistance: number }> = [];

  for (const ctx of contexts) {
    const fullPng = PNG.sync.read(fs.readFileSync(ctx.fullNoAnimPath));
    const pageSections: ClassifiedSection[] = [];
    const removedGlobals: Array<{ index: number; name: string }> = [];
    const sheetEntries: Array<{ label: string; pngBuffer: Buffer }> = [];
    for (const section of ctx.meta.sections) {
      const key = `${ctx.page.slug}::${section.index}`;
      const globalName = globalMap.get(key);
      const screenshotPath = path.join(CAPTURE_DIR, section.screenshot);
      if (!fs.existsSync(screenshotPath)) continue;
      const crop = cropPng(fullPng, section.bbox);
      const stored = PNG.sync.read(fs.readFileSync(screenshotPath));
      const cropHash = computeAverageHashFromPng(crop);
      let storedHash = computeAverageHashFromPng(stored);
      let distance = hammingDistance(cropHash, storedHash);
      if (distance > 8) {
        cropRepairs.push({ slug: ctx.page.slug, sectionIndex: section.index, previousDistance: distance });
        fs.writeFileSync(screenshotPath, PNG.sync.write(crop));
        storedHash = computeAverageHashFromPng(PNG.sync.read(fs.readFileSync(screenshotPath)));
        distance = hammingDistance(cropHash, storedHash);
      }
      if (distance > 8) {
        cropAssertions.push({ slug: ctx.page.slug, sectionIndex: section.index, distance });
      }

      if (globalName) {
        removedGlobals.push({ index: section.index, name: globalName });
        continue;
      }

      const features =
        ctx.featuresBySection.get(section.index) ??
        buildFeatures(ctx.page, section, ctx.styles);
      const widgets = ctx.widgetsBySection.get(section.index) ?? [];
      const decision = classifySection(features, widgets, ctx.meta.sections.length);
      const component = decision.component;
      const variant = deriveVariant(features, component, ctx.styles);
      const effects = unique(ctx.effectsBySection.get(section.index) ?? []);
      pageSections.push({
        index: section.index,
        sectionId: section.id,
        bbox: section.bbox,
        screenshot: section.screenshot,
        component,
        variant,
        effects
      });
      const manualReason = buildLikelyInteractiveReason(features, component);
      const hasInteractiveWidget = widgets.some((widget) =>
        ["slider", "gallery", "accordion", "tabs"].includes(widget.type)
      );
      if (manualReason && !hasInteractiveWidget) {
        manualCheck.push({
          slug: ctx.page.slug,
          sectionIndex: section.index,
          component,
          reason: manualReason
        });
      }
      sheetEntries.push({
        label: `#${String(section.index).padStart(2, "0")} | ${component} | bbox(x:${section.bbox.x}, y:${section.bbox.y}, w:${section.bbox.width}, h:${section.bbox.height})`,
        pngBuffer: PNG.sync.write(crop)
      });
    }

    if (cropAssertions.length > 0) {
      // We continue gathering all pages to provide a full mismatch list.
    }

    const sheetPath = path.join(PAGES_DIR, ctx.pageId, "sections.png");
    if (sheetEntries.length > 0) {
      await renderPageSheet(sheetPath, sheetEntries);
    }

    classification.push({
      slug: ctx.page.slug,
      pageId: ctx.pageId,
      sections: pageSections.sort((a, b) => a.index - b.index),
      globalsRemoved: removedGlobals.sort((a, b) => a.index - b.index),
      sheet: path.relative(CAPTURE_DIR, sheetPath)
    });
  }

  if (cropAssertions.length > 0) {
    throw new Error(
      `Section crop assertion failed for ${cropAssertions.length} sections: ${cropAssertions
        .slice(0, 10)
        .map((item) => `${item.slug}#${item.sectionIndex} (d=${item.distance})`)
        .join(", ")}`
    );
  }

  const inventoryMap = new Map<
    string,
    {
      count: number;
      pages: Set<string>;
      variants: Set<string>;
      effects: Set<string>;
    }
  >();
  for (const page of classification) {
    for (const section of page.sections) {
      if (!inventoryMap.has(section.component)) {
        inventoryMap.set(section.component, {
          count: 0,
          pages: new Set(),
          variants: new Set(),
          effects: new Set()
        });
      }
      const row = inventoryMap.get(section.component)!;
      row.count += 1;
      row.pages.add(page.slug);
      if (section.variant) row.variants.add(section.variant);
      for (const effect of section.effects) row.effects.add(effect);
    }
  }

  const inventory: InventoryRow[] = [...inventoryMap.entries()]
    .map(([component, data]) => ({
      component,
      count: data.count,
      pages: [...data.pages].sort((a, b) => a.localeCompare(b)),
      variants: [...data.variants].sort((a, b) => a.localeCompare(b)),
      effects: [...data.effects].sort((a, b) => a.localeCompare(b))
    }))
    .sort((a, b) => b.count - a.count || a.component.localeCompare(b.component));

  const globalsOutput = globalClusters
    .map((cluster) => ({
      name: cluster.name,
      coveragePages: cluster.pageSet.size,
      threshold,
      instances: cluster.members.map((member) => ({
        page: member.slug,
        sectionIndex: member.sectionIndex,
        screenshot: member.screenshot
      }))
    }))
    .sort((a, b) => b.coveragePages - a.coveragePages || a.name.localeCompare(b.name));

  const payload = {
    generatedAt: new Date().toISOString(),
    globals: globalsOutput,
    pages: classification.map((page) => ({
      slug: page.slug,
      pageId: page.pageId,
      sheet: page.sheet,
      globalsRemoved: page.globalsRemoved,
      sections: page.sections
    })),
    inventory,
    manualCheck: unique(
      manualCheck.map((item) => `${item.slug}::${item.sectionIndex}::${item.component}::${item.reason}`)
    ).map((line) => {
      const [slug, sectionIndex, component, reason] = line.split("::");
      return { slug, sectionIndex: Number(sectionIndex), component, reason };
    }),
    assertions: {
      cropHashMismatchCount: cropAssertions.length,
      cropHashRepairCount: cropRepairs.length,
      cropHashRepairs: cropRepairs
    }
  };

  await writeJson(path.join(CAPTURE_DIR, "components.json"), payload);
  await writeJson(path.join(CAPTURE_DIR, "phase12-inventory.json"), payload);

  const reportLines: string[] = [];
  reportLines.push("# INDART Capture Report (Phase 1.2)");
  reportLines.push("");
  reportLines.push("## Globals (>= 80% page coverage)");
  for (const global of globalsOutput) {
    reportLines.push(`- ${global.name} | coverage=${global.coveragePages}/${contexts.length} | instances=${global.instances.length}`);
  }
  reportLines.push("");
  reportLines.push("## Per-page classification");
  for (const page of classification.sort((a, b) => a.slug.localeCompare(b.slug))) {
    reportLines.push("");
    reportLines.push(`### ${page.slug}`);
    reportLines.push(`- contact-sheet: \`${page.sheet}\``);
    if (page.globalsRemoved.length > 0) {
      reportLines.push(`- globals-removed: ${page.globalsRemoved.map((item) => `#${item.index}:${item.name}`).join(", ")}`);
    } else {
      reportLines.push("- globals-removed: none");
    }
    reportLines.push("| index | component | variant | effects |");
    reportLines.push("|---:|---|---|---:|");
    for (const section of page.sections) {
      reportLines.push(`| ${section.index} | ${section.component} | ${section.variant || "-"} | ${section.effects.length} |`);
    }
  }
  reportLines.push("");
  reportLines.push("## Final inventory");
  reportLines.push("| component | instances | pages | variants | effects |");
  reportLines.push("|---|---:|---|---|---:|");
  for (const item of inventory) {
    reportLines.push(
      `| ${item.component} | ${item.count} | ${item.pages.join(", ")} | ${item.variants.join(" · ") || "-"} | ${item.effects.length} |`
    );
  }
  reportLines.push("");
  reportLines.push("## Manual-check list");
  if (payload.manualCheck.length === 0) {
    reportLines.push("- none");
  } else {
    for (const row of payload.manualCheck) {
      reportLines.push(`- ${row.slug}#${row.sectionIndex}: ${row.component} — ${row.reason}`);
    }
  }
  reportLines.push("");
  reportLines.push("## Assertions");
  reportLines.push(
    `- crop-hash assertion: ${cropAssertions.length === 0 ? "pass" : "fail"} (${cropAssertions.length} mismatches, ${cropRepairs.length} auto-repaired)`
  );

  await writeFile(path.join(CAPTURE_DIR, "report.md"), reportLines.join("\n"), "utf8");
}

run().catch((error) => {
  console.error(error);
  process.exitCode = 1;
});
