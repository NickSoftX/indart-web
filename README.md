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
