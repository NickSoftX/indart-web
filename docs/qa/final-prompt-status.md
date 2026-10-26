# INDART Final Prompt Status

Updated: 2026-10-24
Branch: `feature/pr-b-webform-images`

## Stage 1 - Close PR #12

### Implemented
- Replaced theme-side string rendering patterns with render arrays in `indart.theme` (no `renderer->render()`/`Markup::create` in the targeted paths).
- `_indart_render_responsive_image_markup()` now returns render arrays and wraps responsive output structurally without regex markup mutation.
- Removed hardcoded alias checks from theme contact/custom-furniture detection and contact URL fallback logic.
- Reworked info-tabs rendering to safe render arrays (`#type: html_tag` for headings) and config-driven block lookup.
- Extended `check-images-dpr` to assert both AVIF and WebP presence for target responsive styles.
- Kept `test:product` green after image fallback corrections for missing local seeded files.

### QA snapshots
- `test:product`: PASS (4/4) on final rerun.
- `check:images-dpr`: PASS (`samples=189`, `failures=0`, `formatFailures=0`) on final rerun.
- `check:widescreen`: PASS (`rows=42`, `errors=0`) on final rerun.
- `measure:custom`: report refreshed at `artifacts/phase7/custom-measure.json` (contains pre-existing RO reference deltas outside Stage 1 scope; RU rows pass).

### Latest parity adjustments
- `custom-furniture.css`: restored desktop spacing parity for `.c-design .indart-media` (`+5px` bottom spacing on desktop layout path only).
- `site-footer.css`: restored desktop footer bottom spacing baseline (`+34px` effective vs previous value).
- Cache rebuild completed (`ddev drush cr`) and spot-check on `/mobila-la-comanda` @1440 now matches baseline metrics:
  - `section.c-design = 727`
  - `pageHeight = 16400`
- `indart_preprocess_responsive_image()`: AVIF/WebP dual-source output now token-safe (no string `itok` rewrites); AVIF srcsets are generated from image-style URLs.
- Added robust source URI recovery for styled URLs so extensionless seed files can still resolve to valid AVIF derivatives when `.webp` source files exist.

### Follow-up
- Stage 1 acceptance checks closed on the final reruns (`check:widescreen`, `check:images-dpr`, `test:product` all green).

## Stage 2 - Footer Responsive (global)

### Implemented
- Footer component now supports block-driven rendering from `page.footer`:
  - `footer_catalog_block`
  - `footer_services_block`
  - `footer_company_block`
  - `footer_social_block`
  - `footer_contacts_block`
  - `footer_copyright_block`
- Footer rendering is now strict block-driven for contacts/menu columns/copyright (no theme-data fallback path for these sections).
- Added new footer menu block placements in config:
  - `block.block.indart_footer_catalog.yml`
  - `block.block.indart_footer_services.yml`
  - `block.block.indart_footer_company.yml`
  - `block.block.indart_footer_social.yml`
- Added editable footer content blocks in config + seed hook:
  - `block.block.indart_footer_contacts.yml`
  - `block.block.indart_footer_copyright.yml`
  - `indart_site_update_9004()` creates seed block-content entities (`footer_contacts`, `footer_copyright`).
  - `indart_site_update_9005()` refreshes seeded contacts links with E.164-normalized phone href values.
- Added dedicated social menu config:
  - `system.menu.indart_social.yml`
  - `language/ro/system.menu.indart_social.yml`
  - `language/ru/system.menu.indart_social.yml`
- Added `menu--indart-social.html.twig` to enforce social URL policy + icon rendering:
  - only real HTTP(S) URLs render
  - generic domain placeholders are filtered out
  - icons are rendered by social key
- Updated footer CSS to style core menu/block markup in footer columns and social icon menu, keeping flow layout behavior.

### Validation
- Config imported successfully (`ddev drush cim -y`) and cache rebuilt.
- Footer columns render from region blocks (`.ftr-col--1/2/3` now contain menu block `<nav>` output).
- Footer contacts and copyright render from block-content blocks (`.ftr-contacts .block-block-content`, `.ftr-copy .block-block-content`).
- Footer contact phone links now resolve to E.164 format (`tel:+373...`).
- Automated overlap check passed at `390/875/1440` for `/` and `/ru`, including injected `+3` contacts scenario:
  - no overlaps
  - mobile max gap remains within threshold

### Remaining
- Add editorial guidance for social link icon mapping via link labels/attributes in UI documentation for consistency.
- Stage 3 cleanup should remove now-redundant footer payload variables still prepared in `indart.theme`.

## Stage 3 - Mercury editable components

### Started
- Audited current delta between paragraph component model and theme runtime behavior:
  - `store_location` and `legal_data` paragraph bundles exist, but rendered data still depends on `indart_site.settings` payload in multiple preprocess helpers.
  - `home_copy` runtime usage reduced for front-page hidden H1 (now resolved from front-page node title), while hero video source fallback remains in settings temporarily to avoid visual regression before content migration is finished.

### Implemented in this run
- Added editable paragraph field model for `store_location`:
  - `field_links` (phones as tel links)
  - `field_emails`
  - `field_text` (extra lines)
  - `field_hours` (office hours)
  - `field_geo` (map link)
  - `field_map_query` (embed query)
  - `field_is_primary`
- Added `legal_data` row model:
  - `field_items` on `legal_data` (references `spec_row`)
  - optional `field_link` on `spec_row`
- Updated form/view displays for `store_location`, `legal_data`, and `spec_row` to expose the new fields in editor forms.
- Added one-shot migration hook:
  - `indart_site_update_9006()` migrates `stores` + `legal_rows` from `indart_site.settings` into paragraph fields/entities.
  - Migration result (local): `2 store_location` paragraphs + `1 legal_data` paragraph migrated.
- Refactored contact rendering paths to read component fields:
  - `paragraph--store-location.html.twig`
  - `paragraph--legal-data.html.twig`
  - `indart_preprocess_paragraph()` mapping updated for both bundles.
- Removed remaining runtime fallback dependencies from theme:
  - `store_location` paragraph preprocess no longer falls back to legacy `indart_site.settings` stores/maps/hours payload.
  - `legal_data` paragraph preprocess no longer falls back to `legal_title` / `legal_rows` settings.
  - Hero video source fallback to `home_copy.hero_slider.video_url` removed (`_indart_hero_video_sources()` now reads component field only).
- Reduced page-level runtime settings coupling:
  - Header phone links now derive from contact page `store_location` paragraph links (`_indart_contact_phone_links_from_components()`).
  - Header/drawer social links now derive from `indart_social` menu (`_indart_social_links_from_menu()`), not settings.
  - Footer include path is strict block-driven in `page.html.twig` (removed legacy fallback arguments).
