import { mkdir, readFile, writeFile } from "node:fs/promises";
import path from "node:path";
import crypto from "node:crypto";
import { SOURCE_BASE_URL, SOURCE_PREFIX } from "./config.js";

export function slugToFileId(slug: string): string {
  if (slug === "/") {
    return "home";
  }
  return slug
    .replace(/^\/+/, "")
    .split("/")
    .map((part) => encodeURIComponent(part))
    .join("__");
}

export function ensureLeadingSlash(value: string): string {
  if (!value.startsWith("/")) {
    return `/${value}`;
  }
  return value;
}

export function normalizeSlug(value: string): string {
  const withLeading = ensureLeadingSlash(value.trim());
  if (withLeading === "/") {
    return "/";
  }
  return withLeading.replace(/\/+$/, "");
}

export function slugToAbsoluteUrl(slug: string, baseUrl: string = SOURCE_BASE_URL): string {
  const normalizedSlug = normalizeSlug(slug);
  const encodedPath = normalizedSlug
    .split("/")
    .map((part, index) => (index === 0 ? "" : encodeURIComponent(decodeURIComponentSafe(part))))
    .join("/");
  return `${baseUrl}${SOURCE_PREFIX}${encodedPath}`;
}

function decodeURIComponentSafe(value: string): string {
  try {
    return decodeURIComponent(value);
  } catch {
    return value;
  }
}

export function absoluteUrlToSlug(url: string): string | null {
  try {
    const parsed = new URL(url);
    const base = new URL(SOURCE_BASE_URL);
    if (parsed.host !== base.host) {
      return null;
    }
    if (!parsed.pathname.startsWith(SOURCE_PREFIX)) {
      return null;
    }
    const suffix = parsed.pathname.slice(SOURCE_PREFIX.length) || "/";
    const decoded = suffix
      .split("/")
      .map((segment) => decodeURIComponentSafe(segment))
      .join("/");
    return normalizeSlug(decoded);
  } catch {
    return null;
  }
}

export async function ensureDir(dirPath: string): Promise<void> {
  await mkdir(dirPath, { recursive: true });
}

export async function writeJson(filePath: string, value: unknown): Promise<void> {
  await ensureDir(path.dirname(filePath));
  await writeFile(filePath, JSON.stringify(value, null, 2), "utf8");
}

export async function readJson<T>(filePath: string): Promise<T | null> {
  try {
    const raw = await readFile(filePath, "utf8");
    return JSON.parse(raw) as T;
  } catch {
    return null;
  }
}

export async function sleep(ms: number): Promise<void> {
  await new Promise((resolve) => setTimeout(resolve, ms));
}

export function stableHash(input: string): string {
  return crypto.createHash("sha1").update(input).digest("hex").slice(0, 12);
}

export function clamp(value: number, min: number, max: number): number {
  return Math.max(min, Math.min(max, value));
}

export function parseArgs(argv: string[]): Record<string, string | boolean> {
  const args: Record<string, string | boolean> = {};
  for (let i = 0; i < argv.length; i += 1) {
    const item = argv[i];
    if (!item.startsWith("--")) {
      continue;
    }
    const key = item.slice(2);
    const next = argv[i + 1];
    if (!next || next.startsWith("--")) {
      args[key] = true;
      continue;
    }
    args[key] = next;
    i += 1;
  }
  return args;
}

export function unique<T>(items: T[]): T[] {
  return [...new Set(items)];
}
