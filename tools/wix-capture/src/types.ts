import type { ViewportPreset } from "./config.js";

export type PageRecord = {
  slug: string;
  url: string;
  title: string;
  h1: string;
  status: number;
  fromSeed: boolean;
  discoveredFrom: string[];
  errors?: string[];
};

export type BreakpointResult = {
  widthsScanned: number[];
  signatures: Record<number, string>;
  breakpoints: number[];
  dynamicViewports: ViewportPreset[];
};

export type SectionMeta = {
  index: number;
  id: string;
  selector: string;
  bbox: { x: number; y: number; width: number; height: number };
  screenshot: string;
  description?: string;
  componentSuggestion?: string;
};

export type ElementStyleRecord = {
  sectionIndex: number;
  tag: string;
  selector: string;
  text: string;
  bbox: { x: number; y: number; width: number; height: number };
  computed: Record<string, string>;
};

export type HoverDiffRecord = {
  selector: string;
  sectionIndex: number;
  before: Record<string, string>;
  after: Record<string, string>;
  changed: Record<string, { before: string; after: string }>;
  screenshots: { before: string; after: string };
};

export type EffectsRecord = {
  transitionOrAnimation: Array<{ selector: string; transition: string; animation: string; sectionIndex: number }>;
  motionLikeAttributes: Array<{ selector: string; attribute: string; value: string; sectionIndex: number }>;
  hoverDiffs: HoverDiffRecord[];
  stickyOrFixed: Array<{
    selector: string;
    sectionIndex: number;
    before: { x: number; y: number; position: string; zIndex: string };
    after: { x: number; y: number; position: string; zIndex: string };
    changed: string[];
  }>;
  interactiveWidgets: Array<{
    selector: string;
    type: "slider" | "gallery" | "accordion" | "tabs" | "menu" | "unknown";
    slideCount?: number;
    autoplayHint?: string;
    notes: string;
    screenshots?: string[];
  }>;
};

export type FontUsageRecord = {
  family: string;
  weight: string;
  style?: string;
  sources: string[];
  loadedUrls: string[];
  sourceType: "google" | "wix" | "custom";
};

export type MediaRecord = {
  mediaId: string;
  originalUrl: string;
  localPath?: string;
  width?: number | null;
  height?: number | null;
  bytes?: number | null;
  pages: Array<{ slug: string; sectionIndex: number; altText?: string }>;
  manual: boolean;
};
