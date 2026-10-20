import fs from "node:fs";
import path from "node:path";
import { fileURLToPath } from "node:url";
import { writeJson } from "./utils.js";

type ContentJson = {
  sections?: Array<{ texts?: Array<{ text: string }> }>;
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
const OUT_PATH = path.join(PROJECT_ROOT, "capture", "pages", "home", "text-presence.json");
const DEFAULT_TARGET = "https://indart-site.ddev.site";

function normalize(value: string): string {
  return value
    .replace(/&nbsp;/gi, " ")
    .replace(/\s+/g, " ")
    .replace(/\u00a0/g, " ")
    .trim();
}

function stripHtml(html: string): string {
  return normalize(
    html
      .replace(/<script[\s\S]*?<\/script>/gi, " ")
      .replace(/<style[\s\S]*?<\/style>/gi, " ")
      .replace(/<[^>]+>/g, " ")
      .replace(/&amp;/g, "&")
      .replace(/&quot;/g, '"')
      .replace(/&#39;/g, "'")
  );
}

function collectExpectedTexts(content: ContentJson): string[] {
  const values: string[] = [];
  for (const section of content.sections ?? []) {
    for (const text of section.texts ?? []) {
      values.push(text.text);
    }
  }
  for (const item of content.header?.menuItems ?? []) {
    values.push(item.label);
  }
  for (const item of content.header?.phones ?? []) {
    values.push(item);
  }
  for (const item of content.header?.languageSwitcher ?? []) {
    values.push(item.label);
  }
  for (const item of content.footer?.contacts ?? []) {
    values.push(item);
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

function splitIntoCandidateLines(text: string): string[] {
  return [
    ...new Set(
      text
        .split(/(?<=[.!?])\s+|\n+/)
        .map(normalize)
        .filter((line) => line.length >= 2 && line !== "​")
    ),
  ];
}

async function run(): Promise<void> {
  if (!fs.existsSync(CONTENT_JSON_PATH)) {
    throw new Error(`Missing content json: ${CONTENT_JSON_PATH}`);
  }
  const content = JSON.parse(fs.readFileSync(CONTENT_JSON_PATH, "utf8")) as ContentJson;
  const expected = collectExpectedTexts(content);
  const target = process.argv[2] ?? DEFAULT_TARGET;
  const pagePath = process.argv[3] ?? "/";
  const url = new URL(pagePath, target).toString();
  const response = await fetch(url);
  if (!response.ok) {
    throw new Error(`Failed to fetch ${url}: HTTP ${response.status}`);
  }
  const html = await response.text();
  const normalizedPage = stripHtml(html);
  const pageLines = splitIntoCandidateLines(normalizedPage);

  const missing = expected.filter((text) => !normalizedPage.includes(text));
  const expectedSet = new Set(expected);
  const extra = pageLines.filter((line) => !expectedSet.has(line));

  await writeJson(OUT_PATH, {
    checkedAt: new Date().toISOString(),
    target: url,
    expectedCount: expected.length,
    pageLineCount: pageLines.length,
    missingCount: missing.length,
    extraCount: extra.length,
    missing,
    extra: extra.slice(0, 300),
  });

  console.log(
    JSON.stringify(
      {
        target: url,
        expectedCount: expected.length,
        pageLineCount: pageLines.length,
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