- Removed dead legacy helper surface from `indart.theme`:
  - dropped unused `_indart_store_*`, `_indart_legal_*`, and footer/contact pooling helpers that read deprecated settings keys.
  - removed now-unused scalar/list normalization helpers tied to the old settings payload.
- Pruned legacy settings surface:
  - Added `indart_site_update_9007()` to migrate `emails` → `manager_emails` and remove deprecated keys from default + RO/RU language override collections.
  - Simplified `SiteSettingsForm` to keep only allowed keys:
    - `contact_page_nid`
    - `manager_emails`
    - `image_quality`
    - `messenger`
    - `erp`
    - `show_language_switcher`
  - Updated token resolver and kernel test to use `manager_emails` key.

### Validation
- Data migration verified in DB:
  - RO/RU store titles, addresses, phones, emails and map query populated on paragraph fields.
  - legal rows materialized as `spec_row` paragraph items with RO/RU translations.
- Runtime check:
  - `/contacte` and `/ru/kontakty` render store titles + legal rows + map links correctly.
  - Console errors on these pages: `0`.
- Product regression remains green (`test:product` PASS 4/4).
- Post-cleanup reruns:
  - `ddev drush updb -y` applied `indart_site_update_9007`.
  - `test:product`: PASS (4/4).
  - `check:images-dpr`: PASS (`samples=189`, `failures=0`, `formatFailures=0`).
  - `check:widescreen`: PASS (`rows=42`, `errors=0`).
  - `measure:custom`: refreshed at `artifacts/phase7/custom-measure.json`.
  - Final rerun after helper cleanup: `check:widescreen` PASS (`rows=42`, `errors=0`), `test:product` PASS (4/4), `check:images-dpr` PASS.

### Stage 3 status
- Stage 3 implementation goals are functionally closed on this branch.
- Remaining work shifts to Stage 4+ (`product` architecture, Metatag SEO migration, full `indart.theme` line-budget cleanup).
- Additional cleanup completed after closure:
  - Removed runtime dependency on `product_info_tabs_block_uuid`; info tabs now resolve from reusable `info_tabs` block content by type/status.
  - Revalidated after this cleanup: `test:product` PASS, `check:images-dpr` PASS, `check:widescreen` PASS.

## Stage 4 - Products layout per bundle
- In progress.
- Architecture choice for this branch: **Manage display + Block Layout visibility by content type (`product`)**.
  - Rationale: stable global layout without per-node override drift; lower operational risk vs Layout Builder while refactor is still de-theming business logic from `indart.theme`.
- Kickoff implementation in this run:
  - Added new custom module `indart_catalog`.
  - Introduced service `indart_catalog.product_info_tabs_builder` and moved product `info_tabs` payload assembly into module service (`ProductInfoTabsBuilder`).
  - Updated theme product pipeline to delegate `info_tabs` data to the service.
  - Enabled `indart_catalog` and exported `core.extension`.
  - Removed runtime dependency on deprecated settings key `product_info_tabs_block_uuid`.
- Validation after Stage 4 kickoff:
  - `test:product`: PASS (4/4)
  - `check:images-dpr`: PASS
  - `check:widescreen`: PASS (`rows=42`, `errors=0`)
  - `ddev drush cst`: no differences between DB and `config/sync` (after dropping empty `language.ro/ru` overrides for `indart_site.settings`).
- Continued extraction in this run:
  - Added `indart_catalog.product_support_builder` service (`ProductSupportBuilder`) for:
    - product video payload assembly
    - product order webform build (including honeypot hardening attributes)
  - Updated `indart.theme` to delegate `_indart_product_video_payload()` and `_indart_product_order_form()` to module service.
  - Added `drupal:webform` dependency to `indart_catalog`.
- Validation after support-builder extraction:
  - `test:product`: PASS (4/4) on rerun
  - `check:images-dpr`: PASS (`samples=189`, `failures=0`, `formatFailures=0`)
  - `check:widescreen`: PASS (`rows=42`, `errors=0`)
- Continued extraction in this run:
  - Added `ProductContentBuilder::buildFabrics()` and delegated theme fabric payload construction to module service.
  - Removed runtime external-media fallback pathways from product data builders:
    - theme-side `_indart_external_media_*` helpers removed;
    - `ProductContentBuilder` now resolves local file URLs only.
  - Simplified `indart_catalog.product_content_builder` service wiring by removing unused dependencies.
- Validation after fabrics + local-media-only extraction:
  - `test:product`: PASS (4/4)
  - `check:images-dpr`: PASS (`samples=189`, `failures=0`, `formatFailures=0`)
  - `check:widescreen`: PASS (`rows=42`, `errors=0`)
  - key pages confirmed with zero `static.wixstatic.com` image URLs in rendered markup.

## Stage 5 - SEO via Metatag
- In progress.
- Legacy runtime SEO overrides neutralized in code:
  - `indart_site_page_attachments_alter()` now no-op (no manual hreflang/JSON-LD filtering).
  - `indart_site_html_head_alter()` now no-op.
  - `indart_site_metatags_alter()` now no-op (hardcoded title/description/OG overrides removed).
  - `indart_site_page_attachments()` now keeps only Mercury editor admin library attach and no longer injects manual hreflang/JSON-LD blocks.
- Net effect: head metadata can be driven by Metatag + schema config without code-side hardcoded overrides.
- Regression checks after this switch:
  - `test:product`: PASS (4/4)
  - `check:images-dpr`: PASS
  - `check:widescreen`: PASS (`rows=42`, `errors=0`)
- `indart_seo` module added and enabled:
  - Service `indart_seo.schema_builder` (`SeoSchemaBuilder`) introduced.
  - Contact page JSON-LD now comes from content-driven sources:
    - Organization details from `legal_data` paragraph rows.
    - Phones/email from `footer_contacts` block content.
    - sameAs from `indart_social` menu links (real URLs only).
    - `FurnitureStore × N` from `store_location` paragraphs (RO/RU-aware), each with `parentOrganization`.
  - Cache tags are attached for Contact node + footer contacts block + social menu config.
  - Added `indart_seo` token type (`[indart_seo:*]`) for organization fields (name/legal/tax/vat/address/telephone/email/sameAs), ready for Metatag defaults usage.
- Runtime verification:
  - `/contacte` and `/ru/kontakty` now emit the content-driven `FurnitureStore × N` graph from `indart_seo`, each with `parentOrganization`.
  - Organization schema is now produced from Metatag/schema defaults (`@id` = `[site:url]#organization`) to avoid duplicate Organization objects on contact pages.
  - No invalid `_contact_url` debug key remains in output.
- Metatag/schema defaults updated:
  - `metatag.metatag_defaults.global`: added schema Organization tags using `[indart_seo:*]` tokens (`name`, `legal_name`, `address`, `telephone`, `sameAs`) plus `schema_organization_id`.
  - `metatag.metatag_defaults.node__product`: added canonical/title and schema Product tags (`type`, `name`, `description`, `image`, `url`, `brand`).
