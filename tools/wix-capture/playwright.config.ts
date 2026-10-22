import { defineConfig } from "@playwright/test";

export default defineConfig({
  testDir: "../../tests/e2e",
  timeout: 180_000,
  expect: {
    timeout: 20_000,
  },
  fullyParallel: false,
  workers: 1,
  retries: 0,
  reporter: [
    ["list"],
    ["html", { open: "never", outputFolder: "../../artifacts/playwright-report" }],
  ],
  use: {
    baseURL: process.env.E2E_BASE_URL ?? "https://indart-site.ddev.site",
    ignoreHTTPSErrors: true,
    headless: process.env.PW_HEADLESS === "0" ? false : true,
    viewport: { width: 1440, height: 900 },
    deviceScaleFactor: 1,
    trace: "retain-on-failure",
    screenshot: "only-on-failure",
    video: "retain-on-failure",
  },
});
