import path from "node:path";
import { fileURLToPath } from "node:url";
import { chromium, type Browser, type BrowserContext, type ElementHandle, type Page } from "playwright";
import { ensureDir, parseArgs, writeJson } from "./utils.js";

type CheckResult = {
  pass: boolean;
  details: Record<string, unknown>;
};

const TOOL_ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), "..");
const PROJECT_ROOT = path.resolve(TOOL_ROOT, "..", "..");
const OUTPUT_ROOT = path.join(PROJECT_ROOT, "artifacts", "phase4b-polish2");

const LIME = "rgb(176, 203, 31)";
const HEADER_TEXT = "rgb(240, 240, 240)";
const BLACK = "rgb(0, 0, 0)";

async function css(handle: ElementHandle, prop: string): Promise<string> {
  return handle.evaluate((node, property) => window.getComputedStyle(node as Element).getPropertyValue(property), prop);
}

async function pseudoCss(handle: ElementHandle, pseudo: string, prop: string): Promise<string> {
  return handle.evaluate(
    (node, payload) => window.getComputedStyle(node as Element, payload.pseudo).getPropertyValue(payload.prop),
    { pseudo, prop },
  );
}

async function firstHandle(page: Page, selector: string): Promise<ElementHandle | null> {
  return page.locator(selector).first().elementHandle();
}

async function wait(ms: number): Promise<void> {
  return new Promise((resolve) => setTimeout(resolve, ms));
}

async function openDrawerWithMouse(page: Page): Promise<void> {
  await page.click("#burger");
  await page.waitForFunction(() => document.querySelector(".drawer")?.getAttribute("aria-hidden") === "false");
}

async function closeDrawerWithMouse(page: Page): Promise<void> {
  const drawerOpen = await page.evaluate(() => document.querySelector(".drawer")?.getAttribute("aria-hidden") === "false");
  if (drawerOpen) {
    await page.click("#drawerBackdrop");
    await page.waitForFunction(() => document.querySelector(".drawer")?.getAttribute("aria-hidden") === "true");
  }
}

async function screenshotElement(page: Page, selector: string, outPath: string): Promise<boolean> {
  const handle = await firstHandle(page, selector);
  if (!handle) {
    return false;
  }
  await handle.scrollIntoViewIfNeeded().catch(() => undefined);
  const box = await handle.boundingBox();
  if (!box) {
    return false;
  }
  const viewport = page.viewportSize();
  if (!viewport) {
    return false;
  }
  const clip = {
    x: Math.max(0, box.x - 12),
    y: Math.max(0, box.y - 12),
    width: Math.min(viewport.width, box.width + 24),
    height: Math.min(viewport.height, box.height + 24),
  };
  if (clip.width <= 1 || clip.height <= 1 || clip.x >= viewport.width || clip.y >= viewport.height) {
    return false;
  }
  await page.screenshot({
    path: outPath,
    clip,
  });
  return true;
}

async function checkHoverDarkening(page: Page): Promise<CheckResult> {
  await page.goto("https://indart-site.ddev.site/", { waitUntil: "networkidle", timeout: 120000 });

  const checks: Array<{ key: string; selector: string }> = [
    { key: "promo", selector: "section.promo[data-component='image-card-pair'] .card" },
    { key: "category", selector: "[data-component='category-card']" },
  ];

  const details: Record<string, unknown> = {};
  let pass = true;

  for (const check of checks) {
    const card = await firstHandle(page, check.selector);
    if (!card) {
      details[check.key] = { found: false };
      pass = false;
      continue;
    }

    await card.scrollIntoViewIfNeeded().catch(() => undefined);
    const box = await card.boundingBox();
    if (!box) {
      details[check.key] = { found: true, bbox: null };
      pass = false;
      continue;
    }

    const bg = (await css(card, "background-color")).trim();
    await page.mouse.move(box.x + box.width / 2, box.y + box.height / 2);
    await wait(170);
    const opacity = await card.evaluate((node) => {
      const img = (node as Element).querySelector("img");
      if (!img) {
        return "";
      }
      return window.getComputedStyle(img).opacity;
    });

    const itemPass = bg === BLACK && Math.abs(Number.parseFloat(opacity) - 0.5) <= 0.02;
    if (!itemPass) {
      pass = false;
    }
    details[check.key] = {
      found: true,
      backgroundColor: bg,
      imageOpacityAfterHover150ms: opacity,
      pass: itemPass,
    };
  }

  return { pass, details };
}

