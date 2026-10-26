import { readFileSync } from "node:fs";
import { resolve } from "node:path";
import { expect, test, type Page } from "../../tools/wix-capture/node_modules/@playwright/test";

const BASE_URL = process.env.E2E_BASE_URL ?? "https://indart-site.ddev.site";
const CSV_PATH = resolve(
  process.cwd(),
  "../../web/modules/custom/indart_site/data/legacy-redirects.csv",
);

type RedirectRow = {
  source: string;
  target: string;
  langcode: string;
};

function parseRedirectCsv(): RedirectRow[] {
  const lines = readFileSync(CSV_PATH, "utf8")
    .split(/\r?\n/u)
    .map((line) => line.trim())
    .filter((line) => line !== "" && !line.startsWith("#"));

  const [, ...rows] = lines;
  return rows.map((line) => {
    const [source = "", target = "", langcode = ""] = line.split(",");
    return {
      source: source.trim(),
      target: target.trim(),
      langcode: langcode.trim(),
    };
  }).filter((row) => row.source !== "" && row.target !== "");
}

function sourceRequestPath(row: RedirectRow): string {
  if (row.langcode !== "ru") {
    return row.source;
  }
  if (row.source.startsWith("/ru/")) {
    return row.source;
  }
  return `/ru${row.source}`;
}

async function fetchPath(page: Page, path: string): Promise<{ status: number; finalPath: string }> {
  const response = await page.goto(new URL(path, BASE_URL).toString(), { waitUntil: "domcontentloaded" });
  return {
    status: response?.status() ?? 0,
    finalPath: new URL(page.url()).pathname,
  };
}

test.describe("Legacy redirect coverage", () => {
  test("CSV redirect sources resolve to expected destinations", async ({ page }) => {
    const rows = parseRedirectCsv();
    for (const row of rows) {
      const requestPath = sourceRequestPath(row);
      const result = await fetchPath(page, requestPath);
      expect(result.status, `Unexpected status for ${requestPath}`).toBeLessThan(400);
      expect(result.finalPath, `Unexpected destination for ${requestPath}`).toBe(row.target);
    }
  });

  test("Unknown legacy-like URLs return real 404 pages", async ({ page }) => {
    const unknownPaths = [
      "/mebelnyiy-magazin/unknown-not-mapped",
      "/ru/mebelnyiy-magazin/unknown-not-mapped",
      "/blank-999",
    ];
    for (const path of unknownPaths) {
      const result = await fetchPath(page, path);
      expect(result.status, `Expected 404 for ${path}`).toBe(404);
      expect(result.finalPath).toBe(path);
    }
  });
});
