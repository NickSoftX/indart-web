import path from "node:path";
import { fileURLToPath } from "node:url";
import { chromium, type Page } from "playwright";
import { ensureDir, parseArgs, writeJson } from "./utils.js";

type Viewport = { width: number; height: number };
type CandidateEntry = {
  page: "ro" | "ru";
  role: "source" | "img-srcset" | "img-src";
  component: string;
  url: string;
  declaredWidth: number | null;
};
type RenderedImageSample = {
  page: "ro" | "ru";
  viewport: number;
  dpr: number;
  component: string;
  index: number;
  boxWidth: number;
  currentSrc: string;
  naturalWidth: number;
  originalWidth: number | null;
};
type UrlMeta = {
  status: number;
  contentType: string;
  bytes: number;
  decodable: boolean;
  width: number;
  height: number;
};

const TOOL_ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), "..");
const PROJECT_ROOT = path.resolve(TOOL_ROOT, "..", "..");
const OUTPUT_ROOT = path.join(PROJECT_ROOT, "artifacts", "phase4b-polish2");

const VIEWPORTS: Viewport[] = [
  { width: 390, height: 844 },
  { width: 875, height: 900 },
  { width: 1440, height: 900 },
  { width: 1920, height: 1080 },
];
const DPRS = [1, 2];

function uniqueByUrl(entries: CandidateEntry[]): CandidateEntry[] {
  const seen = new Set<string>();
  const out: CandidateEntry[] = [];
  for (const entry of entries) {
    const key = `${entry.url}@@${entry.declaredWidth ?? "none"}@@${entry.role}`;
    if (seen.has(key)) {
      continue;
    }
    seen.add(key);
    out.push(entry);
  }
  return out;
}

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
  const base = styledUrl.slice(0, markerIndex);
  return `${base}/sites/default/files/${suffix}`;
}

async function collectCandidatesAndRendered(
  baseUrl: string,
  pageCode: "ro" | "ru",
): Promise<{ candidates: CandidateEntry[]; rendered: RenderedImageSample[] }> {
  const browser = await chromium.launch({ headless: true });
  try {
    const candidates: CandidateEntry[] = [];
    const rendered: RenderedImageSample[] = [];

    for (const viewport of VIEWPORTS) {
      for (const dpr of DPRS) {
        const context = await browser.newContext({
          viewport,
          deviceScaleFactor: dpr,
          ignoreHTTPSErrors: true,
        });
        const page = await context.newPage();
        await page.goto(baseUrl, { waitUntil: "networkidle", timeout: 120000 });
        await page.evaluate(async () => {
          window.scrollTo(0, 0);
          const maxScroll = Math.max(document.body.scrollHeight, document.documentElement.scrollHeight);
          window.scrollTo({ top: maxScroll, behavior: "instant" as ScrollBehavior });
          await new Promise((resolve) => setTimeout(resolve, 250));
          window.scrollTo({ top: 0, behavior: "instant" as ScrollBehavior });
          await new Promise((resolve) => setTimeout(resolve, 250));
        });

        const scan = await page.evaluate(({ pageCode, viewportWidth, dpr }) => {
          const parseSrcset = (raw: string): Array<{ url: string; width: number | null }> => {
            return raw
              .split(",")
              .map((part) => part.trim())
              .filter(Boolean)
              .map((part) => {
                const [urlPart, widthPart] = part.split(/\s+/, 2);
                const width = widthPart && widthPart.endsWith("w") ? Number.parseInt(widthPart.slice(0, -1), 10) : null;
                return { url: urlPart, width: Number.isFinite(width) ? width : null };
              });
          };

          const outCandidates: CandidateEntry[] = [];
          const outRendered: RenderedImageSample[] = [];
          const images = Array.from(document.querySelectorAll("picture img"));
          images.forEach((imageNode, index) => {
            const img = imageNode as HTMLImageElement;
            const picture = img.closest("picture");
            const componentRoot = img.closest("[data-component]");
            const component = componentRoot?.getAttribute("data-component") || "unknown";
            const rect = img.getBoundingClientRect();
            const currentSrc = img.currentSrc || img.getAttribute("src") || "";
            const src = img.getAttribute("src") || "";
            const srcsetRaw = img.getAttribute("srcset") || "";

            if (src !== "") {
              outCandidates.push({
                page: pageCode,
                role: "img-src",
                component,
                url: new URL(src, document.baseURI).toString(),
                declaredWidth: null,
              });
            }

            if (srcsetRaw !== "") {
              for (const item of parseSrcset(srcsetRaw)) {
                outCandidates.push({
                  page: pageCode,
                  role: "img-srcset",
                  component,
                  url: new URL(item.url, document.baseURI).toString(),
                  declaredWidth: item.width,
                });
              }
            }

            if (picture) {
              for (const source of Array.from(picture.querySelectorAll("source"))) {
                const sourceSrcset = source.getAttribute("srcset") || "";
                if (sourceSrcset === "") {
                  continue;
                }
                for (const item of parseSrcset(sourceSrcset)) {
                  outCandidates.push({
                    page: pageCode,
                    role: "source",
                    component,
                    url: new URL(item.url, document.baseURI).toString(),
                    declaredWidth: item.width,
                  });
                }
              }
            }

            outRendered.push({
              page: pageCode,
              viewport: viewportWidth,
              dpr,
              component,
              index,
              boxWidth: Math.round(rect.width * 100) / 100,
              currentSrc: currentSrc ? new URL(currentSrc, document.baseURI).toString() : "",
              naturalWidth: img.naturalWidth || 0,
              originalWidth: null,
            });
          });

          return { outCandidates, outRendered };
        }, { pageCode, viewportWidth: viewport.width, dpr });

        candidates.push(...scan.outCandidates);
        rendered.push(...scan.outRendered);
        await context.close();
      }
    }

    return { candidates, rendered };
  } finally {
    await browser.close();
  }
}

