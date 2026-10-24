INDART theme, generated from starterkit_theme. Additional information on generating themes can be found in the [Starterkit documentation](https://www.drupal.org/docs/core-modules-and-themes/core-themes/starterkit-theme).

## Layout Scaling Rules

- Desktop layout units must use `var(--vw)`; do not introduce raw `vw` units in desktop rules.
- `--vw` is capped on desktop (`min(1vw, 16px)`) so layout freezes at the 1600px design width.
- Tablet/mobile keep real viewport scaling via `--vw: 1vw` at `<=1000px`.
- Each component keeps a full-bleed root; place visible content inside one shared container utility:
  - `container-wide` for full content bands/grids.
  - `container-narrow` for reading/form/accordion blocks.
- Desktop tokens:
  - `--container: 1600px`
  - `--narrow: 1200px`
  - `--gutter: calc(5.25 * var(--vw))` (desktop), `30px` (tablet), `13px` (mobile).
- Never reintroduce page-specific horizontal offset math; use container utilities and gutter tokens.