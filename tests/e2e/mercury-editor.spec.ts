import { execSync } from "node:child_process";
import path from "node:path";
import { expect, type FrameLocator, test, type Locator, type Page } from "../../tools/wix-capture/node_modules/@playwright/test";

const BASE_URL = process.env.E2E_BASE_URL ?? "https://indart-site.ddev.site";
const EDITOR_USERNAME = process.env.E2E_EDITOR_USERNAME ?? "testuser";
const REPO_ROOT = path.resolve(process.cwd(), "..", "..");

const LIVE_PAGES = [
  { lang: "ro", alias: "/" },
  { lang: "ro", alias: "/mobila-la-comanda" },
  { lang: "ro", alias: "/contacte" },
  { lang: "ru", alias: "/ru" },
  { lang: "ru", alias: "/ru/mebel-na-zakaz" },
  { lang: "ru", alias: "/ru/kontakty" },
];

function runCommand(command: string): string {
  return execSync(command, {
    cwd: REPO_ROOT,
    encoding: "utf8",
    stdio: ["ignore", "pipe", "pipe"],
  }).trim();
}

function drush(command: string): string {
  return runCommand(`ddev drush ${command}`);
}

function drushPhpEval(php: string): string {
  const payload = Buffer.from(php, "utf8").toString("base64");
  return drush(`php:eval "eval(base64_decode('${payload}'));"`);
}

function ensureEditorUser(): number {
  const output = drushPhpEval(`
$account = user_load_by_name('${EDITOR_USERNAME}');
if (!$account) {
  $account = \\Drupal\\user\\Entity\\User::create([
    'name' => '${EDITOR_USERNAME}',
    'mail' => '${EDITOR_USERNAME}@example.test',
    'status' => 1,
  ]);
}
if (!$account->hasRole('editor')) {
  $account->addRole('editor');
}
$account->set('preferred_langcode', 'ro');
$account->set('preferred_admin_langcode', 'ro');
$account->activate();
$account->save();
print (string) $account->id();
`);
  return Number.parseInt(output, 10);
}

function oneTimeLoginUrl(uid: number): string {
  const output = drush(`uli --uid=${uid} --browser=0`);
  const lines = output
    .split(/\r?\n/)
    .map((line) => line.trim())
    .filter(Boolean);
  return lines[lines.length - 1];
}

function nidFromAlias(alias: string, langcode: string): number {
  const output = drushPhpEval(`
$alias = '${alias}';
$langcode = '${langcode}';
$path = \\Drupal::service('path_alias.manager')->getPathByAlias($alias === '/' ? '/' : $alias, $langcode);
if (!preg_match('#/node/(\\d+)#', $path, $matches)) {
  $front = (string) \\Drupal::config('system.site')->get('page.front');
  preg_match('#/node/(\\d+)#', $front, $matches);
}
print (string) ($matches[1] ?? '0');
`);
  return Number.parseInt(output, 10);
}

async function waitForUpdatingToAppear(page: Page): Promise<void> {
  await page.waitForFunction(() => {
    const indicator = document.querySelector(".me-ajax-indicator");
    if (!indicator) {
      return false;
    }
    const style = window.getComputedStyle(indicator);
    return style.visibility !== "hidden" && Number.parseFloat(style.opacity || "1") > 0;
  }, undefined, { timeout: 10_000 });
}

async function waitForUpdatingToDisappear(page: Page): Promise<void> {
  await page.waitForFunction(() => {
    const indicator = document.querySelector(".me-ajax-indicator");
    if (!indicator) {
      return true;
    }
    const style = window.getComputedStyle(indicator);
    return style.visibility === "hidden" || Number.parseFloat(style.opacity || "1") === 0;
  }, undefined, { timeout: 15_000 });
}

async function waitForUpdatingCycle(page: Page): Promise<void> {
  await waitForUpdatingToAppear(page);
  await waitForUpdatingToDisappear(page);
}

async function waitForUpdatingCycleIfTriggered(page: Page): Promise<void> {
  try {
    await waitForUpdatingToAppear(page);
    await waitForUpdatingToDisappear(page);
  } catch {
    // Some Mercury interactions don't trigger immediate autosave.
  }
}

function createPageNode(uid: number, title: string): number {
  const output = drushPhpEval(`
use Drupal\\node\\Entity\\Node;
$node = Node::create([
  'type' => 'page',
  'title' => '${title}',
  'uid' => ${uid},
  'langcode' => 'ro',
  'status' => 1,
]);
$node->save();
print (string) $node->id();
`);
  return Number.parseInt(output, 10);
}

