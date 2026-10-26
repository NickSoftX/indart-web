import path from "node:path";
import { writeFile } from "node:fs/promises";
import { fileURLToPath } from "node:url";
import { chromium, type Page } from "playwright";
import { ensureDir, parseArgs, writeJson } from "./utils.js";

type Sample = {
  page: string;
  viewport: number;
  displayedWidth: number;
  naturalWidth: number;
  currentSrc: string;
  sourceSrcsets: string[];
  selectedDescriptorWidth: number | null;
  originalUrl: string | null;
};

type OriginalMeta = {
  width: number;
  height: number;
  status: number;
};

const VIEWPORTS = [390, 875, 1440];
const DPR = 2;
const MIN_FACTOR = 1.8;
const MIN_COMPONENT_WIDTH = 80;
const REQUIRED_DUAL_FORMAT_STYLES = [
  "indart_cf_",
  "indart_product_hero_",
  "indart_hero_poster_",
  "indart_project_portrait_",
  "indart_variant_card_",
  "indart_promo_card_",
  "indart_category_card_",
  "indart_gallery_",
  "indart_product_gallery_",
  "indart_thumbnail_",
];

const TOOL_ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), "..");
const PROJECT_ROOT = path.resolve(TOOL_ROOT, "..", "..");
const OUT_FILE = path.join(PROJECT_ROOT, "artifacts", "phase6", "images-dpr-check.json");
const LOW_RES_REPORT_FILE = path.join(PROJECT_ROOT, "docs", "qa", "low-res-sources.md");

function deriveOriginalUrl(styledUrl: string): string | null {
  const marker = "/sites/default/files/styles/";
  const markerIndex = styledUrl.indexOf(marker);
  if (markerIndex === -1) {
    return null;
  }
  const publicMarker = "/public/";
  const publicIndex = styledUrl.indexOf(publicMarker, markerIndex);
  if (publicIndex === -1) {
    return null;
  }
  const queryIndex = styledUrl.indexOf("?");
  let suffix = styledUrl.slice(publicIndex + publicMarker.length, queryIndex === -1 ? undefined : queryIndex);
  suffix = suffix.replace(/\.(avif|webp)$/i, "");
  return `${styledUrl.slice(0, markerIndex)}/sites/default/files/${suffix}`;
}