- Hreflang set normalized:
  - Added one `x-default` alternate link for node routes via `indart_seo_page_attachments()`.
  - Contact page now shows one canonical + one set `ro`, `ru`, `x-default`.
- Module activation:
  - `schema_qa_page` enabled and exported in `core.extension`.
- QA after enabling `indart_seo`:
  - `test:product`: PASS (4/4) after immediate rerun (one transient gallery assertion flake on first run).
  - `check:images-dpr`: PASS (`samples=189`, `failures=0`, `formatFailures=0`)
  - `check:widescreen`: PASS (`rows=42`, `errors=0`)
  - `ddev drush cst`: no DB/sync diff after `cex`.
- Continued SEO alignment in this run:
  - Added `indart_seo_update_9001()` (new `indart_seo.install`) to attach `field_metatag` override fields to `node.page` and `node.product` with editable form widget (`metatag_firehose`).
  - Added metatag defaults for requested granular targets:
    - `metatag.metatag_defaults.node__page.yml`
    - `metatag.metatag_defaults.taxonomy_term__category.yml`
  - Added RU language overrides for:
    - `metatag.metatag_defaults.node__product`
    - `metatag.metatag_defaults.node__page`
    - `metatag.metatag_defaults.taxonomy_term__category`
  - Imported config and verified clean status.
- Validation after SEO/metatag alignment:
  - `ddev drush updb -y`: applied `indart_seo_update_9001`.
  - `ddev drush cim -y`: imported new metatag defaults and RU overrides.
  - `ddev drush cst`: no differences between DB and sync.
  - `test:product`: PASS (4/4)
  - `check:images-dpr`: PASS (`samples=189`, `failures=0`, `formatFailures=0`)
  - `check:widescreen`: PASS (`rows=42`, `errors=0`)
  - SEO route sanity (RO+RU): one canonical + one hreflang set (`ro`, `ru`, `x-default`) on `/`, `/mobila-la-comanda`, `Venezia`, `/contacte`.
- OG/Twitter fallback alignment:
  - Added token `[indart_seo:default_og_image]` (absolute URL, `indart_hero_og_1200x630` derivative from local seed media).
  - Wired fallback image to global/front/page/category defaults without duplicating product OG image.
  - Product default now uses single-source hero image token for OG/Twitter/schema image.
  - Result: key routes emit `og:image` + `twitter:image`; product page emits one `og:image`.

## Stage 6 - Theme cleanup
- In progress.
- Removed dead product render pipeline from `indart.theme`:
  - dropped unused preprocess vars:
    - `indart_project_gallery_render`
    - `indart_product_gallery_render`
    - `indart_product_interior_gallery_render`
    - `indart_product_card_image_render`
  - removed obsolete helpers:
    - `_indart_render_media_field_collection()`
    - `_indart_product_projects_render()`
- Product data responsibility kept in services:
  - specs/variants/projects/fabrics now delegated to `indart_catalog` service layer.
- Current line count:
  - `indart.theme`: `2802 -> 2743` lines.
- Validation after Stage 6 cleanup increment:
  - `test:product`: PASS (4/4)
  - `check:images-dpr`: PASS (`samples=189`, `failures=0`, `formatFailures=0`)
  - `check:widescreen`: PASS (`rows=42`, `errors=0`)

### Latest increment - Navigation extraction
- Moved header/drawer navigation view-model building out of theme into new module service:
  - `indart_site.navigation_view_model_builder`
  - class: `Drupal\\indart_site\\Service\\NavigationViewModelBuilder`
- `indart_preprocess_page()` now consumes service output for:
  - contact phone links (from `store_location` paragraph links on configured contact page)
  - main menu tree (custom links only, active-state preserved)
  - language switcher links
  - social links (filtered to real social profile URLs)
- Removed theme-side helpers replaced by the service:
  - `_indart_build_menu()`
  - `_indart_menu_tree_links()`
  - `_indart_menu_links()`
  - `_indart_menu_link_is_active()`
  - `_indart_language_switcher_links()`
  - `_indart_social_links_from_menu()`
  - `_indart_contact_phone_links_from_components()`
- Reduced theme file size further:
  - `indart.theme`: `2743 -> 2290` lines.
- Post-change issue fixed:
  - initial 500 caused by constructor interface mismatch (`Drupal\\Core\\Path\\AliasManagerInterface` vs `Drupal\\path_alias\\AliasManagerInterface`) in `NavigationViewModelBuilder`; corrected and cache rebuilt.
- Validation after fix:
  - `php -l web/modules/custom/indart_site/src/Service/NavigationViewModelBuilder.php`: OK
  - `php -l web/themes/custom/indart/indart.theme`: OK
  - `test:product`: PASS (4/4)
  - `check:images-dpr`: PASS (`samples=189`, `failures=0`, `formatFailures=0`)
  - `check:widescreen`: PASS (`rows=42`, `errors=0`)
  - `ddev drush cst`: no differences between DB and sync directory.
- Follow-up hardening:
  - removed static service locators from `NavigationViewModelBuilder` language-switcher flow by injecting:
    - `@current_route_match`
    - `@path.matcher`
  - rerun full regression suite after DI hardening:
    - `test:product`: PASS (4/4)
    - `check:images-dpr`: PASS (`samples=189`, `failures=0`, `formatFailures=0`)
    - `check:widescreen`: PASS (`rows=42`, `errors=0`)
    - `ddev drush cst`: clean.
- Additional theme trim in this run:
  - Removed unused legacy preprocess outputs from `indart_preprocess_node()`:
    - `indart_product_variants`
    - `indart_info_tabs_render`
  - Deleted dead helper `_indart_info_tabs_render()`.
  - `indart.theme` line count now: `2290 -> 2259`.
  - Revalidation after trim:
    - `test:product`: PASS (4/4)
    - `check:images-dpr`: PASS (`samples=189`, `failures=0`, `formatFailures=0`)
    - `check:widescreen`: PASS (`rows=42`, `errors=0`)
    - `ddev drush cst`: clean.
- Contact-view-model extraction (Stage 6 continuation):
  - Added service `indart_site.contact_paragraph_view_model_builder`
    - class: `Drupal\\indart_site\\Service\\ContactParagraphViewModelBuilder`
    - responsibility: build view-model arrays for contact bundles (`section_heading`, `page_header`, `contact_card`, `store_location`, `legal_data`) in module layer.
  - Updated `indart_preprocess_paragraph()` to consume the new service and merge payloads into Twig variables.
  - Removed contact-only helpers from `indart.theme`:
    - `_indart_link_uri_to_url()`
    - `_indart_google_map_embed_url()`
    - `_indart_store_modifier_for_key()`
    - `_indart_normalize_phone_href()`
  - Removed redundant contact library attaches from preprocess where templates already attach their own libraries.
  - `indart.theme` line count now: `2259 -> 2052`.
  - Validation after extraction:
    - `php -l` on new service + theme: OK
    - `ddev drush cr`: OK
    - `test:product`: PASS (4/4)
    - `check:images-dpr`: PASS (`samples=189`, `failures=0`, `formatFailures=0`)
    - `check:widescreen`: final PASS (`rows=42`, `errors=0`)
      - one transient run had a Playwright screenshot timeout on `2560:prod-ru`; immediate rerun passed clean.
    - `ddev drush cst`: clean.
