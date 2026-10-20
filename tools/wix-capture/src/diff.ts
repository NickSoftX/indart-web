import path from "node:path";
import { copyFile, readFile, writeFile } from "node:fs/promises";
import fs from "node:fs";
import { fileURLToPath } from "node:url";
import { chromium } from "playwright";
import pixelmatch from "pixelmatch";
import { PNG } from "pngjs";
import { BASE_VIEWPORTS, SOURCE_BASE_URL, SOURCE_PREFIX, type ViewportPreset } from "./config.js";
import { ensureDir, normalizeSlug, parseArgs, readJson, slugToAbsoluteUrl, slugToFileId, writeJson } from "./utils.js";
import { hideWixBanner, injectNoAnimationCss, markAndGetSections, navigateWithRetries, runPageHygiene } from "./playwright-helpers.js";

const TOOL_ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), "..");
const PROJECT_ROOT = path.resolve(TOOL_ROOT, "..", "..");
const CAPTURE_DIR = path.join(PROJECT_ROOT, "capture");
const PAGES_DIR = path.join(CAPTURE_DIR, "pages");
const DIFF_DIR = path.join(CAPTURE_DIR, "diff");

type BreakpointsJson = {
  breakpoints: number[];
  dynamicViewports: ViewportPreset[];
};

function buildViewportsFromBreakpoints(breakpoints: number[]): ViewportPreset[] {
  const dynamic: ViewportPreset[] = [];
  for (const breakpoint of breakpoints) {
    dynamic.push({ name: `bp-${breakpoint}-below`, width: Math.max(320, breakpoint - 1), height: 900 });
    dynamic.push({ name: `bp-${breakpoint}-above`, width: Math.min(1600, breakpoint + 1), height: 900 });
  }
  const byName = new Map<string, ViewportPreset>();
  for (const viewport of [...BASE_VIEWPORTS, ...dynamic]) {
    if (!byName.has(viewport.name)) {
      byName.set(viewport.name, viewport);
    }
  }
  return [...byName.values()];
}

function readPng(filePath: string): PNG {
  return PNG.sync.read(fs.readFileSync(filePath));
}

function buildTargetUrl(baseUrl: string, slug: string): string {
  const base = baseUrl.endsWith("/") ? baseUrl.slice(0, -1) : baseUrl;
  const normalizedSlug = slug === "/" ? "" : slug;
  if (base.includes(SOURCE_PREFIX)) {
    const withoutExtraSlash = normalizedSlug ? normalizedSlug : "";
    return `${base}${withoutExtraSlash}`;
  }
  return `${base}${normalizedSlug}`;
}

function compareImages(
  baselinePath: string,
  targetPath: string,
  outPath: string,
  maskBottomHeight: number = 0
): { mismatchPercent: number; mismatchedPixels: number; width: number; height: number } {
  const baseline = readPng(baselinePath);
  const target = readPng(targetPath);
  const width = Math.min(baseline.width, target.width);
  const height = Math.min(baseline.height, target.height);

  const a = new PNG({ width, height });
  const b = new PNG({ width, height });
  PNG.bitblt(baseline, a, 0, 0, width, height, 0, 0);
  PNG.bitblt(target, b, 0, 0, width, height, 0, 0);

  if (maskBottomHeight > 0) {
    const startY = Math.max(0, height - maskBottomHeight);
    for (let y = startY; y < height; y += 1) {
      for (let x = 0; x < width; x += 1) {
        const idx = (width * y + x) * 4;
        a.data[idx + 3] = 0;
        b.data[idx + 3] = 0;
      }
    }
  }

  const diff = new PNG({ width, height });
  const mismatchedPixels = pixelmatch(a.data, b.data, diff.data, width, height, {
    threshold: 0.1,
    alpha: 0.65,
    includeAA: false
  });
  fs.writeFileSync(outPath, PNG.sync.write(diff));
  const mismatchPercent = Number(((mismatchedPixels / (width * height)) * 100).toFixed(4));
  return { mismatchPercent, mismatchedPixels, width, height };
}

