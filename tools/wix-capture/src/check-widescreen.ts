import path from "node:path";
import { fileURLToPath } from "node:url";
import { chromium } from "playwright";
import { ensureDir, writeJson } from "./utils.js";

type PageSpec = {
  id: string;
  label: string;
  url: string;
};

type ViewportSpec = {
  key: string;
  width: number;
  height: number;
};

const VIEWPORTS: ViewportSpec[] = [
  { key: "390", width: 390, height: 844 },
  { key: "875", width: 875, height: 900 },
  { key: "1200", width: 1200, height: 900 },
  { key: "1440", width: 1440, height: 900 },
  { key: "1728", width: 1728, height: 900 },
  { key: "1920", width: 1920, height: 900 },
  { key: "2560", width: 2560, height: 900 },
];

const PAGES: PageSpec[] = [
  { id: "home-ro", label: "Home RO", url: "https://indart-site.ddev.site/" },
  { id: "home-ru", label: "Home RU", url: "https://indart-site.ddev.site/ru" },
  { id: "cf-ro", label: "Custom furniture RO", url: "https://indart-site.ddev.site/mobila-la-comanda" },
  { id: "cf-ru", label: "Custom furniture RU", url: "https://indart-site.ddev.site/ru/mebel-na-zakaz" },
  { id: "prod-ro", label: "Product RO", url: "https://indart-site.ddev.site/catalog/mobilier-tapitat/venezia" },
  { id: "prod-ru", label: "Product RU", url: "https://indart-site.ddev.site/ru/catalog/myagkaya-mebel/venezia" },
];

const CF_BASELINE_1440: Record<string, number> = {
  "section.c-hero": 545,
  "section.c-intro": 291,
  "section.c-acc": 545,
  "section.c-video": 763,
  "section.c-steps-head": 154,
  "section.c-steps": 602,
  "section.c-design-head": 260,
  "section.c-design": 727,
  "section.grid42": 5153,
  "section.c-proj-head": 273,
  "section.grid12": 1458,
  "section.c-cta2": 222,
  "section.c-mat-head": 241,
  "section.c-logos": 275,
  "section.c-brands": 372,
  "section.c-show-head": 318,
  "section.c-show": 700,
  // Intentionally +20px from baseline due requested top margin on lead form.
  "section.c-calc": 1019,
  "section.c-faq-head": 181,
  "section.c-faq": 1200,
  "section.c-final": 472,
  pageHeight: 16400,
};

const TOOL_ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), "..");
const PROJECT_ROOT = path.resolve(TOOL_ROOT, "..", "..");
const OUTPUT_JSON = path.join(PROJECT_ROOT, "docs", "qa", "widescreen-check.json");
const SCREENSHOT_DIR = path.join(PROJECT_ROOT, "docs", "qa", "screenshots", "widescreen");

type Rect = { x: number; y: number; w: number; h: number };

function diff(actual: number | null, expected: number): number | null {
  if (actual === null) {
    return null;
  }
  return Number((actual - expected).toFixed(2));
}

function within(actual: number | null, expected: number, tolerance: number): boolean {
  if (actual === null) {
    return false;
  }
  return Math.abs(actual - expected) <= tolerance;
}

async function prepare(page: import("playwright").Page): Promise<void> {
  await page.waitForLoadState("networkidle", { timeout: 12000 }).catch(() => undefined);
  await page.evaluate(async () => {
    if (document.fonts?.ready) {
      await document.fonts.ready;
    }
    window.scrollTo(0, 0);
  });
}

