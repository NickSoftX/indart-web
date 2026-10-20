import { type Page } from "playwright";
import { NAVIGATION_TIMEOUT_MS, RETRY_ATTEMPTS } from "./config.js";
import { sleep } from "./utils.js";

const NETWORK_IDLE_TIMEOUT_MS = 4_000;

export async function retry<T>(task: () => Promise<T>, attempts: number = RETRY_ATTEMPTS): Promise<T> {
  let lastError: unknown;
  for (let attempt = 1; attempt <= attempts; attempt += 1) {
    try {
      return await task();
    } catch (error) {
      lastError = error;
      const waitMs = 400 * 2 ** (attempt - 1);
      await sleep(waitMs);
    }
  }
  throw lastError;
}

export async function navigateWithRetries(
  page: Page,
  url: string,
  options?: { waitForNetworkIdle?: boolean }
): Promise<number> {
  const waitForNetworkIdle = options?.waitForNetworkIdle ?? true;
  return retry(async () => {
    const response = await page.goto(url, { waitUntil: "domcontentloaded", timeout: NAVIGATION_TIMEOUT_MS });
    if (waitForNetworkIdle) {
      await page.waitForLoadState("networkidle", { timeout: NETWORK_IDLE_TIMEOUT_MS }).catch(() => undefined);
    }
    return response?.status() ?? 0;
  });
}

export async function runPageHygiene(page: Page): Promise<void> {
  await page.waitForLoadState("networkidle", { timeout: NETWORK_IDLE_TIMEOUT_MS }).catch(() => undefined);
  const totalHeight = await page.evaluate(() => document.documentElement.scrollHeight || document.body.scrollHeight || 0);
  const viewportHeight = page.viewportSize()?.height ?? 800;
  const steps = Math.max(8, Math.ceil(totalHeight / Math.max(350, Math.floor(viewportHeight * 0.6))));
  for (let i = 0; i <= steps; i += 1) {
    const y = Math.floor((totalHeight * i) / steps);
    await page.evaluate((scrollY) => window.scrollTo({ top: scrollY, behavior: "auto" }), y);
    await sleep(120);
  }
  await sleep(1500);
  for (let i = steps; i >= 0; i -= 1) {
    const y = Math.floor((totalHeight * i) / steps);
    await page.evaluate((scrollY) => window.scrollTo({ top: scrollY, behavior: "auto" }), y);
    await sleep(70);
  }
  await page.evaluate(() => window.scrollTo({ top: 0, behavior: "auto" }));
  await page.evaluate(async () => {
    if (document.fonts?.ready) {
      await document.fonts.ready;
    }
  });
}

export async function injectNoAnimationCss(page: Page): Promise<void> {
  await page.addStyleTag({
    content: `
      *,
      *::before,
      *::after {
        animation: none !important;
        transition: none !important;
        scroll-behavior: auto !important;
        caret-color: transparent !important;
      }
    `
  });
  await sleep(120);
}

export type WixBannerInfo = {
  hidden: boolean;
  height: number;
  selectors: string[];
};

export async function hideWixBanner(page: Page): Promise<WixBannerInfo> {
  return page.evaluate(() => {
    const selectors = [
      '[class*="wix"][class*="badge"]',
      '[id*="wix"][id*="badge"]',
      '[aria-label*="Wix"]',
      'a[href*="wix.com"]'
    ];
    const bannedText = ["made with wix", "creat cu wix", "create your website with wix"];
    let hidden = false;
    let height = 0;
    const matchedSelectors: string[] = [];

    const allElements = Array.from(document.querySelectorAll<HTMLElement>("body *"));
    for (const element of allElements) {
      const text = (element.textContent || "").trim().toLowerCase();
      const href = (element.getAttribute("href") || "").toLowerCase();
      const bySelector = selectors.some((selector) => element.matches(selector));
      const byText = bannedText.some((needle) => text.includes(needle) || href.includes(needle));
      if (!bySelector && !byText) {
        continue;
      }
      const rect = element.getBoundingClientRect();
      if (rect.width < 40 || rect.height < 10) {
        continue;
      }
      hidden = true;
      height = Math.max(height, Math.round(rect.height));
      element.style.setProperty("display", "none", "important");
      element.style.setProperty("visibility", "hidden", "important");
      matchedSelectors.push(element.tagName.toLowerCase());
    }

    return { hidden, height, selectors: matchedSelectors };
  });
}

