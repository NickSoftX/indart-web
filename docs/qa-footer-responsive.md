# Footer Responsive QA

Date: 2026-10-24  
Base URL: `https://indart-site.ddev.site`

## Scope

- Footer layout migrated from absolute positioning to flow/grid layout.
- Footer contact visibility driven by `indart_site.settings.footer_display`.
- Verified RO/RU on `/`, `/mobila-la-comanda`, and Venezia product pages.

## Evidence

- Overlap and alignment report: `docs/qa/footer-overlap-check.json`
- Screenshots:
  - `docs/qa/screenshots/footer-layout/home-ro-390.png`
  - `docs/qa/screenshots/footer-layout/home-ro-875.png`
  - `docs/qa/screenshots/footer-layout/home-ro-1440.png`
  - `docs/qa/screenshots/footer-layout/home-ru-390.png`
  - `docs/qa/screenshots/footer-layout/home-ru-875.png`
  - `docs/qa/screenshots/footer-layout/home-ru-1440.png`

## Checks

- No overlap between footer groups (`.ftr-main`, `.ftr-col--1..3`, `.ftr-copy`) at `390/875/1200/1440/1920`.
- Desktop horizontal anchors preserved at `1440`:
  - `contactsX = 60`
  - `col1X = 469`
  - `col2X = 790`
  - `col3X = 1107`
- Mobile group gaps are `36px` between blocks (no gap exceeds `60px`).
- Stress test with +3 extra phones in settings: footer grows naturally and keeps overlap count `0`.
