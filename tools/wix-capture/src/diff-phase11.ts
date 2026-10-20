import path from "node:path";
import fs from "node:fs";
import { copyFile, readFile, writeFile } from "node:fs/promises";
import { fileURLToPath } from "node:url";
import { chromium, type Page } from "playwright";
import pixelmatch from "pixelmatch";
import { PNG } from "pngjs";
import { SOURCE_BASE_URL, SOURCE_PREFIX, type ViewportPreset } from "./config.js";
import { ensureDir, normalizeSlug, parseArgs, readJson, slugToFileId, writeJson } from "./utils.js";
import { hideWixBanner, injectNoAnimationCss, markAndGetSections, navigateWithRetries, runPageHygiene } from "./playwright-helpers.js";

const TOOL_ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), "..");
const PROJECT_ROOT = path.resolve(TOOL_ROOT, "..", "..");
const CAPTURE_DIR = path.join(PROJECT_ROOT, "capture");
const PAGES_DIR = path.join(CAPTURE_DIR, "pages");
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

type BaselineMeta = {
  banner?: { height?: number };
  sections: Array<{ index: number; screenshot: string }>;
};

function buildTargetUrl(baseUrl: string, slug: string): string {
  const base = baseUrl.endsWith("/") ? baseUrl.slice(0, -1) : baseUrl;
  const suffix = slug === "/" ? "" : slug;
  if (base.includes(SOURCE_PREFIX)) {
    return `${base}${suffix}`;
  }
  return `${base}${suffix}`;
}

