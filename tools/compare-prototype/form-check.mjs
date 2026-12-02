#!/usr/bin/env node
/**
 * Submit the contact form empty, with a bad phone, and with a valid TEST lead.
 * Saves screenshots at 1440 and 390.
 */
import { chromium } from 'playwright';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const here = path.dirname(fileURLToPath(import.meta.url));
const out = path.join(here, 'form-report');
fs.mkdirSync(out, { recursive: true });
const base = process.argv[2] || 'https://indart-site.ddev.site';
const browser = await chromium.launch();

async function shot(page, name) {
  await page.screenshot({ path: path.join(out, name), fullPage: false });
}

for (const vw of [1440, 390]) {
  const ctx = await browser.newContext({ viewport: { width: vw, height: 900 } });
  const page = await ctx.newPage();
  await page.goto(base + '/contacte#mesaj', { waitUntil: 'networkidle' });
  await page.locator('#mesaj input[type="submit"]').click();
  await page.waitForSelector('.ds-field__err', { timeout: 8000 });
  await page.locator('#mesaj').scrollIntoViewIfNeeded();
  await shot(page, `empty-${vw}.png`);
  await page.fill('#mesaj input[name="name"]', 'TEST');
  await page.fill('#mesaj input[name="phone"]', 'abc');
  await page.locator('#mesaj input[type="submit"]').click();
  await page.waitForTimeout(2000);
  await shot(page, `invalid-${vw}.png`);
  await page.fill('#mesaj input[name="phone"]', '+37367200500');
  const subject = page.locator('#mesaj select[name="subject"]');
  if (await subject.count()) await subject.selectOption({ index: 1 });
  const message = page.locator('#mesaj textarea');
  if (await message.count()) await message.fill('TEST');
  const consent = page.locator('#mesaj input[type="checkbox"]');
  if (await consent.count()) await consent.check();
  await page.locator('#mesaj input[type="submit"]').click();
  await page.waitForSelector('.ds-form__thanks', { timeout: 15000 });
  await shot(page, `confirm-${vw}.png`);
  await ctx.close();
}
await browser.close();
console.log('screenshots in', out);
