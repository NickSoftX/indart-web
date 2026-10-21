import fs from "node:fs";
import path from "node:path";
import { fileURLToPath } from "node:url";
import { chromium } from "playwright";
import { SOURCE_BASE_URL, SOURCE_PREFIX } from "./config.js";
import { parseArgs } from "./utils.js";
import { writeJson } from "./utils.js";

type ContentJson = {
  sections?: Array<{
    index?: number;
    texts?: Array<{ text: string; visibility?: string | Record<string, string> }>;
  }>;
  header?: {
    menuItems?: Array<{ label: string }>;
    phones?: string[];
    languageSwitcher?: Array<{ label: string }>;
  };
  footer?: {
    contacts?: string[];
    columns?: Array<Array<{ label: string }>>;
    copyright?: string;
  };
  chatWidget?: { labels?: string[] };
};

const TOOL_ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), "..");
const PROJECT_ROOT = path.resolve(TOOL_ROOT, "..", "..");
const CONTENT_JSON_PATH = path.join(PROJECT_ROOT, "capture", "pages", "home", "content.json");
const HOME_CAPTURE_DIR = path.join(PROJECT_ROOT, "capture", "pages", "home");
const DEFAULT_TARGET = "https://indart-site.ddev.site";
const DEFAULT_WIX = `${SOURCE_BASE_URL}${SOURCE_PREFIX}`;

type VisibleTextNode = {
  text: string;
  normalized: string;
  selector: string;
  tag: string;
  bbox: { x: number; y: number; width: number; height: number };
};

type TextSnapshot = {
  visibleNodes: VisibleTextNode[];
  allTexts: string[];
};

function normalize(value: string): string {
  return value
    .replace(/&nbsp;/gi, " ")
    .replace(/\s+/g, " ")
    .replace(/\u00a0/g, " ")
    .replace(/\u200b/g, "")
    .replace(/\s+([,.;:!?])/g, "$1")
    .replace(/([,.;:!?])\s+/g, "$1 ")
    .toLowerCase()
    .trim();
}

function isUsefulContactLine(value: string): boolean {
  const line = normalize(value);
  if (line === "") {
    return false;
  }
  if (/^\d{2,3}(?:\s?\d{2,3}){2,3}$/.test(line)) {
    return true;
  }
  if (line.includes("@")) {
    return true;
  }
  if (line.includes("chișinău")) {
    return true;
  }
  if (line.startsWith("©")) {
    return true;
  }
  return false;
}

function collectExpectedTexts(content: ContentJson, viewportName: string): string[] {
  const allowedStates = new Set(["visible", "hover-only", ""]);
  const values: string[] = [];
  for (const section of content.sections ?? []) {
    if (section.index === 7) {
      // Footer content is validated through structured footer payloads.
      continue;
    }
    for (const text of section.texts ?? []) {
      const visibility = text.visibility;
      if (typeof visibility === "string") {
        if (!allowedStates.has(visibility)) {
          continue;
        }
      }
      if (visibility && typeof visibility === "object") {
        const state = visibility[viewportName] ?? visibility.default ?? "visible";
        if (!allowedStates.has(state)) {
          continue;
        }
      }
      values.push(text.text);
    }
  }
  const headerMenuItems =
    (content.header?.menuItems ?? []).length > 0
      ? (content.header?.menuItems ?? [])
      : [{ label: "Principala" }, { label: "Catalog" }, { label: "Mobila la comanda" }, { label: "FAQ" }, { label: "Contacte" }];
  for (const item of headerMenuItems) {
    values.push(item.label);
  }
  for (const item of content.header?.phones ?? []) {
    values.push(item);
  }
  for (const item of content.header?.languageSwitcher ?? []) {
    values.push(item.label);
  }
  for (const item of content.footer?.contacts ?? []) {
    if (isUsefulContactLine(item)) {
      values.push(item);
    }
  }
  for (const col of content.footer?.columns ?? []) {
    for (const link of col) {
      values.push(link.label);
    }
  }
  if (content.footer?.copyright) {
    values.push(content.footer.copyright);
  }
  for (const item of content.chatWidget?.labels ?? []) {
    values.push(item);
  }

  return [...new Set(values.map(normalize).filter((value) => value.length >= 2 && value !== "​"))];
}

function viewportByName(name: string): { width: number; height: number } {
  if (name === "mobile") {
    return { width: 390, height: 844 };
  }
  if (name === "bp-535") {
    return { width: 535, height: 900 };
  }
  if (name === "bp-875") {
    return { width: 875, height: 900 };
  }
  if (name === "bp-1300") {
    return { width: 1300, height: 900 };
  }
  return { width: 1440, height: 900 };
}

