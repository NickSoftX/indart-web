# INDART Drupal Rebuild

Rebuild the site from config + reproducible seed content in 3 commands:

```bash
ddev start
ddev exec ./vendor/bin/drush si --existing-config -y
ddev exec ./vendor/bin/drush php:script scripts/phase25_seed_content.php && ddev exec ./vendor/bin/drush pathauto:aliases-generate all canonical_entities:node,canonical_entities:taxonomy_term -y && ddev exec ./vendor/bin/drush cr
```

Verification:

```bash
ddev exec ./vendor/bin/drush config:status
```

Expected result: no config differences.

## Image style cache invalidation

When an image style definition changes in production (crop dimensions, focal-point effect options, or `upscale` policy), existing derivative URLs can keep the same path and token (`itok`), so browsers/CDN may continue serving stale derivatives.

Required rollout steps after image style changes:

```bash
ddev drush image:flush --all
ddev drush cr
```

For production behind CDN/proxy, run a cache purge/invalidation for image derivative paths (or version/rename styles) immediately after flush.

## Layout Paragraphs translation patch

- `drupal/layout_paragraphs` is pinned to `3.0.1`.
- Local patch `patches/layout_paragraphs-3305070-translation.patch` is required for issue [#3305070](https://www.drupal.org/project/layout_paragraphs/issues/3305070).
- Remove this patch only after #3305070 is committed upstream for our target LP release, then re-run translation steps 1-5 before upgrading `drupal/layout_paragraphs`.