async function checkActiveStates(page: Page, route: string): Promise<CheckResult> {
  await page.goto(`https://indart-site.ddev.site${route}`, { waitUntil: "networkidle", timeout: 120000 });
  const details: Record<string, unknown> = { route };
  let pass = true;

  const headerActive = await firstHandle(page, ".hdr-nav > ul > li > a[aria-current='page']");
  if (!headerActive) {
    pass = false;
    details.header = { found: false };
  } else {
    const text = ((await headerActive.textContent()) || "").trim();
    const color = (await css(headerActive, "color")).trim();
    const afterColor = (await pseudoCss(headerActive, "::after", "background-color")).trim();
    const afterHeight = (await pseudoCss(headerActive, "::after", "height")).trim();
    const itemPass = color === HEADER_TEXT && afterColor === LIME && afterHeight === "2px";
    pass = pass && itemPass;
    details.header = {
      found: true,
      text,
      color,
      underlineColor: afterColor,
      underlineHeight: afterHeight,
      pass: itemPass,
    };
  }

  await openDrawerWithMouse(page);
  const drawerActive = await firstHandle(page, ".drawer__nav > ul > li > .row > a[aria-current='page']");
  if (!drawerActive) {
    pass = false;
    details.drawer = { found: false };
  } else {
    const text = ((await drawerActive.textContent()) || "").trim();
    const color = (await css(drawerActive, "color")).trim();
    const borderWidth = (await css(drawerActive, "border-left-width")).trim();
    const borderColor = (await css(drawerActive, "border-left-color")).trim();
    const itemPass = color === LIME && borderWidth === "2px" && borderColor === LIME;
    pass = pass && itemPass;
    details.drawer = {
      found: true,
      text,
      color,
      borderWidth,
      borderColor,
      pass: itemPass,
    };
  }

  await closeDrawerWithMouse(page);
  return { pass, details };
}

async function tabUntil(page: Page, predicate: () => Promise<boolean>, maxTabs = 30): Promise<boolean> {
  for (let i = 0; i < maxTabs; i += 1) {
    if (await predicate()) {
      return true;
    }
    await page.keyboard.press("Tab");
    await wait(30);
  }
  return predicate();
}

async function checkFocusBehavior(page: Page, outDir: string): Promise<CheckResult> {
  await page.goto("https://indart-site.ddev.site/", { waitUntil: "networkidle", timeout: 120000 });
  const details: Record<string, unknown> = {};
  let pass = true;

  await openDrawerWithMouse(page);
  const focusAfterOpen = await page.evaluate(() => (document.activeElement as HTMLElement | null)?.id || "");
  const closeIsFocused = await page.evaluate(() => (document.activeElement as HTMLElement | null)?.id === "drawerClose");
  const mouseOpenPass = focusAfterOpen === "drawer" && !closeIsFocused;
  pass = pass && mouseOpenPass;
  details.mouseOpen = {
    activeElementId: focusAfterOpen,
    closeFocused: closeIsFocused,
    pass: mouseOpenPass,
  };

  const closeMouseShot = path.join(outDir, "focus-close-after-mouse-open.png");
  await screenshotElement(page, "#drawerClose", closeMouseShot);

  await closeDrawerWithMouse(page);
  await page.evaluate(() => window.scrollTo(0, 0));
  await page.click("body", { position: { x: 4, y: 4 } });
  await page.keyboard.press("Tab");
  const burgerFocused = await tabUntil(page, async () => {
    return page.evaluate(() => (document.activeElement as HTMLElement | null)?.id === "burger");
  }, 80);

  const burgerOutlineColor = burgerFocused
    ? await page.$eval("#burger", (node) => getComputedStyle(node).outlineColor)
    : "";
  const burgerOutlineWidth = burgerFocused
    ? await page.$eval("#burger", (node) => getComputedStyle(node).outlineWidth)
    : "";
  const burgerKeyboardPass = burgerFocused && burgerOutlineWidth === "2px" && burgerOutlineColor.trim() === LIME;
  pass = pass && burgerKeyboardPass;
  details.keyboardBurger = {
    focused: burgerFocused,
    outlineWidth: burgerOutlineWidth,
    outlineColor: burgerOutlineColor,
    pass: burgerKeyboardPass,
  };

  const burgerShot = path.join(outDir, "focus-burger-keyboard.png");
  await screenshotElement(page, "#burger", burgerShot);

  if (burgerFocused) {
    await page.keyboard.press("Enter");
    await page.waitForFunction(() => document.querySelector(".drawer")?.getAttribute("aria-hidden") === "false");
    const closeFocused = await tabUntil(page, async () => {
      return page.evaluate(() => (document.activeElement as HTMLElement | null)?.id === "drawerClose");
    }, 120);
    const closeOutlineColor = closeFocused
      ? await page.$eval("#drawerClose", (node) => getComputedStyle(node).outlineColor)
      : "";
    const closeOutlineWidth = closeFocused
      ? await page.$eval("#drawerClose", (node) => getComputedStyle(node).outlineWidth)
      : "";
    const closeKeyboardPass = closeFocused && closeOutlineWidth === "2px" && closeOutlineColor.trim() === LIME;
    pass = pass && closeKeyboardPass;
    details.keyboardClose = {
      focused: closeFocused,
      outlineWidth: closeOutlineWidth,
      outlineColor: closeOutlineColor,
      pass: closeKeyboardPass,
    };
  } else {
    pass = false;
    details.keyboardClose = { focused: false, pass: false };
  }

  const closeKeyboardShot = path.join(outDir, "focus-close-keyboard.png");
  await screenshotElement(page, "#drawerClose", closeKeyboardShot);

  return { pass, details };
}