- Page-context extraction (Stage 6 continuation):
  - Added service `indart_site.page_context_resolver`
    - class: `Drupal\\indart_site\\Service\\PageContextResolver`
    - responsibility: page-context decisions and URL/source helpers moved out of theme:
      - contact-page detection
      - custom-furniture-page detection
      - localized contact URL
      - lead source slug
      - current absolute page URL
      - CTA anchor normalization + CTA action mode resolution
  - Updated `indart_preprocess_paragraph()` and CF webform/CTA pipelines to consume the service.
  - Removed obsolete theme helpers:
    - `_indart_is_contact_page()`
    - `_indart_is_custom_furniture_page()`
    - `_indart_cf_action_mode()`
    - `_indart_cf_normalize_anchor_url()`
    - `_indart_cf_contact_url()`
    - `_indart_cf_source_slug()`
    - `_indart_cf_current_page_url()`
  - `indart.theme` line count now: `2052 -> 1941`.
  - Validation after extraction:
    - `php -l web/modules/custom/indart_site/src/Service/PageContextResolver.php`: OK
    - `php -l web/themes/custom/indart/indart.theme`: OK
    - `ddev drush cr`: OK
    - `test:product`: PASS (4/4)
    - `check:images-dpr`: PASS (`samples=189`, `failures=0`, `formatFailures=0`)
    - `check:widescreen`: PASS (`rows=42`, `errors=0`)
    - `ddev drush cst`: clean.
- Breadcrumb + front-title extraction (Stage 6 continuation):
  - Extended `PageContextResolver` with:
    - `buildCustomFurnitureBreadcrumb()`
    - `buildProductBreadcrumb()`
    - `frontPageTitle()`
  - Updated theme callsites to consume resolver methods:
    - CF text block breadcrumb payload
    - product breadcrumb payload in `_indart_product_view_model()`
    - front-page H1 source in `hero_video` paragraph preprocess
  - Removed obsolete theme helpers:
    - `_indart_page_breadcrumb()`
    - `_indart_product_breadcrumb()`
    - `_indart_front_page_title()`
  - `indart.theme` line count now: `1941 -> 1861`.
  - Validation after extraction:
    - `php -l web/modules/custom/indart_site/src/Service/PageContextResolver.php`: OK
    - `php -l web/themes/custom/indart/indart.theme`: OK
    - `ddev drush cr`: OK
    - `test:product`: PASS (4/4)
    - `check:images-dpr`: PASS (`samples=189`, `failures=0`, `formatFailures=0`)
    - `check:widescreen`: PASS (`rows=42`, `errors=0`)
    - `ddev drush cst`: clean.
- Lead webform extraction (Stage 6 continuation):
  - Added service `indart_site.lead_webform_view_builder`
    - class: `Drupal\\indart_site\\Service\\LeadWebformViewBuilder`
    - responsibility:
      - build CF `webform_block` form payload
      - build Contact page lead form payload
      - build CTA consultation dialog payload
      - centralize `lf` form normalization (including honeypot hardening and RU labels/placeholders)
  - Updated theme preprocess callsites to consume the service:
    - `lead_form` paragraph (`indart_contact_form`)
    - `webform_block` paragraph (`indart_cf_webform`)
    - `cta_banner` dialog form (`indart_cf_consult_form`)
  - Removed obsolete theme helpers:
    - `_indart_cf_webform_render()`
    - `_indart_contact_webform_render()`
    - `_indart_cf_consult_form()`
    - `_indart_cf_lead_form_prepare()`
  - Removed no-longer-used `Webform`/`WebformSubmission` imports from `indart.theme`.
  - `indart.theme` line count now: `1861 -> 1617`.
  - Validation after extraction:
    - `php -l web/modules/custom/indart_site/src/Service/LeadWebformViewBuilder.php`: OK
    - `php -l web/themes/custom/indart/indart.theme`: OK
    - `ddev drush cr`: OK
    - `test:product`: PASS (4/4)
    - `check:images-dpr`: PASS (`samples=189`, `failures=0`, `formatFailures=0`)
      - one immediate run produced `samples=188` with no failures; rerun returned expected `189`.
    - `check:widescreen`: PASS (`rows=42`, `errors=0`)
    - `ddev drush cst`: clean.
- Custom-furniture video/CTA extraction (Stage 6 continuation):
  - Added service `indart_site.custom_furniture_view_model_builder`
    - class: `Drupal\\indart_site\\Service\\CustomFurnitureViewModelBuilder`
    - responsibility:
      - CTA button payload build (`field_items` -> label/url/style/action)
      - single video paragraph payload (`field_video_media` -> URL/poster)
      - video grid payload (`field_videos` -> URL/poster entries)
  - Updated theme preprocess callsites to consume the service for:
    - `video`
    - `cta_buttons`
    - `video_grid`
  - Removed obsolete theme helpers:
    - `_indart_cf_video_url()`
    - `_indart_cf_video_poster()`
    - `_indart_cf_cta_buttons()`
    - `_indart_cf_video_grid_items()`
  - `indart.theme` line count now: `1617 -> 1543`.
  - Validation after extraction:
    - `php -l web/modules/custom/indart_site/src/Service/CustomFurnitureViewModelBuilder.php`: OK
    - `php -l web/themes/custom/indart/indart.theme`: OK
    - `ddev drush cr`: OK
    - `test:product`: PASS (4/4)
    - `check:images-dpr`: PASS (`samples=189`, `failures=0`, `formatFailures=0`)
      - one immediate run produced lower sample count; rerun returned expected full coverage.
    - `check:widescreen`: PASS (`rows=42`, `errors=0`)
    - `ddev drush cst`: clean.
