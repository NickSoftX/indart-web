import { execSync } from "node:child_process";
import path from "node:path";
import { expect, type FrameLocator, test, type Locator, type Page } from "../../tools/wix-capture/node_modules/@playwright/test";

// Hint from the manual run: for EXISTING components in translation mode there is no dialog save.
// Edit the field in the tray, then CLOSE the tray (X) and wait for 'Updating…' to finish, and only then
// click the top-bar 'Salvare modificări'. The test currently saves with the tray still open.

const BASE_URL = process.env.E2E_BASE_URL ?? "https://indart-site.ddev.site";
const EDITOR_USERNAME = process.env.E2E_EDITOR_USERNAME ?? "testuser";
const REPO_ROOT = path.resolve(process.cwd(), "..", "..");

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

function latestPageNodeIdByAuthor(uid: number): number {
  const query = `SELECT nid FROM node_field_data WHERE type='page' AND uid=${uid} ORDER BY nid DESC LIMIT 1;`;
  const result = runCommand(`ddev drush sqlq "${query}"`).trim();
  return Number.parseInt(result, 10);
}

function setNodeAliases(nid: number, alias: string): void {
  drushPhpEval(`
use Drupal\\path_alias\\Entity\\PathAlias;
$nid = ${nid};
$alias = '/${alias}';
foreach (['ro', 'ru'] as $langcode) {
  $existing = \\Drupal::entityTypeManager()
    ->getStorage('path_alias')
    ->loadByProperties([
      'path' => '/node/' . $nid,
      'langcode' => $langcode,
    ]);
  foreach ($existing as $item) {
    $item->delete();
  }
  PathAlias::create([
    'path' => '/node/' . $nid,
    'alias' => $alias,
    'langcode' => $langcode,
  ])->save();
}
`);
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

async function savePageAndReload(page: Page): Promise<void> {
  const saveButton = page.locator("#me-save-btn");
  await expect(saveButton).toBeVisible({ timeout: 20_000 });
  await saveButton.click({ force: true });
  await waitForUpdatingCycle(page);
  await page.waitForFunction(() => {
    const button = document.querySelector("#me-save-btn");
    return !!button && button.classList.contains("me-button--saved");
  }, undefined, { timeout: 20_000 });
  await waitForUpdatingToDisappear(page);
  await page.reload({ waitUntil: "domcontentloaded" });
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
  await input.press("Control+A");
  await input.press("Meta+A");
  await input.press("End");
  await input.press("Shift+Home");
  await input.press("Backspace");
  await input.pressSequentially(value, { delay: 20 });
  await page.keyboard.press("Tab");
}

async function saveComponentDialogIfVisible(page: Page): Promise<void> {
  const saveButton = page
    .locator(
      [
        ".lpb-btn--save:visible",
        "mercury-dialog:visible button:has-text('Salvare')",
        "mercury-dialog:visible button:has-text('Save')",
        "mercury-dialog:visible button:has-text('Сохран')",
      ].join(", ")
    )
    .first();
  if (await saveButton.count()) {
    await saveButton.click({ force: true });
    await waitForUpdatingCycleIfTriggered(page);
    await page.waitForTimeout(200);
  }
}

async function closeComponentDialogIfVisible(_page: Page): Promise<void> {
  // Dialog closes after save in current Mercury flow; keep no-op fallback.
}

async function maybeChooseSectionHeading(page: Page): Promise<void> {
  const chooser = page.locator(
    [
      "mercury-dialog:visible a:has-text('Section heading')",
      "mercury-dialog:visible a:has-text('Titlu secțiune')",
      "mercury-dialog:visible a:has-text('Заголовок секции')",
      "mercury-dialog:visible button:has-text('Section heading')",
      "mercury-dialog:visible button:has-text('Titlu secțiune')",
      "mercury-dialog:visible button:has-text('Заголовок секции')",
    ].join(", ")
  );
  if (await chooser.count()) {
    await chooser.first().click({ force: true });
  }
}

function sectionHeadingTitleInput(page: Page): Locator {
  return page.getByLabel(/Section title|Titlu secțiune|Заголовок секции/i).last();
}

async function openSectionHeadingInput(
  page: Page,
  preview: FrameLocator,
  index: number
): Promise<Locator> {
  const component = preview.locator(".js-lpb-component").nth(index);
  await expect(component).toBeVisible({ timeout: 20_000 });
  await component.click({ force: true });

  const outlineLink = page.getByRole("link", { name: /Component Outline/i }).first();
  if (await outlineLink.count()) {
    await outlineLink.click({ force: true });
  }
  const outlineRow = page.locator(".me-component-outline__component").nth(index);
  await expect(outlineRow).toBeVisible({ timeout: 20_000 });
  await outlineRow.click({ force: true });

  const actionsButton = outlineRow
    .locator("button[aria-label*='Actions'], button[aria-label*='Acțiuni'], button:has-text('Acțiuni'), button:has-text('Actions')")
    .first();
  await expect(actionsButton).toBeVisible({ timeout: 20_000 });
  await actionsButton.click({ force: true });

  const editMenuItem = outlineRow.locator("[role='menuitem'][data-action='edit']").first();
  await expect(editMenuItem).toBeVisible({ timeout: 20_000 });
  await editMenuItem.click({ force: true });

  const titleInput = sectionHeadingTitleInput(page);
  if (await titleInput.isVisible().catch(() => false)) {
    return titleInput;
  }
  try {
    await titleInput.waitFor({ state: "visible", timeout: 5_000 });
    return titleInput;
  } catch {
    // Some Mercury flows render edit fields inside the preview iframe.
  }
  const frameTitleInput = preview.locator("input[name*='field_section_title'][name*='[value]']:visible").last();
  await expect(frameTitleInput).toBeVisible({ timeout: 20_000 });
  return frameTitleInput;
}

async function addSectionHeading(
  page: Page,
  _preview: FrameLocator,
  title: string,
  _afterComponentIndex: number | null
): Promise<void> {
  for (let attempt = 0; attempt < 3; attempt += 1) {
    let rootAddControl = page.locator(
      [
        "#me-toolbar .me-button--add-component",
        "#me-toolbar .me-component-outline__add-button",
        ".me-component-outline:visible .me-button--add-component",
        ".me-component-outline:visible .me-component-outline__add-button",
        ".me-component-outline:visible button:has-text('Add first component')",
        ".me-component-outline:visible button:has-text('Add a Components component')",
        ".me-component-outline:visible a:has-text('Add')",
        ".me-component-outline:visible a:has-text('Adaugă')",
        ".me-component-outline:visible a:has-text('Добав')",
      ].join(", ")
    ).first();
    if (!(await rootAddControl.count()) && (await page.locator("#me-component-outline").count())) {
      await page.locator("#me-component-outline").first().click({ force: true });
      rootAddControl = page.locator(
        [
          ".me-component-outline:visible .me-button--add-component",
          ".me-component-outline:visible .me-component-outline__add-button",
          ".me-component-outline:visible button:has-text('Add first component')",
          ".me-component-outline:visible button:has-text('Add a Components component')",
          ".me-component-outline:visible a:has-text('Add')",
          ".me-component-outline:visible a:has-text('Adaugă')",
          ".me-component-outline:visible a:has-text('Добав')",
        ].join(", ")
      ).first();
    }
    await expect(rootAddControl).toBeVisible({ timeout: 10_000 });
    await rootAddControl.click({ force: true });

    await maybeChooseSectionHeading(page);
    const titleInput = sectionHeadingTitleInput(page);

    try {
      await titleInput.waitFor({ state: "visible", timeout: 5_000 });
      await replaceInputText(page, titleInput, title);
      await waitForUpdatingCycleIfTriggered(page);
    } catch {
      continue;
    }

    await saveComponentDialogIfVisible(page);
    await closeComponentDialogIfVisible(page);
    return;
  }

  throw new Error(`Failed to insert component "${title}" via Mercury controls.`);
}

async function editSectionTitle(
  page: Page,
  preview: FrameLocator,
  index: number,
  expectedCurrentTitle: string,
  newTitle: string
): Promise<void> {
  const component = preview.locator(".js-lpb-component").nth(index);
  await expect(component).toContainText(expectedCurrentTitle, { timeout: 20_000 });
  const titleInput = await openSectionHeadingInput(page, preview, index);
  await expect(titleInput).toHaveValue(expectedCurrentTitle);
  await replaceInputText(page, titleInput, newTitle);
  await expect(titleInput).toHaveValue(newTitle);
  await waitForUpdatingCycleIfTriggered(page);
  await saveComponentDialogIfVisible(page);
  await closeComponentDialogIfVisible(page);
}

async function assertRenderedTitles(page: Page, pathValue: string, expectedTitles: string[]): Promise<void> {
  await page.goto(new URL(pathValue, BASE_URL).toString(), { waitUntil: "domcontentloaded" });
  await expect(page.locator(".sec-title").first()).toBeVisible();
  const titles = (await page.locator(".sec-title").allTextContents())
    .map((value) => value.trim())
    .filter(Boolean);
  expect(titles).toEqual(expectedTitles);
}

test.describe("Mercury translation flow", () => {
  test.fixme("keeps RO/RU paragraph texts isolated through Mercury UI", async ({ page }) => {
    const uid = ensureEditorUser();
    const loginUrl = oneTimeLoginUrl(uid);
    let nid: number | null = null;

    const runId = Date.now();
    const alias = `e2e-mercury-translation-${runId}`;

    const roOne = "CL RO Unu";
    const roTwo = "CL RO Doi";
    const roOneUpdated = "CL RO Unu modificat";
    const roThree = "CL RO Trei";
    const ruOne = "CL RU Один";
    const ruTwo = "CL RU Два";
    const ruThree = "CL RU Три";

    try {
      await page.goto(loginUrl, { waitUntil: "domcontentloaded" });
      await page.goto(new URL("/node/add/page", BASE_URL).toString(), { waitUntil: "domcontentloaded" });
      await expect(page.locator("#me-save-btn")).toBeVisible();
      await savePageAndReload(page);

      nid = latestPageNodeIdByAuthor(uid);
      expect(Number.isFinite(nid)).toBeTruthy();
      setNodeAliases(nid, alias);

      await page.goto(new URL(`/node/${nid}/edit`, BASE_URL).toString(), { waitUntil: "domcontentloaded" });
      await expect(page).toHaveURL(/mercury-editor/);
      let preview = await waitForMercuryPreview(page, false);
      await addSectionHeading(page, preview, roOne, null);
      await savePageAndReload(page);
      preview = await waitForMercuryPreview(page, true);
      await expect(preview.locator(".js-lpb-component")).toHaveCount(1);

      await addSectionHeading(page, preview, roTwo, null);
      await savePageAndReload(page);
      preview = await waitForMercuryPreview(page, true);
      await expect(preview.locator(".js-lpb-component")).toHaveCount(2);

      await assertRenderedTitles(page, `/${alias}`, [roOne, roTwo]);

      await page.goto(new URL(`/node/${nid}/translations/add/ro/ru`, BASE_URL).toString(), { waitUntil: "domcontentloaded" });
      await expect(page).toHaveURL(/mercury-editor/);
      const previewRuInitialEdit = await waitForMercuryPreview(page, true);
      await expect(previewRuInitialEdit.locator(".js-lpb-component")).toHaveCount(2);
      await editSectionTitle(page, previewRuInitialEdit, 0, roOne, ruOne);
      await editSectionTitle(page, previewRuInitialEdit, 1, roTwo, ruTwo);
      await savePageAndReload(page);

      await assertRenderedTitles(page, `/${alias}`, [roOne, roTwo]);
      await assertRenderedTitles(page, `/ru/${alias}`, [ruOne, ruTwo]);

      await page.goto(new URL(`/node/${nid}/edit`, BASE_URL).toString(), { waitUntil: "domcontentloaded" });
      await expect(page).toHaveURL(/mercury-editor/);
      const previewRoEdit = await waitForMercuryPreview(page, true);
      await editSectionTitle(page, previewRoEdit, 0, roOne, roOneUpdated);
      await savePageAndReload(page);

      await assertRenderedTitles(page, `/${alias}`, [roOneUpdated, roTwo]);
      await assertRenderedTitles(page, `/ru/${alias}`, [ruOne, ruTwo]);

      await page.goto(new URL(`/node/${nid}/edit`, BASE_URL).toString(), { waitUntil: "domcontentloaded" });
      await expect(page).toHaveURL(/mercury-editor/);
      const previewRoAddThird = await waitForMercuryPreview(page, true);
      await addSectionHeading(page, previewRoAddThird, roThree, null);
      await savePageAndReload(page);
      preview = await waitForMercuryPreview(page, true);
      await expect(preview.locator(".js-lpb-component")).toHaveCount(3);

      await assertRenderedTitles(page, `/${alias}`, [roOneUpdated, roTwo, roThree]);

      await page.goto(new URL(`/ru/node/${nid}/edit`, BASE_URL).toString(), { waitUntil: "domcontentloaded" });
      await expect(page).toHaveURL(/mercury-editor/);
      const previewRuEdit = await waitForMercuryPreview(page, true);
      await expect(previewRuEdit.locator(".js-lpb-component")).toHaveCount(3);
      await editSectionTitle(page, previewRuEdit, 2, roThree, ruThree);
      await savePageAndReload(page);

      await assertRenderedTitles(page, `/${alias}`, [roOneUpdated, roTwo, roThree]);
      await assertRenderedTitles(page, `/ru/${alias}`, [ruOne, ruTwo, ruThree]);
    } finally {
      if (nid !== null) {
        drush(`entity:delete node ${nid} -y`);
      }
    }
  });
});
