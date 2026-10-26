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
  imgSrcset: string;
  sourceSrcsets: string[];
  sourceEntries: Array<{ type: string; srcset: string }>;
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

function extractSrcsetUrls(srcset: string, baseUrl: string): string[] {
  if (!srcset.trim()) {
    return [];
  }
  const urls: string[] = [];
  for (const candidate of srcset.split(",").map((entry) => entry.trim())) {
    if (!candidate) {
      continue;
    }
    const parts = candidate.split(/\s+/).filter((part) => part !== "");
    const rawUrl = parts[0] ?? "";
    if (!rawUrl) {
      continue;
    }
    try {
      urls.push(new URL(rawUrl, baseUrl).toString());
    } catch {
      // Ignore malformed candidates.
    }
  }
  return urls;
}

function extractSrcsetCandidates(srcset: string, baseUrl: string): Array<{ url: string; width: number | null }> {
  if (!srcset.trim()) {
    return [];
  }
  const out: Array<{ url: string; width: number | null }> = [];
  for (const candidate of srcset.split(",").map((entry) => entry.trim())) {
    if (!candidate) {
      continue;
    }
    const parts = candidate.split(/\s+/).filter((part) => part !== "");
    const rawUrl = parts[0] ?? "";
    if (!rawUrl) {
      continue;
    }
    try {
      const url = new URL(rawUrl, baseUrl).toString();
      const widthToken = parts.find((part) => /w$/i.test(part)) ?? "";
      const width = widthToken ? Number.parseInt(widthToken.replace(/w$/i, ""), 10) : NaN;
      out.push({ url, width: Number.isFinite(width) ? width : null });
    } catch {
      // Ignore malformed candidates.
    }
  }
  return out;
}