- Custom-furniture accordion/grid/logo/FAQ extraction (Stage 6 continuation):
  - Extended `indart_site.custom_furniture_view_model_builder` with:
    - `buildAccordionGalleryItems()`
    - `buildAccordionStepItems()`
    - `buildImageGridItems()`
    - `buildLogoItems()`
    - `buildFaqTabsPayload()`
  - Updated theme preprocess callsites to consume service methods (with media/text render callbacks) for:
    - `accordion_gallery`
    - `accordion_steps`
    - `image_grid`
    - `logo_grid`
    - `faq_tabs`
  - Removed obsolete theme helpers:
    - `_indart_cf_accordion_gallery_items()`
    - `_indart_cf_accordion_step_items()`
    - `_indart_cf_image_grid_items()`
    - `_indart_cf_logo_items()`
    - `_indart_cf_faq_tabs_payload()`
  - `indart.theme` line count now: `1543 -> 1421`.
  - Validation after extraction:
    - `php -l web/modules/custom/indart_site/src/Service/CustomFurnitureViewModelBuilder.php`: OK
    - `php -l web/themes/custom/indart/indart.theme`: OK
    - `ddev drush cr`: OK
    - custom-furniture smoke check (`/mobila-la-comanda`): media markers restored (`picture=121`, accordion/grid/logo items present)
    - `test:product`: PASS (4/4)
    - `check:images-dpr`: PASS (`samples=189`, `failures=0`, `formatFailures=0`)
    - `check:widescreen`: PASS (`rows=42`, `errors=0`)
    - `ddev drush cst`: clean.
  - Post-fix note:
    - During first rollout, CF payload arrays were empty due builder variables declared in the wrong scope (`_indart_product_view_model()` instead of `indart_preprocess_paragraph()`), which temporarily reduced `/mobila-la-comanda` picture count.
    - Fixed by moving service references back to paragraph preprocess scope; final smoke marker check restored expected media density (`cf_picture=121`, `cf_acc_items=13`, `cf_grid_items=54`).

- Product wrapper collapse (Stage 6 continuation):
  - Inlined product helper wrappers directly into `_indart_product_view_model()`:
    - specs
    - fabrics
    - video payload
    - variants
    - info tabs
    - projects
    - order form
  - Removed obsolete wrapper helpers from theme:
    - `_indart_product_specs()`
    - `_indart_product_fabrics()`
    - `_indart_product_video_payload()`
    - `_indart_product_order_form()`
    - `_indart_product_info_tabs()`
    - `_indart_product_project_slides()`
    - `_indart_product_variants()`
  - `indart.theme` line count now: `1421 -> 1318`.
  - Validation after collapse:
    - `php -l web/themes/custom/indart/indart.theme`: OK
    - `ddev drush cr`: OK
    - `test:product`: PASS (4/4)
    - `check:images-dpr`: PASS (`samples=189`, `failures=0`, `formatFailures=0`)
    - `check:widescreen`: PASS (`rows=42`, `errors=0`)
    - `ddev drush cst`: clean.

- Media render extraction (Stage 6 continuation):
  - Added service `indart_site.media_render_builder`
    - class: `Drupal\\indart_site\\Service\\MediaRenderBuilder`
    - responsibility:
      - responsive image render arrays (`#type: responsive_image`) for preset-based media
      - product hero + hero poster rendering
      - media field item payload assembly for galleries
      - local file-availability guardrails in one place
  - Updated theme wrappers to delegate:
    - `_indart_render_media_markup()`
    - `_indart_render_product_hero_markup()`
    - `_indart_render_hero_poster_markup()`
    - `_indart_media_items()`
  - Removed the old duplicated style-map/render helper body from theme.
  - `indart.theme` line count now: `1318 -> 1162`.
  - Validation after extraction:
    - `php -l web/modules/custom/indart_site/src/Service/MediaRenderBuilder.php`: OK
    - `php -l web/themes/custom/indart/indart.theme`: OK
    - `ddev drush cr`: OK
    - `test:product`: PASS (4/4)
    - `check:images-dpr`: PASS (`samples=189`, `failures=0`, `formatFailures=0`)
    - `check:widescreen`: PASS (`rows=42`, `errors=0`)
    - `ddev drush cst`: clean.

- Theme content/helper extraction + preprocess scope fix (Stage 6 continuation):
  - Added service `indart_site.theme_content_builder`
    - class: `Drupal\\indart_site\\Service\\ThemeContentBuilder`
    - responsibility:
      - image-card payload map
      - home category-cards builder
      - processed text helpers (`entity` + `node`)
      - hero video source payload
      - generic view renderable builder
  - Updated theme helper functions to delegate to the service:
    - `_indart_map_image_card_paragraph()`
    - `_indart_build_home_category_cards()`
    - `_indart_entity_translation_context()`
    - `_indart_entity_text_markup()`
    - `_indart_entity_text_plain()`
    - `_indart_entity_multivalue_text_markup()`
    - `_indart_node_text_markup()`
    - `_indart_hero_video_sources()`
    - `_indart_build_view_renderable()`
  - Fixed paragraph preprocess scope ordering bug:
    - context services (`page_context`, lead-webform builder, CF builder) are now initialized before first use (`hero_video` path no longer touches an undefined variable).
  - `indart.theme` line count now: `1162 -> 1007`.
  - Validation after extraction:
    - `php -l web/modules/custom/indart_site/src/Service/ThemeContentBuilder.php`: OK
    - `php -l web/themes/custom/indart/indart.theme`: OK
    - `ddev drush cr`: OK
    - `test:product`: PASS (4/4)
    - `check:images-dpr`: PASS (`samples=189`, `failures=0`, `formatFailures=0`)
    - `check:widescreen`: PASS (`rows=42`, `errors=0`)
    - `ddev drush cst`: clean.

- Product page view-model service extraction (Stage 6 continuation):
  - Added `indart_catalog.product_page_view_model_builder`
    - class: `Drupal\\indart_catalog\\Service\\ProductPageViewModelBuilder`
    - responsibility:
      - full product page model assembly for `node--product--full`
      - orchestration across catalog services (`content`, `support`, `info_tabs`) plus media/page-context builders
      - messenger links normalization from config
      - variant/project/fabric media payload wiring through module services
  - Updated theme product pipeline:
    - `_indart_product_view_model()` now delegates to service and no longer assembles product business payload in theme.
    - removed now-unused theme helper wrappers:
      - `_indart_node_text_markup()`
      - `_indart_media_items()`
  - Updated catalog module wiring:
    - `indart_catalog.services.yml` now registers the new builder.
    - `indart_catalog.info.yml` declares dependency on `indart_site`.
  - `indart.theme` line count now: `1007 -> 804`.
  - Validation after extraction:
    - `php -l web/modules/custom/indart_catalog/src/Service/ProductPageViewModelBuilder.php`: OK
    - `php -l web/themes/custom/indart/indart.theme`: OK
    - `ddev drush cr`: OK
    - `test:product`: PASS (4/4)
    - `check:images-dpr`: PASS (`samples=189`, `failures=0`, `formatFailures=0`)
    - `check:widescreen`: PASS (`rows=42`, `errors=0`)
    - `ddev drush cst`: clean.

