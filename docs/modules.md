# Contrib Modules Baseline (Drupal 11)

Audit date: 2026-10-22

Rules applied for each contrib package:
- Stable release only (no `-dev` / `-alpha` / `-beta` / `-rc`).
- Drupal 11-compatible in this codebase (installed, enabled, and running on core 11).
- Covered by normal Composer security auditing (`composer audit` clean at audit time).
- Kept only when core does not provide the feature.

## Enabled contrib packages

- `drupal/crop` `2.6.0` — crop entities used by focal-point image workflows.
- `drupal/easy_breadcrumb` `2.0.11` — predictable breadcrumbs for catalog/category/product routes.
- `drupal/entity_reference_revisions` `1.14.0` — required by Paragraphs and Layout Paragraphs.
- `drupal/field_group` `4.0.0` — editorial form grouping/UX.
- `drupal/file_mdm` `3.2.0` — image/file metadata dependency used by ImageMagick stack.
- `drupal/focal_point` `2.1.3` — focal-point crop control for responsive image derivatives.
- `drupal/imagemagick` `5.0.1` — higher-quality derivative generation vs GD defaults.
- `drupal/layout_paragraphs` `3.0.1` — structured page-builder composition for editorial layouts.
- `drupal/mercury_editor` `3.0.1` — Mercury editor integration required by project workflow.
- `drupal/metatag` `2.2.0` — canonical, OG, Twitter, hreflang meta infrastructure.
- `drupal/office_hours` `1.29.0` — showroom/business-hours modeling.
- `drupal/paragraphs` `1.23.0` — componentized content model backbone.
- `drupal/pathauto` `1.15.0` — consistent alias generation.
- `drupal/redirect` `1.13.0` — managed 301 redirects and route normalization.
- `drupal/robotstxt` `1.6.0` — robots policy under config control.
- `drupal/schema_metatag` `3.1.0` — JSON-LD schema output (WebSite/WebPage/Organization/Product).
- `drupal/simple_sitemap` `4.2.3` — multilingual XML sitemap generation.
- `drupal/sophron` `3.1.1` — dependency required by ImageMagick integration.
- `drupal/style_options` `1.1.1` — style options support in editorial components.
- `drupal/token` `1.17.0` — token replacement support for metatag/schema defaults.

## Notes

- No package was rejected in this pass; all enabled contrib entries are stable releases and currently pass `composer audit`.
- If a future module candidate fails this policy (stability, D11 support, maintenance, or security posture), do not install it; log the rejection and choose a core-first or better-maintained alternative.
