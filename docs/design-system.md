# INDART design system — foundation mapping

Approved 1:1 reference: `docs/design-final/` (`assets/indart.css`, `assets/indart.js`, `decizii.html`).

New chrome (header, footer, breadcrumb, messenger float) uses the 2026 tokens and classes. Page interiors stay on the Wix-era `--vw` layout until later stages.

## Tokens → files

| Token / class | Source | Theme file |
| --- | --- | --- |
| `--ink` `#111411`, `--anth` `#292e2b`, `--lime` `#b0cb1f`, `--lime-ink` `#6f8212`, `--soft` `#f3f4f2`, `--line` `#dce1d9`, `--muted` `#5f685f` | `docs/design-final/assets/indart.css` `:root` | `web/themes/custom/indart/css/tokens.css` |
| `--side` `clamp(20px,5.2vw,94px)`, `--max` `1720px`, `--header` `80px` (`66px` ≤680), `--ease` | same | `css/tokens.css` |
| `.wrap`, `.section`, `.section--tight/--soft/--dark/--lime` | layout | `css/base.css` |
| `.eyebrow`, `.t-display` … `.t-muted`, `em` lime | typography | `css/base.css` |
| `.btn`, `.btn--dark/--lime/--white/--block`, `.circle`, `.link` | buttons | `css/base.css` |
| `.acc` | FAQ/acc | `css/base.css` |
| `.reveal` + IntersectionObserver | reveal | `css/base.css`, `js/ui.js` |
| `.topbar`, `.header`, `.nav`, `.mega`, `.burger`, `.drawer` | header | `components/site-header/` |
| `.footer`, `.footer__grid`, `.social` | footer | `components/site-footer/` |
| `.crumbs` / `.breadcrumb` | breadcrumb | `components/breadcrumb/breadcrumb.css` |
| `.msg-float` | messenger | `components/messenger-buttons/` |
| Mercury background/spacing | style options | `indart.style_options.yml`, `css/style-options.css` |
| Eyebrow number | style option `eyebrow` on `section_heading` | `indart_site` plugin `Eyebrow` |

Legacy aliases kept so unmigrated CSS keeps resolving:

- `--c-dark` → `--ink`
- `--c-accent` → `--lime`
- `--c-surface` → `#fff`
- `--c-text` → `--muted`
- `--vw` and `--container-max: 1600px` unchanged for old components

Montserrat 400 is the local `fonts.css` file (latin + latin-ext + cyrillic). CSS requests 500/600/700; the browser synthesizes those weights from 400 until dedicated files are added.

## Style options (Mercury)

- Background: Default / White / Soft / Dark / Lime → `.so-bg--*` plus `.section--soft/--dark/--lime` where relevant. Index 2 stays the old “Light” slot (`so-bg--light`) so existing paragraphs do not shift.
- Spacing top/bottom: Default / 0 / S / M / L remain at their old indexes (`--vw`). **Tight** is appended (`so-st--tight` / `so-sb--tight`).
- **Eyebrow number**: style option on `section_heading` only (not hardcoded). Empty until editors fill it.

## Chrome from config, not Twig

`indart_site.settings:chrome` (config translation RU):

- topbar, hours, CTA label, footer brand, skip, menu/nav labels, messenger labels
- CTA URL = contact node + `chrome.cta_fragment`
- Phone / hours link / contacts body = existing footer contacts block + `contact_page_nid`
- Messenger URLs = existing `messenger.whatsapp/telegram/viber`
- Nav / mega / footer columns = Drupal menus (`main`, `indart_footer_1/2/3`, `footer` legal, `indart_social`)
- Mega submenu copy = menu link **description** on child items

## Old components still on `--vw`

Do not drop `--vw` until these are migrated:

- `components/hero-slider/hero-slider.css`
- `components/hero-intro/hero-intro.css`
- `components/image-card/image-card.css`
- `components/section-heading/section-heading.css` (title size)
- `components/icon-grid/icon-grid.css`
- `components/product-page/product-page.css`
- `components/custom-furniture/custom-furniture.css`
- `components/category-term/category-term.css`
- `components/info-page/info-page.css`
- `components/contact-page/contact-page.css`
- `components/fabric-collection-list/fabric-collection-list.css`
- `components/media-zoom/media-zoom.css`
- `components/drawer/drawer.css` (unused by the new header; kept on disk)
- `css/style-options.css` S/M/L spacing
- `css/base.css` `.indart-main` bottom padding and the ≥1601px `--container-offset` pass for old sections

Header and footer no longer participate in the `--container-offset` widescreen hack; they use `.wrap` + `--side`.
