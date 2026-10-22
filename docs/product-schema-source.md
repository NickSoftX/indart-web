# Product Schema Source of Truth

For product pages, structured data is intentionally emitted from a single source:

- Source: `web/modules/custom/indart_site/indart_site.module`
  - `Product` JSON-LD with offers per variant (`MDL`, `InStock`)
  - `BreadcrumbList` JSON-LD

To avoid duplicate schema blocks:

- `schema_product_*` tags are removed from `metatag.metatag_defaults.node__product`.
- `schema_web_page_breadcrumb` is disabled in `metatag.metatag_defaults.global` (`No`).

Verification target on both RO and RU product URLs:

- exactly one `"@type":"Product"`
- exactly one `"@type":"BreadcrumbList"`
