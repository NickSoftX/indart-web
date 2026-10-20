export const SOURCE_BASE_URL = "https://micasamoldova.wixstudio.com";
export const SOURCE_PREFIX = "/dnt-concept";

export const SEED_SLUGS = [
  "/",
  "/catalog",
  "/catalog/mobilier-tapițat",
  "/catalog/mobilă-pentru-dormitor",
  "/catalog/mobilier-tapițat/pat-veneția",
  "/catalog/mobilier-tapițat/pat-veneția-1",
  "/catalog/mobilă-pentru-dormitor/pat-z",
  "/category/all-products",
  "/product-page/ваш-товар-11",
  "/blank-9",
  "/blank-3",
  "/blank-6",
  "/blank-13",
  "/blank-12-1-2",
  "/blank-23",
  "/blank-16",
  "/blank-19-1-2",
  "/blank-19",
  "/blank-19-1",
  "/blank-20",
  "/blank",
  "/blank-21",
  "/blank-11"
] as const;

export type ViewportPreset = {
  name: string;
  width: number;
  height: number;
  deviceScaleFactor?: number;
  isMobile?: boolean;
};

export const BASE_VIEWPORTS: ViewportPreset[] = [
  { name: "desktop", width: 1440, height: 900 },
  { name: "laptop", width: 1280, height: 800 },
  { name: "tablet-landscape", width: 1024, height: 768 },
  { name: "tablet-portrait", width: 768, height: 1024 },
  { name: "mobile", width: 390, height: 844, deviceScaleFactor: 2, isMobile: true }
];

export const MAX_CONCURRENT_PAGES = 2;
export const NAVIGATION_DELAY_MS = 700;
export const NAVIGATION_TIMEOUT_MS = 60_000;
export const RETRY_ATTEMPTS = 3;