function readPng(filePath: string): PNG {
  return PNG.sync.read(fs.readFileSync(filePath));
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

async function collectMaskRects(page: Page, selectors: string[]): Promise<Array<{ x: number; y: number; width: number; height: number }>> {
  if (selectors.length === 0) {
    return [];
  }
  return page.evaluate((rawSelectors) => {
    const masks: Array<{ x: number; y: number; width: number; height: number }> = [];
    for (const selector of rawSelectors) {
      for (const element of Array.from(document.querySelectorAll<HTMLElement>(selector))) {
        const rect = element.getBoundingClientRect();
        if (rect.width <= 0 || rect.height <= 0) {
          continue;
        }
        masks.push({
          x: Math.max(0, Math.round(rect.left + window.scrollX)),
          y: Math.max(0, Math.round(rect.top + window.scrollY)),
          width: Math.round(rect.width),
          height: Math.round(rect.height)
        });
      }
    }
    return masks;
  }, selectors);
}

function comparePngWithMasks(
  baselinePath: string,
  targetPath: string,
  diffPath: string,
  masks: Array<{ x: number; y: number; width: number; height: number }>,
  maskBottomHeight: number = 0
): { mismatchPercent: number; mismatchedPixels: number; width: number; height: number } {
  const baseline = readPng(baselinePath);
  const target = readPng(targetPath);
  const width = Math.min(baseline.width, target.width);
  const height = Math.min(baseline.height, target.height);

  const left = new PNG({ width, height });
  const right = new PNG({ width, height });
  PNG.bitblt(baseline, left, 0, 0, width, height, 0, 0);
  PNG.bitblt(target, right, 0, 0, width, height, 0, 0);

  const allMasks = [...masks];
  if (maskBottomHeight > 0) {
    allMasks.push({ x: 0, y: Math.max(0, height - maskBottomHeight), width, height: maskBottomHeight });
  }

  for (const mask of allMasks) {
    const startX = Math.max(0, mask.x);
    const startY = Math.max(0, mask.y);
    const endX = Math.min(width, mask.x + mask.width);
    const endY = Math.min(height, mask.y + mask.height);
    for (let y = startY; y < endY; y += 1) {
      for (let x = startX; x < endX; x += 1) {
        const idx = (y * width + x) * 4;
        left.data[idx + 3] = 0;
        right.data[idx + 3] = 0;
      }
    }
  }

  const diff = new PNG({ width, height });
  const mismatchedPixels = pixelmatch(left.data, right.data, diff.data, width, height, {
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

async function run(): Promise<void> {
  const args = parseArgs(process.argv.slice(2));
  const slug = normalizeSlug(typeof args.page === "string" ? args.page : "/");
  const viewportName = typeof args.viewport === "string" ? args.viewport : "desktop";
  const targetBase = typeof args.target === "string" ? args.target : `${SOURCE_BASE_URL}${SOURCE_PREFIX}`;
  const explicitMaskSelector = typeof args["mask-selector"] === "string" ? args["mask-selector"] : "";
  const staticSelectors = explicitMaskSelector
    ? explicitMaskSelector
        .split(",")
        .map((item) => item.trim())
        .filter(Boolean)
    : [];
  if (/indart-site\.ddev\.site/i.test(targetBase)) {
    staticSelectors.push('[data-diff-mask="main"]');
  }

  const viewports = (await readJson<ViewportPreset[]>(path.join(CAPTURE_DIR, "viewports.json"))) ?? [];
  const viewport = viewports.find((item) => item.name === viewportName);
  if (!viewport) {
    throw new Error(`Unknown viewport "${viewportName}" (check capture/viewports.json).`);
  }

  const pageId = slugToFileId(slug);
  const baselineDir = path.join(PAGES_DIR, pageId, viewportName);
  const baselineMeta = await readJson<BaselineMeta>(path.join(baselineDir, "meta.json"));
  if (!baselineMeta) {
    throw new Error(`Missing baseline meta: ${path.join(baselineDir, "meta.json")}`);
  }
  const baselineFull = path.join(baselineDir, "full-noanim.png");
  if (!fs.existsSync(baselineFull)) {
    throw new Error(`Missing baseline full-noanim image: ${baselineFull}`);
  }

  const browser = await chromium.launch({ headless: true });
  const runDir = path.join(DIFF_DIR, pageId, viewportName);
  await ensureDir(runDir);
  await ensureDir(path.join(runDir, "sections"));

  try {
    const context = await browser.newContext({
      viewport: { width: viewport.width, height: viewport.height },
      deviceScaleFactor: viewport.deviceScaleFactor ?? 1,
      isMobile: viewport.isMobile ?? false
    });
    const page = await context.newPage();

    try {
      await page.clock.install({ time: new Date("2026-01-01T10:00:00Z") });
    } catch {
      // Ignore if unsupported by runtime.
    }

    const targetUrl = buildTargetUrl(targetBase, slug);
    await navigateWithRetries(page, targetUrl, { waitForNetworkIdle: false });
    await runPageHygiene(page);
    const dynamic = await stabilizeDynamicContent(page);
    const staticMasks = await collectMaskRects(page, staticSelectors);
    await hideWixBanner(page);
    await injectNoAnimationCss(page);
    await hideWixBanner(page);

    const targetFull = path.join(runDir, "target-full-noanim.png");
    await page.screenshot({ path: targetFull, fullPage: true });

    const sections = await markAndGetSections(page);
    const targetSectionPaths: string[] = [];
    for (const section of sections) {
      const outputPath = path.join(runDir, "sections", `${String(section.index + 1).padStart(2, "0")}.png`);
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
      targetSectionPaths.push(outputPath);
    }

    await context.close();

    const fullDiffPath = path.join(runDir, "full-diff.png");
    const fullResult = comparePngWithMasks(
      baselineFull,
      targetFull,
      fullDiffPath,
      [...dynamic.masks, ...staticMasks],
      baselineMeta.banner?.height ?? 0
    );

    const sectionResults: Array<Record<string, unknown>> = [];
    const comparable = Math.min(baselineMeta.sections.length, targetSectionPaths.length);
    for (let i = 0; i < comparable; i += 1) {
      const baselineSection = path.join(CAPTURE_DIR, baselineMeta.sections[i].screenshot);
      const targetSection = targetSectionPaths[i];
      const sectionDiff = path.join(runDir, "sections", `${String(i + 1).padStart(2, "0")}-diff.png`);
      const result = comparePngWithMasks(baselineSection, targetSection, sectionDiff, dynamic.masks, 0);
      sectionResults.push({
        index: i,
        baseline: path.relative(CAPTURE_DIR, baselineSection),
        target: path.relative(CAPTURE_DIR, targetSection),
        diff: path.relative(CAPTURE_DIR, sectionDiff),
        mismatchPercent: result.mismatchPercent,
        mismatchedPixels: result.mismatchedPixels
      });
    }

    const output = {
      page: slug,
      viewport: viewportName,
      target: targetBase,
      comparableSections: comparable,
      sectionCountBaseline: baselineMeta.sections.length,
      sectionCountTarget: targetSectionPaths.length,
      masksApplied: dynamic.masks.length + staticMasks.length,
      staticMaskSelectors: staticSelectors,
      full: {
        baseline: path.relative(CAPTURE_DIR, baselineFull),
        target: path.relative(CAPTURE_DIR, targetFull),
        diff: path.relative(CAPTURE_DIR, fullDiffPath),
        ...fullResult
      },
      sections: sectionResults
    };
    await writeJson(path.join(runDir, "result.json"), output);
    await copyFile(path.join(runDir, "result.json"), path.join(CAPTURE_DIR, "self-diff.json")).catch(() => undefined);
    await writeFile(
      path.join(runDir, "summary.txt"),
      `Diff complete\npage=${slug}\nviewport=${viewportName}\nfullMismatch=${fullResult.mismatchPercent}%`,
      "utf8"
    );
  } finally {
    await browser.close();
  }
}

run().catch((error) => {
  console.error(error);
  process.exitCode = 1;
});