async function fetchMeta(page: Page, url: string): Promise<UrlMeta> {
  return page.evaluate(async (targetUrl: string) => {
    try {
      const response = await fetch(targetUrl, { credentials: "omit" });
      const contentType = response.headers.get("content-type") || "";
      const buf = await response.arrayBuffer();
      const bytes = buf.byteLength;
      const blob = new Blob([buf], { type: contentType || undefined });
      let width = 0;
      let height = 0;
      let decodable = false;
      try {
        const bitmap = await createImageBitmap(blob);
        width = bitmap.width;
        height = bitmap.height;
        decodable = width > 0 && height > 0;
        bitmap.close();
      } catch {
        try {
          const objectUrl = URL.createObjectURL(blob);
          const image = await new Promise<HTMLImageElement>((resolve, reject) => {
            const img = new Image();
            img.onload = () => resolve(img);
            img.onerror = () => reject(new Error("decode failed"));
            img.src = objectUrl;
          });
          width = image.naturalWidth || 0;
          height = image.naturalHeight || 0;
          decodable = width > 0 && height > 0;
          URL.revokeObjectURL(objectUrl);
        } catch {
          decodable = false;
        }
      }
      return {
        status: response.status,
        contentType,
        bytes,
        decodable,
        width,
        height,
      };
    } catch {
      return {
        status: 0,
        contentType: "",
        bytes: 0,
        decodable: false,
        width: 0,
        height: 0,
      };
    }
  }, url);
}