async function savePageAndReload(page: Page): Promise<void> {
  await waitForUpdatingToDisappear(page).catch(() => undefined);
  const saveButton = page.locator("#me-save-btn");
  await expect(saveButton).toBeVisible({ timeout: 20_000 });
  await saveButton.click({ force: true });
  await Promise.race([
    page.waitForFunction(() => {
      const button = document.querySelector("#me-save-btn");
      const indicator = document.querySelector(".me-ajax-indicator");
      const saved = !!button && (button.classList.contains("me-button--saved") || /Salvat|Saved/i.test(button.textContent || ""));
      if (!indicator) {
        return saved;
      }
      const style = window.getComputedStyle(indicator);
      const updating = style.visibility !== "hidden" && Number.parseFloat(style.opacity || "1") > 0;
      return saved && !updating;
    }, undefined, { timeout: 15_000 }).catch(() => undefined),
    page.waitForTimeout(6_000),
  ]);
  await waitForUpdatingToDisappear(page).catch(() => undefined);
  await page.goto(page.url(), { waitUntil: "domcontentloaded", timeout: 30_000 });
}

async function waitForMercuryPreview(page: Page, requireComponents: boolean): Promise<FrameLocator> {
  const previewFrame = page.locator("iframe#me-preview");
  const desktopToggle = page.locator("#me-desktop-toggle-btn, a:has-text('Desktop'), button:has-text('Desktop')").first();
  if (await desktopToggle.count()) {
    await desktopToggle.click({ force: true });
  }

  await previewFrame.waitFor({ state: "attached", timeout: 20_000 });
  await page.waitForFunction(() => {
    const frame = document.querySelector("iframe#me-preview");
    if (!(frame instanceof HTMLIFrameElement)) {
      return false;
    }
    const frameDocument = frame.contentDocument;
    return !!frameDocument && frameDocument.readyState === "complete";
  }, undefined, { timeout: 20_000 });

  await expect
    .poll(async () => {
      const bounds = await previewFrame.boundingBox();
      return bounds?.height ?? 0;
    }, { timeout: 20_000 })
    .toBeGreaterThan(300);

  const preview = page.frameLocator("iframe#me-preview");
  if (requireComponents) {
    await expect(preview.locator(".js-lpb-component").first()).toBeVisible({ timeout: 20_000 });
  }
  return preview;
}

async function replaceInputText(page: Page, input: Locator, value: string): Promise<void> {
  await input.click({ force: true });
  await input.fill(value);
  await expect(input).toHaveValue(value);
  await input.evaluate((element, nextValue) => {
    const field = element as HTMLInputElement;
    field.value = nextValue;
    field.dispatchEvent(new Event("input", { bubbles: true }));
    field.dispatchEvent(new Event("change", { bubbles: true }));
  }, value);
  await input.blur();
}

function sectionTitleInput(page: Page): Locator {
  return page.locator("input[name*='field_section_title'][name*='[value]']").last();
}

async function saveComponentDialogIfVisible(page: Page): Promise<void> {
  const form = page.locator(".layout-paragraphs-component-form").last();
  if (!(await form.isVisible().catch(() => false))) {
    return;
  }

  const visibleSave = page.locator(".lpb-btn--save").locator("visible=true").last();
  if (await visibleSave.isVisible().catch(() => false)) {
    await visibleSave.click();
  } else {
    await form.evaluate((element) => {
      const button = element.querySelector(".me-autosave-btn, .lpb-btn--save");
      button?.dispatchEvent(new MouseEvent("mousedown", { bubbles: true, cancelable: true }));
    });
  }
  await waitForUpdatingCycleIfTriggered(page);

  const errorButton = form.locator(".me-form-error-messages__button");
  if (await errorButton.isVisible().catch(() => false)) {
    await errorButton.click();
    const errorText = (await form.locator(".me-form-error-messages, .messages--error").innerText().catch(() => "")).trim();
    throw new Error(`Component form validation failed: ${errorText || "unknown error"}`);
  }

  if (await form.isVisible().catch(() => false)) {
    const closeButton = page
      .locator("mercury-dialog")
      .filter({ has: form })
      .getByRole("button", { name: /Close|Închide|Закрыть/i })
      .first();
    if (await closeButton.isVisible().catch(() => false)) {
      await closeButton.click();
    }
    await waitForUpdatingCycleIfTriggered(page);
  }
}

