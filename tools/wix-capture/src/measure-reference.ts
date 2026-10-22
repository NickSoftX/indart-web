import fs from "node:fs";
import path from "node:path";
import { fileURLToPath } from "node:url";
import { chromium } from "playwright";
import { PNG } from "pngjs";
import { ensureDir, parseArgs, writeJson } from "./utils.js";

type Box = { x: number; y: number; width: number; height: number };
type TextRow = { key: string; text: string; bbox: Box; fontSize: number };
type ImageRow = { key: string; source: string; bbox: Box };

type Extracted = {
  pageHeight: number;
  texts: TextRow[];
  images: ImageRow[];
};

type HeaderOverlapCheck = {
  viewportWidth: number;
  overlaps: string[];
};

type PromoCardCheck = {
  viewportWidth: number;
  expectedSubtitleVisible: boolean;
  cardCount: number;
  missingTitleCount: number;
  missingKickerCount: number;
  badSubtitleVisibilityCount: number;
  pass: boolean;
};

type ProductStructureSnapshot = {
  tabs: { fontSize: number; lineHeight: number; height: number } | null;
  specRows: Array<{ borderBottomWidth: number; ddX: number }>;
  breadcrumb: {
    items: Array<{ label: string; x: number; y: number; current: boolean }>;
    currentX: number;
    currentY: number;
    currentRowIndex: number;
    rowCount: number;
  } | null;
};

type ProductStructureDiff = {
  enabled: boolean;
  pass: boolean;
  checks: {
    tabs: boolean;
    specBorders: boolean;
    specSecondColumnX: boolean;
    breadcrumbDesktopX: boolean;
    breadcrumbMobileWrap: boolean;
    breadcrumbMobileCurrentX: boolean;
    breadcrumbMobileCurrentXY: boolean;
  };
  source: ProductStructureSnapshot | null;
  target: ProductStructureSnapshot | null;
};

const TOOL_ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), "..");
const PROJECT_ROOT = path.resolve(TOOL_ROOT, "..", "..");
const CAPTURE_DIR = path.join(PROJECT_ROOT, "capture");
const OUTPUT_ROOT = path.join(CAPTURE_DIR, "reference-measure");

const VIEWPORTS: Record<string, { width: number; height: number; isMobile?: boolean }> = {
  "1440": { width: 1440, height: 900 },
  "1200": { width: 1200, height: 900 },
  "1199": { width: 1199, height: 900 },
  "1100": { width: 1100, height: 900 },
  "1040": { width: 1040, height: 900 },
  "1001": { width: 1001, height: 900 },
  "875": { width: 875, height: 900 },
  "390": { width: 390, height: 844, isMobile: true },
};

function normalizeText(value: string): string {
  return value.replace(/\u00a0/g, " ").replace(/\s+/g, " ").trim().toLowerCase();
}

function basenameFromUrl(url: string): string {
  try {
    let basename = path.basename(new URL(url).pathname);
    basename = basename.replace(/\.(png|jpe?g)\.(png|jpe?g)\.(avif|webp)$/i, ".$1");
    basename = basename.replace(/\.(png|jpe?g)\.(avif|webp)$/i, ".$1");
    basename = basename.replace(/\.(png|jpe?g|webp)\.\1$/i, ".$1");
    return basename;
  } catch {
    let basename = path.basename(url);
    basename = basename.replace(/\.(png|jpe?g)\.(png|jpe?g)\.(avif|webp)$/i, ".$1");
    basename = basename.replace(/\.(png|jpe?g)\.(avif|webp)$/i, ".$1");
    basename = basename.replace(/\.(png|jpe?g|webp)\.\1$/i, ".$1");
    return basename;
  }
}