async function run(): Promise<void> {
  const args = parseArgs(process.argv.slice(2));
  const roUrl = String(args.ro || "https://indart-site.ddev.site/");
  const ruUrl = String(args.ru || "https://indart-site.ddev.site/ru");
  const outFile = path.join(OUTPUT_ROOT, "image-derivative-check.json");
  await ensureDir(path.dirname(outFile));

  const ro = await collectCandidatesAndRendered(roUrl, "ro");
  const ru = await collectCandidatesAndRendered(ruUrl, "ru");
  const allCandidates = uniqueByUrl([...ro.candidates, ...ru.candidates]);
  const allRendered = [...ro.rendered, ...ru.rendered];

  const browser = await chromium.launch({ headless: true });
  const context = await browser.newContext({ ignoreHTTPSErrors: true });
  const page = await context.newPage();
  const metaByUrl = new Map<string, UrlMeta>();
  const originalMetaByUrl = new Map<string, UrlMeta>();

  try {
    await page.goto(roUrl, { waitUntil: "domcontentloaded", timeout: 120000 });
    for (const candidate of allCandidates) {
      if (metaByUrl.has(candidate.url)) {
        continue;
      }
      const meta = await fetchMeta(page, candidate.url);
      metaByUrl.set(candidate.url, meta);
      const originalUrl = deriveOriginalUrl(candidate.url);
      if (originalUrl && !originalMetaByUrl.has(originalUrl)) {
        originalMetaByUrl.set(originalUrl, await fetchMeta(page, originalUrl));
      }
    }
  } finally {
    await context.close();
    await browser.close();
  }

  const candidateFailures = allCandidates.flatMap((candidate) => {
    const meta = metaByUrl.get(candidate.url);
    const originalUrl = deriveOriginalUrl(candidate.url);
    const originalMeta = originalUrl ? originalMetaByUrl.get(originalUrl) : undefined;
    if (!meta) {
      return [{ ...candidate, reason: "missing_meta" }];
    }
    const failures: Array<Record<string, unknown>> = [];
    if (meta.status !== 200) {
      failures.push({ ...candidate, reason: "status_not_200", status: meta.status, contentType: meta.contentType });
    }
    if (!meta.contentType.startsWith("image/")) {
      failures.push({ ...candidate, reason: "content_type_not_image", status: meta.status, contentType: meta.contentType });
    }
    if (!meta.decodable) {
      failures.push({ ...candidate, reason: "not_decodable", status: meta.status, contentType: meta.contentType });
    }
    if (candidate.declaredWidth !== null && meta.width !== candidate.declaredWidth) {
      failures.push({
        ...candidate,
        reason: "declared_width_mismatch",
        declaredWidth: candidate.declaredWidth,
        decodedWidth: meta.width,
      });
    }
    if (
      candidate.declaredWidth !== null &&
      originalMeta?.width &&
      candidate.declaredWidth > originalMeta.width
    ) {
      failures.push({
        ...candidate,
        reason: "declared_width_exceeds_original",
        declaredWidth: candidate.declaredWidth,
        originalWidth: originalMeta.width,
      });
    }
    if (originalMeta?.width && meta.width > originalMeta.width) {
      failures.push({
        ...candidate,
        reason: "decoded_width_exceeds_original",
        decodedWidth: meta.width,
        originalWidth: originalMeta.width,
      });
    }
    return failures;
  });

  const renderedRows = allRendered.map((sample) => {
    const meta = metaByUrl.get(sample.currentSrc);
    const originalUrl = deriveOriginalUrl(sample.currentSrc);
    const originalMeta = originalUrl ? originalMetaByUrl.get(originalUrl) : null;
    const originalWidth = originalMeta?.width || null;
    const requiredWidth = originalWidth ? Math.min(Math.round(sample.boxWidth * sample.dpr), originalWidth) : Math.round(sample.boxWidth * sample.dpr);
    const deliveredWidth = meta?.width || sample.naturalWidth;
    const isUpscaled = originalWidth !== null && deliveredWidth > originalWidth;
    return {
      ...sample,
      deliveredWidth,
      requiredWidth,
      passesDeliveredWidth: deliveredWidth >= requiredWidth && !isUpscaled,
      contentType: meta?.contentType || "",
      bytes: meta?.bytes || 0,
      originalWidth,
      isUpscaled,
      format: (meta?.contentType || "").replace("image/", ""),
    };
  });

  const renderedFailures = renderedRows.filter((row) => !row.passesDeliveredWidth);
  const summary = {
    totalCandidateUrls: allCandidates.length,
    candidateFailures: candidateFailures.length,
    renderedSamples: renderedRows.length,
    renderedFailures: renderedFailures.length,
    pass: candidateFailures.length === 0 && renderedFailures.length === 0,
  };

  const result = {
    generatedAt: new Date().toISOString(),
    roUrl,
    ruUrl,
    summary,
    candidateFailures,
    renderedFailures,
    renderedRows,
  };

  await writeJson(outFile, result);
  console.log(JSON.stringify({ summary, output: outFile }, null, 2));
}

run().catch((error) => {
  console.error(error);
  process.exitCode = 1;
});