async function openComponentOutline(page: Page): Promise<void> {
  const outline = page.locator("nav.me-component-outline").first();
  if (await outline.isVisible().catch(() => false)) {
    return;
  }
  const outlineLink = page.getByRole("link", { name: /Component Outline/i }).first();
  await expect(outlineLink).toBeVisible({ timeout: 10_000 });
  await outlineLink.click();
  await expect(outline).toBeVisible({ timeout: 15_000 });
}

async function openComponentChooser(page: Page, preview: FrameLocator): Promise<void> {
  const chooser = page.getByRole("heading", { name: /Choose a component|Alege o componentă|Выберите/i });
  if (await chooser.isVisible().catch(() => false)) {
    return;
  }

  await openComponentOutline(page);
  const addControl = page.locator("button[data-action='add-component']").last();
  if (await addControl.isVisible().catch(() => false)) {
    await addControl.click();
    await expect(chooser).toBeVisible({ timeout: 15_000 });
    return;
  }

  await preview.locator("a.lpb-btn--add").first().click({ force: true });
  await expect(chooser).toBeVisible({ timeout: 15_000 });
}

async function addSectionHeading(page: Page, preview: FrameLocator, title: string): Promise<void> {
  const titleInput = sectionTitleInput(page);
  if (!(await titleInput.isVisible().catch(() => false))) {
    await openComponentChooser(page, preview);
    const filter = page.getByPlaceholder(/Filter items/i);
    if (await filter.isVisible().catch(() => false)) {
      await filter.fill("Section heading");
    }
    const item = page.locator("a[href*='insert/section_heading']").first();
    await expect(item).toBeVisible({ timeout: 10_000 });
    await item.click({ force: true });
    await expect(titleInput).toBeVisible({ timeout: 20_000 });
  }
  await replaceInputText(page, titleInput, title);
  await waitForUpdatingCycleIfTriggered(page);
  await saveComponentDialogIfVisible(page);
}

async function outlineAction(page: Page, index: number, action: "edit" | "delete" | "duplicate"): Promise<void> {
  await openComponentOutline(page);
  const outlineRow = page.locator(".me-component-outline__component").nth(index);
  await expect(outlineRow).toBeVisible({ timeout: 20_000 });
  const actionsButton = outlineRow.locator("button.me-component-outline__component-menu-toggle").first();
  await expect(actionsButton).toBeVisible({ timeout: 20_000 });
  await actionsButton.click();
  const menuItem = outlineRow.locator(`[role='menuitem'][data-action='${action}']`).first();
  await expect(menuItem).toBeVisible({ timeout: 20_000 });
  await menuItem.click();
  if (action === "delete") {
    await expect(page.getByRole("heading", { name: /Delete component/i })).toBeVisible({ timeout: 10_000 });
    await page.getByRole("button", { name: /^(Șterge|Delete|Удалить)$/ }).click();
  }
}

async function moveComponentUp(page: Page, preview: FrameLocator, index: number): Promise<void> {
  await openComponentOutline(page);
  const rows = page.locator(".me-component-outline__component");
  await expect(rows.nth(index)).toBeVisible({ timeout: 20_000 });
  await rows.nth(index).dragTo(rows.nth(index - 1), { targetPosition: { x: 24, y: 8 } });
  await waitForUpdatingCycleIfTriggered(page);

  const firstTitle = (await preview.locator(".sec-title").allTextContents()).map((value) => value.trim())[0] ?? "";
  if (/F9 Doi/.test(firstTitle)) {
    return;
  }

  const component = preview.locator(".js-lpb-component").nth(index);
  await component.click({ force: true, position: { x: 80, y: 80 } });
  await expect(component).toHaveAttribute("data-active", "true", { timeout: 10_000 });
  const up = component.locator(":scope > .lpb-controls a.lpb-up").first();
  await expect(up).toBeVisible({ timeout: 10_000 });
  await up.evaluate((element) => {
    element.dispatchEvent(new MouseEvent("click", { bubbles: true, cancelable: true, view: window }));
  });
}

