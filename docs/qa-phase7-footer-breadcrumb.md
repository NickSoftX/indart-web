## Phase 7 Footer + Breadcrumb QA

- Scope: global footer catalog spacing cleanup + breadcrumb no-wrap behavior.
- Locale coverage: RO and RU.
- Routes checked: `/mobila-la-comanda`, `/ru/mebel-na-zakaz`, `/catalog/mobilier-tapitat/venezia`, `/ru/catalog/myagkaya-mebel/venezia`.
- Breakpoints checked: `1440`, `875`, `390`.

### Automated checks

- Source report: `docs/qa/phase7-footer-breadcrumb-check.json`
- Result: all scenarios passed.
  - No `.ftr-gap-before` / `.ftr-gap-trailing-2` nodes in rendered footer.
  - All breadcrumb `li` elements render with `white-space: nowrap`.

### RU screenshots requested for PR

#### Custom furniture RU

![Custom furniture RU 1440](qa/screenshots/phase7/footer-breadcrumb-cf-ru-desktop.png)

![Custom furniture RU 390](qa/screenshots/phase7/footer-breadcrumb-cf-ru-mobile.png)

#### Product RU

![Product RU 1440](qa/screenshots/phase7/footer-breadcrumb-prod-ru-desktop.png)

![Product RU 390](qa/screenshots/phase7/footer-breadcrumb-prod-ru-mobile.png)
