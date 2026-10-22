import path from "node:path";
import { fileURLToPath } from "node:url";
import { chromium } from "playwright";
import { ensureDir, parseArgs, writeJson } from "./utils.js";

type Box = { x: number; y: number; width: number; height: number };

type SectionSample = {
  key: string;
  box: Box;
  fontFamily: string;
  overflowCount: number;
  overlapCount: number;
};

type PromoCardCheck = {
  expectedSubtitleVisible: boolean;
  cardCount: number;
  missingTitleCount: number;
  missingKickerCount: number;
  badSubtitleVisibilityCount: number;
  pass: boolean;
};

type PageSample = {
  sections: SectionSample[];
  promoCheck: PromoCardCheck;
};

const TOOL_ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), "..");
const PROJECT_ROOT = path.resolve(TOOL_ROOT, "..", "..");
const CAPTURE_DIR = path.join(PROJECT_ROOT, "capture");
const OUTPUT_ROOT = path.join(CAPTURE_DIR, "reference-measure-ru-structure");

const VIEWPORTS: Record<string, { width: number; height: number; isMobile?: boolean }> = {
  "1440": { width: 1440, height: 900 },
  "1200": { width: 1200, height: 900 },
  "1001": { width: 1001, height: 900 },
  "875": { width: 875, height: 900 },
  "751": { width: 751, height: 900 },
  "390": { width: 390, height: 844, isMobile: true },
};

const SECTION_SELECTORS: Array<{ key: string; selector: string }> = [
  { key: "hero", selector: "section.hero[data-component='hero-video']" },
  { key: "usp", selector: "section.usp[data-component='icon-grid']" },
  { key: "promo", selector: "section.promo[data-component='image-card-pair']" },
  { key: "catalog_head", selector: "section.catalog-head[data-component='section-heading']" },
  { key: "catalog_grid", selector: "div.cat-grid" },
  { key: "why", selector: "section.why[data-component='icon-grid']" },
  { key: "footer", selector: "footer.site-footer[data-component='site-footer']" },
];

async function samplePage(url: string, viewport: { width: number; height: number; isMobile?: boolean }): Promise<PageSample> {
  const browser = await chromium.launch({ headless: true });
  try {
    const context = await browser.newContext({
      viewport: { width: viewport.width, height: viewport.height },
      deviceScaleFactor: 1,
      isMobile: viewport.isMobile ?? false,
      locale: "ro-RO",
    });
    const page = await context.newPage();
    await page.goto(url, { waitUntil: "domcontentloaded", timeout: 90000 });
    await page.waitForLoadState("networkidle", { timeout: 10000 }).catch(() => undefined);
    await page.evaluate(async () => {
      if ("fonts" in document) {
        await (document as Document & { fonts: FontFaceSet }).fonts.ready;
      }
    });
    const sample = await page.evaluate((selectors) => {
      const toBox = (rect: DOMRect): Box => ({
        x: Math.round(rect.left + window.scrollX),
        y: Math.round(rect.top + window.scrollY),
        width: Math.round(rect.width),
        height: Math.round(rect.height),
      });
      const intersectArea = (a: DOMRect, b: DOMRect): number => {
        const x = Math.max(0, Math.min(a.right, b.right) - Math.max(a.left, b.left));
        const y = Math.max(0, Math.min(a.bottom, b.bottom) - Math.max(a.top, b.top));
        return x * y;
      };

      const sections: SectionSample[] = [];
      for (const item of selectors) {
        const root = document.querySelector(item.selector);
        if (!root) {
          continue;
        }
        const rootRect = root.getBoundingClientRect();
        const computed = window.getComputedStyle(root);
        let overflowCount = 0;

        const walker = document.createTreeWalker(root, NodeFilter.SHOW_TEXT);
        const textRects: DOMRect[] = [];
        while (walker.nextNode()) {
          const node = walker.currentNode as Text;
          const text = (node.textContent || "").replace(/\s+/g, " ").trim();
          if (text === "") {
            continue;
          }
          const parent = node.parentElement;
          if (!parent) {
            continue;
          }
          const cs = window.getComputedStyle(parent);
          if (cs.display === "none" || cs.visibility === "hidden") {
            continue;
          }
          const range = document.createRange();
          range.selectNodeContents(node);
          const rect = range.getBoundingClientRect();
          if (rect.width < 1 || rect.height < 1) {
            continue;
          }
          textRects.push(rect);
          if (
            rect.left < rootRect.left - 1 ||
            rect.right > rootRect.right + 1 ||
            rect.top < rootRect.top - 1 ||
            rect.bottom > rootRect.bottom + 1
          ) {
            overflowCount += 1;
          }
        }

        let overlapCount = 0;
        for (let i = 0; i < textRects.length; i += 1) {
          for (let j = i + 1; j < textRects.length; j += 1) {
            if (intersectArea(textRects[i], textRects[j]) > 1) {
              overlapCount += 1;
            }
          }
        }

        sections.push({
          key: item.key,
          box: toBox(rootRect),
          fontFamily: computed.fontFamily,
          overflowCount,
          overlapCount,
        });
      }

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
      let cardCount = 0;
      let missingTitleCount = 0;
      let missingKickerCount = 0;
      let badSubtitleVisibilityCount = 0;
      const promoRoot = document.querySelector("section.promo[data-component='image-card-pair']");
      if (promoRoot) {
        const cards = Array.from(promoRoot.querySelectorAll(".card"));
        cardCount = cards.length;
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
      }

      return {
        sections,
        promoCheck: {
          expectedSubtitleVisible,
          cardCount,
          missingTitleCount,
          missingKickerCount,
          badSubtitleVisibilityCount,
          pass: cardCount > 0 &&
            missingTitleCount === 0 &&
            missingKickerCount === 0 &&
            badSubtitleVisibilityCount === 0,
        },
      };
    }, SECTION_SELECTORS);
    await context.close();
    return sample;
  } finally {
    await browser.close();
  }
}

