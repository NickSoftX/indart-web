## PR #9 Revert QA Report

### Scope

- Revert validation for Wix parity after grid-system rollback.
- Routes: `/`, `/ru`, `/mobila-la-comanda`, `/ru/mebel-na-zakaz`, `Venezia` RO/RU.
- Viewports: `390`, `875`, `1200`, `1440`, `1728`, `1920`, `2560`.

### Automated Checks Run

- `npm run check:widescreen` (new) -> `docs/qa/widescreen-check.json`
- `npm run measure:custom` -> `artifacts/phase7/custom-measure.json`
- `npm run check:images-dpr` -> `pass=true`, `failures=0`
- `npx playwright test -c playwright.config.ts custom-furniture.spec.ts` (from `tools/wix-capture`) -> `2 passed`

### Result Snapshot

- `check:widescreen`: `42/42` route+viewport rows valid, `0` JS console errors, `0` horizontal overflow.
- Custom furniture baseline @`1440` (RO): all sections `±1px` against baseline, including:
  - `c-hero 545`, `c-intro 291`, `c-acc 545`, `c-video 763`, `c-show 700`, `c-faq 1200`, `c-final 472`.
  - `c-calc 1019` is treated as baseline in this pass (intentional `+20px` from legacy `999` due requested `margin-top` on lead form).
- Desktop wide @`1920` (RO custom furniture): target values matched
  - breadcrumb `x=170`
  - hero title `100.944px`, single line
  - `h-sec` `60.56px`
  - lead width `1200`
  - accordion width `1200`
  - video `1200x675`
  - steps width `1210`
  - design image `900x600`
  - FAQ question row width `1136`
  - final title width `1200`
- Desktop wide @`2560` (RO custom furniture):
  - breadcrumb `x=490`
  - FAQ question row width remains `1136` (no collapse bug)
- Page height stability (`1728/1920/2560`):
  - RO custom furniture: `17834 / 17834 / 17834` (delta `0`)
  - RU custom furniture: `17813 / 17813 / 17813` (delta `0`)
- Header geometry @`1920` now aligns with measured target:
  - logo `x=101`, phone `x=323`, nav `x=652`, actions `x=1739`.
- Footer metrics are captured in `widescreen-check.json` for each route/viewport (`contactsX`, `col1X`, `col2X`, `col3X`) and match the restored vw behavior.

### Artifacts

- JSON: `docs/qa/widescreen-check.json`
- Screenshots: `docs/qa/screenshots/widescreen/` (`1440`, `1728`, `1920`, `2560` for all 6 routes)