async function run(): Promise<void> {
  const args = parseArgs(process.argv.slice(2));
  const slug = normalizeSlug(typeof args.page === "string" ? args.page : "/");
  const viewportName = typeof args.viewport === "string" ? args.viewport : "desktop";
  const targetBase = typeof args.target === "string" ? args.target : `${SOURCE_BASE_URL}${SOURCE_PREFIX}`;
  if (!targetBase) {
    throw new Error("Missing required --target");
  }

  const breakpoints = (await readJson<BreakpointsJson>(path.join(CAPTURE_DIR, "breakpoints.json"))) ?? {
    breakpoints: [],
    dynamicViewports: []
  };
  const viewports = buildViewportsFromBreakpoints(breakpoints.breakpoints);
  const viewport = viewports.find((item) => item.name === viewportName);
  if (!viewport) {
    throw new Error(`Unknown viewport "${viewportName}"`);
  }

  const pageId = slugToFileId(slug);
  const baselineViewportDir = path.join(PAGES_DIR, pageId, viewportName);
  const baselineMetaPath = path.join(baselineViewportDir, "meta.json");
  const baselineMeta = await readJson<{
    banner?: { height?: number };
    sections: Array<{ index: number; screenshot: string }>;
  }>(baselineMetaPath);
  if (!baselineMeta) {
    throw new Error(`Missing baseline metadata at ${baselineMetaPath}. Run capture first.`);
  }

  const runDir = path.join(DIFF_DIR, pageId, viewportName);
  await ensureDir(runDir);
  await ensureDir(path.join(runDir, "sections"));

  const browser = await chromium.launch({ headless: true });
  try {
    const context = await browser.newContext({
      viewport: { width: viewport.width, height: viewport.height },
      deviceScaleFactor: viewport.deviceScaleFactor ?? 1,
      isMobile: viewport.isMobile ?? false,
      locale: "ro-RO"
    });
    const page = await context.newPage();
    const targetUrl = buildTargetUrl(targetBase, slug);

    await navigateWithRetries(page, targetUrl);
    await runPageHygiene(page);
    await hideWixBanner(page);
    await injectNoAnimationCss(page);
    await hideWixBanner(page);

    const targetFull = path.join(runDir, "target-full-noanim.png");
    await page.screenshot({ path: targetFull, fullPage: true });
    const sections = await markAndGetSections(page);
    const targetSectionPaths: string[] = [];
    for (const section of sections) {
      const outPath = path.join(runDir, "sections", `${String(section.index + 1).padStart(2, "0")}.png`);
      await page
        .locator(`[data-capture-section-index="${section.index}"]`)
        .first()
        .screenshot({ path: outPath })
        .catch(async () => {
          await page.screenshot({
            path: outPath,
            clip: {
              x: section.bbox.x,
              y: section.bbox.y,
              width: section.bbox.width,
              height: section.bbox.height
            }
          });
        });
      targetSectionPaths.push(outPath);
    }

    await context.close();

    const baselineFull = path.join(baselineViewportDir, "full-noanim.png");
    const fullDiffPath = path.join(runDir, "full-diff.png");
    const bannerMaskHeight = baselineMeta.banner?.height ?? 0;
    const fullResult = compareImages(baselineFull, targetFull, fullDiffPath, bannerMaskHeight);

    const sectionResults: Array<Record<string, unknown>> = [];
    const comparableCount = Math.min(baselineMeta.sections.length, targetSectionPaths.length);
    for (let index = 0; index < comparableCount; index += 1) {
      const baselineSection = baselineMeta.sections[index];
      const baselineSectionPath = path.join(CAPTURE_DIR, baselineSection.screenshot);
      const targetSectionPath = targetSectionPaths[index];
      const sectionDiffPath = path.join(runDir, "sections", `${String(index + 1).padStart(2, "0")}-diff.png`);
      const result = compareImages(baselineSectionPath, targetSectionPath, sectionDiffPath, 0);
      sectionResults.push({
        index,
        baseline: path.relative(CAPTURE_DIR, baselineSectionPath),
        target: path.relative(CAPTURE_DIR, targetSectionPath),
        diff: path.relative(CAPTURE_DIR, sectionDiffPath),
        mismatchPercent: result.mismatchPercent,
        mismatchedPixels: result.mismatchedPixels
      });
    }

    const summary = {
      page: slug,
      viewport: viewportName,
      target: targetBase,
      comparableSections: comparableCount,
      sectionCountBaseline: baselineMeta.sections.length,
      sectionCountTarget: targetSectionPaths.length,
      full: {
        baseline: path.relative(CAPTURE_DIR, baselineFull),
        target: path.relative(CAPTURE_DIR, targetFull),
        diff: path.relative(CAPTURE_DIR, fullDiffPath),
        ...fullResult
      },
      sections: sectionResults
    };
    await writeJson(path.join(runDir, "result.json"), summary);
    await copyFile(path.join(runDir, "result.json"), path.join(CAPTURE_DIR, "self-diff.json")).catch(() => undefined);

    const summaryText = `Diff complete.
- page: ${slug}
- viewport: ${viewportName}
- target: ${targetBase}
- full mismatch: ${fullResult.mismatchPercent}%`;
    await writeFile(path.join(runDir, "summary.txt"), summaryText, "utf8");
  } finally {
    await browser.close();
  }
}

run().catch((error) => {
  console.error(error);
  process.exitCode = 1;
});