async function run(): Promise<void> {
  const args = parseArgs(process.argv.slice(2));
  const viewportKey = String(args.viewport || "1440");
  const viewport = VIEWPORTS[viewportKey];
  if (!viewport) {
    throw new Error(`Unknown viewport "${viewportKey}". Use one of ${Object.keys(VIEWPORTS).join(", ")}.`);
  }

  const roUrl = String(args.ro || "https://indart-site.ddev.site/");
  const ruUrl = String(args.ru || "https://indart-site.ddev.site/ru");

  const outDir = path.join(OUTPUT_ROOT, viewportKey);
  await ensureDir(outDir);

  const ro = await samplePage(roUrl, viewport);
  const ru = await samplePage(ruUrl, viewport);
  const roByKey = new Map(ro.sections.map((section) => [section.key, section]));
  const ruByKey = new Map(ru.sections.map((section) => [section.key, section]));

  const sectionOrderRo = ro.sections.map((section) => section.key);
  const sectionOrderRu = ru.sections.map((section) => section.key);
  const sameSectionOrder = JSON.stringify(sectionOrderRo) === JSON.stringify(sectionOrderRu);

  const sectionChecks = ro.sections.map((section) => {
    const ruSection = ruByKey.get(section.key);
    if (!ruSection) {
      return {
        key: section.key,
        presentInRu: false,
        xDelta: null,
        widthDelta: null,
        heightRatio: null,
        sameFont: false,
        withinXWidthRule: false,
        withinHeightRule: false,
      };
    }
    const xDelta = ruSection.box.x - section.box.x;
    const widthDelta = ruSection.box.width - section.box.width;
    const heightRatio = section.box.height > 0 ? ruSection.box.height / section.box.height : 1;
    const sameFont = ruSection.fontFamily === section.fontFamily;
    const withinXWidthRule = Math.abs(xDelta) <= 4 && Math.abs(widthDelta) <= 4;
    const withinHeightRule = heightRatio >= 0.85 && heightRatio <= 1.15;
    return {
      key: section.key,
      presentInRu: true,
      xDelta,
      widthDelta,
      heightRatio: Number(heightRatio.toFixed(3)),
      sameFont,
      withinXWidthRule,
      withinHeightRule,
    };
  });

  const hasOverflowOrOverlap = ru.sections.some((section) => section.overflowCount > 0 || section.overlapCount > 0);
  const pass = sameSectionOrder &&
    sectionChecks.every((check) => check.presentInRu && check.sameFont && check.withinXWidthRule && check.withinHeightRule) &&
    !hasOverflowOrOverlap &&
    ru.promoCheck.pass;

  const result = {
    viewport: viewportKey,
    roUrl,
    ruUrl,
    sameSectionOrder,
    sectionOrderRo,
    sectionOrderRu,
    sectionChecks,
    ruDiagnostics: ru.sections.map((section) => ({
      key: section.key,
      overflowCount: section.overflowCount,
      overlapCount: section.overlapCount,
    })),
    promoCheckRu: ru.promoCheck,
    promoCheckRo: ro.promoCheck,
    pass,
  };

  await writeJson(path.join(outDir, "result.json"), result);
  console.log(JSON.stringify({
    viewport: viewportKey,
    pass,
    sameSectionOrder,
    output: path.relative(CAPTURE_DIR, path.join(outDir, "result.json")),
  }, null, 2));
}

run().catch((error) => {
  console.error(error);
  process.exitCode = 1;
});
