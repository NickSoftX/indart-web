## RU Homepage Regression Fix

### Symptom

- `/ru` rendered an empty `node__content` for front page node `24`.
- `/` rendered normally with 6 components.

### Root Cause

- `field_components` was configured as translatable (`field.storage.node.field_components` and `field.field.node.page.field_components` both `translatable: true`).
- Front page references existed only for RO in `node__field_components`:
  - `24, ro, 6 rows`
  - no `24, ru` rows
- With a translatable field and missing RU rows, RU translation resolved to empty components.

### Fix Applied

- Set `field_components` non-translatable in config and active config:
  - `config/sync/field.storage.node.field_components.yml`
  - `config/sync/field.field.node.page.field_components.yml`
- Updated model seed to enforce non-translatable components field:
  - `scripts/phase7_setup_custom_furniture_model.php`
  - `scripts/seed/mercury_homepage_from_content.php`
- Re-ran idempotent Mercury home seeder.

### Verification

- Front page component counts by translation:
  - `ro: 6`
  - `ru: 6`
- Reference tuples are identical between RO and RU for home node 24.
- Structural/browser check report:
  - `docs/qa/home-ru-restore-check.json`
- Screenshots:
  - `docs/qa/screenshots/home/home-ro-1440.png`
  - `docs/qa/screenshots/home/home-ru-1440.png`
  - `docs/qa/screenshots/home/home-ro-390.png`
  - `docs/qa/screenshots/home/home-ru-390.png`

### Global Audit

- Script: `scripts/audit_field_components_integrity.php`
- Output: `docs/qa/field-components-audit.json`
- Result: `issues_count = 0`
