import fs from "node:fs";
import path from "node:path";
import { fileURLToPath } from "node:url";
import { chromium } from "playwright";
import pixelmatch from "pixelmatch";
import { PNG } from "pngjs";
import { parseArgs, ensureDir, writeJson } from "./utils.js";

type Viewport = { name: string; width: number; height: number; deviceScaleFactor?: number; isMobile?: boolean };

const TOOL_ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), "..");
const PROJECT_ROOT = path.resolve(TOOL_ROOT, "..", "..");
const CAPTURE_HOME = path.join(PROJECT_ROOT, "capture", "pages", "home");
const SECTION_DIFF_DIR = path.join(PROJECT_ROOT, "capture", "section-diff");

const VIEWPORTS: Viewport[] = [
  { name: "mobile", width: 390, height: 844, deviceScaleFactor: 1, isMobile: true },
  { name: "bp-535", width: 535, height: 900 },
  { name: "bp-875", width: 875, height: 900 },
  { name: "bp-1300", width: 1300, height: 900 },
  { name: "desktop", width: 1440, height: 900 },
];

const SECTION_MAP: Record<string, { index: number; routeName: string }> = {
  "site-header": { index: 0, routeName: "site-header" },
  "hero-slider": { index: 1, routeName: "hero-slider" },
};

const SECTION_CROP_HEIGHT: Partial<Record<string, number>> = {
  "site-header": 75,
};

function sectionImagePath(viewport: string, index: number): string {
  const sectionDir = path.join(CAPTURE_HOME, viewport, "sections-final");
  const prefix = `${String(index + 1).padStart(2, "0")}-`;
  const file = fs.readdirSync(sectionDir).find((name) => name.startsWith(prefix) && name.endsWith(".png"));
  if (!file) {
    throw new Error(`Missing Wix section crop for viewport=${viewport} index=${index} in ${sectionDir}`);
  }
  return path.join(sectionDir, file);
}

function composeTriptych(left: PNG, center: PNG, right: PNG): PNG {
  const panelWidth = Math.max(left.width, center.width, right.width);
  const panelHeight = Math.max(left.height, center.height, right.height);
  const out = new PNG({ width: panelWidth * 3, height: panelHeight, colorType: 6 });
  PNG.bitblt(left, out, 0, 0, left.width, left.height, 0, 0);
  PNG.bitblt(center, out, 0, 0, center.width, center.height, panelWidth, 0);
  PNG.bitblt(right, out, 0, 0, right.width, right.height, panelWidth * 2, 0);
  return out;
}

async function captureTargetSection(targetBase: string, sectionName: string, viewport: Viewport, outPath: string): Promise<void> {
  const browser = await chromium.launch({ headless: true });
  const context = await browser.newContext({
    viewport: { width: viewport.width, height: viewport.height },
    deviceScaleFactor: viewport.deviceScaleFactor ?? 1,
    isMobile: viewport.isMobile ?? false,
    locale: "ro-RO",
  });
  const page = await context.newPage();
  try {
    const normalizedBase = targetBase.endsWith("/") ? targetBase.slice(0, -1) : targetBase;
    const url = `${normalizedBase}/_section/${sectionName}`;
    await page.goto(url, { waitUntil: "domcontentloaded", timeout: 90000 });
    await page.waitForLoadState("networkidle", { timeout: 8000 }).catch(() => undefined);
    await page.evaluate(async () => {
      const seekSeconds = 2.0;
      for (const video of Array.from(document.querySelectorAll<HTMLVideoElement>("video"))) {
        try {
          if (video.readyState < 2) {
            await new Promise<void>((resolve) => {
              const done = () => resolve();
              video.addEventListener("loadeddata", done, { once: true });
              setTimeout(done, 1500);
            });
          }
          const duration = Number.isFinite(video.duration) ? video.duration : null;
          const target = Math.max(0.2, duration ? Math.min(seekSeconds, Math.max(0.2, duration - 0.25)) : seekSeconds);
          video.currentTime = target;
          await new Promise<void>((resolve) => {
            const done = () => resolve();
            video.addEventListener("seeked", done, { once: true });
            setTimeout(done, 1500);
          });
          video.pause();
        } catch {
          // Ignore seek/pause failures.
        }
      }
    });
    await page.waitForTimeout(350);
    await page.screenshot({ path: outPath, fullPage: true });
  } finally {
    await context.close();
    await browser.close();
  }
}