- AVIF/srcset helper extraction (Stage 6 continuation):
  - Extended `indart_site.media_render_builder` with AVIF source generation helpers:
    - `buildAvifSrcsetFromWebp()`
    - internal source-uri recovery from styled URLs
    - internal local-public URI existence checks
  - Theme update:
    - `_indart_avif_srcset_from_webp()` now delegates to media service.
    - removed old theme implementations:
      - `_indart_source_uri_from_styled_url()`
      - `_indart_public_uri_exists()`
  - `indart.theme` line count now: `804 -> 729`.
  - Validation after extraction:
    - `php -l web/modules/custom/indart_site/src/Service/MediaRenderBuilder.php`: OK
    - `php -l web/themes/custom/indart/indart.theme`: OK
    - `php -l web/modules/custom/indart_catalog/src/Service/ProductPageViewModelBuilder.php`: OK
    - `ddev drush cr`: OK
    - `test:product`: PASS (4/4)
    - `check:images-dpr`: PASS (`samples=189`, `failures=0`, `formatFailures=0`)
    - `check:widescreen`: PASS (`rows=42`, `errors=0`)
    - `ddev drush cst`: clean.

- Paragraph preprocess extraction (Stage 6 continuation):
  - Added `indart_site.paragraph_view_model_builder`
    - class: `Drupal\\indart_site\\Service\\ParagraphViewModelBuilder`
    - responsibility:
      - consolidate paragraph bundle branching logic previously in `indart_preprocess_paragraph()`
      - compose contact/custom-furniture payloads through module services
      - attach CF library flags outside theme business logic
  - Updated `indart_preprocess_paragraph()`:
    - now resolves context node and delegates to service builder.
    - payload merge into Twig vars + attached libraries only.
  - Removed now-unused theme helper wrappers:
    - `_indart_map_image_card_paragraph()`
    - `_indart_build_home_category_cards()`
    - `_indart_entity_text_markup()`
    - `_indart_entity_text_plain()`
    - `_indart_entity_multivalue_text_markup()`
    - `_indart_render_product_hero_markup()`
    - `_indart_render_hero_poster_markup()`
    - `_indart_hero_video_sources()`
    - `_indart_build_view_renderable()`
  - `indart.theme` line count now: `729 -> 374`.
  - Validation after extraction:
    - `php -l web/modules/custom/indart_site/src/Service/ParagraphViewModelBuilder.php`: OK
    - `php -l web/themes/custom/indart/indart.theme`: OK
    - `php -l web/modules/custom/indart_site/src/Service/ThemeContentBuilder.php`: OK
    - `php -l web/modules/custom/indart_site/src/Service/MediaRenderBuilder.php`: OK
    - `ddev drush cr`: OK
    - `test:product`: PASS (4/4)
    - `check:images-dpr`: PASS (`samples=189`, `failures=0`, `formatFailures=0`)
    - `check:widescreen`: PASS (`rows=42`, `errors=0`)
    - `ddev drush cst`: clean.

- Block/taxonomy preprocess extraction (Stage 6 continuation):
  - Added `indart_site.block_content_view_model_builder`
    - class: `Drupal\\indart_site\\Service\\BlockContentViewModelBuilder`
    - responsibility:
      - taxonomy category-card media payload
      - block-content payloads for `hero_slider` and `icon_grid`
  - Updated theme preprocessors:
    - `indart_preprocess_taxonomy_term()` delegates to service.
    - `indart_preprocess_block_content()` delegates to service and only merges payload.
  - Removed obsolete theme helpers no longer needed:
    - `_indart_entity_translation_context()`
    - `_indart_render_media_markup()`
  - `indart.theme` line count now: `374 -> 306`.
  - Validation after extraction:
    - `php -l web/modules/custom/indart_site/src/Service/BlockContentViewModelBuilder.php`: OK
    - `php -l web/modules/custom/indart_site/src/Service/ParagraphViewModelBuilder.php`: OK
    - `php -l web/themes/custom/indart/indart.theme`: OK
    - `ddev drush cr`: OK
    - `test:product`: PASS (4/4)
    - `check:images-dpr`: PASS (`samples=189`, `failures=0`, `formatFailures=0`)
    - `check:widescreen`: PASS (`rows=42`, `errors=0`)
    - `ddev drush cst`: clean.

- Final Stage 6 trim below 300 lines:
  - Inlined remaining tiny `_indart_*` wrappers into preprocess callsites:
    - AVIF srcset resolver now calls media service directly inside `indart_preprocess_responsive_image()`.
    - Product page model now calls catalog service directly inside `indart_preprocess_node()`.
  - Removed last private theme wrappers:
    - `_indart_avif_srcset_from_webp()`
    - `_indart_product_view_model()`
  - `indart.theme` line count now: `306 -> 289` (target `<300` reached).
  - Validation after final trim:
    - `php -l web/themes/custom/indart/indart.theme`: OK
    - `ddev drush cr`: OK
    - `test:product`: PASS (4/4)
    - `check:images-dpr`: PASS (`samples=189`, `failures=0`, `formatFailures=0`)
    - `check:widescreen`: PASS (`rows=42`, `errors=0`)
    - `ddev drush cst`: clean.

## Seeded Media Integrity - Follow-up fix

### Implemented
- Added recovery script `scripts/phase25_backfill_seed_files.php` to enforce real local seed assets under `public://seed/*` when backing files are missing.
- Recovery resolves source URLs from `capture/media.json` (`mediaId` -> `originalUrl`) and includes deterministic normalization for duplicated extensions (`.jpg.jpg`, `.webp.webp`) and `-mv2`/`~mv2` forms.
- Added explicit hero-video recovery mapping for:
  - `hero-video-desktop-1920.mp4`
  - `hero-video-desktop-1280.mp4`
  - `hero-video-mobile-720.mp4`
- Hardened seeders to avoid local-path-only failures:
  - `scripts/phase25_seed_content.php`: media-index entries now fallback to `originalUrl` when `localPath` is absent or unavailable.
  - `scripts/seed/home_from_content.php`: same remote fallback behavior for `mediaId` based image seeding.
- Disabled runtime external-media fallback for product/contact rendering paths:
  - `indart.theme`: missing local media now returns empty/skip instead of `static.wixstatic.com` fallback output.
  - `ProductContentBuilder`: project full-image URL resolver no longer falls back to Wix CDN.

### Validation
- Backfill run #1: `missing=62`, `downloaded=49`, `failed=10`, `unresolved=3`.
- Backfill run #2 (after normalization fix): `missing=13`, `downloaded=13`, `failed=0`, `unresolved=0`.
- Final integrity checks:
  - `seed_files=197 missing=0`
  - `media_images_with_file_field=356 missing_backing_file=0`