function buildPageUrl(base: string, pagePath: string, containsSourcePrefix: boolean): string {
  const normalizedBase = base.endsWith("/") ? base.slice(0, -1) : base;
  const normalizedPath = pagePath === "/" ? "" : pagePath;
  if (containsSourcePrefix) {
    return `${normalizedBase}${normalizedPath}`;
  }
  return `${normalizedBase}${normalizedPath}`;
}

async function extractTextSnapshot(url: string, viewportName: string, wixMode: boolean): Promise<TextSnapshot> {
  const browser = await chromium.launch({ headless: true });
  const viewport = viewportByName(viewportName);
  const context = await browser.newContext({ viewport });
  const page = await context.newPage();
  try {
    console.log(`[text-check] loading ${url} viewport=${viewportName} wixMode=${wixMode}`);
    await page.goto(url, { waitUntil: "domcontentloaded", timeout: 90000 });
    await page.waitForLoadState("networkidle", { timeout: 8000 }).catch(() => undefined);
    if (wixMode) {
      const totalHeight = await page.evaluate(() => document.documentElement.scrollHeight || document.body.scrollHeight || 0);
      const steps = Math.max(10, Math.ceil(totalHeight / 450));
      for (let i = 0; i <= steps; i += 1) {
        const y = Math.floor((totalHeight * i) / steps);
        await page.evaluate((scrollY) => window.scrollTo({ top: scrollY, behavior: "auto" }), y);
        await page.waitForTimeout(120);
      }
      await page.waitForTimeout(300);
      await page.evaluate(() => {
        for (const badge of Array.from(document.querySelectorAll<HTMLElement>("a[href*='wix.com'], [class*='wix'][class*='badge']"))) {
          badge.style.setProperty("display", "none", "important");
          badge.style.setProperty("visibility", "hidden", "important");
        }
      });
    }
    await page.waitForTimeout(350);
    try {
      return await page.evaluate(() => {
      const isVisible = (element: Element): boolean => {
        let current: Element | null = element;
        let opacity = 1;
        while (current) {
          const cs = window.getComputedStyle(current);
          if (cs.display === "none" || cs.visibility === "hidden") {
            return false;
          }
          opacity *= Number.parseFloat(cs.opacity || "1");
          current = current.parentElement;
        }
        return opacity > 0.02;
      };
      const makeSelector = (node: Element): string => {
        if ((node as HTMLElement).id) {
          return `#${CSS.escape((node as HTMLElement).id)}`;
        }
        const parts: string[] = [];
        let current: Element | null = node;
        while (current && parts.length < 7) {
          const parentEl: Element | null = current.parentElement;
          const tag = current.tagName.toLowerCase();
          if (!parentEl) {
            parts.unshift(tag);
            break;
          }
          const siblings = Array.from(parentEl.children as HTMLCollectionOf<Element>).filter(
            (item: Element) => item.tagName === current?.tagName
          );
          parts.unshift(`${tag}:nth-of-type(${siblings.indexOf(current) + 1})`);
          current = parentEl;
        }
        return parts.join(" > ");
      };

      const out: VisibleTextNode[] = [];
      const seen = new Set<string>();
      const walker = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT);
      while (walker.nextNode()) {
        const textNode = walker.currentNode as Text;
        const text = (textNode.textContent || "").replace(/\s+/g, " ").replace(/\u00a0/g, " ").trim();
        if (text.length < 2 || text === "​") {
          continue;
        }
        const parent = textNode.parentElement;
        if (!parent || !isVisible(parent)) {
          continue;
        }
        const range = document.createRange();
        range.selectNodeContents(textNode);
        const rect = range.getBoundingClientRect();
        if (rect.width < 2 || rect.height < 2) {
          continue;
        }
        const normalized = text.replace(/\s+/g, " ").trim();
        const key = `${normalized}|${Math.round(rect.left)}|${Math.round(rect.top)}|${Math.round(rect.width)}|${Math.round(rect.height)}`;
        if (seen.has(key)) {
          continue;
        }
        seen.add(key);
        out.push({
          text,
          normalized,
          selector: makeSelector(parent),
          tag: parent.tagName.toLowerCase(),
          bbox: {
            x: Math.round(rect.left + window.scrollX),
            y: Math.round(rect.top + window.scrollY),
            width: Math.round(rect.width),
            height: Math.round(rect.height),
          },
        });
      }
      const allTexts: string[] = [];
      const allSeen = new Set<string>();
      const allWalker = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT);
      while (allWalker.nextNode()) {
        const textNode = allWalker.currentNode as Text;
        const parent = textNode.parentElement;
        if (!parent) {
          continue;
        }
        const parentTag = parent.tagName.toLowerCase();
        if (parentTag === "script" || parentTag === "style" || parentTag === "noscript") {
          continue;
        }
        const text = (textNode.textContent || "").replace(/\s+/g, " ").replace(/\u00a0/g, " ").replace(/\u200b/g, "").trim();
        if (text.length < 2) {
          continue;
        }
        if (!allSeen.has(text)) {
          allSeen.add(text);
          allTexts.push(text);
        }
      }

      return {
        visibleNodes: out,
        allTexts,
      };
      });
    } catch (error) {
      const closed = page.isClosed();
      throw new Error(`visible text extraction failed for ${url} (closed=${closed}): ${String(error)}`);
    }
  } finally {
    await context.close();
    await browser.close();
  }
}