export type SectionSnapshot = {
  index: number;
  id: string;
  selector: string;
  bbox: { x: number; y: number; width: number; height: number };
};

export async function markAndGetSections(page: Page): Promise<SectionSnapshot[]> {
  return page.evaluate(() => {
    const selector = [
      "main section",
      "section",
      '[data-testid*="section"]',
      '[class*="section"]',
      '[class*="Section"]',
      '[id^="comp-"]'
    ].join(",");
    const candidates = Array.from(document.querySelectorAll<HTMLElement>(selector)).filter((el) => {
      const rect = el.getBoundingClientRect();
      if (rect.width < 80 || rect.height < 80) {
        return false;
      }
      const style = window.getComputedStyle(el);
      if (style.display === "none" || style.visibility === "hidden" || Number.parseFloat(style.opacity || "1") === 0) {
        return false;
      }
      return true;
    });
    const candidateSet = new Set(candidates);
    const topLevel = candidates.filter((el) => {
      let parent = el.parentElement;
      while (parent) {
        if (candidateSet.has(parent)) {
          return false;
        }
        parent = parent.parentElement;
      }
      return true;
    });

    const ordered = topLevel
      .map((el) => ({ el, rect: el.getBoundingClientRect() }))
      .sort((a, b) => a.rect.top - b.rect.top);

    const sections = ordered.map((item, index) => {
      const el = item.el;
      el.setAttribute("data-capture-section-index", String(index));
      const rect = el.getBoundingClientRect();
      const id = el.id || (el.getAttribute("data-testid") ?? el.className.split(" ").filter(Boolean).slice(0, 2).join("-")) || `section-${index + 1}`;
      const selectorPath = (() => {
        if (el.id) {
          return `#${CSS.escape(el.id)}`;
        }
        const parts: string[] = [];
        let node: Element | null = el;
        while (node && node.nodeType === 1 && parts.length < 6) {
          const parent: HTMLElement | null = node.parentElement;
          const tag = node.tagName.toLowerCase();
          if (!parent) {
            parts.unshift(tag);
            break;
          }
          const siblings = Array.from(parent.children).filter((sibling: Element) => sibling.tagName === node?.tagName);
          const nth = siblings.indexOf(node) + 1;
          parts.unshift(`${tag}:nth-of-type(${nth})`);
          node = parent;
        }
        return parts.join(" > ");
      })();

      return {
        index,
        id,
        selector: selectorPath,
        bbox: {
          x: Math.max(0, Math.round(rect.left + window.scrollX)),
          y: Math.max(0, Math.round(rect.top + window.scrollY)),
          width: Math.round(rect.width),
          height: Math.round(rect.height)
        }
      };
    });
    return sections;
  });
}

export async function collectPageIdentity(page: Page): Promise<{ title: string; h1: string }> {
  return page.evaluate(() => {
    const title = document.title?.trim() || "";
    const h1 = document.querySelector("h1")?.textContent?.trim() || "";
    return { title, h1 };
  });
}

export async function collectInternalLinks(page: Page): Promise<string[]> {
  return page.evaluate(() => {
    const links = new Set<string>();
    for (const anchor of Array.from(document.querySelectorAll<HTMLAnchorElement>("a[href]"))) {
      const href = anchor.getAttribute("href");
      if (!href) {
        continue;
      }
      try {
        const abs = new URL(href, window.location.href);
        links.add(abs.toString());
      } catch {
        continue;
      }
    }
    return [...links];
  });
}