- Smoke QA:
  - `test:product`: PASS (4/4) after backfill.
  - `check:images-dpr`: PASS (`samples=189`, `failures=0`, `formatFailures=0`).
  - `check:widescreen`: PASS (`rows=42`, `errors=0`).
  - key pages (`/`, `/mobila-la-comanda`, `/catalog/mobilier-tapitat/venezia`, `/contacte`) render with `0` `static.wixstatic.com` media URLs.
  - `ddev drush cst`: no differences between DB and sync directory.

## Main branch follow-up (latest visual pass)

### Implemented
- Product video poster fallback to `i.ytimg.com` removed from runtime (`ProductSupportBuilder` now serves local poster only).
- Product info-tab labels moved to editable/translatable field labels:
  - RO labels: `Plată / Livrare / Montare`
  - RU config translation labels: `Оплата / Доставка / Монтаж`
- Product tabs UX aligned:
  - fade + `translateY` panel enter animation (`~300ms ease-out`)
  - respects `prefers-reduced-motion`
  - keyboard behavior preserved (`ArrowLeft/Right`, `Home/End`)
- Product mobile info-tab content gutters normalized (`13px` side spacing at `<=750px`).
- Hero behavior at wide breakpoints:
  - home hero stays full-bleed (`1920/2560`)
  - product hero stays full-bleed (`1920/2560`) while content canvas remains centered.
- Home hidden H1 now resolves from localized front metatag title (not node title `INDART Home`):
  - RO: `Mobilă la comandă în Chișinău`
  - RU: `Мебель на заказ в Кишинёве`
- Contact maps restored to facade click-to-load flow:
  - iframe `src` deferred until explicit click
  - keeps visible “open map” link.
- Footer menu active links forced to no persistent underline (`hover/focus` underline only in footer scope).
- SEO defaults hardening:
  - default OG fallback image now resolves from front-page hero media (removed hardcoded media-name lookup).
  - page-level metatag descriptions persisted for `/mobila-la-comanda`, `/contacte`, `/ru/mebel-na-zakaz`, `/ru/kontakty`.

### Test coverage added/updated
- `tests/e2e/home-footer.spec.ts`
  - full-bleed hero assertions at `1920/2560`
  - home H1 assertion (not `INDART Home`)
- `tests/e2e/product.spec.ts`
  - info-tab labels RO/RU assertions
  - tab animation class assertion
  - product hero full-bleed assertions at `1920/2560`
  - no pre-click `i.ytimg.com` resource load assertion
- `tests/e2e/forms-ajax.spec.ts`
  - contact map facade click-to-load assertion

### Latest validation (local)
- `npm run test:home-footer` ✅ (3/3)
- `npm run test:forms-ajax` ✅ (4/4)
- `npm run test:product` ✅ (5/5)
- `npm run test:redirects` ✅ (2/2)
- `npm run check:images-dpr` ✅ (`samples=189`, `failures=0`, `formatFailures=0`)
- `ddev drush cex -y` ✅ (clean, no config drift)

### Operational cleanup
- Removed queued/local test leads (`TEST Claude` / `test vizual – de șters`) from:
  - `queue` (`indart_site_softxerp_lead`)
  - `webform_submission` + `webform_submission_data`
- Cleanup result:
  - deleted submissions: `18`
  - deleted queue test items: `18`
  - verification query returns `0` remaining matching test records.

## Live ngrok follow-up - visible-first pass

### What was fixed now
- Home promo/category cards now render as `<picture>` with dual sources (`AVIF + WebP`) instead of WebP-only `<img srcset>`.
  - Verified live: home now exposes AVIF for promo/category styles (not hero-only).
- Venezia variants hardened for overflow:
  - added explicit `max-width: 100%; height: auto` on variant images;
  - automated overflow check now runs after full image decode at `390 / 875 / 1440`.
- Product schema completed in runtime JSON-LD:
  - `Product.image` absolute URL (hero-derived),
  - `offers` as `AggregateOffer` with MDL currency and variant offer rows,
  - `brand` as `{ "@type": "Brand", "name": "INDART" }`.
- Organization `sameAs` removed from schema output until channels are explicitly confirmed.

### Automated coverage added
- `home-footer.spec.ts`
  - asserts promo/category cards each contain both `image/avif` and `image/webp` sources.
- `product.spec.ts`
  - asserts no horizontal overflow at `390/875/1440` after image load,
  - asserts variant image max-width contract,
  - asserts Product JSON-LD (`image`, `offers`, `priceCurrency`, `brand`) and no Organization `sameAs`.
- `check-images-dpr.ts`
  - dual-format guard extended to `indart_promo_card_*`, `indart_category_card_*`, `indart_gallery_*`, `indart_product_gallery_*`, `indart_thumbnail_*`.

### Validation (latest run)
- `npm run test:home-footer` ✅ (4/4)
- `npm run test:forms-ajax` ✅ (4/4)
- `npm run test:product` ✅ (5/5)
- `npm run check:images-dpr` ✅ (`samples=189`, `failures=0`, `formatFailures=0`)

## Live follow-up - 2026-10-26 (visible blockers + hygiene)

### Implemented
- Seed backfill pipeline hardened (`scripts/phase25_backfill_seed_files.php`):
  - added SHA1->Wix URL map from `docs/reference/indart-custom-furniture-reference.html` for hashed `public://seed/custom-furniture/images/*` assets;
  - force refresh now restores canonical Wix source files (no `/v1/fill/`), with deterministic recovery for the CF hash naming pattern.
- Contact stores parity:
  - Office Hours now grouped by day ranges in view-model output (`Luni – Vineri / Sâmbătă / Duminică`, RU equivalent);
  - store section heights restored at 1440 (`602px / 618px`);
  - phone separators normalized to `(...); (...)` (no space before `;`).
- Form UX polish:
  - consent checkbox error placement forced under checkbox in both page forms and dialogs;
  - success state focus handling hardened (`.lf__done` status focus retries);
  - calculator success layout regression covered by width-stability assertion in tests.
- SEO corrections:
  - front-page meta descriptions (RO+RU, plus OG/Twitter descriptions) updated to real descriptions and imported to active config;
  - contact JSON-LD now includes `Organization` object in graph;
  - `Organization.address` emitted as `PostalAddress`, with `sameAs` omitted until confirmed.
- Cleanup requested in queue/submissions:
  - removed marked test leads (`TEST Claude`, `test vizual – de șters`) from `webform_submission*` and ERP queue payloads.
- Theme/module cleanup increment:
  - removed no-op hooks from `indart_site.module`:
    - `indart_site_page_attachments_alter()`
    - `indart_site_html_head_alter()`
    - `indart_site_metatags_alter()`
  - removed now-unused `indart_site_module_implements_alter()` shim.

### Validation (latest reruns)
- `npm run test:forms-ajax` ✅ (5/5)
- `npm run test:home-footer` ✅ (4/4)
- `npm run test:product` ✅ (5/5)
- `npm run check:images-dpr` ✅ (`samples=189`, `failures=0`, `formatFailures=0`)
- `ddev drush cex -y` ✅ (clean sync: active config identical to `config/sync`)