function uniqueNormalized(nodes: VisibleTextNode[]): string[] {
  return [...new Set(nodes.map((item) => normalize(item.normalized)).filter((item) => item.length >= 2 && item !== "​"))];
}

function hasLooseMatch(expectedText: string, available: string[]): boolean {
  if (available.includes(expectedText)) {
    return true;
  }
  if (expectedText.length < 4) {
    return false;
  }
  return available.some((candidate) => candidate.includes(expectedText) || expectedText.includes(candidate));
}

async function run(): Promise<void> {
  const args = parseArgs(process.argv.slice(2));
  if (!fs.existsSync(CONTENT_JSON_PATH)) {
    throw new Error(`Missing content json: ${CONTENT_JSON_PATH}`);
  }
  const content = JSON.parse(fs.readFileSync(CONTENT_JSON_PATH, "utf8")) as ContentJson;
  const targetBase = typeof args.target === "string" ? args.target : DEFAULT_TARGET;
  const pagePath = typeof args.page === "string" ? args.page : "/";
  const wixBase = typeof args.wix === "string" ? args.wix : DEFAULT_WIX;
  const viewportName = typeof args.viewport === "string" ? args.viewport : "desktop";

  const targetUrl = buildPageUrl(targetBase, pagePath, false);
  const wixUrl = buildPageUrl(wixBase, pagePath, wixBase.includes(SOURCE_PREFIX));
  const expected = collectExpectedTexts(content, viewportName);
  const outPath = path.join(HOME_CAPTURE_DIR, `text-presence-${viewportName}.json`);
  const debugOutPath = path.join(HOME_CAPTURE_DIR, `text-presence-debug-${viewportName}.json`);

  const wixSnapshot = await extractTextSnapshot(wixUrl, viewportName, true);
  const targetSnapshot = await extractTextSnapshot(targetUrl, viewportName, false);

  const wixTexts = uniqueNormalized(wixSnapshot.visibleNodes);
  const targetTexts = uniqueNormalized(targetSnapshot.visibleNodes);
  const targetAllTexts = [...new Set(targetSnapshot.allTexts.map((item) => normalize(item)).filter((item) => item.length >= 2))];
  const expectedSet = new Set(expected);

  const missing = expected.filter((text) => !hasLooseMatch(text, targetAllTexts));
  const extra = targetTexts.filter((text) => {
    if (expectedSet.has(text)) {
      return false;
    }
    return !expected.some((expectedText) => expectedText.includes(text) || text.includes(expectedText));
  });

  await writeJson(debugOutPath, {
    checkedAt: new Date().toISOString(),
    viewport: viewportName,
    expectedTexts: expected,
    wix: {
      url: wixUrl,
      visibleTextCount: wixSnapshot.visibleNodes.length,
      uniqueTextCount: wixTexts.length,
      nodes: wixSnapshot.visibleNodes,
      uniqueTexts: wixTexts,
      allTexts: wixSnapshot.allTexts,
    },
    drupal: {
      url: targetUrl,
      visibleTextCount: targetSnapshot.visibleNodes.length,
      uniqueTextCount: targetTexts.length,
      nodes: targetSnapshot.visibleNodes,
      uniqueTexts: targetTexts,
      allTexts: targetAllTexts,
    },
    missing,
    extra,
  });

  await writeJson(outPath, {
    checkedAt: new Date().toISOString(),
    viewport: viewportName,
    target: targetUrl,
    wix: wixUrl,
    expectedCount: expected.length,
    pageLineCount: targetTexts.length,
    missingCount: missing.length,
    extraCount: extra.length,
    missing,
    extra: extra.slice(0, 300),
    debugPath: path.relative(PROJECT_ROOT, debugOutPath),
  });

  console.log(
    JSON.stringify(
      {
        target: targetUrl,
        wix: wixUrl,
        viewport: viewportName,
        expectedCount: expected.length,
        pageLineCount: targetTexts.length,
        missingCount: missing.length,
        extraCount: extra.length,
      },
      null,
      2
    )
  );
}

run().catch((error) => {
  console.error(error);
  process.exitCode = 1;
});