async function checkSocialLinks(page: Page, outDir: string): Promise<CheckResult> {
  await page.goto("https://indart-site.ddev.site/", { waitUntil: "networkidle", timeout: 120000 });
  const expected = new Set([
    "https://www.instagram.com/",
    "https://www.facebook.com/",
    "https://www.youtube.com/",
    "https://www.tiktok.com/",
  ]);

  const footerLinks = await page.$$eval(".ftr-social__link", (nodes) =>
    nodes.map((node) => (node as HTMLAnchorElement).href),
  );
  const footerPass = footerLinks.length === 4 && footerLinks.every((href) => expected.has(href));
  await screenshotElement(page, ".ftr-social", path.join(outDir, "social-footer.png"));

  await openDrawerWithMouse(page);
  const drawerLinks = await page.$$eval(".drawer__social a", (nodes) =>
    nodes.map((node) => (node as HTMLAnchorElement).href),
  );
  const drawerPass = drawerLinks.length === 4 && drawerLinks.every((href) => expected.has(href));
  await screenshotElement(page, ".drawer__social", path.join(outDir, "social-drawer.png"));
  await closeDrawerWithMouse(page);

  return {
    pass: footerPass && drawerPass,
    details: {
      footer: { count: footerLinks.length, links: footerLinks, pass: footerPass },
      drawer: { count: drawerLinks.length, links: drawerLinks, pass: drawerPass },
    },
  };
}

type IconAlignmentRow = {
  scope: "footer" | "drawer";
  viewport: 1440 | 390;
  iconIndex: number;
  deltaX: number;
  deltaY: number;
  pass: boolean;
};

