# University Drupal Portal

Planned Drupal Core 11.4 university portal using the `standard` profile, Canvas and selected Drupal CMS 2.2 components, replacing the Drupal 7 site. Starter, Blank and the full CMS recipe set are not installed. See [the specification](docs/SPEC.md) and [roadmap](docs/ROADMAP.md) for requirements and implementation.

This repository is public. Do not commit plaintext secrets or other sensitive data. Review all changes, including exported Drupal configuration, before committing; store secrets using the project's SOPS/age workflow.

## Repository structure

- `config/sync/`: exported Drupal configuration.
- `docker/`: PHP, Nginx and MariaDB configuration.
- `web/modules/custom/`: project Drupal modules.
- `scripts/`: operational scripts; `docs/poc/`: proof-of-concept reports.
- `.github/workflows/`: planned CI/CD workflows; `.claude/skills/`: project agent skills.
- `docs/`: project context, specification, roadmap and changelogs.

## Quick start

Prepare the local environment with `./scripts/dev-init.sh`, then run `docker compose up -d --build`. Nginx listens on `127.0.0.1:8080`; `/healthz` checks Nginx. Install Drupal into a new local database before enabling the `cron` profile. See [the script runbook](docs/scripts_runbook.md) for secret and data handling.

For a new, empty local database, install the exported configuration with `docker compose exec php vendor/bin/drush site:install --existing-config`, then check `docker compose exec php vendor/bin/drush config:status`. If translations changed configuration during installation, run `docker compose exec php vendor/bin/drush config:import -y` and check the status again. Supply the administrator credentials securely when prompted. Never use this procedure on an existing database.

To populate a disposable local site after installation, set a synthetic OpenCloud hostname and recreate the local PHP service so it receives the value:

```sh
export OPENCLOUD_HOST=cloud.example.org
docker compose up -d --build php
docker compose exec php vendor/bin/drush php:script scripts/dev/seed.php
```

The script adds ten news items, image and document media, two cloud documents and author/editor accounts. Fixture accounts have random passwords and are intended as role data. Repeating the command reuses fixed UUIDs and leaves existing fixtures unchanged. The synthetic share URLs do not refer to real OpenCloud documents. Use only a disposable local database; see [the script runbook](docs/scripts_runbook.md).

Start the scheduled runner with `docker compose --profile cron up -d cron`. Drupal's `automated_cron` and `announcements_feed` modules and user email notifications are disabled. Update Status (`update`) is enabled with no notification email addresses; its configuration is exported with the site. Password recovery by email is unavailable; use `drush uli` for emergency administrator access. `layout_builder` remains enabled because Dashboard and Navigation depend on it. Canvas interactive editing and multilingual acceptance are planned for roadmap task 2.5.

## Quality checks

Install Composer development dependencies in the PHP 8.5 development environment. Run `composer lint`, `composer stan`, and `composer test` (or `composer test:unit`, `composer test:kernel`, `composer test:functional`). Empty test suites are allowed until tests are added. Kernel and functional tests need a disposable test database; functional tests also need the development web server. Supply `SIMPLETEST_DB` through the environment and set `SIMPLETEST_BASE_URL` as needed; never use production data.

For `pre-commit run --all-files`, install `pre-commit`, Gitleaks, ShellCheck and Yamllint on the host and make Docker available. Hadolint runs in `hadolint/hadolint:v2.12.0-alpine`; PHPCS runs in the local `drupal-php-dev:quality` image, built from the Dockerfile's `php-dev` target with the current `composer.lock`. The PHPCS hook rejects a stale lockfile in the image. `pre-commit install` enables hooks for future commits. The Gitleaks hook scans staged changes; `--all-files` does not turn it into a repository-wide secret scan. Run a separate Gitleaks repository scan in CI. Yamllint checks exported `config/sync` YAML, with only line length exempted; Drupal-generated service YAML remains excluded.

If the development image is missing or its lockfile is stale, build it with `docker build --target php-dev -t drupal-php-dev:quality .`.
