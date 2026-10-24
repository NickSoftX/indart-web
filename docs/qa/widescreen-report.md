## Wide-Screen Container Report

### Implemented

- Added global desktop scaling token in `css/tokens.css`:
  - `--vw: min(1vw, 16px)`
  - `--container-max: 1600px`
  - `--container-offset: max(0px, calc((100vw - var(--container-max)) / 2))`
- Added tablet/mobile fallback:
  - `@media (max-width: 1000px) { --vw: 1vw; --container-offset: 0px; }`
- Converted desktop `vw` usage in core theme component CSS to `var(--vw)`-based expressions:
  - header, footer, homepage blocks, product, custom furniture, drawer.
- Added wide-screen horizontal container offset to keep full-bleed backgrounds with centered content:
  - header/footer/home sections/product/custom furniture section roots.
- Kept full-viewport lightbox sizing (`100vw/100vh`) intact on product page.

### RU/RO Acceptance Snapshot

- Source report: `docs/qa/widescreen-check.json`
- Viewports checked: `1728`, `1920`, `2560`
- Routes checked:
  - `/`, `/ru`
  - `/mobila-la-comanda`, `/ru/mebel-na-zakaz`
  - product RO/RU Venezia routes
- Key metrics achieved on custom furniture/product:
  - `h-sec` font-size: `60.56px` (frozen above 1600)
  - custom furniture hero title: `100.944px` (frozen)
  - lead width: `1200px`
  - grid inner width: `1600px` and centered (`x = 64 / 160 / 480` at `1728/1920/2560`)
  - custom furniture breadcrumb X: `74 / 170 / 490` (matches `(vw - 1600) / 2 + 10`)
  - no horizontal overflow

### Screenshots

- Saved at `docs/qa/screenshots/widescreen/` for both `1920` and `2560`:
  - `home-ro-*`, `home-ru-*`
  - `cf-ro-*`, `cf-ru-*`
  - `prod-ro-*`, `prod-ru-*`
