# Wide-Screen Deviations vs Wix

Intentional deviations introduced with the shared container/grid system:

- Breadcrumb on desktop is aligned to the global container gutter (same x as logo/footer/grid), not to Wix's mixed per-page offsets.
- Header and footer content is constrained to the same `1600px` container + shared gutter; Wix keeps different per-block offsets.
- Home/catalog and product/custom-furniture grids now align to the same left/right rails as header/footer actions.
- Narrow blocks use a consistent `1200px` content width at desktop (`>=1600`), instead of Wix's section-specific widths.
- Full-bleed backgrounds (hero bands/section backgrounds) remain full viewport width; only inner content is containerized.
