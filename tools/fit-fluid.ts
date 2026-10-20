import fs from "node:fs";
import path from "node:path";
import { fileURLToPath } from "node:url";

type StyleRow = {
  sectionIndex: number;
  tag: string;
  text: string;
  computed: Record<string, string>;
};

type Point = { width: number; size: number };

const ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), "..");
const CAPTURE_ROOT = path.join(ROOT, "capture", "pages");
const VIEWPORTS: Record<string, number> = {
  mobile: 390,
  "bp-535": 535,
  "bp-875": 875,
  "bp-1300": 1300,
  desktop: 1440,
};

function readJson<T>(filePath: string): T {
  return JSON.parse(fs.readFileSync(filePath, "utf8")) as T;
}

function parsePx(value: string): number | null {
  const match = value.trim().match(/^(-?\d+(\.\d+)?)px$/);
  if (!match) {
    return null;
  }
  return Number.parseFloat(match[1]);
}

function linearRegression(points: Point[]): { intercept: number; slope: number } {
  const n = points.length;
  const sumX = points.reduce((acc, p) => acc + p.width, 0);
  const sumY = points.reduce((acc, p) => acc + p.size, 0);
  const sumXY = points.reduce((acc, p) => acc + p.width * p.size, 0);
  const sumXX = points.reduce((acc, p) => acc + p.width * p.width, 0);
  const denom = n * sumXX - sumX * sumX;
  if (denom === 0) {
    return { intercept: points[0]?.size ?? 0, slope: 0 };
  }
  const slope = (n * sumXY - sumX * sumY) / denom;
  const intercept = (sumY - slope * sumX) / n;
  return { intercept, slope };
}

function toClamp(points: Point[]): string {
  const sorted = [...points].sort((a, b) => a.width - b.width);
  const minPoint = sorted[0];
  const maxPoint = sorted[sorted.length - 1];
  const { intercept, slope } = linearRegression(points);
  const vwSlope = slope * 100;
  return `clamp(${minPoint.size.toFixed(3)}px, ${intercept.toFixed(3)}px + ${vwSlope.toFixed(4)}vw, ${maxPoint.size.toFixed(3)}px)`;
}

function main(): void {
  const pageId = "home";
  const byStyle = new Map<string, Point[]>();

  for (const [viewport, width] of Object.entries(VIEWPORTS)) {
    const filePath = path.join(CAPTURE_ROOT, pageId, viewport, "styles.json");
    if (!fs.existsSync(filePath)) {
      continue;
    }
    const rows = readJson<StyleRow[]>(filePath);
    for (const row of rows) {
      const directText = row.text.trim();
      if (directText === "") {
        continue;
      }
      const size = parsePx(row.computed["font-size"] || "");
      const family = (row.computed["font-family"] || "").split(",")[0].replace(/['"]/g, "").trim().toLowerCase();
      if (!size || family !== "montserrat") {
        continue;
      }
      const weight = (row.computed["font-weight"] || "400").trim();
      const lineHeight = row.computed["line-height"] || "normal";
      const key = `${family}|${weight}|${lineHeight}`;
      if (!byStyle.has(key)) {
        byStyle.set(key, []);
      }
      byStyle.get(key)?.push({ width, size });
    }
  }

  const output = [...byStyle.entries()]
    .filter(([, points]) => points.length >= 3)
    .map(([key, points]) => ({
      key,
      points,
      clamp: toClamp(points),
    }))
    .sort((a, b) => b.points.length - a.points.length)
    .slice(0, 12);

  const targetPath = path.join(ROOT, "capture", "fluid-values.json");
  fs.writeFileSync(targetPath, JSON.stringify(output, null, 2), "utf8");
  console.log(targetPath);
}

main();