function isSelectedFloorCandidate(sample: Sample, baseUrl: string): boolean {
  if (!sample.currentSrc) {
    return false;
  }
  const normalizedCurrent = sample.currentSrc.split("?")[0];
  for (const srcset of sample.sourceSrcsets) {
    const candidates = extractSrcsetCandidates(srcset, baseUrl);
    if (candidates.length === 0) {
      continue;
    }
    const matched = candidates.filter((candidate) => candidate.url.split("?")[0] === normalizedCurrent);
    if (matched.length === 0) {
      continue;
    }
    const widths = candidates
      .map((candidate) => candidate.width ?? 0)
      .filter((width) => width > 0)
      .sort((a, b) => a - b);
    if (widths.length === 0) {
      return false;
    }
    const selectedWidth = sample.selectedDescriptorWidth ?? matched[0]?.width ?? 0;
    if (!selectedWidth || selectedWidth <= 0) {
      return false;
    }
    return Math.abs(selectedWidth - widths[0]) <= 2;
  }
  return false;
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
  requiredWidthMin: number;
  requiredWidth2x: number;
  page: string;
  viewport: number;
  displayedWidth: number;
}>): Promise<void> {
  const sortedRows = [...rows].sort((a, b) => b.requiredWidth2x - a.requiredWidth2x || b.sourceWidth - a.sourceWidth || a.media.localeCompare(b.media));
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
    "Known source limits (assets smaller than required display density):",
    "",
    "- `required_2x = displayedWidth × 2`",
    "- `required_check = displayedWidth × 2 × 0.9` (used by automated check)",
    "",
    "| Page | Media | Original width | Required width (2x) | Required width (check) | Viewport | Displayed width | Source URL |",
    "| --- | --- | ---: | ---: | ---: | ---: | ---: | --- |",
  ];

  for (const row of sortedRows) {
    lines.push(
      `| \`${row.page}\` | ${row.media} | ${row.sourceWidth}px | ${row.requiredWidth2x}px | ${row.requiredWidthMin}px | ${row.viewport}px | ${row.displayedWidth}px | ${row.sourceUrl} |`,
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
  let heroLcpProbe: { found: boolean; url: string; bytes: number; status: number } | null = null;

  try {
    for (const pagePath of pages) {
      for (const viewportWidth of VIEWPORTS) {
        const context = await browser.newContext({
          viewport: { width: viewportWidth, height: 900 },
          deviceScaleFactor: DPR,
          ignoreHTTPSErrors: true,
        });
        const page = await context.newPage();
        await page.goto(new URL(pagePath, baseUrl).toString(), { waitUntil: "domcontentloaded", timeout: 120000 });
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
                const sourceEntries = Array.from(img.closest("picture")?.querySelectorAll("source") ?? [])
                  .map((source) => ({
                    type: (source.getAttribute("type") || "").trim().toLowerCase(),
                    srcset: source.getAttribute("srcset") || "",
                  }))
                  .filter((entry) => entry.srcset !== "");

                return {
                  page: pagePath,
                  viewport: viewportWidth,
                  displayedWidth: Math.round(rect.width * 100) / 100,
                  naturalWidth: img.naturalWidth || 0,
                  currentSrc: currentSrc ? new URL(currentSrc, document.baseURI).toString() : "",
                  imgSrcset: img.getAttribute("srcset") || "",
                  sourceEntries,
                  sourceSrcsets: sourceEntries.map((entry) => entry.srcset),
                  selectedDescriptorWidth: (() => {
                    const current = currentSrc ? new URL(currentSrc, document.baseURI).toString() : "";
                    if (!current) {
                      return null;
                    }
                    const candidates = [
                      img.getAttribute("srcset") || "",
                      ...sourceEntries.map((entry) => entry.srcset),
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

    const heroContext = await browser.newContext({
      viewport: { width: 1440, height: 900 },
      deviceScaleFactor: DPR,
      ignoreHTTPSErrors: true,
    });
    const heroPage = await heroContext.newPage();
    await heroPage.goto(new URL("/mobila-la-comanda", baseUrl).toString(), { waitUntil: "domcontentloaded", timeout: 120000 });
    await heroPage.evaluate(async () => {
      await new Promise((resolve) => window.setTimeout(resolve, 300));
      if (document.fonts?.ready) {
        await document.fonts.ready;
      }
    });
    heroLcpProbe = await heroPage.evaluate(async () => {
      const candidates = Array.from(document.querySelectorAll<HTMLImageElement>("main img"));
      const hero = candidates.find((img) => {
        const rect = img.getBoundingClientRect();
        return rect.top < window.innerHeight && rect.width >= 1000 && rect.height >= 250;
      }) || null;
      if (!hero) {
        return { found: false, url: "", bytes: 0, status: 0 };
      }
      const src = hero.currentSrc || hero.getAttribute("src") || "";
      if (!src) {
        return { found: false, url: "", bytes: 0, status: 0 };
      }
      const absolute = new URL(src, document.baseURI).toString();
      try {
        const response = await fetch(absolute, { credentials: "omit" });
        const status = response.status;
        const bytes = status >= 200 && status < 300 ? (await response.arrayBuffer()).byteLength : 0;
        return { found: true, url: absolute, bytes, status };
      } catch {
        return { found: true, url: absolute, bytes: 0, status: 0 };
      }
    });
    await heroContext.close();
  } finally {
    await browser.close();
  }

  const dprFailures = allSamples.flatMap((sample) => {
    const requiredWidthMin = Math.round(sample.displayedWidth * MIN_FACTOR);
    const requiredWidth2x = Math.round(sample.displayedWidth * DPR);
    const derivedMeta = derivedMetaByUrl.get(sample.currentSrc);
    const decodedWidth = derivedMeta?.width ?? 0;
    if (decodedWidth >= requiredWidthMin) {
      return [];
    }

    const sourceMeta = (sample.originalUrl ? originalMetaByUrl.get(sample.originalUrl) : undefined) ?? derivedMetaByUrl.get(sample.currentSrc);
    const sourceWidth = sourceMeta?.width ?? null;
    return [{
      page: sample.page,
      viewport: sample.viewport,
      dpr: DPR,
      displayedWidth: sample.displayedWidth,
      requiredWidth: requiredWidthMin,
      requiredWidth2x,
      decodedWidth,
      naturalWidth: sample.naturalWidth,
      sourceWidth,
      currentSrc: sample.currentSrc,
      selectedDescriptorWidth: sample.selectedDescriptorWidth,
      originalUrl: sample.originalUrl,
    }];
  });

  const knownSourceLimitWarnings = dprFailures.filter((failure) => {
    const sourceWidth = failure.sourceWidth ?? 0;
    return sourceWidth > 0 && sourceWidth < failure.requiredWidth;
  });

  const failures = dprFailures.filter((failure) => {
    const sourceWidth = failure.sourceWidth ?? 0;
    return !(sourceWidth > 0 && sourceWidth < failure.requiredWidth);
  });

  const lowSourceRows = new Map<string, {
    sourceUrl: string;
    media: string;
    sourceWidth: number;
    requiredWidthMin: number;
    requiredWidth2x: number;
    page: string;
    viewport: number;
    displayedWidth: number;
  }>();

  for (const warning of knownSourceLimitWarnings) {
    const sourceUrl = warning.originalUrl || warning.currentSrc;
    const sourceWidth = warning.sourceWidth ?? 0;
    if (sourceWidth <= 0) {
      continue;
    }
    const key = sourceUrl;
    const existing = lowSourceRows.get(key);
    if (!existing || warning.requiredWidth2x > existing.requiredWidth2x) {
      lowSourceRows.set(key, {
        sourceUrl,
        media: sourceLabel(sourceUrl),
        sourceWidth,
        requiredWidthMin: warning.requiredWidth,
        requiredWidth2x: warning.requiredWidth2x,
        page: warning.page,
        viewport: warning.viewport,
        displayedWidth: Math.round(warning.displayedWidth),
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
    if (isSelectedFloorCandidate(sample, baseUrl)) {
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

  const sourceTypeFailures = allSamples.flatMap((sample) => sample.sourceEntries
    .filter((entry) => entry.type !== "image/avif" && entry.type !== "image/webp")
    .map((entry) => ({
      page: sample.page,
      viewport: sample.viewport,
      currentSrc: sample.currentSrc,
      sourceType: entry.type,
      srcset: entry.srcset,
    })));

  const srcsetStyleFailures = allSamples.flatMap((sample) => {
    const srcsets = [sample.imgSrcset, ...sample.sourceSrcsets].filter((value) => value.trim() !== "");
    const urls = Array.from(new Set(srcsets.flatMap((srcset) => extractSrcsetUrls(srcset, baseUrl))));
    return urls
      .filter((url) => !url.includes("/styles/"))
      .map((url) => ({
        page: sample.page,
        viewport: sample.viewport,
        currentSrc: sample.currentSrc,
        srcsetUrl: url,
      }));
  });

  const heroLcpFailures = (() => {
    if (!heroLcpProbe || !heroLcpProbe.found) {
      return [{
        page: "/mobila-la-comanda",
        viewport: 1440,
        reason: "hero-image-not-found",
      }];
    }
    if (heroLcpProbe.status < 200 || heroLcpProbe.status >= 300) {
      return [{
        page: "/mobila-la-comanda",
        viewport: 1440,
        reason: "hero-image-fetch-failed",
        status: heroLcpProbe.status,
        currentSrc: heroLcpProbe.url,
      }];
    }
    if (heroLcpProbe.bytes > 300 * 1024) {
      return [{
        page: "/mobila-la-comanda",
        viewport: 1440,
        reason: "hero-image-too-large",
        currentSrc: heroLcpProbe.url,
        bytes: heroLcpProbe.bytes,
        limitBytes: 300 * 1024,
      }];
    }
    return [];
  })();

  const report = {
    generatedAt: new Date().toISOString(),
    baseUrl,
    dpr: DPR,
    minFactor: MIN_FACTOR,
    pages,
    samples: allSamples.length,
    failures,
    knownSourceLimitWarnings,
    formatFailures,
    sourceTypeFailures,
    srcsetStyleFailures,
    heroLcpFailures,
    descriptorFailures,
    upscaledFailures,
    pass: allSamples.length > 0
      && failures.length === 0
      && formatFailures.length === 0
      && sourceTypeFailures.length === 0
      && srcsetStyleFailures.length === 0
      && heroLcpFailures.length === 0
      && descriptorFailures.length === 0
      && upscaledFailures.length === 0,
  };

  await ensureDir(path.dirname(OUT_FILE));
  await writeJson(OUT_FILE, report);
  console.log(JSON.stringify({
    pass: report.pass,
    samples: report.samples,
    failures: report.failures.length,
    knownSourceLimitWarnings: report.knownSourceLimitWarnings.length,
    formatFailures: report.formatFailures.length,
    sourceTypeFailures: report.sourceTypeFailures.length,
    srcsetStyleFailures: report.srcsetStyleFailures.length,
    heroLcpFailures: report.heroLcpFailures.length,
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
