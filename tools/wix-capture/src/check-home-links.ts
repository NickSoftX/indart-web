import path from "node:path";
import { fileURLToPath } from "node:url";
import { chromium } from "playwright";
import { ensureDir, parseArgs, writeJson } from "./utils.js";

type LinkCheck = {
  route: string;
  sourceText: string;
  sourceHref: string;
  checkedUrl: string;
  status: number;
  finalUrl: string;
  pass: boolean;
};

const TOOL_ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), "..");
const PROJECT_ROOT = path.resolve(TOOL_ROOT, "..", "..");
const OUTPUT_ROOT = path.join(PROJECT_ROOT, "artifacts", "phase5", "home-link-smoke");
const ROUTES = ["/", "/ru"];

function normalizeInternalUrl(href: string, baseUrl: string): string | null {
  const trimmed = href.trim();
  if (
    trimmed === "" ||
    trimmed.startsWith("#") ||
    trimmed.startsWith("mailto:") ||
    trimmed.startsWith("tel:") ||
    trimmed.startsWith("javascript:")
  ) {
    return null;
  }
  try {
    const url = new URL(trimmed, baseUrl);
    const base = new URL(baseUrl);
    if (url.host !== base.host) {
      return null;
    }
    url.hash = "";
    return url.toString();
  } catch {
    return null;
  }
}

async function collectMenuAndFooterLinks(
  page: import("playwright").Page,
  route: string,
  baseUrl: string,
): Promise<Array<{ href: string; text: string }>> {
  await page.goto(new URL(route, baseUrl).toString(), { waitUntil: "networkidle", timeout: 120000 });

  const burger = page.locator("#burger");
  if (await burger.count()) {
    await burger.click().catch(() => undefined);
    await page.waitForTimeout(120);
  }

  const raw = await page.$$eval(
    ".hdr-nav a[href], .drawer__nav a[href], .site-footer a[href]",
    (nodes) =>
      nodes.map((node) => ({
        href: (node as HTMLAnchorElement).getAttribute("href") || "",
        text: ((node.textContent || "").replace(/\s+/g, " ").trim()),
      })),
  );

  const dedup = new Map<string, { href: string; text: string }>();
  for (const item of raw) {
    const normalized = normalizeInternalUrl(item.href, baseUrl);
    if (!normalized) {
      continue;
    }
    if (!dedup.has(normalized)) {
      dedup.set(normalized, {
        href: normalized,
        text: item.text,
      });
    }
  }

  return [...dedup.values()];
}

async function run(): Promise<void> {
  const args = parseArgs(process.argv.slice(2));
  const baseUrl = String(args.baseUrl || "https://indart-site.ddev.site");
  const outDir = path.join(OUTPUT_ROOT, String(args.out || "default"));
  const outFile = path.join(outDir, "report.json");
  await ensureDir(outDir);

  const browser = await chromium.launch({ headless: true });
  const context = await browser.newContext({
    viewport: { width: 1440, height: 900 },
    ignoreHTTPSErrors: true,
  });
  const page = await context.newPage();
  const checks: LinkCheck[] = [];

  try {
    for (const route of ROUTES) {
      const links = await collectMenuAndFooterLinks(page, route, baseUrl);
      for (const link of links) {
        const response = await context.request.get(link.href, {
          maxRedirects: 10,
          timeout: 60000,
        });
        const status = response.status();
        checks.push({
          route,
          sourceText: link.text,
          sourceHref: link.href,
          checkedUrl: link.href,
          status,
          finalUrl: response.url(),
          pass: status === 200,
        });
      }
    }
  } finally {
    await context.close();
    await browser.close();
  }

  const failures = checks.filter((item) => !item.pass);
  const report = {
    generatedAt: new Date().toISOString(),
    baseUrl,
    totalChecked: checks.length,
    failureCount: failures.length,
    pass: failures.length === 0,
    failures,
    checks,
  };

  await writeJson(outFile, report);
  console.log(
    JSON.stringify(
      {
        pass: report.pass,
        totalChecked: report.totalChecked,
        failureCount: report.failureCount,
        output: outFile,
      },
      null,
      2,
    ),
  );
}

run().catch((error) => {
  console.error(error);
  process.exitCode = 1;
});
