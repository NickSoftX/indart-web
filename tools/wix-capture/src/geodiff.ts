import fs from "node:fs";
import path from "node:path";
import { fileURLToPath } from "node:url";
import { chromium, type Page } from "playwright";
import { PNG } from "pngjs";
import { SOURCE_BASE_URL, SOURCE_PREFIX, type ViewportPreset } from "./config.js";
import { hideWixBanner, markAndGetSections, navigateWithRetries, runPageHygiene } from "./playwright-helpers.js";
import { ensureDir, normalizeSlug, parseArgs, writeJson } from "./utils.js";

type Box = { x: number; y: number; width: number; height: number };

type TextElement = {
  type: "text";
  selector: string;
  sectionIndex: number;
  text: string;
  normalized: string;
  bbox: Box;
  styles: {
    fontFamily: string;
    fontSize: number;
    fontWeight: string;
    lineHeight: string;
    letterSpacing: string;
    color: string;
    textTransform: string;
  };
};

type ImageElement = {
  type: "image";
  selector: string;
  sectionIndex: number;
  source: string;
  mediaId: string;
  filename: string;
  bbox: Box;
  styles: {
    objectFit: string;
    objectPosition: string;
  };
};

type SectionData = {
  index: number;
  id: string;
  height: number;
  bbox: Box;
  screenshot: string;
  texts: TextElement[];
  images: ImageElement[];
};

type PageData = {
  url: string;
  viewport: string;
  fullScreenshot: string;
  sections: SectionData[];
};

const TOOL_ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), "..");
const PROJECT_ROOT = path.resolve(TOOL_ROOT, "..", "..");
const CAPTURE_DIR = path.join(PROJECT_ROOT, "capture");
const GEO_DIFF_DIR = path.join(CAPTURE_DIR, "geodiff");

const VIEWPORTS: ViewportPreset[] = [
  { name: "mobile", width: 390, height: 844, deviceScaleFactor: 2, isMobile: true },
  { name: "bp-535", width: 535, height: 900 },
  { name: "bp-875", width: 875, height: 900 },
  { name: "bp-1300", width: 1300, height: 900 },
  { name: "desktop", width: 1440, height: 900 },
];

function normalizeText(value: string): string {
  return value.replace(/\s+/g, " ").replace(/\u00a0/g, " ").trim();
}

function extractMediaId(url: string): string {
  try {
    const pathname = new URL(url).pathname;
    const media = pathname.match(/\/media\/([^/]+)/i)?.[1];
    if (media) {
      return media;
    }
    const base = path.basename(pathname);
    return base || url;
  } catch {
    return url;
  }
}

function extractFilename(url: string): string {
  try {
    return path.basename(new URL(url).pathname) || url;
  } catch {
    return path.basename(url);
  }
}

function buildUrl(base: string, slug: string): string {
  const normalizedBase = base.endsWith("/") ? base.slice(0, -1) : base;
  const suffix = slug === "/" ? "" : slug;
  return `${normalizedBase}${suffix}`;
}

function sectionScreenshotName(index: number, id: string): string {
  const safe = id.replace(/[^a-zA-Z0-9_-]/g, "_");
  return `${String(index + 1).padStart(2, "0")}-${safe}.png`;
}

async function stabilizeWixPage(page: Page): Promise<void> {
  await hideWixBanner(page);
  await runPageHygiene(page);
  await hideWixBanner(page);
  await page.waitForTimeout(280);
}

