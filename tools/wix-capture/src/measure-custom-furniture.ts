import path from "node:path";
import { fileURLToPath } from "node:url";
import { chromium } from "playwright";
import { ensureDir, parseArgs, writeJson } from "./utils.js";

type Box = { x: number; y: number; w: number; h: number; fontSize: number };

type MetricDef = {
  key: string;
  selector: string;
};

type MetricSnapshot = Record<string, Box | null>;

type DiffRow = {
  key: string;
  ref: Box | null;
  drupal: Box | null;
  delta: { x: number | null; y: number | null; w: number | null; h: number | null; fontSize: number | null };
  within4px: boolean;
};

const TOOL_ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), "..");
const PROJECT_ROOT = path.resolve(TOOL_ROOT, "..", "..");
const OUT_DIR = path.join(PROJECT_ROOT, "artifacts", "phase7");

const VIEWPORTS = [
  { key: "1440", width: 1440, height: 900 },
  { key: "1200", width: 1200, height: 900 },
  { key: "875", width: 875, height: 900 },
  { key: "390", width: 390, height: 844 },
];

const METRICS: MetricDef[] = [
  { key: "section.hero", selector: ".c-hero" },
  { key: "section.intro", selector: ".c-intro" },
  { key: "section.acc", selector: ".c-acc" },
  { key: "section.video", selector: ".c-video" },
  { key: "section.steps-head", selector: ".c-steps-head" },
  { key: "section.steps", selector: ".c-steps" },
  { key: "section.design-head", selector: ".c-design-head" },
  { key: "section.design", selector: ".c-design" },
  { key: "section.design-grid", selector: "section[aria-label='Galerie proiecte de design']" },
  { key: "section.proj-head", selector: ".c-proj-head" },
  { key: "section.projects-grid", selector: "section[aria-label='Proiecte realizate']" },
  { key: "section.cta2", selector: ".c-cta2" },
  { key: "section.mat-head", selector: ".c-mat-head" },
  { key: "section.logos", selector: ".c-logos" },
  { key: "section.brands", selector: ".c-brands" },
  { key: "section.show-head", selector: ".c-show-head" },
  { key: "section.show", selector: ".c-show" },
  { key: "section.calc", selector: ".c-calc" },
  { key: "section.faq-head", selector: ".c-faq-head" },
  { key: "section.faq", selector: ".c-faq" },
  { key: "section.final", selector: ".c-final" },
  { key: "hero.title", selector: ".c-hero__title" },
  { key: "intro.lead", selector: ".c-intro .t-lead" },
  { key: "acc.first-item", selector: ".c-acc .acc__item:first-child" },
  { key: "grid.first-card", selector: ".grid3 .grid3__item:first-child" },
  { key: "form.name", selector: ".calc-form input[name='name']" },
  { key: "form.phone", selector: ".calc-form input[name='phone']" },
  { key: "form.category", selector: ".cb, .calc-form .form-checkboxes .form-type-checkbox:first-child" },
  { key: "faq.q1", selector: ".c-faq .faq-panel .faq-item:first-child .faq-q" },
  { key: "faq.q2", selector: ".c-faq .faq-panel .faq-item:nth-child(2) .faq-q" },
  { key: "final.button", selector: ".c-final .btn" },
];

async function prepare(page: import("playwright").Page): Promise<void> {
  await page.waitForLoadState("networkidle", { timeout: 12000 }).catch(() => undefined);
  await page.evaluate(async () => {
    if (document.fonts?.ready) {
      await document.fonts.ready;
    }
    window.scrollTo(0, 0);
  });
}

async function captureSnapshot(
  browser: import("playwright").Browser,
  url: string,
  viewport: { width: number; height: number }
): Promise<{ metrics: MetricSnapshot; overflowX: number }> {
  const context = await browser.newContext({
    viewport: { width: viewport.width, height: viewport.height },
    ignoreHTTPSErrors: true,
    locale: "ro-RO",
  });
  const page = await context.newPage();
  await page.goto(url, { waitUntil: "domcontentloaded", timeout: 120000 });
  await prepare(page);

  const metrics = await page.evaluate((defs) => {
    const out: Record<string, Box | null> = {};
    for (const def of defs) {
      const el = document.querySelector<HTMLElement>(def.selector);
      if (!el) {
        out[def.key] = null;
        continue;
      }
      const rect = el.getBoundingClientRect();
      const style = window.getComputedStyle(el);
      out[def.key] = {
        x: Math.round(rect.left + window.scrollX),
        y: Math.round(rect.top + window.scrollY),
        w: Math.round(rect.width),
        h: Math.round(rect.height),
        fontSize: Number.parseFloat(style.fontSize || "0"),
      };
    }
    return out;
  }, METRICS);

  const overflowX = await page.evaluate(() => {
    const root = document.scrollingElement || document.documentElement;
    return Math.max(0, Math.round(root.scrollWidth - root.clientWidth));
  });

  await context.close();
  return { metrics, overflowX };
}

function diffSnapshots(reference: MetricSnapshot, target: MetricSnapshot): DiffRow[] {
  return METRICS.map(({ key }) => {
    const left = reference[key];
    const right = target[key];
    if (!left || !right) {
      return {
        key,
        ref: left ?? null,
        drupal: right ?? null,
        delta: { x: null, y: null, w: null, h: null, fontSize: null },
        within4px: false,
      };
    }
    const delta = {
      x: right.x - left.x,
      y: right.y - left.y,
      w: right.w - left.w,
      h: right.h - left.h,
      fontSize: Number((right.fontSize - left.fontSize).toFixed(3)),
    };
    const within4px = Math.abs(delta.x) <= 4 &&
      Math.abs(delta.y) <= 4 &&
      Math.abs(delta.w) <= 4 &&
      Math.abs(delta.h) <= 4 &&
      Math.abs(delta.fontSize) <= 4;
    return { key, ref: left, drupal: right, delta, within4px };
  });
}

async function run(): Promise<void> {
  const args = parseArgs(process.argv.slice(2));
  const reference = String(args.reference || `file://${path.join(PROJECT_ROOT, "docs/reference/indart-custom-furniture-reference.html")}`);
  const roUrl = String(args.ro || "https://indart-site.ddev.site/mobila-la-comanda");
  const ruUrl = String(args.ru || "https://indart-site.ddev.site/ru/mebel-na-zakaz");

  await ensureDir(OUT_DIR);
  const browser = await chromium.launch({ headless: true });
  try {
    const report: Record<string, unknown> = {};
    for (const viewport of VIEWPORTS) {
      const ref = await captureSnapshot(browser, reference, viewport);
      const ro = await captureSnapshot(browser, roUrl, viewport);
      const ru = await captureSnapshot(browser, ruUrl, viewport);

      const roDiff = diffSnapshots(ref.metrics, ro.metrics);
      const ruVsRoDiff = diffSnapshots(ro.metrics, ru.metrics);

      report[viewport.key] = {
        viewport,
        ro: {
          overflowX: ro.overflowX,
          passWithin4px: roDiff.every((row) => row.within4px),
          rows: roDiff,
        },
        ru: {
          overflowX: ru.overflowX,
          rowsVsRo: ruVsRoDiff,
        },
      };
    }

    const outFile = path.join(OUT_DIR, "custom-measure.json");
    await writeJson(outFile, report);
    console.log(JSON.stringify({ output: outFile }, null, 2));
  } finally {
    await browser.close();
  }
}

run().catch((error) => {
  console.error(error);
  process.exitCode = 1;
});

