import { execSync } from "node:child_process";
import { mkdtempSync, rmSync, writeFileSync } from "node:fs";
import { tmpdir } from "node:os";
import path from "node:path";
import { expect, test, type Page } from "../../tools/wix-capture/node_modules/@playwright/test";

const BASE_URL = process.env.E2E_BASE_URL ?? "https://indart-site.ddev.site";
const PATHS = {
  ro: "/mobila-la-comanda",
  ru: "/ru/mebel-na-zakaz",
};
const REPO_ROOT = path.resolve(process.cwd(), "..", "..");

function drush(command: string): string {
  return execSync(`ddev drush ${command}`, {
    cwd: REPO_ROOT,
    encoding: "utf8",
    stdio: ["ignore", "pipe", "pipe"],
  }).trim();
}

function queueCount(): number {
  const output = drush("sqlq \"SELECT COUNT(*) FROM queue WHERE name='indart_site_softxerp_lead';\"");
  return Number.parseInt(output, 10);
}

async function expectNoOverflow(page: Page): Promise<void> {
  const overflow = await page.evaluate(() => {
    const root = document.scrollingElement || document.documentElement;
    return root.scrollWidth - root.clientWidth;
  });
  expect(overflow).toBeLessThanOrEqual(1);
}

test.describe("Custom furniture landing", () => {
  test("RO interactions and lead submit", async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 900 });
    await page.goto(new URL(PATHS.ro, BASE_URL).toString(), { waitUntil: "domcontentloaded" });
    await page.waitForLoadState("networkidle");

    await expect(page.locator(".calc-form .form-checkboxes .form-type-checkbox")).toHaveCount(6);

    const firstAccordion = page.locator(".c-acc .acc__item").first();
    const firstAccordionButton = firstAccordion.locator(".acc__btn");
    await expect(firstAccordionButton).toHaveAttribute("aria-expanded", "false");
    await firstAccordionButton.click();
    await expect(firstAccordionButton).toHaveAttribute("aria-expanded", "true");
    await firstAccordionButton.click();
    await expect(firstAccordionButton).toHaveAttribute("aria-expanded", "false");

    const firstSlider = page.locator(".c-acc [data-slider]").first();
    await firstSlider.locator(".slider__btn--next").click();
    await page.waitForTimeout(300);
    await expect(firstSlider.locator(".slider__btn--prev")).toBeVisible();

    const faqTabs = page.locator(".faq-tab");
    await faqTabs.nth(1).click();
    await expect(faqTabs.nth(1)).toHaveAttribute("aria-selected", "true");
    await faqTabs.nth(1).press("ArrowLeft");
    await expect(faqTabs.nth(0)).toHaveAttribute("aria-selected", "true");

    const roFaqCounts = await page.evaluate(() => {
      return Array.from(document.querySelectorAll(".faq-tab")).map((tab) => {
        const panelId = tab.getAttribute("aria-controls");
        const panel = panelId ? document.getElementById(panelId) : null;
        return panel ? panel.querySelectorAll(".faq-item").length : 0;
      });
    });
    expect(roFaqCounts).toEqual([8, 7, 10, 8]);

    const faqQuestion = page.locator(".faq-panel:not([hidden]) .faq-q").first();
    await faqQuestion.click();
    await expect(faqQuestion).toHaveAttribute("aria-expanded", "false");
    await faqQuestion.click();
    await expect(faqQuestion).toHaveAttribute("aria-expanded", "true");

    const firstGridImage = page.locator(".grid3__item").first();
    await firstGridImage.click();
    const lightbox = page.locator("#cfLightbox");
    await expect(lightbox).toBeVisible();
    await lightbox.locator(".lb__next").click();
    await page.keyboard.press("Escape");
    await expect(lightbox).toBeHidden();
    await expect(firstGridImage).toBeFocused();

    const consultTrigger = page.locator("[data-cf-consult-trigger]").first();
    await consultTrigger.click();
    const consultDialog = page.locator("#cfConsultDialog");
    await expect(consultDialog).toBeVisible();
    await expect(consultDialog.locator('input[name="source"]')).toHaveValue("mobila-la-comanda");
    await page.keyboard.press("Escape");
    await expect(consultDialog).toBeHidden();
    await expect(consultTrigger).toBeFocused();

    const queueBefore = queueCount();
    const tempDir = mkdtempSync(path.join(tmpdir(), "indart-cf-"));
    const uploadFile = path.join(tempDir, "sketch.txt");
    writeFileSync(uploadFile, "custom furniture upload");

    const inlineForm = page.locator(".c-calc form").first();
    await inlineForm.locator('input[name="name"]').fill("Test Lead");
    await inlineForm.locator('input[name="phone"]').fill("+37367000000");
    await inlineForm.locator('input[type="checkbox"][value="bucatarie"]').check();
    await inlineForm.locator('input[type="file"]').setInputFiles(uploadFile);
    await inlineForm.locator('input[type="checkbox"][name="consent"]').check();
    await inlineForm.locator(".webform-button--submit").click();
    await expect(page.locator(".messages--status, .webform-confirmation__message")).toContainText(/Mulțumim|estimare/i);
    const queueAfter = queueCount();
    expect(queueAfter).toBeGreaterThan(queueBefore);
    rmSync(tempDir, { recursive: true, force: true });
  });

  test("RU structure and mobile constraints", async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await page.goto(new URL(PATHS.ru, BASE_URL).toString(), { waitUntil: "domcontentloaded" });
    await page.waitForLoadState("networkidle");

    await expectNoOverflow(page);

    const showMore = page.locator("[data-more]").first();
    if (await showMore.count()) {
      await showMore.click();
      await expect(page.locator(".grid3--more")).toHaveClass(/is-expanded/);
    }

    const hasRomanianDiacritics = await page.evaluate(() => {
      const pattern = /[ăâîșțĂÂÎȘȚ]/u;
      return pattern.test(document.querySelector("main")?.textContent || "");
    });
    expect(hasRomanianDiacritics).toBeFalsy();

    const ruFaqCounts = await page.evaluate(() => {
      return Array.from(document.querySelectorAll(".faq-tab")).map((tab) => {
        const panelId = tab.getAttribute("aria-controls");
        const panel = panelId ? document.getElementById(panelId) : null;
        return panel ? panel.querySelectorAll(".faq-item").length : 0;
      });
    });
    expect(ruFaqCounts).toEqual([8, 7, 10, 8]);

    const ruAltCyrillic = await page.evaluate(() => {
      const cyrillic = /[\u0400-\u04FF]/u;
      const values = Array.from(document.querySelectorAll("main img[alt]"))
        .map((img) => (img.getAttribute("alt") || "").trim())
        .filter((alt) => alt !== "");
      return values.every((alt) => cyrillic.test(alt));
    });
    expect(ruAltCyrillic).toBeTruthy();

    const altUniqueness = await page.evaluate(() => {
      const values = Array.from(document.querySelectorAll("main img[alt]"))
        .map((img) => (img.getAttribute("alt") || "").trim())
        .filter((alt) => alt !== "");
      return values.length === new Set(values).size;
    });
    expect(altUniqueness).toBeTruthy();
  });
});