function deriveStyleId(styledUrl: string): string | null {
  const match = styledUrl.match(/\/styles\/([^/]+)\//i);
  return match?.[1] ?? null;
}

function sourceLabel(url: string): string {
  const staticMatch = url.match(/\/media\/([^/?#]+)/i);
  if (staticMatch?.[1]) {
    return staticMatch[1];
  }
  const localSeedMatch = url.match(/\/seed\/([^?#]+)/i);
  if (localSeedMatch?.[1]) {
    return localSeedMatch[1];
  }
  return url;
}

function extractFormatsFromSrcsets(urls: string[]): Set<string> {
  const formats = new Set<string>();
  const formatPattern = /\.(avif|webp)(?:[?\s,]|$)/gi;
  for (const entry of urls) {
    for (const match of entry.matchAll(formatPattern)) {
      if (match[1]) {
        formats.add(match[1].toLowerCase());
      }
    }
  }
  return formats;
}

async function fetchOriginalMeta(page: Page, url: string): Promise<OriginalMeta> {
  return page.evaluate(async (targetUrl: string) => {
    try {
      const response = await fetch(targetUrl, { credentials: "omit" });
      const status = response.status;
      if (status < 200 || status >= 300) {
        return { width: 0, height: 0, status };
      }
      const blob = await response.blob();
      const bitmap = await createImageBitmap(blob);
      const out = { width: bitmap.width, height: bitmap.height, status };
      bitmap.close();
      return out;
    } catch {
      return { width: 0, height: 0, status: 0 };
    }
  }, url);
}

async function writeLowResReport(rows: Array<{
  sourceUrl: string;
  media: string;
  sourceWidth: number;
  requiredWidth: number;
  page: string;
  viewport: number;
  displayedWidth: number;
}>): Promise<void> {
  const sortedRows = [...rows].sort((a, b) => b.requiredWidth - a.requiredWidth || b.sourceWidth - a.sourceWidth || a.media.localeCompare(b.media));
  const generatedAt = new Date().toISOString();

  if (sortedRows.length === 0) {
    const emptyReport = `# Low Resolution Source Report\n\nGenerated: ${generatedAt}\n\nNo low-resolution source assets were detected under the current DPR2 threshold.\n`;
    await ensureDir(path.dirname(LOW_RES_REPORT_FILE));
    await writeJson(path.join(PROJECT_ROOT, "artifacts", "phase6", "low-res-sources.json"), []);
    await writeFile(LOW_RES_REPORT_FILE, emptyReport, "utf-8");
    return;
  }

  const lines: string[] = [
    "# Low Resolution Source Report",
    "",
    `Generated: ${generatedAt}`,
    "",
    "Sources below required DPR2 threshold (`required = displayedWidth × 2 × 0.9`):",
    "",
    "| Media | Source width | Required width | Page | Viewport | Displayed width | Source URL |",
    "| --- | ---: | ---: | --- | ---: | ---: | --- |",
  ];

  for (const row of sortedRows) {
    lines.push(
      `| ${row.media} | ${row.sourceWidth}px | ${row.requiredWidth}px | \`${row.page}\` | ${row.viewport}px | ${row.displayedWidth}px | ${row.sourceUrl} |`,
    );
  }
  lines.push("");

  await ensureDir(path.dirname(LOW_RES_REPORT_FILE));
  await writeFile(LOW_RES_REPORT_FILE, `${lines.join("\n")}\n`, "utf-8");
  await writeJson(path.join(PROJECT_ROOT, "artifacts", "phase6", "low-res-sources.json"), sortedRows);
}

async function run(): Promise<void> {
  const args = parseArgs(process.argv.slice(2));
  const baseUrl = String(args.base || process.env.E2E_BASE_URL || "https://indart-site.ddev.site");
  const pages = [
    String(args.home || "/"),
    String(args.catalog || "/catalog"),
    String(args.product || "/catalog/mobilier-tapitat/venezia"),
    String(args.custom || "/mobila-la-comanda"),
  ];

  const browser = await chromium.launch({ headless: true });
  const allSamples: Sample[] = [];
  const originalMetaByUrl = new Map<string, OriginalMeta>();
  const derivedMetaByUrl = new Map<string, OriginalMeta>();

  try {
    for (const pagePath of pages) {
      for (const viewportWidth of VIEWPORTS) {
        const context = await browser.newContext({
          viewport: { width: viewportWidth, height: 900 },
          deviceScaleFactor: DPR,
          ignoreHTTPSErrors: true,
        });
        const page = await context.newPage();
        await page.goto(new URL(pagePath, baseUrl).toString(), { waitUntil: "networkidle", timeout: 120000 });
        await page.evaluate(async () => {
          window.scrollTo(0, document.documentElement.scrollHeight || document.body.scrollHeight);
          await new Promise((resolve) => window.setTimeout(resolve, 500));
          window.scrollTo(0, 0);
          await new Promise((resolve) => window.setTimeout(resolve, 400));
          if (document.fonts?.ready) {
            await document.fonts.ready;
          }
        });

        const samples = await page.evaluate(
          ({ viewportWidth, pagePath, minWidth }) => {
            const visible = (el: Element): boolean => {
              const style = window.getComputedStyle(el as HTMLElement);
              if (style.display === "none" || style.visibility === "hidden" || Number.parseFloat(style.opacity || "1") === 0) {
                return false;
              }
              const rect = (el as HTMLElement).getBoundingClientRect();
              return rect.width >= minWidth && rect.height >= minWidth;
            };
            return Array.from(document.querySelectorAll<HTMLImageElement>("img"))
              .filter((img) => visible(img))
              .map((img) => {
                const rect = img.getBoundingClientRect();
                const currentSrc = img.currentSrc || img.getAttribute("src") || "";
                return {
                  page: pagePath,
                  viewport: viewportWidth,
                  displayedWidth: Math.round(rect.width * 100) / 100,
                  naturalWidth: img.naturalWidth || 0,
                  currentSrc: currentSrc ? new URL(currentSrc, document.baseURI).toString() : "",
                  sourceSrcsets: Array.from(img.closest("picture")?.querySelectorAll("source") ?? [])
                    .map((source) => source.getAttribute("srcset") || "")
                    .filter((value) => value !== ""),
                  selectedDescriptorWidth: (() => {
                    const current = currentSrc ? new URL(currentSrc, document.baseURI).toString() : "";
                    if (!current) {
                      return null;
                    }
                    const candidates = [
                      img.getAttribute("srcset") || "",
                      ...Array.from(img.closest("picture")?.querySelectorAll("source") ?? [])
                        .map((source) => source.getAttribute("srcset") || ""),
                    ];
                    const normalizedCurrent = current.split("?")[0];
                    for (const candidateSrcset of candidates) {
                      if (!candidateSrcset) {
                        continue;
                      }
                      for (const candidate of candidateSrcset.split(",").map((item) => item.trim())) {
                        if (!candidate) {
                          continue;
                        }
                        const parts = candidate.split(/\s+/).filter((part) => part !== "");
                        const candidateUrl = parts[0] ? new URL(parts[0], document.baseURI).toString().split("?")[0] : "";
                        if (candidateUrl !== normalizedCurrent) {
                          continue;
                        }
                        const widthDescriptor = parts.find((part) => /w$/i.test(part));
                        if (!widthDescriptor) {
                          return null;
                        }
                        const parsed = Number.parseInt(widthDescriptor.replace(/w$/i, ""), 10);
                        return Number.isFinite(parsed) ? parsed : null;
                      }
                    }
                    return null;
                  })(),
                };
              })
              .filter((item) => item.currentSrc !== "" && item.naturalWidth > 0);
          },
          { viewportWidth, pagePath, minWidth: MIN_COMPONENT_WIDTH },
        );

        for (const sample of samples) {
          allSamples.push({
            ...sample,
            originalUrl: deriveOriginalUrl(sample.currentSrc),
          });
        }
        await context.close();
      }
    }

    const context = await browser.newContext({ ignoreHTTPSErrors: true });
    const page = await context.newPage();
    await page.goto(new URL("/", baseUrl).toString(), { waitUntil: "domcontentloaded", timeout: 120000 });
    for (const sample of allSamples) {
      if (derivedMetaByUrl.has(sample.currentSrc)) {
        continue;
      }
      derivedMetaByUrl.set(sample.currentSrc, await fetchOriginalMeta(page, sample.currentSrc));
    }
    for (const sample of allSamples) {
      if (!sample.originalUrl || originalMetaByUrl.has(sample.originalUrl)) {
        continue;
      }
      originalMetaByUrl.set(sample.originalUrl, await fetchOriginalMeta(page, sample.originalUrl));
    }
    await context.close();
  } finally {
    await browser.close();
  }

  const failures = allSamples.flatMap((sample) => {
    const requiredWidth = Math.round(sample.displayedWidth * MIN_FACTOR);
    const derivedMeta = derivedMetaByUrl.get(sample.currentSrc);
    const decodedWidth = derivedMeta?.width ?? 0;
    if (decodedWidth >= requiredWidth) {
      return [];
    }

    const originalMeta = sample.originalUrl ? originalMetaByUrl.get(sample.originalUrl) : undefined;
    const sourceWidth = originalMeta?.width ?? null;
    return [{
      page: sample.page,
      viewport: sample.viewport,
      dpr: DPR,
      displayedWidth: sample.displayedWidth,
      requiredWidth,
      decodedWidth,
      naturalWidth: sample.naturalWidth,
      sourceWidth,
      currentSrc: sample.currentSrc,
      selectedDescriptorWidth: sample.selectedDescriptorWidth,
      originalUrl: sample.originalUrl,
    }];
  });

  const lowSourceRows = new Map<string, {
    sourceUrl: string;
    media: string;
    sourceWidth: number;
    requiredWidth: number;
    page: string;
    viewport: number;
    displayedWidth: number;
  }>();

  for (const sample of allSamples) {
    const requiredWidth = Math.round(sample.displayedWidth * MIN_FACTOR);
    const sourceUrl = sample.originalUrl || sample.currentSrc;
    const sourceMeta = (sample.originalUrl ? originalMetaByUrl.get(sample.originalUrl) : undefined) ?? derivedMetaByUrl.get(sample.currentSrc);
    const sourceWidth = sourceMeta?.width ?? 0;
    if (sourceWidth <= 0 || sourceWidth >= requiredWidth) {
      continue;
    }

    const key = sourceUrl;
    const existing = lowSourceRows.get(key);
    if (!existing || requiredWidth > existing.requiredWidth) {
      lowSourceRows.set(key, {
        sourceUrl,
        media: sourceLabel(sourceUrl),
        sourceWidth,
        requiredWidth,
        page: sample.page,
        viewport: sample.viewport,
        displayedWidth: Math.round(sample.displayedWidth),
      });
    }
  }

  const descriptorFailures = allSamples.flatMap((sample) => {
    if (sample.selectedDescriptorWidth === null) {
      return [];
    }
    const derivedMeta = derivedMetaByUrl.get(sample.currentSrc);
    const decodedWidth = derivedMeta?.width ?? 0;
    if (decodedWidth <= 0) {
      return [];
    }
    const delta = Math.abs(decodedWidth - sample.selectedDescriptorWidth);
    if (delta <= 2) {
      return [];
    }
    return [{
      page: sample.page,
      viewport: sample.viewport,
      currentSrc: sample.currentSrc,
      descriptorWidth: sample.selectedDescriptorWidth,
      decodedWidth,
      delta,
    }];
  });

  const upscaledFailures = allSamples.flatMap((sample) => {
    if (!sample.originalUrl) {
      return [];
    }
    const sourceMeta = originalMetaByUrl.get(sample.originalUrl);
    const sourceWidth = sourceMeta?.width ?? 0;
    if (sourceWidth <= 0) {
      return [];
    }
    const derivedMeta = derivedMetaByUrl.get(sample.currentSrc);
    const decodedWidth = derivedMeta?.width ?? 0;
    if (decodedWidth <= 0 || decodedWidth <= sourceWidth + 2) {
      return [];
    }
    return [{
      page: sample.page,
      viewport: sample.viewport,
      currentSrc: sample.currentSrc,
      originalUrl: sample.originalUrl,
      sourceWidth,
      decodedWidth,
      delta: decodedWidth - sourceWidth,
    }];
  });

  await writeLowResReport(Array.from(lowSourceRows.values()));

  const formatFailures = allSamples.flatMap((sample) => {
    const styleId = deriveStyleId(sample.currentSrc);
    if (!styleId || !REQUIRED_DUAL_FORMAT_STYLES.some((prefix) => styleId.startsWith(prefix))) {
      return [];
    }
    const formats = extractFormatsFromSrcsets([sample.currentSrc, ...sample.sourceSrcsets]);
    const missingFormats = ["avif", "webp"].filter((format) => !formats.has(format));
    if (missingFormats.length === 0) {
      return [];
    }
    return [{
      page: sample.page,
      viewport: sample.viewport,
      styleId,
      currentSrc: sample.currentSrc,
      missingFormats,
    }];
  });

  const report = {
    generatedAt: new Date().toISOString(),
    baseUrl,
    dpr: DPR,
    minFactor: MIN_FACTOR,
    pages,
    samples: allSamples.length,
    failures,
    formatFailures,
    descriptorFailures,
    upscaledFailures,
    pass: allSamples.length > 0
      && failures.length === 0
      && formatFailures.length === 0
      && descriptorFailures.length === 0
      && upscaledFailures.length === 0,
  };

  await ensureDir(path.dirname(OUT_FILE));
  await writeJson(OUT_FILE, report);
  console.log(JSON.stringify({
    pass: report.pass,
    samples: report.samples,
    failures: report.failures.length,
    formatFailures: report.formatFailures.length,
    descriptorFailures: report.descriptorFailures.length,
    upscaledFailures: report.upscaledFailures.length,
    output: OUT_FILE,
  }, null, 2));

  if (!report.pass) {
    process.exitCode = 1;
  }
}

run().catch((error) => {
  console.error(error);
  process.exitCode = 1;
});
