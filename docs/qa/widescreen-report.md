## Wide-Screen Container Report

### Implemented

- Replaced offset-based wide-screen logic with shared tokens in `css/tokens.css`:
  - `--vw: min(1vw, 16px)`
  - `--container: 1600px`
  - `--narrow: 1200px`
  - `--gutter: calc(5.25 * var(--vw))` (desktop), `30px` (tablet), `13px` (mobile)
- Added shared container utilities in `css/base.css`:
  - `.container-wide`
  - `.container-narrow`
- Refactored header/footer/page templates to use shared containers instead of page-specific horizontal offsets.
- Added global breadcrumb styles as a shared component: `components/breadcrumb/breadcrumb.css`.
- Added final desktop grid alignment overrides in `components/layout/widescreen-grid.css`.

### RU/RO Acceptance Snapshot

- Source report: `docs/qa/widescreen-check.json`
- Viewports checked: `390`, `875`, `1440`, `1728`, `1920`, `2560`
- Routes checked:
  - `/`, `/ru`
  - `/mobila-la-comanda`, `/ru/mebel-na-zakaz`
  - product RO/RU Venezia routes
- Acceptance checks (automated in JSON):
  - `alignmentA` (logo/breadcrumb/grid/footer left + menu/grid right): pass
  - `narrowB` (narrow blocks aligned and 1200px on >=1600): pass
  - `heightStabilityC` (same page height at 1728/1920/2560): pass
  - `overflowDesktop` (no horizontal overflow on >=1001): pass
- DPR image audit:
  - `npm run check:images-dpr` => pass (`samples=193`, `failures=0`)

### Screenshots

- Saved at `docs/qa/screenshots/widescreen/` for both `1920` and `2560`:
  - `home-ro-*`, `home-ru-*`
  - `cf-ro-*`, `cf-ru-*`
  - `prod-ro-*`, `prod-ru-*`

### Intentional Deviations

- See `docs/qa/deviations.md` for the agreed container/grid deviations vs Wix.