async function collectIconAlignmentRows(context: BrowserContext, viewport: 1440 | 390, outDir: string): Promise<IconAlignmentRow[]> {
  const page = await context.newPage();
  await page.goto("https://indart-site.ddev.site/", { waitUntil: "networkidle", timeout: 120000 });

  const collectRows = async (selector: string, scope: "footer" | "drawer"): Promise<IconAlignmentRow[]> => {
    return page.$$eval(selector, (nodes, payload) => {
      return nodes.map((node, index) => {
        const svg = node as SVGSVGElement;
        const circle = svg.querySelector("circle");
        const glyphs = Array.from(svg.querySelectorAll("path"));
        if (!circle || glyphs.length === 0) {
          return {
            scope: payload.scope,
            viewport: payload.viewport,
            iconIndex: index,
            deltaX: Number.NaN,
            deltaY: Number.NaN,
            pass: false,
          };
        }

        const circleRect = circle.getBoundingClientRect();
        const circleCenterX = circleRect.left + circleRect.width / 2;
        const circleCenterY = circleRect.top + circleRect.height / 2;

        let minX = Number.POSITIVE_INFINITY;
        let minY = Number.POSITIVE_INFINITY;
        let maxX = Number.NEGATIVE_INFINITY;
        let maxY = Number.NEGATIVE_INFINITY;
        glyphs.forEach((glyph) => {
          const glyphRect = glyph.getBoundingClientRect();
          minX = Math.min(minX, glyphRect.left);
          minY = Math.min(minY, glyphRect.top);
          maxX = Math.max(maxX, glyphRect.right);
          maxY = Math.max(maxY, glyphRect.bottom);
        });
        const glyphCenterX = (minX + maxX) / 2;
        const glyphCenterY = (minY + maxY) / 2;

        const deltaX = Math.round((glyphCenterX - circleCenterX) * 100) / 100;
        const deltaY = Math.round((glyphCenterY - circleCenterY) * 100) / 100;
        const pass = Math.abs(deltaX) <= 1 && Math.abs(deltaY) <= 1;

        return {
          scope: payload.scope,
          viewport: payload.viewport,
          iconIndex: index,
          deltaX,
          deltaY,
          pass,
        };
      });
    }, { scope, viewport });
  };

  const footerRows = await collectRows(".ftr-social__icon svg", "footer");
  await screenshotElement(page, ".ftr-social", path.join(outDir, `social-footer-${viewport}.png`));

  await openDrawerWithMouse(page);
  const drawerRows = await collectRows(".drawer__social-icon svg", "drawer");
  await screenshotElement(page, ".drawer__social", path.join(outDir, `social-drawer-${viewport}.png`));

  await context.close();
  return [...footerRows, ...drawerRows];
}

async function checkIconCentering(browser: Browser, outDir: string): Promise<CheckResult> {
  const viewports: Array<{ width: 1440 | 390; height: number }> = [
    { width: 1440, height: 900 },
    { width: 390, height: 844 },
  ];
  const rows: IconAlignmentRow[] = [];

  for (const viewport of viewports) {
    const context = await browser.newContext({
      viewport: { width: viewport.width, height: viewport.height },
      deviceScaleFactor: 1,
      ignoreHTTPSErrors: true,
    });
    const viewportRows = await collectIconAlignmentRows(context, viewport.width, outDir);
    rows.push(...viewportRows);
  }

  const pass = rows.length > 0 && rows.every((row) => row.pass);
  return {
    pass,
    details: {
      rows,
      tolerancePx: 1,
      screenshots: [
        `social-footer-1440.png`,
        `social-drawer-1440.png`,
        `social-footer-390.png`,
        `social-drawer-390.png`,
      ],
    },
  };
}

async function run(): Promise<void> {
  const args = parseArgs(process.argv.slice(2));
  const outDir = path.join(OUTPUT_ROOT, String(args.out || "playwright-checks"));
  const outFile = path.join(outDir, "report.json");
  await ensureDir(outDir);

  const browser = await chromium.launch({ headless: true });
  const context = await browser.newContext({
    viewport: { width: 1440, height: 900 },
    deviceScaleFactor: 1,
    ignoreHTTPSErrors: true,
  });
  const page = await context.newPage();

  try {
    const hover = await checkHoverDarkening(page);
    const activeHome = await checkActiveStates(page, "/");
    const activeCatalog = await checkActiveStates(page, "/catalog/dormitor");
    const focus = await checkFocusBehavior(page, outDir);
    const social = await checkSocialLinks(page, outDir);
    const iconCentering = await checkIconCentering(browser, outDir);

    const report = {
      generatedAt: new Date().toISOString(),
      checks: {
        hover,
        activeHome,
        activeCatalog,
        focus,
        social,
        iconCentering,
      },
      pass: hover.pass && activeHome.pass && activeCatalog.pass && focus.pass && social.pass && iconCentering.pass,
    };

    await writeJson(outFile, report);
    console.log(JSON.stringify({ pass: report.pass, output: outFile, checks: report.checks }, null, 2));
  } finally {
    await context.close();
    await browser.close();
  }
}

run().catch((error) => {
  console.error(error);
  process.exitCode = 1;
});
