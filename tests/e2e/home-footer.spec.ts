import { expect, test, type Page } from "../../tools/wix-capture/node_modules/@playwright/test";

const BASE_URL = process.env.E2E_BASE_URL ?? "https://indart-site.ddev.site";

async function openPage(page: Page, path: string, width: number): Promise<void> {
  await page.setViewportSize({ width, height: 1000 });
  await page.goto(new URL(path, BASE_URL).toString(), { waitUntil: "domcontentloaded" });
  await page.waitForTimeout(500);
}

test.describe("Home hero and footer regressions", () => {
  test("Hero video is local and decodes at desktop + mobile", async ({ page }) => {
    for (const width of [1440, 390]) {
      await openPage(page, "/", width);
      const hero = await page.evaluate(async () => {
        const video = document.querySelector<HTMLVideoElement>(".hero video, [data-component='hero-video'] video");
        if (!video) {
          return null;
        }
        for (let i = 0; i < 25 && video.readyState < 2; i += 1) {
          await new Promise((resolve) => window.setTimeout(resolve, 120));
        }
        return {
          src: video.currentSrc || video.getAttribute("src") || "",
          readyState: video.readyState,
          autoplay: video.hasAttribute("autoplay"),
          muted: video.hasAttribute("muted"),
          loop: video.hasAttribute("loop"),
          playsinline: video.hasAttribute("playsinline"),
        };
      });

      expect(hero, `Missing hero video at width ${width}`).not.toBeNull();
      expect(hero?.src || "").toContain("/sites/default/files/");
      expect(hero?.src || "").not.toContain("wixstatic.com");
      expect(hero?.readyState ?? 0).toBeGreaterThanOrEqual(2);
      expect(hero?.autoplay).toBeTruthy();
      expect(hero?.muted).toBeTruthy();
      expect(hero?.loop).toBeTruthy();
      expect(hero?.playsinline).toBeTruthy();
    }
  });

  test("Home hero remains full-bleed and H1 comes from hero content", async ({ page }) => {
    for (const width of [1920, 2560]) {
      await openPage(page, "/", width);
      const hero = await page.evaluate(() => {
        const section = document.querySelector<HTMLElement>(".hero");
        const h1 = document.querySelector("main h1");
        if (!section) {
          return { left: -999, width: -999, h1: "" };
        }
        const rect = section.getBoundingClientRect();
        return {
          left: Math.round(rect.left),
          width: Math.round(rect.width),
          h1: (h1?.textContent || "").trim(),
        };
      });
      expect(Math.abs(hero.left)).toBeLessThanOrEqual(1);
      expect(Math.abs(hero.width - width)).toBeLessThanOrEqual(2);
      expect(hero.h1).not.toBe("");
      expect(hero.h1).not.toBe("INDART Home");
    }
  });

  test("Home promo/category cards expose AVIF and WebP sources", async ({ page }) => {
    await openPage(page, "/", 1440);
    const formatAudit = await page.evaluate(() => {
      const pictureFormats = (picture: Element) =>
        Array.from(picture.querySelectorAll("source"))
          .map((source) => (source.getAttribute("type") || "").trim().toLowerCase())
          .filter((type) => type !== "");

      const promoPictures = Array.from(document.querySelectorAll(".promo picture"));
      const categoryPictures = Array.from(document.querySelectorAll(".cat-grid picture"));
      const hasBoth = (formats: string[]) => formats.includes("image/avif") && formats.includes("image/webp");

      return {
        promoCount: promoPictures.length,
        categoryCount: categoryPictures.length,
        promoAllDual: promoPictures.every((picture) => hasBoth(pictureFormats(picture))),
        categoryAllDual: categoryPictures.every((picture) => hasBoth(pictureFormats(picture))),
      };
    });

    expect(formatAudit.promoCount).toBeGreaterThanOrEqual(2);
    expect(formatAudit.categoryCount).toBeGreaterThanOrEqual(6);
    expect(formatAudit.promoAllDual).toBeTruthy();
    expect(formatAudit.categoryAllDual).toBeTruthy();
  });

  test("Footer height, link counts, and unresolved token checks", async ({ page }) => {
    const expectedHeights: Record<number, number> = {
      1440: 552,
      875: 539,
      390: 1315,
    };

    for (const width of [1440, 875, 390]) {
      await openPage(page, "/", width);
      const height = await page.evaluate(() => {
        const footer = document.querySelector<HTMLElement>(".site-footer");
        return footer ? Math.round(footer.getBoundingClientRect().height) : 0;
      });
      expect(Math.abs(height - expectedHeights[width])).toBeLessThanOrEqual(3);
    }

    for (const path of ["/", "/ru"]) {
      await openPage(page, path, 1440);
      const footer = await page.evaluate(() => {
        const columns = Array.from(document.querySelectorAll(".ftr-col")).map((col) => ({
          count: col.querySelectorAll("a").length,
        }));
        const visibleText = (document.body.innerText || "").replace(/\s+/g, " ");
        return {
          columns: columns.map((column) => column.count),
          hasTokenLeak: /\[[a-z0-9:_-]+(?::[^\]]+)?\]/iu.test(visibleText),
        };
      });

      expect(footer.columns).toEqual([6, 6, 11]);
      expect(footer.hasTokenLeak).toBeFalsy();
    }
  });

  test("Header phone links are sourced from footer contacts block", async ({ page }) => {
    for (const path of ["/", "/ru"]) {
      await openPage(page, path, 1440);
      const links = await page.evaluate(() => {
        const headerHrefs = Array.from(document.querySelectorAll(".site-header a[href^='tel:']"))
          .map((link) => (link.getAttribute("href") || "").trim())
          .filter((href) => href !== "");
        const footerHrefs = Array.from(document.querySelectorAll(".ftr-contacts a[href^='tel:']"))
          .map((link) => (link.getAttribute("href") || "").trim())
          .filter((href) => href !== "");

        return {
          headerHrefs: Array.from(new Set(headerHrefs)),
          footerHrefs: Array.from(new Set(footerHrefs)),
        };
      });

      expect(links.headerHrefs.length).toBeGreaterThan(0);
      expect(links.footerHrefs.length).toBeGreaterThan(0);
      expect(links.headerHrefs.every((href) => links.footerHrefs.includes(href))).toBeTruthy();
    }
  });
});
