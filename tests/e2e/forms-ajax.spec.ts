import { expect, test, type Locator, type Page } from "../../tools/wix-capture/node_modules/@playwright/test";

const BASE_URL = process.env.E2E_BASE_URL ?? "https://indart-site.ddev.site";
const SUCCESS_RO = "Mulțumim! Revenim în cel mai scurt timp.";

async function openPage(page: Page, path: string): Promise<void> {
  await page.goto(new URL(path, BASE_URL).toString(), { waitUntil: "domcontentloaded" });
  await page.waitForLoadState("networkidle");
}

async function fillLeadForm(form: Locator): Promise<void> {
  await form.locator('input[name="name"]').fill("TEST Claude");
  await form.locator('input[name="phone"]').fill("+37367111222");
  const message = form.locator('textarea[name="message"]');
  if (await message.count()) {
    await message.fill("test vizual – de sters");
  }
  const consent = form.locator('input[name="consent"]');
  if (await consent.count()) {
    await consent.check();
  }
}

test.describe("Webform AJAX UX regressions", () => {
  test("Contact maps load only after explicit click", async ({ page }) => {
    await openPage(page, "/contacte");
    const firstMap = page.locator("[data-store-map]").first();
    const mapFrame = firstMap.locator("iframe[data-map-src]");
    const mapFacade = firstMap.locator("[data-map-load]");
    await expect(mapFrame).toHaveAttribute("src", "");
    await expect(mapFacade).toBeVisible();
    await mapFacade.click();
    await expect(mapFacade).toBeHidden();
    await expect(mapFrame).toHaveAttribute("src", /google|maps|embed|q=/i);
  });

  test("Contact form keeps LF classes and inline errors on invalid submit", async ({ page }) => {
    await openPage(page, "/contacte");
    const form = page.locator("form.webform-submission-contact-form");
    await form.locator(".webform-button--submit").click();

    await expect(form).toHaveClass(/lf/);
    await expect(form.locator(".lf__err")).toHaveCount(4);
    await expect(form.locator(".messages--error:visible")).toHaveCount(0);
    const consentRow = form.locator(".form-item-consent").first();
    const consentError = consentRow.locator(".lf__err, .form-item--error-message").first();
    await expect(consentError).toBeVisible();
    const consentErrorPosition = await consentRow.evaluate((row) => {
      const checkbox = row.querySelector<HTMLInputElement>('input[type="checkbox"]');
      const error = row.querySelector<HTMLElement>(".lf__err, .form-item--error-message");
      if (!checkbox || !error) {
        return Number.NEGATIVE_INFINITY;
      }
      return error.getBoundingClientRect().top - checkbox.getBoundingClientRect().bottom;
    });
    expect(consentErrorPosition).toBeGreaterThanOrEqual(-1);
  });

  test("Calculator form success uses styled confirmation and no English strings", async ({ page }) => {
    await openPage(page, "/mobila-la-comanda");
    const form = page.locator("form.webform-submission-calcul-pret-form");
    const widthBeforeSubmit = await form.evaluate((node) => Math.round(node.getBoundingClientRect().width));

    await fillLeadForm(form);
    await form.locator(".webform-button--submit").click();

    await expect(form).toHaveClass(/lf__done/);
    await expect(form.locator(".webform-confirmation__message, .messages--status")).toContainText(SUCCESS_RO);
    await expect(form.locator(".webform-confirmation__back")).toHaveCount(0);
    await expect(form).not.toContainText(/There was a problem|Back to form/i);
    await expect(form.locator(".webform-confirmation__message, .messages--status").first()).toBeFocused();
    const widthAfterSubmit = await form.evaluate((node) => Math.round(node.getBoundingClientRect().width));
    expect(Math.abs(widthBeforeSubmit - widthAfterSubmit)).toBeLessThanOrEqual(2);
  });

  test("Dialog forms close on success and show toast", async ({ page }) => {
    await openPage(page, "/mobila-la-comanda");
    await page.locator("[data-cf-consult-trigger]").first().click();

    const consultDialog = page.locator("#cfConsultDialog");
    await expect(consultDialog).toBeVisible();
    const consultForm = consultDialog.locator("form.webform-submission-comanda-form");
    await fillLeadForm(consultForm);
    await consultForm.locator(".webform-button--submit").click();
    await expect(consultDialog).not.toBeVisible();
    await expect(page.locator(".indart-toast")).toContainText(SUCCESS_RO);

    await openPage(page, "/catalog/mobilier-tapitat/venezia");
    await page.locator("[data-open-order], [data-order-trigger], .p-cta").first().click();
    const orderDialog = page.locator("#orderDlg");
    await expect(orderDialog).toBeVisible();
    const orderForm = orderDialog.locator("form.webform-submission-form");
    await fillLeadForm(orderForm);
    await orderForm.locator(".webform-button--submit").click();
    await expect(orderDialog).not.toBeVisible();
    await expect(page.locator(".indart-toast")).toContainText(SUCCESS_RO);
    await expect(page.locator("body")).not.toContainText(/There was a problem|Back to form/i);
  });

  test("RU mobile dialog keeps consent inline error under checkbox", async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await openPage(page, "/ru/mebel-na-zakaz");
    await page.locator("[data-cf-consult-trigger]").first().click();

    const consultDialog = page.locator("#cfConsultDialog");
    await expect(consultDialog).toBeVisible();
    const consultForm = consultDialog.locator("form.webform-submission-comanda-form");
    await consultForm.locator(".webform-button--submit").click();
    await expect(consultForm.locator(".lf__err")).toHaveCount(3);
    const consentRow = consultForm.locator(".form-item-consent").first();
    const consentError = consentRow.locator(".lf__err, .form-item--error-message").first();
    await expect(consentError).toBeVisible();
    const consentErrorPosition = await consentRow.evaluate((row) => {
      const checkbox = row.querySelector<HTMLInputElement>('input[type="checkbox"]');
      const error = row.querySelector<HTMLElement>(".lf__err, .form-item--error-message");
      if (!checkbox || !error) {
        return Number.NEGATIVE_INFINITY;
      }
      return error.getBoundingClientRect().top - checkbox.getBoundingClientRect().bottom;
    });
    expect(consentErrorPosition).toBeGreaterThanOrEqual(-1);
  });
});
