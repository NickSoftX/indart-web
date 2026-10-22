# SEO Launch Checklist

Use this checklist for the production go-live where Drupal replaces the old site.

## Search Console and Webmaster Tools

- Verify Google Search Console properties for all production variants:
  - `https://indart.md`
  - `http://indart.md` (redirects covered)
  - `https://www.indart.md` (if used)
  - `http://www.indart.md` (if used)
- Verify the same variants in Bing Webmaster Tools.
- Submit sitemap URLs after DNS/cutover:
  - `https://indart.md/sitemap.xml`
  - `https://indart.md/sitemap.xml?variant=default_hreflang`

## Local SEO

- Create/update Google Business Profile entries for both showrooms.
- Ensure NAP data in profiles matches site/schema data exactly (name, address, phone).
- Keep opening hours aligned between GBP and Drupal showroom content.

## Analytics and Consent

- Configure GA4 property and production stream.
- Implement consent mode/banner so analytics tags fire according to consent policy.
- Validate events and page views in GA4 DebugView before launch sign-off.

## Indexing Safety Gates

- Production only: indexing allowed (`robots.txt` allows crawl + no global noindex).
- Non-production (stage/dev/review): indexing blocked (`Disallow: /` and/or noindex policy).
- Confirm canonical and hreflang output on `/`, `/ru`, category, and product pages.

