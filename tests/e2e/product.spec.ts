import { mkdirSync } from "node:fs";
import { expect, test, type Browser, type Page } from "../../tools/wix-capture/node_modules/@playwright/test";

const BASE_URL = process.env.E2E_BASE_URL ?? "https://indart-site.ddev.site";
const PATHS = {
  ro: "/catalog/mobilier-tapitat/venezia",
  ru: "/ru/catalog/myagkaya-mebel/venezia",
};
const PHASE6_ARTIFACTS_DIR = "artifacts/phase6";

function collectConsoleErrors(page: Page): string[] {
  const errors: string[] = [];
  page.on("console", (message) => {
    if (message.type() === "error") {
      errors.push(message.text());
    }
  });
  page.on("pageerror", (error) => {
    errors.push(error.message);
  });
  return errors;
}

async function waitForGalleryTransition(page: Page): Promise<void> {
  await page.waitForTimeout(900);
}

async function getVisibleGalleryLabel(page: Page): Promise<string> {
  return page.evaluate(() => {
    const viewport = document.querySelector(".p-gallery__viewport");
    if (!(viewport instanceof HTMLElement)) {
      return "";
    }
    const viewportRect = viewport.getBoundingClientRect();
    let bestLabel = "";
    let bestArea = -1;
    for (const slide of Array.from(document.querySelectorAll(".p-gallery__slide"))) {
      if (!(slide instanceof HTMLElement) || slide.getAttribute("aria-hidden") === "true") {
        continue;
      }
      const rect = slide.getBoundingClientRect();
      const x = Math.max(0, Math.min(rect.right, viewportRect.right) - Math.max(rect.left, viewportRect.left));
      const y = Math.max(0, Math.min(rect.bottom, viewportRect.bottom) - Math.max(rect.top, viewportRect.top));
      const area = x * y;
      if (area > bestArea) {
        bestArea = area;
        bestLabel = slide.getAttribute("aria-label") || "";
      }
    }
    return bestLabel;
  });
}