function pairByKey<T>(source: T[], target: T[], keyOf: (value: T) => string, yOf: (value: T) => number) {
  const sourceByKey = new Map<string, T[]>();
  const targetByKey = new Map<string, T[]>();
  for (const item of source) {
    const key = keyOf(item);
    sourceByKey.set(key, [...(sourceByKey.get(key) ?? []), item]);
  }
  for (const item of target) {
    const key = keyOf(item);
    targetByKey.set(key, [...(targetByKey.get(key) ?? []), item]);
  }

  const pairs: Array<{ source: T; target: T }> = [];
  const unmatchedSource: T[] = [];
  const unmatchedTarget: T[] = [];
  const keys = new Set([...sourceByKey.keys(), ...targetByKey.keys()]);

  for (const key of keys) {
    const left = (sourceByKey.get(key) ?? []).sort((a, b) => yOf(a) - yOf(b));
    const right = (targetByKey.get(key) ?? []).sort((a, b) => yOf(a) - yOf(b));
    const count = Math.min(left.length, right.length);
    for (let i = 0; i < count; i += 1) {
      pairs.push({ source: left[i], target: right[i] });
    }
    if (left.length > count) {
      unmatchedSource.push(...left.slice(count));
    }
    if (right.length > count) {
      unmatchedTarget.push(...right.slice(count));
    }
  }

  return { pairs, unmatchedSource, unmatchedTarget };
}

function composeSideBySide(leftPath: string, rightPath: string, outPath: string): void {
  const left = PNG.sync.read(fs.readFileSync(leftPath));
  const right = PNG.sync.read(fs.readFileSync(rightPath));
  const width = left.width + right.width;
  const height = Math.max(left.height, right.height);
  const out = new PNG({ width, height, colorType: 6 });
  PNG.bitblt(left, out, 0, 0, left.width, left.height, 0, 0);
  PNG.bitblt(right, out, 0, 0, right.width, right.height, left.width, 0);
  fs.writeFileSync(outPath, PNG.sync.write(out));
}

async function prepPageForExtraction(page: import("playwright").Page): Promise<void> {
  await page.evaluate(async () => {
    if ("fonts" in document) {
      await (document as Document & { fonts: FontFaceSet }).fonts.ready;
    }
  });
  await page.evaluate(async () => {
    const sleep = (ms: number) => new Promise<void>((resolve) => setTimeout(resolve, ms));
    const doc = document.documentElement;
    const maxY = Math.max(doc.scrollHeight - window.innerHeight, 0);
    const steps = Math.max(1, Math.ceil(maxY / Math.max(250, Math.floor(window.innerHeight * 0.7))));
    for (let i = 0; i <= steps; i += 1) {
      const y = Math.round((maxY * i) / steps);
      window.scrollTo(0, y);
      await sleep(80);
    }
    const images = Array.from(document.querySelectorAll<HTMLImageElement>("img"));
    await Promise.all(images.map((img) => {
      if (img.complete && img.naturalWidth > 0) {
        return Promise.resolve();
      }
      return new Promise<void>((resolve) => {
        const done = () => resolve();
        img.addEventListener("load", done, { once: true });
        img.addEventListener("error", done, { once: true });
        setTimeout(done, 2000);
      });
    }));
    window.scrollTo(0, 0);
    await sleep(120);
  });
}