async function run(): Promise<void> {
  await ensureDir(path.dirname(OUTPUT_JSON));
  await ensureDir(SCREENSHOT_DIR);

  const browser = await chromium.launch({ headless: true });
  const rows: Array<Record<string, unknown>> = [];
  const errors: string[] = [];

  try {
    for (const viewport of VIEWPORTS) {
      for (const pageSpec of PAGES) {
        const context = await browser.newContext({
          viewport: { width: viewport.width, height: viewport.height },
          ignoreHTTPSErrors: true,
          locale: pageSpec.id.endsWith("-ru") ? "ru-RU" : "ro-RO",
        });
        const page = await context.newPage();
        const consoleErrors: string[] = [];
        page.on("console", (message) => {
          if (message.type() === "error") {
            consoleErrors.push(message.text());
          }
        });
        page.on("pageerror", (error) => {
          consoleErrors.push(error.message);
        });

        try {
          await page.goto(pageSpec.url, { waitUntil: "domcontentloaded", timeout: 120000 });
          await prepare(page);

          if (viewport.width >= 1440) {
            const screenshotPath = path.join(SCREENSHOT_DIR, `${pageSpec.id}-${viewport.width}.png`);
            await page.screenshot({ path: screenshotPath, fullPage: true });
          }

          const data = await page.evaluate(() => {
            const pick = (selector: string): HTMLElement | null => document.querySelector<HTMLElement>(selector);
            const rect = (selector: string): Rect | null => {
              const el = pick(selector);
              if (!el) {
                return null;
              }
              const box = el.getBoundingClientRect();
              return {
                x: Math.round(box.left + window.scrollX),
                y: Math.round(box.top + window.scrollY),
                w: Math.round(box.width),
                h: Math.round(box.height),
              };
            };
            const rectAny = (selectors: string[]): Rect | null => {
              for (const selector of selectors) {
                const value = rect(selector);
                if (value) {
                  return value;
                }
              }
              return null;
            };
            const fontPx = (selector: string): number | null => {
              const el = pick(selector);
              if (!el) {
                return null;
              }
              return Number.parseFloat(window.getComputedStyle(el).fontSize || "0");
            };
            const sectionHeight = (selector: string): number | null => rect(selector)?.h ?? null;
            const sectionHeightByIndex = (selector: string, index: number): number | null => {
              const list = Array.from(document.querySelectorAll<HTMLElement>(selector));
              const el = list[index];
              if (!el) {
                return null;
              }
              return Math.round(el.getBoundingClientRect().height);
            };
            const intersect = (a: Rect, b: Rect): boolean => {
              const overlapX = Math.min(a.x + a.w, b.x + b.w) - Math.max(a.x, b.x);
              const overlapY = Math.min(a.y + a.h, b.y + b.h) - Math.max(a.y, b.y);
              return overlapX > 1 && overlapY > 1;
            };
            const measureFooterLayout = () => {
              const footer = pick(".site-footer");
              const layout = pick(".ftr-layout");
              if (!footer || !layout) {
                return {
                  noOverlap: false,
                  overlaps: [] as string[],
                  maxVerticalGap: null as number | null,
                };
              }
              const tracked: Array<{ key: string; rect: Rect }> = [];
              const layoutChildren = Array.from(layout.children) as HTMLElement[];
              layoutChildren.forEach((child, index) => {
                const box = child.getBoundingClientRect();
                tracked.push({
                  key: `layout-${index}`,
                  rect: {
                    x: box.left + window.scrollX,
                    y: box.top + window.scrollY,
                    w: box.width,
                    h: box.height,
                  },
                });
              });
              const copy = pick(".ftr-copy");
              if (copy) {
                const box = copy.getBoundingClientRect();
                tracked.push({
                  key: "copy",
                  rect: {
                    x: box.left + window.scrollX,
                    y: box.top + window.scrollY,
                    w: box.width,
                    h: box.height,
                  },
                });
              }

              const overlaps: string[] = [];
              for (let i = 0; i < tracked.length; i += 1) {
                for (let j = i + 1; j < tracked.length; j += 1) {
                  if (intersect(tracked[i].rect, tracked[j].rect)) {
                    overlaps.push(`${tracked[i].key}:${tracked[j].key}`);
                  }
                }
              }

              let maxVerticalGap: number | null = null;
              if (window.innerWidth <= 750) {
                const sorted = [...tracked].sort((a, b) => a.rect.y - b.rect.y);
                maxVerticalGap = 0;
                for (let i = 1; i < sorted.length; i += 1) {
                  const prevBottom = sorted[i - 1].rect.y + sorted[i - 1].rect.h;
                  const gap = Math.max(0, sorted[i].rect.y - prevBottom);
                  maxVerticalGap = Math.max(maxVerticalGap, gap);
                }
              }

              return {
                noOverlap: overlaps.length === 0,
                overlaps,
                maxVerticalGap,
              };
            };
            const pageRoot = document.scrollingElement || document.documentElement;
            const headerHeight = pick(".site-header")?.getBoundingClientRect().height ?? 0;

            const headerSelectors = {
              logo: ".hdr-logo",
              phone: ".hdr-phone",
              nav: ".hdr-nav",
              actions: ".hdr-actions",
            };
            const headerRects: Record<string, Rect | null> = {};
            for (const [key, selector] of Object.entries(headerSelectors)) {
              headerRects[key] = rect(selector);
            }
            const headerInBounds = Object.values(headerRects).every((item) => {
              if (!item) {
                return false;
              }
              return item.y >= 0 && item.y + item.h <= Math.round(headerHeight);
            });

            const breadcrumbFirst = rect(".breadcrumb li:first-child");
            const cfFaqQ = rect(".c-faq .faq-q");
            const cfShowVideoRects = Array.from(document.querySelectorAll<HTMLElement>(".c-show video"))
              .slice(0, 2)
              .map((el) => {
                const box = el.getBoundingClientRect();
                return {
                  x: Math.round(box.left + window.scrollX),
                  y: Math.round(box.top + window.scrollY),
                  w: Math.round(box.width),
                  h: Math.round(box.height),
                };
              });
            const cShowTwoCols = cfShowVideoRects.length >= 2 &&
              Math.abs(cfShowVideoRects[0].y - cfShowVideoRects[1].y) <= 2;
            const cShowWidth = sectionHeight(".c-show");

            const heroTitleRect = rect(".c-hero__title");
            const heroTitleFont = fontPx(".c-hero__title");
            const heroTitleLineHeight = (() => {
              const el = pick(".c-hero__title");
              if (!el) {
                return null;
              }
              const value = window.getComputedStyle(el).lineHeight;
              if (value === "normal") {
                return heroTitleFont ? heroTitleFont * 1.2 : null;
              }
              return Number.parseFloat(value || "0");
            })();
            const heroTitleSingleLine = heroTitleRect && heroTitleLineHeight
              ? heroTitleRect.h < heroTitleLineHeight * 1.5
              : null;

            const componentsCount = document.querySelectorAll("article .field--name-field-components > .field__item").length;
            const overflowX = Math.max(0, Math.round(pageRoot.scrollWidth - pageRoot.clientWidth));
            const footerLayout = measureFooterLayout();
            const footerContacts = pick(".ftr-contacts");
            const footerExtraRows = ["+373 78 000 001", "+373 78 000 002", "+373 78 000 003"];
            const injectedNodes: HTMLElement[] = [];
            if (footerContacts) {
              for (const phone of footerExtraRows) {
                const link = document.createElement("a");
                link.href = `tel:${phone.replace(/[^0-9+]/g, "")}`;
                link.textContent = phone;
                link.dataset.qaFooterExtra = "true";
                footerContacts.appendChild(link);
                injectedNodes.push(link);
              }
            }
            const footerLayoutWithExtraContacts = measureFooterLayout();
            injectedNodes.forEach((node) => node.remove());

            return {
              pageHeight: Math.round(document.documentElement.scrollHeight),
              overflowX,
              componentsCount,
              header: {
                height: Math.round(headerHeight),
                inBounds: headerInBounds,
                rects: headerRects,
                logoWidth: headerRects.logo?.w ?? null,
              },
              footer: {
                contactsX: rect(".ftr-contacts")?.x ?? null,
                col1X: rect(".ftr-col--1")?.x ?? null,
                col2X: rect(".ftr-col--2")?.x ?? null,
                col3X: rect(".ftr-col--3")?.x ?? null,
                noOverlap: footerLayout.noOverlap,
                overlapPairs: footerLayout.overlaps,
                maxMobileGap: footerLayout.maxVerticalGap,
                noOverlapWithExtraContacts: footerLayoutWithExtraContacts.noOverlap,
                overlapPairsWithExtraContacts: footerLayoutWithExtraContacts.overlaps,
                maxMobileGapWithExtraContacts: footerLayoutWithExtraContacts.maxVerticalGap,
              },
              breadcrumbFirstX: breadcrumbFirst?.x ?? null,
              custom: {
                sectionHeights: {
                  "section.c-hero": sectionHeight(".c-hero"),
                  "section.c-intro": sectionHeight(".c-intro"),
                  "section.c-acc": sectionHeight(".c-acc"),
                  "section.c-video": sectionHeight(".c-video"),
                  "section.c-steps-head": sectionHeight(".c-steps-head"),
                  "section.c-steps": sectionHeight(".c-steps"),
                  "section.c-design-head": sectionHeight(".c-design-head"),
                  "section.c-design": sectionHeight(".c-design"),
                  "section.grid42": sectionHeightByIndex("section[data-cf-image-grid]", 0),
                  "section.c-proj-head": sectionHeight(".c-proj-head"),
                  "section.grid12": sectionHeightByIndex("section[data-cf-image-grid]", 1),
                  "section.c-cta2": sectionHeight(".c-cta2"),
                  "section.c-mat-head": sectionHeight(".c-mat-head"),
                  "section.c-logos": sectionHeight(".c-logos"),
                  "section.c-brands": sectionHeight(".c-brands"),
                  "section.c-show-head": sectionHeight(".c-show-head"),
                  "section.c-show": cShowWidth,
                  "section.c-calc": sectionHeight(".c-calc"),
                  "section.c-faq-head": sectionHeight(".c-faq-head"),
                  "section.c-faq": sectionHeight(".c-faq"),
                  "section.c-final": sectionHeight(".c-final"),
                },
                heroTitle: {
                  fontSize: heroTitleFont,
                  width: heroTitleRect?.w ?? null,
                  singleLine: heroTitleSingleLine,
                },
                subtitleFont: fontPx(".c-hero__sub"),
                statsWidth: rect(".c-stats li")?.w ?? null,
                leadWidth: rect(".c-intro .t-lead")?.w ?? null,
                hSecFont: fontPx(".h-sec"),
                accordionWidth: rect(".c-acc .acc")?.w ?? null,
                videoSize: rect(".c-video video"),
                stepsWidth: rect(".c-steps .acc")?.w ?? null,
                designMedia: rectAny([".c-design .indart-media", ".c-design .indart-media__img"]),
                gridWidth: rect(".grid3")?.w ?? null,
                faqQ: cfFaqQ,
                finalTitleWidth: rect(".c-final .h-sec")?.w ?? null,
                showTwoCols: cShowTwoCols,
              },
            };
          });

          const row: Record<string, unknown> = {
            viewport: viewport.width,
            page: pageSpec.id,
            label: pageSpec.label,
            url: pageSpec.url,
            pageHeight: data.pageHeight,
            overflowX: data.overflowX,
            componentsCount: data.componentsCount,
            consoleErrors,
            header: data.header,
            footer: data.footer,
            breadcrumbFirstX: data.breadcrumbFirstX,
            custom: data.custom,
            checks: {},
          };

          const checks: Record<string, unknown> = {};
          checks.noOverflow = data.overflowX === 0;
          checks.noConsoleErrors = consoleErrors.length === 0;
          checks.headerInBounds = Boolean((data.header as { inBounds?: boolean })?.inBounds);
          checks.headerLogoReasonableWidth = ((data.header as { logoWidth?: number | null })?.logoWidth ?? 0) <= 160;
          checks.footerNoOverlap = Boolean((data.footer as { noOverlap?: boolean })?.noOverlap);
          checks.footerNoOverlapWithExtraContacts = Boolean((data.footer as { noOverlapWithExtraContacts?: boolean })?.noOverlapWithExtraContacts);
          if ([390, 875, 1440].includes(viewport.width)) {
            const maxMobileGap = (data.footer as { maxMobileGap?: number | null }).maxMobileGap;
            const maxMobileGapExtra = (data.footer as { maxMobileGapWithExtraContacts?: number | null }).maxMobileGapWithExtraContacts;
            checks.footerGapOk = viewport.width > 750
              || ((maxMobileGap ?? 0) <= 60 && (maxMobileGapExtra ?? 0) <= 60);
          }

          if (pageSpec.id === "cf-ro" && viewport.width === 1440) {
            const sectionHeights = (data.custom as { sectionHeights: Record<string, number | null> }).sectionHeights;
            const baselineDiffs: Record<string, { actual: number | null; expected: number; delta: number | null; pass: boolean }> = {};
            for (const [key, expected] of Object.entries(CF_BASELINE_1440)) {
              const actual = key === "pageHeight" ? (data.pageHeight as number) : (sectionHeights[key] ?? null);
              baselineDiffs[key] = {
                actual,
                expected,
                delta: diff(actual, expected),
                pass: within(actual, expected, 1),
              };
            }
            checks.baseline1440 = baselineDiffs;
          }

          if (pageSpec.id.startsWith("cf-") && viewport.width >= 1728) {
            const custom = data.custom as {
              heroTitle: { fontSize: number | null; singleLine: boolean | null };
              subtitleFont: number | null;
              statsWidth: number | null;
              leadWidth: number | null;
              hSecFont: number | null;
              accordionWidth: number | null;
              videoSize: Rect | null;
              stepsWidth: number | null;
              designMedia: Rect | null;
              gridWidth: number | null;
              faqQ: Rect | null;
              finalTitleWidth: number | null;
              showTwoCols: boolean;
            };
            const expectedOffset = Math.round((viewport.width - 1600) / 2) + 10;
            checks.wixDesktop = {
              heroTitleFont: { actual: custom.heroTitle.fontSize, expected: 100.9, pass: within(custom.heroTitle.fontSize, 100.9, 0.8) },
              heroTitleSingleLine: custom.heroTitle.singleLine === true,
              subtitleFont: { actual: custom.subtitleFont, expected: 50, pass: within(custom.subtitleFont, 50, 1) },
              statsWidth: { actual: custom.statsWidth, expected: 285, pass: within(custom.statsWidth, 285, 2) },
              leadWidth: { actual: custom.leadWidth, expected: 1200, pass: within(custom.leadWidth, 1200, 3) },
              hSecFont: { actual: custom.hSecFont, expected: 60.6, pass: within(custom.hSecFont, 60.6, 0.8) },
              accordionWidth: { actual: custom.accordionWidth, expected: 1200, pass: within(custom.accordionWidth, 1200, 3) },
              videoWidth: { actual: custom.videoSize?.w ?? null, expected: 1200, pass: within(custom.videoSize?.w ?? null, 1200, 3) },
              videoHeight: { actual: custom.videoSize?.h ?? null, expected: 675, pass: within(custom.videoSize?.h ?? null, 675, 3) },
              stepsWidth: { actual: custom.stepsWidth, expected: 1210, pass: within(custom.stepsWidth, 1210, 3) },
              designWidth: { actual: custom.designMedia?.w ?? null, expected: 900, pass: within(custom.designMedia?.w ?? null, 900, 3) },
              designHeight: { actual: custom.designMedia?.h ?? null, expected: 600, pass: within(custom.designMedia?.h ?? null, 600, 3) },
              gridWidth: { actual: custom.gridWidth, expected: 1600, pass: within(custom.gridWidth, 1600, 3) },
              faqQWidth: { actual: custom.faqQ?.w ?? null, expected: 1136, pass: within(custom.faqQ?.w ?? null, 1136, 3) },
              finalTitleWidth: { actual: custom.finalTitleWidth, expected: 1200, pass: within(custom.finalTitleWidth, 1200, 3) },
              breadcrumbX: { actual: data.breadcrumbFirstX, expected: expectedOffset, pass: within(data.breadcrumbFirstX, expectedOffset, 3) },
              showTwoCols: custom.showTwoCols === true,
            };
          }

          row.checks = checks;
          rows.push(row);
        } catch (error) {
          const message = `${viewport.width}:${pageSpec.id} ${error instanceof Error ? error.message : String(error)}`;
          errors.push(message);
        } finally {
          await context.close();
        }
      }
    }
  } finally {
    await browser.close();
  }

  const heightStability = (() => {
    const out: Record<string, { heights: Record<string, number>; maxDelta: number; pass: boolean }> = {};
    for (const pageId of ["cf-ro", "cf-ru"]) {
      const picks = rows.filter((row) => row.page === pageId && [1728, 1920, 2560].includes(Number(row.viewport)));
      const heights: Record<string, number> = {};
      for (const row of picks) {
        heights[String(row.viewport)] = Number(row.pageHeight);
      }
      const values = Object.values(heights);
      const maxDelta = values.length > 0 ? Math.max(...values) - Math.min(...values) : Number.POSITIVE_INFINITY;
      out[pageId] = {
        heights,
        maxDelta,
        pass: maxDelta <= 2,
      };
    }
    return out;
  })();

  const output = {
    generatedAt: new Date().toISOString(),
    summary: {
      totalRows: rows.length,
      failures: errors.length,
      heightStability,
    },
    errors,
    results: rows,
  };

  await writeJson(OUTPUT_JSON, output);
  console.log(JSON.stringify({ output: OUTPUT_JSON, rows: rows.length, errors: errors.length }, null, 2));
}

run().catch((error) => {
  console.error(error);
  process.exitCode = 1;
});