test.describe("Mercury editor F9", () => {
  test.describe.configure({ timeout: 360_000 });

  test("hover shows controls on live landings RO+RU", async ({ page }) => {
    const uid = ensureEditorUser();
    await page.goto(oneTimeLoginUrl(uid), { waitUntil: "domcontentloaded" });

    for (const landing of LIVE_PAGES) {
      const nid = nidFromAlias(landing.alias, landing.lang);
      expect(nid).toBeGreaterThan(0);
      const editUrl = landing.lang === "ru" ? `/ru/node/${nid}/edit` : `/node/${nid}/edit`;
      await page.goto(new URL(editUrl, BASE_URL).toString(), { waitUntil: "domcontentloaded" });
      await expect(page).toHaveURL(/mercury-editor|\/edit/);
      const preview = await waitForMercuryPreview(page, true);
      const outlineLink = page.getByRole("link", { name: /Component Outline/i }).first();
      if (await outlineLink.count()) {
        await outlineLink.click({ force: true });
      }
      const rows = page.locator(".me-component-outline__component");
      await expect(rows.first()).toBeVisible({ timeout: 20_000 });
      const toggle = rows.first().locator("button.me-component-outline__component-menu-toggle");
      await expect(toggle).toBeVisible();
      await toggle.click({ force: true });
      await expect(rows.first().locator("[role='menuitem'][data-action='edit']")).toBeVisible();
      await rows.first().click({ force: true });
      const active = preview.locator(".js-lpb-component[data-active='true']").first();
      await expect(active).toBeVisible({ timeout: 10_000 });
      await active.click({ force: true, position: { x: 80, y: 80 } });
      await expect(active.locator(".lpb-controls").first()).toBeVisible({ timeout: 10_000 });
    }
  });

  test("add, edit, reorder, delete and undo on a throwaway page", async ({ page }) => {
    const uid = ensureEditorUser();
    let nid: number | null = null;
    const runId = Date.now();
    const titleOne = `F9 Unu ${runId}`;
    const titleTwo = `F9 Doi ${runId}`;
    const titleOneUpdated = `F9 Unu edit ${runId}`;

    try {
      page.on("dialog", (dialog) => {
        if (/discard/i.test(dialog.message())) {
          void dialog.dismiss();
          return;
        }
        void dialog.accept();
      });
      await page.goto(oneTimeLoginUrl(uid), { waitUntil: "domcontentloaded" });
      nid = createPageNode(uid, `F9 Mercury ${runId}`);
      expect(nid).toBeGreaterThan(0);

      await page.goto(new URL(`/node/${nid}/edit`, BASE_URL).toString(), { waitUntil: "domcontentloaded" });
      let preview = await waitForMercuryPreview(page, false);
      await addSectionHeading(page, preview, titleOne);
      await expect(preview.locator(".js-lpb-component")).toHaveCount(1);
      await page.waitForTimeout(3_000);

      await addSectionHeading(page, preview, titleTwo);
      await expect(preview.locator(".js-lpb-component")).toHaveCount(2);
      await page.waitForTimeout(3_000);

      const undo = page.locator("#me-undo");
      await expect.poll(async () => undo.getAttribute("class") ?? "", { timeout: 20_000 }).not.toContain("disabled");
      await undo.click({ force: true });
      await waitForUpdatingCycleIfTriggered(page);
      await expect(preview.locator(".js-lpb-component")).toHaveCount(1);

      await addSectionHeading(page, preview, titleTwo);
      await savePageAndReload(page);
      preview = await waitForMercuryPreview(page, true);
      await expect(preview.locator(".js-lpb-component")).toHaveCount(2);

      await outlineAction(page, 0, "edit");
      const titleInput = sectionTitleInput(page);
      await expect(titleInput).toBeVisible({ timeout: 20_000 });
      await replaceInputText(page, titleInput, titleOneUpdated);
      await expect(titleInput).toHaveValue(titleOneUpdated);
      await waitForUpdatingCycleIfTriggered(page);
      await saveComponentDialogIfVisible(page);
      await savePageAndReload(page);

      await page.goto(new URL(`/node/${nid}`, BASE_URL).toString(), { waitUntil: "domcontentloaded" });
      await expect(page.locator(".sec-title").first()).toContainText(titleOneUpdated);

      await page.goto(new URL(`/node/${nid}/edit`, BASE_URL).toString(), { waitUntil: "domcontentloaded" });
      preview = await waitForMercuryPreview(page, true);
      await moveComponentUp(page, preview, 1);
      await waitForUpdatingCycleIfTriggered(page);
      await expect.poll(async () => {
        const titles = (await preview.locator(".sec-title").allTextContents()).map((value) => value.trim());
        return titles[0] ?? "";
      }, { timeout: 20_000 }).toContain("F9 Doi");

      await outlineAction(page, 0, "delete");
      await waitForUpdatingCycleIfTriggered(page);
      await expect(preview.locator(".js-lpb-component")).toHaveCount(1);
    } finally {
      if (nid !== null) {
        drush(`entity:delete node ${nid} -y`);
      }
    }
  });
});