### Live tunnel
- ngrok tunnel refreshed to current DDEV web port.
- Active public URL: `https://coastland-kitty-reuse.ngrok-free.dev`

## D1 follow-up - image-style integrity (2026-10-26)

### Implemented
- Added no-upscale srcset filtering in `indart_site.media_render_builder`:
  - new `filterSrcsetBySourceWidth()` removes `w` candidates above intrinsic source width;
  - source URI is auto-recovered from first styled candidate when preprocess does not provide `#uri`.
- Applied filtering in `indart_preprocess_responsive_image()` for both:
  - `<source srcset>` candidates (AVIF/WebP);
  - fallback `<img srcset>` candidates.
- Strengthened `check-images-dpr` with descriptor integrity guard:
  - verifies decoded file width equals selected `w` descriptor (`±2px`);
  - report now includes `descriptorFailures`.
- Regenerated low-resolution report for client handoff:
  - `docs/qa/low-res-sources.md`
  - `artifacts/phase6/low-res-sources.json`

### Validation
- `ddev drush image:flush --all` + `ddev drush cr` completed.
- `npm run check:images-dpr` now reports:
  - `samples=189`
  - `descriptorFailures=0` (no lying `srcset` descriptors)
  - `formatFailures=0`
  - remaining `failures=16` are true low-resolution source constraints (listed in `docs/qa/low-res-sources.md`, including product/home hero, several CF slider assets, one CF design image, and oEmbed thumbnail).

## F cleanup increment - 2026-10-26

### Implemented
- Removed custom-furniture library attach orchestration from `ParagraphViewModelBuilder` (theme templates already attach `indart/custom-furniture` explicitly per bundle).
- `PageContextResolver` breadcrumb labels no longer hardcode RO/RU strings; labels now go through translation service with `context: indart` (`Home`, `Catalog`).
- Simplified paragraph preprocess contract:
  - `ParagraphViewModelBuilder::build()` now returns variables only (no side-channel library payload).
  - `indart_preprocess_paragraph()` now merges only the returned variables map.
- Header contact phones now use the same source as footer:
  - `NavigationViewModelBuilder::buildContactPhoneLinks()` reads `footer_contacts` block content (`block.block.indart_footer_contacts`) and extracts `tel:` links directly from translated block body.
  - contact-page paragraph fallback path was removed from header phone sourcing.
- Added explicit regression coverage in `tests/e2e/home-footer.spec.ts`:
  - verifies all header `tel:` links are present in footer contacts for both RO and RU routes.

### Validation
- `ddev drush cr` ✅
- `npm run test:forms-ajax` ✅ (5/5)
- `npm run test:product` ✅ (5/5)
- `npm run test:home-footer` ✅ (5/5)

## D1 follow-up - no-upscale guardrail + cache note (2026-10-26)

### Implemented
- Strengthened responsive-image no-upscale behavior at render time for all `srcset` flows:
  - global `srcset` filtering stays applied for every responsive source candidate;
  - when a style candidate list fully exceeds original width, a source-level fallback candidate is emitted from original local file URL with real `w` descriptor (`sourceWidthw`) instead of keeping oversized style candidates.
- Extended media render service helpers:
  - `filterSrcsetBySourceWidth()`
  - `maxCandidateUrlFromSrcset()`
  - `sourceUrlFromUri()`
  - `sourceUriFromStyledCandidate()`
  - `sourceWidthFromUri()`
- DPR audit now enforces an explicit no-upscale assertion:
  - `upscaledFailures` added to report (`decoded derived width > original source width + 2px`).
- Added operational cache note to `README.md`:
  - image style updates require `image:flush` + cache rebuild;
  - production rollout requires CDN/proxy purge (or style versioning) because derivative URL/token reuse can keep stale cached binaries.
- F continuation increment:
  - removed hardcoded RU/RO consultation modal strings from `ParagraphViewModelBuilder`, replaced with translatable strings via `string_translation` (`context: indart`).

### Validation
- `ddev drush image:flush --all` + `ddev drush cr` ✅
- `npm run check:images-dpr`:
  - `samples=188`
  - `descriptorFailures=0`
  - `upscaledFailures=0`
  - remaining failures are low-res source limitations already tracked in `docs/qa/low-res-sources.md`
- `npm run test:home-footer` ✅ (5/5)
- `npm run test:forms-ajax` ✅ (5/5)
- `npm run test:product` ✅ (5/5)

## D1 regression fix - native style pipeline (2026-10-26, latest)

### Implemented
- Removed srcset fallback filtering/original injection from theme/media preprocess path; responsive output now stays style-native.
- Added custom image effect `indart_focal_point_crop` in `indart_site` to clamp crop dimensions to source bounds (no upscale) and keep `transformDimensions()` aligned with generated files.
- Migrated `indart_*` responsive image styles to `image_scale(upscale:false)` + `indart_focal_point_crop` + format conversion (`webp`/`avif`).
- Extended `check:images-dpr` assertions:
  - all `<source>` types are `image/avif` or `image/webp`;
  - no srcset URL outside `/styles/`;
  - hero LCP candidate on `/mobila-la-comanda` stays `<= 300 KB`;
  - descriptor and upscale checks remain strict.

### Validation
- `npm run check:images-dpr` now reports:
  - `descriptorFailures=0`
  - `upscaledFailures=0`
  - `sourceTypeFailures=0`
  - `srcsetStyleFailures=0`
  - `heroLcpFailures=0`
- Remaining `failures` are low-resolution source constraints and are listed in `docs/qa/low-res-sources.md`.

## F cleanup increment - paragraph mapping reduction (2026-10-26, latest)

### Implemented
- `paragraph--brand-list.html.twig` now maps data directly from paragraph fields (`field_brand_names` / fallback `field_items`) and no longer depends on preprocess payload variables.
- Removed `brand_list` payload assembly branch from `ParagraphViewModelBuilder` (`indart_cf_brands` no longer injected by service for this bundle).

## F cleanup increment - direct field mapping for image-card + heading default (2026-10-26)

### Implemented
- `paragraph--image-card.html.twig` now reads `field_card_*` values and link target directly from the paragraph entity/rendered field (`content.field_card_image_media`), removing dependency on `indart_image_card_*` preprocess variables.
- `paragraph--section-heading.html.twig` default branch now maps `title/intro` directly from paragraph fields (`field_section_title`, `field_section_intro`) instead of service-injected scalar payload.
- Removed corresponding branches from `ParagraphViewModelBuilder`:
  - `image_card` payload map (`indart_image_card_*`)
  - default `section_heading` scalar payload (`indart_section_heading_*`)

### Validation
- `npm run test:home-footer` ✅ (5/5)
- `npm run test:product` ✅ (5/5)
