---
name: drupal-config-management
description: Manage Drupal configuration export, import, and deployment for this project.
---

# Drupal configuration management

Read `docs/SPEC.md` §§4.2, 6.2 and 6.3 and the relevant roadmap task. Change configuration through Drupal, export with `drush config:export`, and review the diff; never edit `config/sync` by hand or export secrets. Apply changes through the documented deployment workflow and verify `drush config:status` is clean. Identify the target environment and obtain authorization before production changes.