async function extractPage(page: import("playwright").Page): Promise<Extracted> {
  return page.evaluate(() => {
    const visible = (element: Element): boolean => {
      let current: Element | null = element;
      let opacity = 1;
      while (current) {
        const cs = window.getComputedStyle(current);
        if (cs.display === "none" || cs.visibility === "hidden") {
          return false;
        }
        opacity *= Number.parseFloat(cs.opacity || "1");
        current = current.parentElement;
      }
      return opacity > 0.02;
    };

    const texts: TextRow[] = [];
    const seenTexts = new Set<string>();
    const walker = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT);
    while (walker.nextNode()) {
      const node = walker.currentNode as Text;
      const normalized = (node.textContent || "").replace(/\u00a0/g, " ").replace(/\s+/g, " ").trim().toLowerCase();
      if (normalized.length < 3) {
        continue;
      }
      const parent = node.parentElement;
      if (!parent || !visible(parent)) {
        continue;
      }
      if (parent.closest(".field__label")) {
        continue;
      }
      if (["SCRIPT", "STYLE", "NOSCRIPT", "TEMPLATE"].includes(parent.tagName)) {
        continue;
      }
      const range = document.createRange();
      range.selectNodeContents(node);
      const rect = range.getBoundingClientRect();
      if (rect.width < 2 || rect.height < 2) {
        continue;
      }
      const key = `${normalized}|${Math.round(rect.left + window.scrollX)}|${Math.round(rect.top + window.scrollY)}|${Math.round(rect.width)}|${Math.round(rect.height)}`;
      if (seenTexts.has(key)) {
        continue;
      }
      seenTexts.add(key);
      const cs = window.getComputedStyle(parent);
      texts.push({
        key: normalized,
        text: normalized,
        bbox: {
          x: Math.round(rect.left + window.scrollX),
          y: Math.round(rect.top + window.scrollY),
          width: Math.round(rect.width),
          height: Math.round(rect.height),
        },
        fontSize: Number.parseFloat(cs.fontSize || "0"),
      });
    }

    const images: ImageRow[] = [];
    const seenImages = new Set<string>();
    for (const img of Array.from(document.querySelectorAll<HTMLImageElement>("img"))) {
      if (!visible(img)) {
        continue;
      }
      const rect = img.getBoundingClientRect();
      if (rect.width < 2 || rect.height < 2) {
        continue;
      }
      const src = img.currentSrc || img.src || "";
      if (!src) {
        continue;
      }
      const key = `${src}|${Math.round(rect.left + window.scrollX)}|${Math.round(rect.top + window.scrollY)}|${Math.round(rect.width)}|${Math.round(rect.height)}`;
      if (seenImages.has(key)) {
        continue;
      }
      seenImages.add(key);
      images.push({
        key: "",
        source: src,
        bbox: {
          x: Math.round(rect.left + window.scrollX),
          y: Math.round(rect.top + window.scrollY),
          width: Math.round(rect.width),
          height: Math.round(rect.height),
        },
      });
    }

    return {
      pageHeight: Math.round(document.documentElement.scrollHeight),
      texts,
      images,
    };
  });
}

async function extractHeaderOverlapCheck(page: import("playwright").Page): Promise<HeaderOverlapCheck> {
  return page.evaluate(() => {
    const intersect = (a: DOMRect, b: DOMRect): boolean => {
      return !(a.right <= b.left || b.right <= a.left || a.bottom <= b.top || b.bottom <= a.top);
    };
    const overlaps: string[] = [];
    const pickRect = (selector: string): DOMRect | null => {
      const element = document.querySelector(selector);
      if (!element) {
        return null;
      }
      return element.getBoundingClientRect();
    };

    const logo = pickRect(".hdr-logo");
    const phone = pickRect(".hdr-phone");
    const nav = pickRect(".hdr-nav");
    const actions = pickRect(".hdr-actions");
    const areas = [
      ["logo", logo],
      ["phone", phone],
      ["nav", nav],
      ["actions", actions],
    ] as const;
    for (let i = 0; i < areas.length; i += 1) {
      for (let j = i + 1; j < areas.length; j += 1) {
        const [leftName, leftRect] = areas[i];
        const [rightName, rightRect] = areas[j];
        if (leftRect && rightRect && intersect(leftRect, rightRect)) {
          overlaps.push(`${leftName}-${rightName}`);
        }
      }
    }

    const navLinks = Array.from(document.querySelectorAll<HTMLElement>(".hdr-nav > ul > li > a"));
    for (let i = 0; i < navLinks.length - 1; i += 1) {
      const current = navLinks[i];
      const next = navLinks[i + 1];
      const currentRect = current.getBoundingClientRect();
      const nextRect = next.getBoundingClientRect();
      if (intersect(currentRect, nextRect)) {
        const leftLabel = (current.textContent || "").trim();
        const rightLabel = (next.textContent || "").trim();
        overlaps.push(`navitem:${leftLabel}|${rightLabel}`);
      }
    }

    return {
      viewportWidth: window.innerWidth,
      overlaps,
    };
  });
}