async function run(): Promise<void> {
  const args = parseArgs(process.argv.slice(2));
  const sectionName = String(args.section || "");
  const viewportName = String(args.viewport || "desktop");
  const targetBase = typeof args.target === "string" ? args.target : "https://indart-site.ddev.site";
  if (!SECTION_MAP[sectionName]) {
    throw new Error(`Unknown section "${sectionName}". Allowed: ${Object.keys(SECTION_MAP).join(", ")}`);
  }
  const viewport = VIEWPORTS.find((item) => item.name === viewportName);
  if (!viewport) {
    throw new Error(`Unknown viewport "${viewportName}".`);
  }

  const sectionMeta = SECTION_MAP[sectionName];
  const outDir = path.join(SECTION_DIFF_DIR, sectionName, viewportName);
  await ensureDir(outDir);

  const wixPath = sectionImagePath(viewportName, sectionMeta.index);
  const targetPath = path.join(outDir, "drupal-section.png");
  await captureTargetSection(targetBase, sectionMeta.routeName, viewport, targetPath);

  const wix = PNG.sync.read(fs.readFileSync(wixPath));
  const drupal = PNG.sync.read(fs.readFileSync(targetPath));
  const width = Math.min(wix.width, drupal.width);
  const forcedHeight = SECTION_CROP_HEIGHT[sectionName];
  const height = forcedHeight ? Math.min(forcedHeight, wix.height, drupal.height) : Math.min(wix.height, drupal.height);
  const wixCrop = new PNG({ width, height });
  const drupalCrop = new PNG({ width, height });
  PNG.bitblt(wix, wixCrop, 0, 0, width, height, 0, 0);
  PNG.bitblt(drupal, drupalCrop, 0, 0, width, height, 0, 0);

  const diff = new PNG({ width, height });
  const mismatchedPixels = pixelmatch(wixCrop.data, drupalCrop.data, diff.data, width, height, {
    threshold: 0.08,
    includeAA: false,
  });
  const mismatchPercent = Number(((mismatchedPixels / (width * height)) * 100).toFixed(4));

  const diffPath = path.join(outDir, "diff.png");
  fs.writeFileSync(diffPath, PNG.sync.write(diff));
  const wixCropPath = path.join(outDir, "wix-section.png");
  fs.writeFileSync(wixCropPath, PNG.sync.write(wixCrop));
  const drupalCropPath = path.join(outDir, "drupal-section-crop.png");
  fs.writeFileSync(drupalCropPath, PNG.sync.write(drupalCrop));

  const sideBySidePath = path.join(outDir, "side-by-side-diff.png");
  fs.writeFileSync(sideBySidePath, PNG.sync.write(composeTriptych(wixCrop, drupalCrop, diff)));

  const result = {
    section: sectionName,
    viewport: viewportName,
    target: targetBase,
    wixImage: path.relative(PROJECT_ROOT, wixPath),
    drupalImage: path.relative(PROJECT_ROOT, targetPath),
    comparedWidth: width,
    comparedHeight: height,
    mismatchedPixels,
    mismatchPercent,
    output: {
      wixCrop: path.relative(PROJECT_ROOT, wixCropPath),
      drupalCrop: path.relative(PROJECT_ROOT, drupalCropPath),
      diff: path.relative(PROJECT_ROOT, diffPath),
      sideBySide: path.relative(PROJECT_ROOT, sideBySidePath),
    },
  };
  await writeJson(path.join(outDir, "result.json"), result);
  console.log(JSON.stringify(result, null, 2));
}

run().catch((error) => {
  console.error(error);
  process.exitCode = 1;
});
