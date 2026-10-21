# Mercury Translation Manual QA

Use this checklist when validating RO/RU symmetric translation in Mercury Editor.

## Preconditions

- User role: `editor`
- Content moderation: disabled
- Page type uses `field_components` (non-translatable)
- Paragraph content fields (for example `field_section_title`) are translatable

## Steps

1. Create a fresh `page` node in RO from Mercury.
2. Add 2 `section_heading` components in RO and save the page (`Salvare modificari`).
3. Open **Translate** tab, add RU translation (`RO -> RU`) and confirm Mercury opens.
4. In RU Mercury, edit both section titles to RU values and save.
5. Open rendered pages and verify:
   - `/<alias>` contains RO titles.
   - `/ru/<alias>` contains RU titles.
6. Return to RO Mercury, update first RO title, save, reload rendered pages:
   - RO title changes only on `/<alias>`.
   - RU title remains unchanged on `/ru/<alias>`.
7. In RO Mercury, add a third section and save.
8. Open RU Mercury for the same page:
   - New section appears with RO text.
   - Translate only the new RU text and save.
9. Verify rendered pages again:
   - RO keeps RO values.
   - RU keeps RU values for all translated sections.
10. Revisions check:
    - Open revisions for RO and RU.
    - Revert one language and confirm the other language is unchanged.

## Failure Evidence To Capture

- Mercury URL used (for example `/mercury-editor/<uuid>?translation_mode=1...`)
- Screenshot/video of failed step
- Playwright trace (`trace.zip`)
- Resulting texts from `/<alias>` and `/ru/<alias>`