async function extractPromoCardCheck(page: import("playwright").Page): Promise<PromoCardCheck> {
  return page.evaluate(() => {
    const isVisibleWithText = (element: Element | null): boolean => {
      if (!element) {
        return false;
      }
      const text = (element.textContent || "").replace(/\s+/g, " ").trim();
      if (text === "") {
        return false;
      }
      const cs = window.getComputedStyle(element);
      const rect = element.getBoundingClientRect();
      return cs.display !== "none" &&
        cs.visibility !== "hidden" &&
        Number.parseFloat(cs.opacity || "1") > 0 &&
        rect.width > 0 &&
        rect.height > 0;
    };

    const expectedSubtitleVisible = window.innerWidth >= 1001;
    const cards = Array.from(document.querySelectorAll("section.promo[data-component='image-card-pair'] .card"));
    let missingTitleCount = 0;
    let missingKickerCount = 0;
    let badSubtitleVisibilityCount = 0;
    for (const card of cards) {
      const title = card.querySelector(".card__title");
      const kicker = card.querySelector(".card__kicker");
      const subtitle = card.querySelector(".card__sub");
      if (!isVisibleWithText(title)) {
        missingTitleCount += 1;
      }
      if (!isVisibleWithText(kicker)) {
        missingKickerCount += 1;
      }
      const subtitleVisible = isVisibleWithText(subtitle);
      if (subtitleVisible !== expectedSubtitleVisible) {
        badSubtitleVisibilityCount += 1;
      }
    }

    return {
      viewportWidth: window.innerWidth,
      expectedSubtitleVisible,
      cardCount: cards.length,
      missingTitleCount,
      missingKickerCount,
      badSubtitleVisibilityCount,
      pass: cards.length > 0 &&
        missingTitleCount === 0 &&
        missingKickerCount === 0 &&
        badSubtitleVisibilityCount === 0,
    };
  });
}

async function extractProductStructureSnapshot(page: import("playwright").Page): Promise<ProductStructureSnapshot | null> {
  return page.evaluate(() => {
    if (!document.querySelector(".node--type-product")) {
      return null;
    }

    const tabsElement = document.querySelector<HTMLElement>(".tabs__tab");
    const tabs = tabsElement ? (() => {
      const style = window.getComputedStyle(tabsElement);
      return {
        fontSize: Number.parseFloat(style.fontSize || "0"),
        lineHeight: Number.parseFloat(style.lineHeight || "0"),
        height: Number.parseFloat(style.height || "0"),
      };
    })() : null;

    const specRows = Array.from(document.querySelectorAll<HTMLElement>(".spec .spec__row")).map((row) => {
      const rowStyle = window.getComputedStyle(row);
      const dd = row.querySelector<HTMLElement>("dd");
      const ddRect = dd?.getBoundingClientRect();
      return {
        borderBottomWidth: Number.parseFloat(rowStyle.borderBottomWidth || "0"),
        ddX: ddRect ? Math.round(ddRect.left + window.scrollX) : 0,
      };
    });

    const breadcrumbList = Array.from(document.querySelectorAll<HTMLElement>(".breadcrumb li"));
    const breadcrumb = breadcrumbList.length > 0 ? (() => {
      const items = breadcrumbList.map((item) => {
        const rect = item.getBoundingClientRect();
        return {
          label: (item.textContent || "").replace(/\s+/g, " ").trim(),
          x: Math.round(rect.left + window.scrollX),
          y: Math.round(rect.top + window.scrollY),
          current: !!item.querySelector("[aria-current='page']"),
        };
      });
      const rowTops: number[] = [];
      for (const item of items) {
        const existing = rowTops.find((value) => Math.abs(value - item.y) <= 2);
        if (existing === undefined) {
          rowTops.push(item.y);
        }
      }
      rowTops.sort((a, b) => a - b);
      const current = items.find((item) => item.current);
      const currentRowIndex = current ? rowTops.findIndex((top) => Math.abs(top - current.y) <= 2) : -1;
      return {
        items,
        currentX: current ? current.x : -1,
        currentY: current ? current.y : -1,
        currentRowIndex,
        rowCount: rowTops.length,
      };
    })() : null;

    return {
      tabs,
      specRows,
      breadcrumb,
    };
  });
}