async function capturePageData(page: Page, url: string, viewport: ViewportPreset, outDir: string, wixMode: boolean, label: "source" | "target"): Promise<PageData> {
  await page.setViewportSize({ width: viewport.width, height: viewport.height });
  await navigateWithRetries(page, url, { waitForNetworkIdle: false });
  await page.waitForLoadState("networkidle", { timeout: 8000 }).catch(() => undefined);
  if (wixMode) {
    await stabilizeWixPage(page);
  } else {
    await runPageHygiene(page);
  }
  await page.evaluate(async () => {
    const seekSeconds = 2.0;
    for (const video of Array.from(document.querySelectorAll<HTMLVideoElement>("video"))) {
      try {
        if (video.readyState < 2) {
          await new Promise<void>((resolve) => {
            const done = () => resolve();
            video.addEventListener("loadeddata", done, { once: true });
            setTimeout(done, 1200);
          });
        }
        const duration = Number.isFinite(video.duration) ? video.duration : null;
        const target = Math.max(0.2, duration ? Math.min(seekSeconds, Math.max(0.2, duration - 0.25)) : seekSeconds);
        video.currentTime = target;
        await new Promise<void>((resolve) => {
          const done = () => resolve();
          video.addEventListener("seeked", done, { once: true });
          setTimeout(done, 1200);
        });
        video.pause();
      } catch {
        // Ignore seek/pause failures.
      }
    }
  });

  const sections = await markAndGetSections(page);
  const sectionsDir = path.join(outDir, `${label}-sections`);
  await ensureDir(sectionsDir);

  const fullScreenshot = path.join(outDir, `${label}-full.png`);
  await page.screenshot({ path: fullScreenshot, fullPage: true });

  const sectionScreenshots = new Map<number, string>();
  for (const section of sections) {
    const sectionPath = path.join(sectionsDir, sectionScreenshotName(section.index, section.id));
    await page
      .locator(`[data-capture-section-index="${section.index}"]`)
      .first()
      .screenshot({ path: sectionPath })
      .catch(async () => {
        await page.screenshot({
          path: sectionPath,
          clip: {
            x: Math.max(0, section.bbox.x),
            y: Math.max(0, section.bbox.y),
            width: Math.max(1, section.bbox.width),
            height: Math.max(1, section.bbox.height),
          },
        });
      });
    sectionScreenshots.set(section.index, sectionPath);
  }

  const extracted = await page.evaluate(() => {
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

    const sectionsOut: Array<{
      index: number;
      id: string;
      height: number;
      bbox: Box;
      texts: TextElement[];
      images: ImageElement[];
    }> = [];

    const sections = Array.from(document.querySelectorAll<HTMLElement>("[data-capture-section-index]"));
    for (const section of sections) {
      const index = Number.parseInt(section.getAttribute("data-capture-section-index") || "-1", 10);
      if (Number.isNaN(index) || index < 0) {
        continue;
      }
      const sectionRect = section.getBoundingClientRect();
      const sectionAbs = {
        x: Math.round(sectionRect.left + window.scrollX),
        y: Math.round(sectionRect.top + window.scrollY),
        width: Math.round(sectionRect.width),
        height: Math.round(sectionRect.height),
      };

      const texts: TextElement[] = [];
      const walker = document.createTreeWalker(section, NodeFilter.SHOW_TEXT);
      const seenText = new Set<string>();
      while (walker.nextNode()) {
        const textNode = walker.currentNode as Text;
        const raw = textNode.textContent || "";
        const text = raw.replace(/\s+/g, " ").replace(/\u00a0/g, " ").trim();
        if (text.length < 2 || text === "​") {
          continue;
        }
        const parent = textNode.parentElement;
        if (!parent || !visible(parent)) {
          continue;
        }
        const range = document.createRange();
        range.selectNodeContents(textNode);
        const rect = range.getBoundingClientRect();
        if (rect.width < 2 || rect.height < 2) {
          continue;
        }
        if (rect.bottom <= 0 || rect.right <= 0 || rect.top >= window.innerHeight || rect.left >= window.innerWidth) {
          continue;
        }
        const normalized = text.replace(/\s+/g, " ").trim();
        const key = `${normalized}|${Math.round(rect.left)}|${Math.round(rect.top)}|${Math.round(rect.width)}`;
        if (seenText.has(key)) {
          continue;
        }
        seenText.add(key);
        const cs = window.getComputedStyle(parent);
        texts.push({
          type: "text",
          selector: selectorOf(parent),
          sectionIndex: index,
          text,
          normalized,
          bbox: {
            x: Math.round(rect.left - sectionRect.left),
            y: Math.round(rect.top - sectionRect.top),
            width: Math.round(rect.width),
            height: Math.round(rect.height),
          },
          styles: {
            fontFamily: cs.fontFamily,
            fontSize: Number.parseFloat(cs.fontSize || "0"),
            fontWeight: cs.fontWeight || "",
            lineHeight: cs.lineHeight || "",
            letterSpacing: cs.letterSpacing || "",
            color: cs.color || "",
            textTransform: cs.textTransform || "",
          },
        });
      }

      const images: ImageElement[] = [];
      const seenImages = new Set<string>();
      for (const img of Array.from(section.querySelectorAll<HTMLImageElement>("img"))) {
        const rect = img.getBoundingClientRect();
        if (rect.width < 2 || rect.height < 2) {
          continue;
        }
        if (!visible(img)) {
          continue;
        }
        const src = img.currentSrc || img.src || "";
        if (!src) {
          continue;
        }
        const cs = window.getComputedStyle(img);
        const key = `${src}|${Math.round(rect.left)}|${Math.round(rect.top)}|${Math.round(rect.width)}|${Math.round(rect.height)}`;
        if (seenImages.has(key)) {
          continue;
        }
        seenImages.add(key);
        images.push({
          type: "image",
          selector: selectorOf(img),
          sectionIndex: index,
          source: src,
          mediaId: "",
          filename: "",
          bbox: {
            x: Math.round(rect.left - sectionRect.left),
            y: Math.round(rect.top - sectionRect.top),
            width: Math.round(rect.width),
            height: Math.round(rect.height),
          },
          styles: {
            objectFit: cs.objectFit || "",
            objectPosition: cs.objectPosition || "",
          },
        });
      }

      for (const element of Array.from(section.querySelectorAll<HTMLElement>("*"))) {
        const cs = window.getComputedStyle(element);
        const bg = cs.backgroundImage || "";
        if (bg === "none") {
          continue;
        }
        const match = bg.match(/url\((['"]?)(.*?)\1\)/);
        if (!match?.[2]) {
          continue;
        }
        const rect = element.getBoundingClientRect();
        if (rect.width < 2 || rect.height < 2 || !visible(element)) {
          continue;
        }
        const src = match[2];
        const key = `${src}|${Math.round(rect.left)}|${Math.round(rect.top)}|${Math.round(rect.width)}|${Math.round(rect.height)}`;
        if (seenImages.has(key)) {
          continue;
        }
        seenImages.add(key);
        images.push({
          type: "image",
          selector: selectorOf(element),
          sectionIndex: index,
          source: src,
          mediaId: "",
          filename: "",
          bbox: {
            x: Math.round(rect.left - sectionRect.left),
            y: Math.round(rect.top - sectionRect.top),
            width: Math.round(rect.width),
            height: Math.round(rect.height),
          },
          styles: {
            objectFit: cs.objectFit || "",
            objectPosition: cs.objectPosition || "",
          },
        });
      }

      sectionsOut.push({
        index,
        id: section.id || `section-${index + 1}`,
        height: Math.round(sectionRect.height),
        bbox: sectionAbs,
        texts,
        images,
      });
    }
    return sectionsOut;
  });

  const normalizedSections: SectionData[] = extracted.map((section) => ({
    ...section,
    texts: section.texts.map((item) => ({ ...item })),
    images: section.images.map((item) => ({
      ...item,
      mediaId: extractMediaId(item.source),
      filename: extractFilename(item.source),
    })),
    screenshot: path.relative(CAPTURE_DIR, sectionScreenshots.get(section.index) ?? ""),
  }));

  return {
    url,
    viewport: viewport.name,
    fullScreenshot: path.relative(CAPTURE_DIR, fullScreenshot),
    sections: normalizedSections,
  };
}

function normalizeColor(value: string): string {
  return value.replace(/\s+/g, "").toLowerCase();
}

function normalizeFontFamily(value: string): string {
  return value.replace(/["']/g, "").replace(/\s+/g, "").toLowerCase();
}

function toNumber(value: string): number {
  const parsed = Number.parseFloat(value);
  return Number.isFinite(parsed) ? parsed : 0;
}

function composeSideBySide(leftPath: string, rightPath: string, outPath: string): void {
  const left = PNG.sync.read(fs.readFileSync(leftPath));
  const right = PNG.sync.read(fs.readFileSync(rightPath));
  const width = left.width + right.width;
  const height = Math.max(left.height, right.height);
  const canvas = new PNG({ width, height, colorType: 6 });
  PNG.bitblt(left, canvas, 0, 0, left.width, left.height, 0, 0);
  PNG.bitblt(right, canvas, 0, 0, right.width, right.height, left.width, 0);
  fs.writeFileSync(outPath, PNG.sync.write(canvas));
}

function pairByKey<T>(source: T[], target: T[], keyOf: (value: T) => string, yOf: (value: T) => number): { pairs: Array<{ source: T; target: T }>; unmatchedSource: T[]; unmatchedTarget: T[] } {
  const sourceByKey = new Map<string, T[]>();
  const targetByKey = new Map<string, T[]>();
  for (const item of source) {
    const key = keyOf(item);
    const arr = sourceByKey.get(key) ?? [];
    arr.push(item);
    sourceByKey.set(key, arr);
  }
  for (const item of target) {
    const key = keyOf(item);
    const arr = targetByKey.get(key) ?? [];
    arr.push(item);
    targetByKey.set(key, arr);
  }

  const allKeys = new Set([...sourceByKey.keys(), ...targetByKey.keys()]);
  const pairs: Array<{ source: T; target: T }> = [];
  const unmatchedSource: T[] = [];
  const unmatchedTarget: T[] = [];

  for (const key of allKeys) {
    const left = (sourceByKey.get(key) ?? []).sort((a, b) => yOf(a) - yOf(b));
    const right = (targetByKey.get(key) ?? []).sort((a, b) => yOf(a) - yOf(b));
    const comparable = Math.min(left.length, right.length);
    for (let i = 0; i < comparable; i += 1) {
      pairs.push({ source: left[i], target: right[i] });
    }
    if (left.length > comparable) {
      unmatchedSource.push(...left.slice(comparable));
    }
    if (right.length > comparable) {
      unmatchedTarget.push(...right.slice(comparable));
    }
  }

  return { pairs, unmatchedSource, unmatchedTarget };
}

function run(): Promise<void> {
  return (async () => {
    const args = parseArgs(process.argv.slice(2));
    const slug = normalizeSlug(typeof args.page === "string" ? args.page : "/");
    const viewportName = typeof args.viewport === "string" ? args.viewport : "desktop";
    const targetBase = typeof args.target === "string" ? args.target : "https://indart-site.ddev.site";
    const sectionFilter = typeof args.section === "string" ? Number.parseInt(args.section, 10) : null;

    const viewport = VIEWPORTS.find((item) => item.name === viewportName);
    if (!viewport) {
      throw new Error(`Unknown viewport "${viewportName}".`);
    }

    const slugId = slug === "/" ? "home" : slug.replace(/[^a-zA-Z0-9_-]/g, "_");
    const outDir = path.join(GEO_DIFF_DIR, slugId, viewportName);
    await ensureDir(outDir);

    const sourceUrl = buildUrl(`${SOURCE_BASE_URL}${SOURCE_PREFIX}`, slug);
    const targetUrl = buildUrl(targetBase, slug);

    const browser = await chromium.launch({ headless: true });
    let sourceData: PageData;
    let targetData: PageData;
    try {
      const sourceContext = await browser.newContext({
        viewport: { width: viewport.width, height: viewport.height },
        deviceScaleFactor: viewport.deviceScaleFactor ?? 1,
        isMobile: viewport.isMobile ?? false,
      });
      const sourcePage = await sourceContext.newPage();
      sourceData = await capturePageData(sourcePage, sourceUrl, viewport, outDir, true, "source");
      await sourceContext.close();

      const targetContext = await browser.newContext({
        viewport: { width: viewport.width, height: viewport.height },
        deviceScaleFactor: viewport.deviceScaleFactor ?? 1,
        isMobile: viewport.isMobile ?? false,
      });
      const targetPage = await targetContext.newPage();
      targetData = await capturePageData(targetPage, targetUrl, viewport, outDir, false, "target");
      await targetContext.close();
    } finally {
      await browser.close();
    }

    composeSideBySide(
      path.join(CAPTURE_DIR, sourceData.fullScreenshot),
      path.join(CAPTURE_DIR, targetData.fullScreenshot),
      path.join(outDir, "full-side-by-side.png")
    );

    const sectionResults: Array<Record<string, unknown>> = [];
    const comparable = Math.min(sourceData.sections.length, targetData.sections.length);
    for (let i = 0; i < comparable; i += 1) {
      if (sectionFilter !== null && i !== sectionFilter) {
        continue;
      }
      const sourceSection = sourceData.sections[i];
      const targetSection = targetData.sections[i];
      const heightDelta = targetSection.height - sourceSection.height;

      const textPairs = pairByKey(
        sourceSection.texts,
        targetSection.texts,
        (value) => normalizeText(value.normalized),
        (value) => value.bbox.y
      );
      const imagePairs = pairByKey(
        sourceSection.images,
        targetSection.images,
        (value) => value.mediaId || value.filename,
        (value) => value.bbox.y
      );

      const textDiffs = textPairs.pairs.map(({ source, target }) => {
        const dx = target.bbox.x - source.bbox.x;
        const dy = target.bbox.y - source.bbox.y;
        const dw = target.bbox.width - source.bbox.width;
        const dh = target.bbox.height - source.bbox.height;
        const fontSizeDelta = Number((target.styles.fontSize - source.styles.fontSize).toFixed(3));
        const styleDiffs: string[] = [];
        if (normalizeFontFamily(target.styles.fontFamily) !== normalizeFontFamily(source.styles.fontFamily)) {
          styleDiffs.push("font-family");
        }
        if (source.styles.fontWeight !== target.styles.fontWeight) {
          styleDiffs.push("font-weight");
        }
        if (source.styles.lineHeight !== target.styles.lineHeight) {
          styleDiffs.push("line-height");
        }
        if (source.styles.letterSpacing !== target.styles.letterSpacing) {
          styleDiffs.push("letter-spacing");
        }
        if (normalizeColor(source.styles.color) !== normalizeColor(target.styles.color)) {
          styleDiffs.push("color");
        }
        if (source.styles.textTransform !== target.styles.textTransform) {
          styleDiffs.push("text-transform");
        }
        const pass =
          Math.abs(dx) <= 4 &&
          Math.abs(dy) <= 4 &&
          Math.abs(dw) <= 6 &&
          Math.abs(dh) <= 4 &&
          Math.abs(fontSizeDelta) <= 0.5 &&
          styleDiffs.length === 0;

        return {
          key: source.normalized,
          sourceSelector: source.selector,
          targetSelector: target.selector,
          delta: { x: dx, y: dy, w: dw, h: dh, fontSize: fontSizeDelta },
          sourceStyles: source.styles,
          targetStyles: target.styles,
          styleDiffs,
          pass,
        };
      });

      const imageDiffs = imagePairs.pairs.map(({ source, target }) => {
        const dx = target.bbox.x - source.bbox.x;
        const dy = target.bbox.y - source.bbox.y;
        const dw = target.bbox.width - source.bbox.width;
        const dh = target.bbox.height - source.bbox.height;
        const styleDiffs: string[] = [];
        if (source.styles.objectPosition !== target.styles.objectPosition) {
          styleDiffs.push("object-position");
        }
        if (source.styles.objectFit !== target.styles.objectFit) {
          styleDiffs.push("object-fit");
        }
        const pass = Math.abs(dx) <= 4 && Math.abs(dy) <= 4 && Math.abs(dw) <= 4 && Math.abs(dh) <= 4 && styleDiffs.length === 0;
        return {
          key: source.mediaId || source.filename,
          sourceSelector: source.selector,
          targetSelector: target.selector,
          delta: { x: dx, y: dy, w: dw, h: dh },
          sourceStyles: source.styles,
          targetStyles: target.styles,
          styleDiffs,
          pass,
        };
      });

      const sectionPass =
        Math.abs(heightDelta) <= 4 &&
        textDiffs.every((item) => item.pass) &&
        imageDiffs.every((item) => item.pass) &&
        textPairs.unmatchedSource.length === 0 &&
        textPairs.unmatchedTarget.length === 0 &&
        imagePairs.unmatchedSource.length === 0 &&
        imagePairs.unmatchedTarget.length === 0;

      const sourceSectionShot = path.join(CAPTURE_DIR, sourceSection.screenshot);
      const targetSectionShot = path.join(CAPTURE_DIR, targetSection.screenshot);
      const sideBySideSection = path.join(outDir, `section-${String(i + 1).padStart(2, "0")}-side-by-side.png`);
      if (fs.existsSync(sourceSectionShot) && fs.existsSync(targetSectionShot)) {
        composeSideBySide(sourceSectionShot, targetSectionShot, sideBySideSection);
      }

      sectionResults.push({
        index: i,
        idSource: sourceSection.id,
        idTarget: targetSection.id,
        pass: sectionPass,
        height: {
          source: sourceSection.height,
          target: targetSection.height,
          delta: heightDelta,
          pass: Math.abs(heightDelta) <= 4,
        },
        text: {
          matched: textDiffs.length,
          unmatchedSource: textPairs.unmatchedSource.map((item) => ({ text: item.normalized, selector: item.selector, bbox: item.bbox })),
          unmatchedTarget: textPairs.unmatchedTarget.map((item) => ({ text: item.normalized, selector: item.selector, bbox: item.bbox })),
          rows: textDiffs,
        },
        images: {
          matched: imageDiffs.length,
          unmatchedSource: imagePairs.unmatchedSource.map((item) => ({ key: item.mediaId || item.filename, source: item.source, selector: item.selector, bbox: item.bbox })),
          unmatchedTarget: imagePairs.unmatchedTarget.map((item) => ({ key: item.mediaId || item.filename, source: item.source, selector: item.selector, bbox: item.bbox })),
          rows: imageDiffs,
        },
        sideBySide: path.relative(CAPTURE_DIR, sideBySideSection),
        sourceSectionScreenshot: sourceSection.screenshot,
        targetSectionScreenshot: targetSection.screenshot,
      });
    }

    const output = {
      page: slug,
      viewport: viewport.name,
      sourceUrl,
      targetUrl,
      sectionFilter,
      sourceFull: sourceData.fullScreenshot,
      targetFull: targetData.fullScreenshot,
      fullSideBySide: path.relative(CAPTURE_DIR, path.join(outDir, "full-side-by-side.png")),
      sourceSectionCount: sourceData.sections.length,
      targetSectionCount: targetData.sections.length,
      comparableSections: comparable,
      sections: sectionResults,
      pass: sectionResults.every((item) => Boolean(item.pass)),
    };

    await writeJson(path.join(outDir, "result.json"), output);
    const summaryLines = [
      `GeoDiff complete`,
      `page=${slug}`,
      `viewport=${viewport.name}`,
      `source=${sourceUrl}`,
      `target=${targetUrl}`,
      `sectionsCompared=${sectionResults.length}`,
      `pass=${output.pass}`,
      ...sectionResults.map((item) => `section ${item.index}: pass=${item.pass} heightDelta=${(item.height as { delta: number }).delta}`),
    ];
    fs.writeFileSync(path.join(outDir, "summary.txt"), summaryLines.join("\n"), "utf8");

    console.log(
      JSON.stringify(
        {
          page: slug,
          viewport: viewport.name,
          sourceUrl,
          targetUrl,
          pass: output.pass,
          sectionsCompared: sectionResults.length,
          result: path.relative(CAPTURE_DIR, path.join(outDir, "result.json")),
        },
        null,
        2
      )
    );
  })();
}

run().catch((error) => {
  console.error(error);
  process.exitCode = 1;
});
