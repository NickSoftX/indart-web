# Phase 8 QA - Contacte

Date: 2026-10-24  
Base URL: `https://indart-site.ddev.site`

## Artifacts

- Metrics JSON: `docs/qa/contact-measurements.json`
- Screenshots:
  - `docs/qa/screenshots/phase8-contact/ro-1440.png`
  - `docs/qa/screenshots/phase8-contact/ro-875.png`
  - `docs/qa/screenshots/phase8-contact/ro-390.png`
  - `docs/qa/screenshots/phase8-contact/ro-1920.png`
  - `docs/qa/screenshots/phase8-contact/ru-1440.png`
  - `docs/qa/screenshots/phase8-contact/ru-875.png`
  - `docs/qa/screenshots/phase8-contact/ru-390.png`
  - `docs/qa/screenshots/phase8-contact/ru-1920.png`
  - `docs/qa/screenshots/phase8-contact/schema-validator-contacte.png`
- Lighthouse:
  - `docs/qa/lighthouse-contact-ro.json`
  - `docs/qa/lighthouse-contact-ru.json`

## PR #10 Fix Validation

- **Lead form grid**: `Nume` + `Telefon` render on one row on desktop and tablet (`.lf__grid2`), and remain single-column on mobile.
- **Form card target**: `.ct-form .lf` height at `1440` is `453px` (target hit, `±3px` tolerance).
- **Honeypot hardening**: `company_website` is hidden from visuals + a11y tree, removed from tab order, and set with `autocomplete="off"` for `contact`, `calcul_pret`, and `comanda`.
- **Hreflang dedupe**: one set only (`x-default`, `ro`, `ru`) in `<head>` on tested pages.
- **JSON-LD cleanup**:
  - single contact schema set on contact page (stale global metatag schema removed there);
  - `Organization` + 2 `FurnitureStore/LocalBusiness` generated from `indart_site.settings`;
  - E.164 phones, `hasMap`, `parentOrganization`, and opening hours (CreatorMOLL includes Sunday);
  - organization root URL and logo URL are language-neutral (no `/ru` prefix).

## Measurements vs Reference

Target sections: `ct-head`, `ct-company`, `ct-shops-head`, `store--1`, `store--2`, `ct-legal`.

- **RO (`/contacte`)**
  - `1440`: diffs `0 / 0 / 0 / +1 / +1 / 0`
  - `1200`: diffs `0 / 0 / 0 / +1 / +1 / 0`
  - `875`: diffs `0 / 0 / 0 / 0 / 0 / 0`
  - `390`: diffs `0 / 0 / 0 / +1 / +1 / 0`
## Widescreen checks

- `1920`: lead form width `800px`, x `560` (centered), no overflow.
- `2560`: lead form width `800px`, x `880` (centered), no overflow.

## Functional checks

- Contact page components render (7/7) on both locales.
- Header nav active state present on Contact link in desktop + drawer.
- Store maps: lazy facade + explicit "Open in Google Maps" link.
- Form validation + AJAX success state verified locally.
- Queue pipeline verified with local submission:
  - queue `indart_site_softxerp_lead`
  - payload includes `webform_id=contact`, `lead_type=contact`, `source=contacte`, `page_url`.

## Accessibility / Console

- Lighthouse accessibility:
  - RO: `98`
  - RU: `98`
- Console errors: `0` during measurement runs.
- `check:images-dpr`: pass (`artifacts/phase6/images-dpr-check.json`).