function compareProductStructure(
  source: ProductStructureSnapshot | null,
  target: ProductStructureSnapshot | null,
  viewportWidth: number
): ProductStructureDiff {
  const enabled = source !== null || target !== null;
  const checks = {
    tabs: true,
    specBorders: true,
    specSecondColumnX: true,
    breadcrumbDesktopX: true,
    breadcrumbMobileWrap: true,
    breadcrumbMobileCurrentX: true,
    breadcrumbMobileCurrentXY: true,
  };

  if (!enabled) {
    return { enabled, pass: true, checks, source, target };
  }
  if (!source || !target) {
    return {
      enabled,
      pass: false,
      checks: {
        ...checks,
        tabs: false,
        specBorders: false,
        specSecondColumnX: false,
        breadcrumbDesktopX: false,
        breadcrumbMobileWrap: false,
        breadcrumbMobileCurrentX: false,
        breadcrumbMobileCurrentXY: false,
      },
      source,
      target,
    };
  }

  if (!source.tabs || !target.tabs) {
    checks.tabs = false;
  } else {
    checks.tabs =
      Math.abs(source.tabs.fontSize - target.tabs.fontSize) <= 0.5 &&
      Math.abs(source.tabs.lineHeight - target.tabs.lineHeight) <= 0.5 &&
      Math.abs(source.tabs.height - target.tabs.height) <= 1.0;
  }

  const sourceRows = source.specRows;
  const targetRows = target.specRows;
  if (sourceRows.length === 0 || targetRows.length === 0) {
    checks.specBorders = false;
    checks.specSecondColumnX = false;
  } else {
    const pairCount = Math.min(sourceRows.length, targetRows.length);
    checks.specBorders = Array.from({ length: pairCount }).every((_, index) =>
      Math.abs(sourceRows[index].borderBottomWidth - targetRows[index].borderBottomWidth) <= 0.2
    );
    checks.specSecondColumnX = Array.from({ length: pairCount }).every((_, index) =>
      Math.abs(sourceRows[index].ddX - targetRows[index].ddX) <= 4
    );
  }

  if (!source.breadcrumb || !target.breadcrumb) {
    checks.breadcrumbDesktopX = false;
    checks.breadcrumbMobileWrap = false;
    checks.breadcrumbMobileCurrentX = false;
    checks.breadcrumbMobileCurrentXY = false;
  } else {
    if (viewportWidth >= 1001) {
      const sourceItem = source.breadcrumb.items[2];
      const targetItem = target.breadcrumb.items[2];
      checks.breadcrumbDesktopX = !!sourceItem && !!targetItem && Math.abs(sourceItem.x - targetItem.x) <= 4;
    }
    if (viewportWidth <= 390) {
      checks.breadcrumbMobileWrap =
        source.breadcrumb.rowCount >= 2 &&
        target.breadcrumb.rowCount >= 2 &&
        source.breadcrumb.currentRowIndex > 0 &&
        target.breadcrumb.currentRowIndex > 0;
      checks.breadcrumbMobileCurrentX =
        Math.abs(source.breadcrumb.currentX - target.breadcrumb.currentX) <= 4;
      checks.breadcrumbMobileCurrentXY =
        Math.abs(source.breadcrumb.currentX - target.breadcrumb.currentX) <= 4 &&
        Math.abs(source.breadcrumb.currentY - target.breadcrumb.currentY) <= 4;
    }
  }

  const pass = Object.values(checks).every(Boolean);
  return {
    enabled,
    pass,
    checks,
    source,
    target,
  };
}