async function runProductInteractions(page: Page, path: string): Promise<void> {
  mkdirSync(PHASE6_ARTIFACTS_DIR, { recursive: true });
  const errors = collectConsoleErrors(page);
  await page.setViewportSize({ width: 1440, height: 900 });
  await page.goto(new URL(path, BASE_URL).toString(), { waitUntil: "domcontentloaded" });
  await page.waitForLoadState("networkidle");

  const visualAudit = await page.evaluate(() => {
    const heroImage = document.querySelector(".p-hero .indart-media__img") as HTMLImageElement | null;
    const main = document.querySelector("main");
    const article = document.querySelector(".node--type-product");
    return {
      heroObjectPosition: heroImage ? window.getComputedStyle(heroImage).objectPosition : "",
      heroSource: heroImage ? (heroImage.currentSrc || heroImage.src || "") : "",
      mainBackground: main ? window.getComputedStyle(main).backgroundColor : "",
      articleBackground: article ? window.getComputedStyle(article).backgroundColor : "",
    };
  });
  expect(visualAudit.heroObjectPosition).toContain("50% 71%");
  expect(visualAudit.heroSource).toMatch(/(indart_product_hero_(desktop|tablet|mobile)_|static\.wixstatic\.com\/media\/)/);
  expect(visualAudit.mainBackground).toBe("rgb(255, 255, 255)");
  expect(visualAudit.articleBackground).toBe("rgb(255, 255, 255)");

  const schemaAudit = await page.evaluate(() => {
    const scripts = Array.from(document.querySelectorAll<HTMLScriptElement>('script[type="application/ld+json"]'));
    const objects: any[] = [];
    for (const script of scripts) {
      const raw = (script.textContent || "").trim();
      if (!raw) {
        continue;
      }
      try {
        const parsed = JSON.parse(raw);
        if (Array.isArray(parsed)) {
          objects.push(...parsed);
        } else if (parsed && typeof parsed === "object" && Array.isArray(parsed["@graph"])) {
          objects.push(...parsed["@graph"]);
        } else if (parsed && typeof parsed === "object") {
          objects.push(parsed);
        }
      } catch {
        // Ignore malformed non-critical scripts in this assertion.
      }
    }

    const toTypes = (value: unknown) => {
      if (Array.isArray(value)) {
        return value.map((item) => String(item));
      }
      return [String(value || "")];
    };

    const product = objects.find((item) => toTypes(item?.["@type"]).includes("Product")) || null;
    const organization = objects.find((item) => toTypes(item?.["@type"]).includes("Organization")) || null;

    return {
      productExists: Boolean(product),
      productImage: String(product?.image || ""),
      hasAggregateOffer: product?.offers?.["@type"] === "AggregateOffer",
      offersCurrency: String(product?.offers?.priceCurrency || ""),
      hasOfferRows: Array.isArray(product?.offers?.offers) && product.offers.offers.length > 0,
      hasBrandObject: Boolean(product?.brand?.["@type"] === "Brand" && String(product?.brand?.name || "").trim() !== ""),
      organizationHasSameAs: Array.isArray(organization?.sameAs) && organization.sameAs.length > 0,
    };
  });
  expect(schemaAudit.productExists).toBeTruthy();
  expect(schemaAudit.productImage).toMatch(/^https?:\/\//);
  expect(schemaAudit.hasAggregateOffer).toBeTruthy();
  expect(schemaAudit.offersCurrency).toBe("MDL");
  expect(schemaAudit.hasOfferRows).toBeTruthy();
  expect(schemaAudit.hasBrandObject).toBeTruthy();
  expect(schemaAudit.organizationHasSameAs).toBeFalsy();

  const firstRealLabel = await getVisibleGalleryLabel(page);
  await page.locator(".p-gallery__btn--next").click();
  await waitForGalleryTransition(page);
  const secondLabel = await getVisibleGalleryLabel(page);
  expect(secondLabel).not.toBe(firstRealLabel);

  await page.locator(".p-gallery__btn--prev").click();
  await waitForGalleryTransition(page);
  expect(await getVisibleGalleryLabel(page)).toBe(firstRealLabel);

  const labels = await page.locator(".p-gallery__slide[role='group']:not([aria-hidden='true'])").evaluateAll((nodes) =>
    nodes.map((node) => node.getAttribute("aria-label") || "")
  );
  const lastLabel = labels[labels.length - 1];

  await page.locator(".p-gallery__btn--prev").click();
  await waitForGalleryTransition(page);
  expect(await getVisibleGalleryLabel(page)).toBe(lastLabel);

  await page.locator(".p-gallery__btn--next").click();
  await waitForGalleryTransition(page);
  expect(await getVisibleGalleryLabel(page)).toBe(firstRealLabel);

  const tabs = page.locator(".p-specs [role='tab']");
  await tabs.nth(1).click();
  await expect(tabs.nth(1)).toHaveAttribute("aria-selected", "true");
  await expect(page.locator("#p-mat")).toBeVisible();
  const fabricsAudit = await page.evaluate(() => {
    const forbiddenCaptionPattern = /(\.webp|362318_|shade)/i;
    const fabrics = Array.from(document.querySelectorAll(".fabric"));
    const swatchCaptionTexts = Array.from(document.querySelectorAll(".fabric__swatches figcaption"))
      .map((node) => (node.textContent || "").trim())
      .filter((value) => value !== "");
    const swatchSourcesByCollection = fabrics.map((fabric) =>
      Array.from(fabric.querySelectorAll<HTMLImageElement>(".fabric__swatches img"))
        .map((image) => image.currentSrc || image.getAttribute("src") || "")
        .filter((src) => src !== "")
    );
    const propertyLineCounts = fabrics.map((fabric) => {
      const props = fabric.querySelector(".fabric__props") as HTMLElement | null;
      if (!props) {
        return 0;
      }
      return props.innerText
        .split(/\r?\n/u)
        .map((line) => line.trim())
        .filter((line) => line !== "").length;
    });
    return {
      captions: swatchCaptionTexts,
      captionsContainForbidden: swatchCaptionTexts.some((caption) => forbiddenCaptionPattern.test(caption)),
      swatchSourcesByCollection,
      propertyLineCounts,
    };
  });
  expect(fabricsAudit.captionsContainForbidden).toBeFalsy();
  expect(fabricsAudit.propertyLineCounts[0]).toBe(6);
  expect(fabricsAudit.propertyLineCounts[1]).toBe(6);
  const allureSet = new Set(fabricsAudit.swatchSourcesByCollection[0] || []);
  const greatSet = new Set(fabricsAudit.swatchSourcesByCollection[1] || []);
  const overlap = Array.from(greatSet).filter((value) => allureSet.has(value));
  expect(overlap.length).toBe(0);
  const firstSwatch = page.locator(".media-zoom--swatch").first();
  const swatchCaption = firstSwatch.locator(".swatch__caption");
  await expect(swatchCaption).toHaveCSS("opacity", "0");
  await firstSwatch.hover();
  await expect(swatchCaption).toHaveCSS("opacity", "1");
  const fabricsButton = page.locator(".fabrics__btn");
  await fabricsButton.hover();
  await expect(fabricsButton).toHaveCSS("background-color", "rgb(176, 203, 31)");
  await tabs.nth(1).press("ArrowLeft");
  await expect(tabs.nth(0)).toHaveAttribute("aria-selected", "true");
  await tabs.nth(0).press("ArrowRight");
  await expect(tabs.nth(1)).toHaveAttribute("aria-selected", "true");

  const infoTabs = page.locator(".p-info [role='tab']");
  const infoTabLabels = (await infoTabs.allTextContents()).map((label) => label.trim()).filter((label) => label !== "");
  if (path.includes("/ru/")) {
    expect(infoTabLabels).toEqual(["Оплата", "Доставка", "Монтаж"]);
  } else {
    expect(infoTabLabels).toEqual(["Plată", "Livrare", "Montare"]);
  }
  await infoTabs.nth(1).click();
  await expect(infoTabs.nth(1)).toHaveAttribute("aria-selected", "true");
  const panelAnimationClass = await page.locator("#p-del").evaluate((panel) => panel.classList.contains("tabs__panel--enter"));
  expect(panelAnimationClass).toBeTruthy();
  await infoTabs.nth(1).press("ArrowRight");
  await expect(infoTabs.nth(2)).toHaveAttribute("aria-selected", "true");
  await infoTabs.nth(2).press("Home");
  await expect(infoTabs.nth(0)).toHaveAttribute("aria-selected", "true");

  const firstVariant = page.locator(".variant").first();
  const variantId = (await firstVariant.getAttribute("data-order-variant-id")) || "";
  await firstVariant.click();
  const orderDialog = page.locator("#orderDlg");
  await expect(orderDialog).toBeVisible();
  await expect(orderDialog.locator('input[name="variant_id"]')).toHaveValue(variantId);
  await expect(orderDialog.locator('input[name="price"]')).toHaveCount(0);
  await expect(orderDialog.locator('input[name="erp_item_code"]')).toHaveCount(0);
  await expect(orderDialog.locator('input[name="variant_name"]')).toHaveCount(0);
  const consentRow = orderDialog.locator(".form-type-checkbox").first();
  await expect(consentRow).toBeVisible();
  const consentAlignment = await consentRow.evaluate((row) => {
    const input = row.querySelector('input[type="checkbox"]');
    const label = row.querySelector("label");
    if (!(input instanceof HTMLElement) || !(label instanceof HTMLElement)) {
      return Number.POSITIVE_INFINITY;
    }
    return Math.abs(input.getBoundingClientRect().top - label.getBoundingClientRect().top);
  });
  expect(consentAlignment).toBeLessThanOrEqual(4);
  await page.keyboard.press("Escape");
  await expect(orderDialog).not.toBeVisible();
  await expect(firstVariant).toBeFocused();

  const firstInteriorImage = page.locator(".p-interior [data-lightbox]").first();
  await firstInteriorImage.hover();
  await page.waitForTimeout(2300);
  const interiorImageTransform = await firstInteriorImage.locator("img").first().evaluate((image) =>
    window.getComputedStyle(image).transform
  );
  expect(interiorImageTransform).toMatch(/matrix\((1\.1|1\.09|1\.099)/);

  const projectOverlayOpacity = await page.locator(".p-projects__item").first().evaluate((element) =>
    window.getComputedStyle(element, "::after").opacity
  );
  expect(projectOverlayOpacity).toBe("1");
  const firstProjectMeta = page.locator(".p-projects__item .p-projects__meta").first();
  await expect(firstProjectMeta).toBeVisible();
  await expect(firstProjectMeta).toHaveCSS("opacity", "1");
  if (path.includes("/ru/")) {
    await expect(firstProjectMeta).toContainText(/[А-Яа-яЁё]/);
  }
  const firstProjectImageBox = await page.locator(".p-projects__item img").first().boundingBox();
  expect(firstProjectImageBox).not.toBeNull();
  expect(Math.round(firstProjectImageBox?.width ?? 0)).toBe(330);
  expect(Math.round(firstProjectImageBox?.height ?? 0)).toBe(440);

  await firstInteriorImage.click();
  const lightbox = page.locator("#lightbox");
  await expect(lightbox).toBeVisible();
  const lightboxImage = lightbox.locator("#lightboxImg");
  await expect(lightboxImage).toHaveAttribute("src", /./);
  const firstLightboxSource = await lightboxImage.getAttribute("src");
  const lightboxCounter = lightbox.locator("#lightboxCounter");
  const counterText = (await lightboxCounter.textContent()) || "";
  const totalInGroup = Number.parseInt(counterText.split("/")[1]?.trim() || "0", 10);
  const lightboxNext = lightbox.locator("[data-lightbox-next]");
  await lightboxNext.click();
  await lightboxNext.click();
  await lightboxNext.click();
  if (totalInGroup === 3) {
    await expect(lightboxImage).toHaveAttribute("src", firstLightboxSource || "");
  } else if (totalInGroup > 0) {
    const remaining = (totalInGroup - (3 % totalInGroup)) % totalInGroup;
    for (let step = 0; step < remaining; step += 1) {
      await lightboxNext.click();
    }
    await expect(lightboxImage).toHaveAttribute("src", firstLightboxSource || "");
  }
  await page.keyboard.press("Escape");
  await expect(lightbox).not.toBeVisible();

  const projectsPrev = page.locator(".p-projects__btn--prev");
  const projectsNext = page.locator(".p-projects__btn--next");
  await expect(projectsPrev).toBeHidden();
  if (await projectsNext.isHidden()) {
    const hasOverflow = await page.evaluate(() => {
      const track = document.querySelector(".p-projects__track");
      if (!(track instanceof HTMLElement)) {
        return false;
      }
      return track.scrollWidth > track.clientWidth + 1;
    });
    expect(hasOverflow).toBeFalsy();
  } else {
    await projectsNext.click();
    await page.waitForTimeout(500);
    await expect(projectsPrev).toBeVisible();
  }

  const frame = page.locator(".p-video__frame");
  const preloadedYoutubePoster = await page.evaluate(() =>
    performance.getEntriesByType("resource").some((entry) => /i\.ytimg\.com/i.test(entry.name))
  );
  expect(preloadedYoutubePoster).toBeFalsy();
  await expect(frame.locator("iframe")).toHaveCount(0);
  await page.locator(".p-video__play").click();
  await expect(frame.locator("iframe")).toHaveCount(1);
  await expect(frame.locator("iframe")).toHaveAttribute("src", /youtube-nocookie/);

  const altAudit = await page.evaluate((isRuPath) => {
    const forbiddenPattern = /\b(hero|gallery|interior|swatch)\b/i;
    const cyrillicPattern = /[А-Яа-яЁё]/u;
    const collect = (selector: string) =>
      Array.from(document.querySelectorAll(selector))
        .map((node) => (node.getAttribute("alt") || "").trim())
        .filter((value) => value !== "");

    const groups: Record<string, string[]> = {
      gallery: collect(".p-gallery img[alt]"),
      interior: collect(".p-interior img[alt]"),
      projects: collect(".p-projects img[alt]"),
    };

    const all = Object.values(groups).flat();
    const uniqueByGroup = Object.fromEntries(
      Object.entries(groups).map(([name, values]) => [name, new Set(values).size === values.length])
    );

    return {
      uniqueByGroup,
      swatchesUniquePerCollection: Array.from(document.querySelectorAll(".fabric")).every((fabric) => {
        const swatchAlts = Array.from(fabric.querySelectorAll(".fabric__swatches img[alt]"))
          .map((node) => (node.getAttribute("alt") || "").trim())
          .filter((value) => value !== "");
        return new Set(swatchAlts).size === swatchAlts.length;
      }),
      hasForbiddenTokens: all.some((alt) => forbiddenPattern.test(alt)),
      swatchesNonEmpty: Array.from(document.querySelectorAll(".fabric__swatches img[alt]")).every(
        (node) => ((node.getAttribute("alt") || "").trim() !== "")
      ),
      ruNonEmptyContainCyrillic: !isRuPath || all.every((alt) => cyrillicPattern.test(alt)),
    };
  }, path.includes("/ru/"));
  expect(altAudit.uniqueByGroup.gallery).toBeTruthy();
  expect(altAudit.uniqueByGroup.interior).toBeTruthy();
  expect(altAudit.uniqueByGroup.projects).toBeTruthy();
  expect(altAudit.swatchesUniquePerCollection).toBeTruthy();
  expect(altAudit.hasForbiddenTokens).toBeFalsy();
  expect(altAudit.swatchesNonEmpty).toBeTruthy();
  if (path.includes("/ru/")) {
    expect(altAudit.ruNonEmptyContainCyrillic).toBeTruthy();
  }

  if (path.includes("/ru/")) {
    const hasRomanianDiacriticsInAccessibilityAttrs = await page.evaluate(() => {
      const regex = /[ăâîșțĂÂÎȘȚ]/u;
      return Array.from(document.querySelectorAll("[aria-label],[title],[alt]")).some((node) => {
        const attrs = [node.getAttribute("aria-label"), node.getAttribute("title"), node.getAttribute("alt")];
        return attrs.some((value) => Boolean(value) && regex.test(value || ""));
      });
    });
    expect(hasRomanianDiacriticsInAccessibilityAttrs).toBeFalsy();

    await page.locator(".p-cta").click();
    const orderDialog = page.locator("#orderDlg");
    await expect(orderDialog).toBeVisible();
    const hasRomanianDiacritics = await page.evaluate(() => {
      const hasVisibleTextDiacritics = (root: Element | null): boolean => {
        if (!root) {
          return false;
        }
        const regex = /[ăâîșțĂÂÎȘȚ]/u;
        const walker = document.createTreeWalker(root, NodeFilter.SHOW_TEXT);
        while (walker.nextNode()) {
          const node = walker.currentNode as Text;
          const text = (node.textContent || "").trim();
          if (!text) {
            continue;
          }
          const parent = node.parentElement;
          if (!parent) {
            continue;
          }
          const style = window.getComputedStyle(parent);
          const rect = parent.getBoundingClientRect();
          if (style.display === "none" || style.visibility === "hidden" || Number.parseFloat(style.opacity || "1") === 0) {
            continue;
          }
          if (rect.width <= 0 || rect.height <= 0) {
            continue;
          }
          if (regex.test(text)) {
            return true;
          }
        }
        return false;
      };
      return hasVisibleTextDiacritics(document.querySelector("main")) ||
        hasVisibleTextDiacritics(document.querySelector("#orderDlg"));
    });
    expect(hasRomanianDiacritics).toBeFalsy();
    await page.keyboard.press("Escape");
    await expect(orderDialog).not.toBeVisible();
  } else {
    const hasEnglishAriaLabelWords = await page.evaluate(() => {
      const forbidden = /\b(image|previous|next|gallery|play|video|menu|close|projects)\b/i;
      return Array.from(document.querySelectorAll("[aria-label]")).some((node) => {
        const value = node.getAttribute("aria-label") || "";
        return forbidden.test(value);
      });
    });
    expect(hasEnglishAriaLabelWords).toBeFalsy();
  }

  await page.screenshot({
    path: `artifacts/phase6/product-${path.includes("/ru/") ? "ru" : "ro"}-1440.png`,
    fullPage: true,
  });

  expect(errors, `Console errors on ${path}`).toEqual([]);
}

async function assertHeroFullBleedOnWideViewports(page: Page, path: string): Promise<void> {
  for (const viewportWidth of [1920, 2560]) {
    await page.setViewportSize({ width: viewportWidth, height: 1100 });
    await page.goto(new URL(path, BASE_URL).toString(), { waitUntil: "domcontentloaded" });
    await page.waitForLoadState("networkidle");
    const heroBounds = await page.locator(".p-hero").evaluate((hero) => {
      const rect = hero.getBoundingClientRect();
      return {
        left: Math.round(rect.left),
        width: Math.round(rect.width),
      };
    });
    expect(Math.abs(heroBounds.left)).toBeLessThanOrEqual(1);
    expect(Math.abs(heroBounds.width - viewportWidth)).toBeLessThanOrEqual(2);
  }
}

async function assertNoHorizontalOverflow(page: Page, path: string): Promise<void> {
  mkdirSync(PHASE6_ARTIFACTS_DIR, { recursive: true });
  const viewports = [390, 875, 1440];

  for (const width of viewports) {
    await page.setViewportSize({ width, height: width <= 390 ? 844 : 980 });
    await page.goto(new URL(path, BASE_URL).toString(), { waitUntil: "domcontentloaded" });
    await page.waitForLoadState("networkidle");
    await page.evaluate(async () => {
      const images = Array.from(document.querySelectorAll<HTMLImageElement>(".node--type-product img"));
      images.forEach((image) => image.loading = "eager");
      for (const image of images) {
        image.scrollIntoView({ block: "center", inline: "nearest" });
      }
      for (let attempt = 0; attempt < 30; attempt += 1) {
        const pending = images.filter((image) => image.naturalWidth <= 0);
        if (pending.length === 0) {
          break;
        }
        await new Promise((resolve) => window.setTimeout(resolve, 120));
        pending.forEach((image) => image.scrollIntoView({ block: "center", inline: "nearest" }));
      }
      window.scrollTo(0, document.documentElement.scrollHeight || document.body.scrollHeight);
      await new Promise((resolve) => window.setTimeout(resolve, 240));
      window.scrollTo(0, 0);
      await new Promise((resolve) => window.setTimeout(resolve, 180));
    });

    const maxOverflow = await page.evaluate(() => {
      const scrollingElement = document.scrollingElement || document.documentElement;
      return scrollingElement.scrollWidth - scrollingElement.clientWidth;
    });
    expect(maxOverflow).toBeLessThanOrEqual(1);
  }

  const variantImageCss = await page.evaluate(() =>
    Array.from(document.querySelectorAll<HTMLImageElement>(".variant__img img")).map((image) => ({
      maxWidth: window.getComputedStyle(image).maxWidth,
      width: window.getComputedStyle(image).width,
      parentWidth: image.parentElement ? window.getComputedStyle(image.parentElement).width : "",
    }))
  );
  expect(variantImageCss.length).toBeGreaterThan(0);
  expect(variantImageCss.every((item) => item.maxWidth === "100%")).toBeTruthy();

  const projectsNext = page.locator(".p-projects__btn--next");
  if (await projectsNext.isVisible()) {
    const projectsPrev = page.locator(".p-projects__btn--prev");
    await expect(projectsPrev).toBeHidden();
    await projectsNext.click();
    await page.waitForTimeout(400);
    await expect(projectsPrev).toBeVisible();
  }
  const projectTitlesVisible = await page.locator(".p-projects__item .p-projects__meta-title").count();
  expect(projectTitlesVisible).toBeGreaterThan(0);
  await page.screenshot({
    path: `artifacts/phase6/product-${path.includes("/ru/") ? "ru" : "ro"}-390.png`,
    fullPage: true,
  });
}

async function assertMobileDpr2HeroDensity(browser: Browser, path: string): Promise<void> {
  const context = await browser.newContext({
    viewport: { width: 390, height: 844 },
    deviceScaleFactor: 2,
    ignoreHTTPSErrors: true,
  });
  const page = await context.newPage();
  await page.goto(new URL(path, BASE_URL).toString(), { waitUntil: "domcontentloaded" });
  await page.waitForLoadState("networkidle");
  const hero = page.locator(".p-hero .indart-media__img").first();
  await expect(hero).toBeVisible();
  const heroDensity = await hero.evaluate((image) => {
    const src = (image as HTMLImageElement).currentSrc || "";
    const parsed =
      src.match(/\/styles\/[^/]*?_(\d+)_(?:webp|avif)\//i) ??
      src.match(/_(\d+)_(?:webp|avif)(?:[/?]|$)/i);
    return {
      src,
      declaredWidth: parsed ? Number.parseInt(parsed[1], 10) : 0,
      naturalWidth: (image as HTMLImageElement).naturalWidth || 0,
    };
  });
  expect(Math.max(heroDensity.declaredWidth, heroDensity.naturalWidth)).toBeGreaterThanOrEqual(780);
  await context.close();
}

type SectionImageStats = {
  gallery: number;
  interior: number;
  variants: number;
  projects: number;
  swatchesPerCollection: number[];
  brokenImages: string[];
};

async function collectSectionImageStats(page: Page, path: string): Promise<SectionImageStats> {
  await page.setViewportSize({ width: 1440, height: 900 });
  await page.goto(new URL(path, BASE_URL).toString(), { waitUntil: "domcontentloaded" });
  await page.waitForLoadState("networkidle");

  const materialsTab = page.locator("#t-mat");
  if (await materialsTab.count()) {
    await materialsTab.click();
    await expect(materialsTab).toHaveAttribute("aria-selected", "true");
  }

  return page.evaluate(async () => {
    const selectors = {
      gallery: ".p-gallery__slide[role='group']:not([aria-hidden='true']) img",
      interior: ".p-interior img",
      variants: ".p-variants .variant__img img",
      projects: ".p-projects__item img",
      swatches: ".fabric__swatches img",
    };
    const allImages = Array.from(document.querySelectorAll<HTMLImageElement>(Object.values(selectors).join(",")));
    for (const image of allImages) {
      image.loading = "eager";
    }
    for (const image of allImages) {
      image.scrollIntoView({ block: "center", inline: "nearest" });
    }
    let brokenImages: string[] = [];
    for (let attempt = 0; attempt < 30; attempt += 1) {
      await new Promise((resolve) => window.setTimeout(resolve, 200));
      brokenImages = allImages
        .filter((image) => image.naturalWidth <= 0)
        .map((image) => image.currentSrc || image.src || image.getAttribute("src") || "unknown");
      if (brokenImages.length === 0) {
        break;
      }
      allImages.forEach((image) => image.scrollIntoView({ block: "center", inline: "nearest" }));
    }

    const swatchesPerCollection = Array.from(document.querySelectorAll(".fabric")).map((fabric) =>
      fabric.querySelectorAll(".fabric__swatches img").length
    );

    return {
      gallery: document.querySelectorAll(selectors.gallery).length,
      interior: document.querySelectorAll(selectors.interior).length,
      variants: document.querySelectorAll(selectors.variants).length,
      projects: document.querySelectorAll(selectors.projects).length,
      swatchesPerCollection,
      brokenImages,
    };
  });
}

test.describe("Product page interactions", () => {
  test("RO interactions and mobile overflow", async ({ page }) => {
    await runProductInteractions(page, PATHS.ro);
    await assertNoHorizontalOverflow(page, PATHS.ro);
  });

  test("RU interactions and mobile overflow", async ({ page }) => {
    await runProductInteractions(page, PATHS.ru);
    await assertNoHorizontalOverflow(page, PATHS.ru);
  });

  test("RO/RU image section parity and decoded image widths", async ({ page }) => {
    const roStats = await collectSectionImageStats(page, PATHS.ro);
    const ruStats = await collectSectionImageStats(page, PATHS.ru);

    expect(ruStats.gallery).toBe(roStats.gallery);
    expect(ruStats.interior).toBe(roStats.interior);
    expect(ruStats.variants).toBe(roStats.variants);
    expect(ruStats.projects).toBe(roStats.projects);
    expect(ruStats.swatchesPerCollection).toEqual(roStats.swatchesPerCollection);
    expect(roStats.brokenImages, "RO images with naturalWidth <= 0").toEqual([]);
    expect(ruStats.brokenImages, "RU images with naturalWidth <= 0").toEqual([]);
  });

  test("Hero density at mobile DPR2", async ({ browser }) => {
    await assertMobileDpr2HeroDensity(browser, PATHS.ro);
  });

  test("Product hero stays full-bleed on 1920/2560", async ({ page }) => {
    await assertHeroFullBleedOnWideViewports(page, PATHS.ro);
  });
});
