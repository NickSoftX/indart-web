INDART theme, generated from starterkit_theme. Additional information on generating themes can be found in the [Starterkit documentation](https://www.drupal.org/docs/core-modules-and-themes/core-themes/starterkit-theme).

## Layout Scaling Rules

- Desktop layout units must use `var(--vw)`; do not introduce raw `vw` units in desktop rules.
- `--vw` is capped on desktop (`min(1vw, 16px)`) so layout freezes at the 1600px design width.
- Tablet/mobile keep real viewport scaling via `--vw: 1vw` at `<=1000px`.
- Do not introduce global wide/narrow container wrappers for layout alignment unless explicitly requested; preserve page-specific Wix parity behavior.