async function run(): Promise<void> {
  const args = parseArgs(process.argv.slice(2));
  const viewportArg = String(args.viewport || "1440");
  const target = String(args.target || "https://indart-site.ddev.site/");
  const sourceArg = String(args.source || path.join(PROJECT_ROOT, "capture/reference/indart-home-reference.html"));
  const viewport = VIEWPORTS[viewportArg];
  if (!viewport) {
    throw new Error(`Unknown viewport "${viewportArg}". Use one of ${Object.keys(VIEWPORTS).join(", ")}.`);
  }

  const outDir = path.join(OUTPUT_ROOT, viewportArg);
  await ensureDir(outDir);
  const sourceUrl = sourceArg.startsWith("http") || sourceArg.startsWith("file://")
    ? sourceArg
    : `file://${sourceArg}`;

  const browser = await chromium.launch({ headless: true });
  try {
    const sourceContext = await browser.newContext({
      viewport: { width: viewport.width, height: viewport.height },
      deviceScaleFactor: 1,
      isMobile: viewport.isMobile ?? false,
      locale: "ro-RO",
    });
    const sourcePage = await sourceContext.newPage();
    await sourcePage.goto(sourceUrl, { waitUntil: "domcontentloaded", timeout: 90000 });
    await sourcePage.waitForLoadState("networkidle", { timeout: 8000 }).catch(() => undefined);
    await prepPageForExtraction(sourcePage);
    const sourceShot = path.join(outDir, "source-full.png");
    await sourcePage.screenshot({ path: sourceShot, fullPage: true });
    const sourceData = await extractPage(sourcePage);
    const sourceProductStructure = await extractProductStructureSnapshot(sourcePage);
    await sourceContext.close();

    const targetContext = await browser.newContext({
      viewport: { width: viewport.width, height: viewport.height },
      deviceScaleFactor: 1,
      isMobile: viewport.isMobile ?? false,
      locale: "ro-RO",
    });
    const targetPage = await targetContext.newPage();
    await targetPage.goto(target, { waitUntil: "domcontentloaded", timeout: 90000 });
    await targetPage.waitForLoadState("networkidle", { timeout: 8000 }).catch(() => undefined);
    await prepPageForExtraction(targetPage);
    const targetShot = path.join(outDir, "target-full.png");
    await targetPage.screenshot({ path: targetShot, fullPage: true });
    const targetData = await extractPage(targetPage);
    const targetProductStructure = await extractProductStructureSnapshot(targetPage);
    const headerOverlap = await extractHeaderOverlapCheck(targetPage);
    const promoCardCheck = await extractPromoCardCheck(targetPage);
    const productStructure = compareProductStructure(sourceProductStructure, targetProductStructure, viewport.width);
    await targetContext.close();

    composeSideBySide(sourceShot, targetShot, path.join(outDir, "side-by-side.png"));

    sourceData.images = sourceData.images.map((item) => ({ ...item, key: basenameFromUrl(item.source) }));
    targetData.images = targetData.images.map((item) => ({ ...item, key: basenameFromUrl(item.source) }));

    const textPairs = pairByKey(sourceData.texts, targetData.texts, (item) => item.key, (item) => item.bbox.y);
    const imagePairs = pairByKey(sourceData.images, targetData.images, (item) => item.key, (item) => item.bbox.y);

    const textRows = textPairs.pairs.map(({ source, target }) => ({
      key: source.key,
      source: source.bbox,
      target: target.bbox,
      delta: {
        x: target.bbox.x - source.bbox.x,
        y: target.bbox.y - source.bbox.y,
        w: target.bbox.width - source.bbox.width,
        h: target.bbox.height - source.bbox.height,
        fontSize: Number((target.fontSize - source.fontSize).toFixed(3)),
      },
    }));

    const imageRows = imagePairs.pairs.map(({ source, target }) => ({
      key: source.key,
      source: source.bbox,
      target: target.bbox,
      delta: {
        x: target.bbox.x - source.bbox.x,
        y: target.bbox.y - source.bbox.y,
        w: target.bbox.width - source.bbox.width,
        h: target.bbox.height - source.bbox.height,
      },
    }));

    const maxTextDelta = textRows.reduce(
      (max, row) => ({
        x: Math.max(max.x, Math.abs(row.delta.x)),
        y: Math.max(max.y, Math.abs(row.delta.y)),
        w: Math.max(max.w, Math.abs(row.delta.w)),
        h: Math.max(max.h, Math.abs(row.delta.h)),
        fontSize: Math.max(max.fontSize, Math.abs(row.delta.fontSize)),
      }),
      { x: 0, y: 0, w: 0, h: 0, fontSize: 0 }
    );
    const maxImageDelta = imageRows.reduce(
      (max, row) => ({
        x: Math.max(max.x, Math.abs(row.delta.x)),
        y: Math.max(max.y, Math.abs(row.delta.y)),
        w: Math.max(max.w, Math.abs(row.delta.w)),
        h: Math.max(max.h, Math.abs(row.delta.h)),
      }),
      { x: 0, y: 0, w: 0, h: 0 }
    );

    const pageHeightDelta = targetData.pageHeight - sourceData.pageHeight;
    const enforceHeaderOverlap = viewport.width >= 1001 && viewport.width <= 1199;
    const pass =
      Math.abs(pageHeightDelta) <= 4 &&
      maxTextDelta.x <= 4 &&
      maxTextDelta.y <= 4 &&
      maxTextDelta.w <= 4 &&
      maxTextDelta.h <= 4 &&
      maxTextDelta.fontSize <= 4 &&
      (!enforceHeaderOverlap || headerOverlap.overlaps.length === 0) &&
      promoCardCheck.pass &&
      productStructure.pass &&
      textPairs.unmatchedSource.length === 0 &&
      textPairs.unmatchedTarget.length === 0;

    const result = {
      viewport: viewportArg,
      sourceUrl,
      targetUrl: target,
      pageHeight: {
        source: sourceData.pageHeight,
        target: targetData.pageHeight,
        delta: pageHeightDelta,
      },
      counts: {
        sourceTexts: sourceData.texts.length,
        targetTexts: targetData.texts.length,
        sourceImages: sourceData.images.length,
        targetImages: targetData.images.length,
      },
      maxDelta: {
        text: maxTextDelta,
        image: maxImageDelta,
      },
      headerOverlap,
      promoCardCheck,
      productStructure,
      unmatched: {
        textSource: textPairs.unmatchedSource.map((item) => item.text),
        textTarget: textPairs.unmatchedTarget.map((item) => item.text),
        imageSource: imagePairs.unmatchedSource.map((item) => item.key),
        imageTarget: imagePairs.unmatchedTarget.map((item) => item.key),
      },
      textRows,
      imageRows,
      pass,
      output: {
        sourceScreenshot: path.relative(CAPTURE_DIR, sourceShot),
        targetScreenshot: path.relative(CAPTURE_DIR, targetShot),
        sideBySide: path.relative(CAPTURE_DIR, path.join(outDir, "side-by-side.png")),
      },
    };

    await writeJson(path.join(outDir, "result.json"), result);
    console.log(JSON.stringify({
      viewport: viewportArg,
      pass,
      pageHeightDelta,
      maxTextDelta,
      maxImageDelta,
      output: path.relative(CAPTURE_DIR, path.join(outDir, "result.json")),
    }, null, 2));
  } finally {
    await browser.close();
  }
}

run().catch((error) => {
  console.error(error);
  process.exitCode = 1;
});
