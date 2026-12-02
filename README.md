# University Drupal Portal

Planned Drupal 11 university portal replacing the Drupal 7 site, including news migration, Entra ID sign-in and OpenCloud documents. See [the specification](docs/SPEC.md) and [roadmap](docs/ROADMAP.md) for the authoritative requirements and implementation plan.

This repository is public. Do not commit plaintext secrets or other sensitive data. Review all changes, including exported Drupal configuration, before committing; store secrets using the project's SOPS/age workflow.

## Repository structure

- `config/sync/`: exported Drupal configuration.
- `docker/`: PHP, Nginx and MariaDB configuration.
- `web/modules/custom/`: project Drupal modules.
- `scripts/`: operational scripts; `docs/poc/`: proof-of-concept reports.
- `.github/workflows/`: planned CI/CD workflows; `.claude/skills/`: project agent skills.
- `docs/`: project context, specification, roadmap and changelogs.

## Quick start

Prepare the local environment with `./scripts/dev-init.sh`, then run `docker compose up -d --build`. Nginx listens on `127.0.0.1:8080`; `/healthz` checks Nginx. The Drupal site is not installed yet; follow roadmap task 1.6 before enabling the `cron` profile. See [the script runbook](docs/scripts_runbook.md) for secret and data handling.

For a new, empty local database, install the exported configuration with `docker compose exec php vendor/bin/drush site:install --existing-config`, then check `docker compose exec php vendor/bin/drush config:status`. If translations changed configuration during installation, run `docker compose exec php vendor/bin/drush config:import -y` and check the status again. Supply the administrator credentials securely when prompted. Never use this procedure on an existing database.

## Quality checks

Install Composer development dependencies in the PHP 8.5 development environment. Run `composer lint`, `composer stan`, and `composer test` (or `composer test:unit`, `composer test:kernel`, `composer test:functional`). Empty test suites are allowed until tests are added. Kernel and functional tests need a disposable test database; functional tests also need the development web server. Supply `SIMPLETEST_DB` through the environment and set `SIMPLETEST_BASE_URL` as needed; never use production data.

For `pre-commit run --all-files`, install `pre-commit`, Gitleaks, Hadolint, ShellCheck, Yamllint and PHP with Composer dev dependencies on the machine running the hooks. `pre-commit install` enables hooks for future commits. The Gitleaks hook scans staged changes; `--all-files` does not turn it into a repository-wide secret scan. Run a separate Gitleaks repository scan in CI. Drupal-generated service YAML is excluded from Yamllint; project YAML remains checked.
