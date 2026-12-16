# Script runbook

## `scripts/smoke.sh config`

Run from the project checkout on the Swarm node hosting the single running `drupal_php` container, with Drupal installed. Compose is not supported by this mode.

```sh
./scripts/smoke.sh config
```

The category 1a read-only check recursively compares YAML hashes in the container and checkout (including language collections), requires `drush config:status --format=list` to be empty, and parses the container export using the existing Symfony YAML dependency. Exact credential keys (`client_secret`, `password`, `hash_salt`, case-insensitive) are checked at every nesting level, including quoted keys. YAML null placeholders and the exact non-secret Webform element ID `element.excluded_elements.password: password` in the root `webform.settings.yml` are allowed. No exception applies to another value, path, file or language override. Any other non-null credential value, unreadable or invalid YAML, hash mismatch or command failure returns exit 1. Configuration values and parser errors are not printed. The scan is limited to these keys and does not replace Gitleaks or manual export review.

Unknown modes or incorrect argument counts print usage and exit 2. The dispatcher currently implements only `config`. Before importing to resolve drift, inspect the differences, identify changes to preserve, arrange the approved rollback protection, and obtain owner approval. Preserve existing Canvas drafts and the accepted P2.5.3/P2.5.4 configuration and restrictions; do not import an unreviewed diff. Run the smoke check twice after approved recovery. Test synthetic credential fixtures outside the real export. Cover nulls, exact Webform exception, wrong file (including language override), wrong path/value, quoted and nested keys, lists, case variants, empty string/false/zero, malformed YAML and read/command failures. Use the locked Symfony YAML parser and the exact smoke predicate in a disposable fixture directory without mutating the real export or active DB; record actual and expected exit codes, never values. The 2026-12-16 independent PyYAML-to-PHP 20-case pass is predicate-level evidence, not a substitute for real Symfony parsing. Subsequent operator evidence records 14 Symfony YAML cases, unreadable-file scanner exit 4, two modeled Docker failures and two clean smoke exits 0 on final release 7edda735 (see active changelog). No repeat UI drift or destructive fixture is required for acceptance.

## `scripts/dev-init.sh`

Run from the project checkout before starting the local Compose environment:

```sh
./scripts/dev-init.sh
docker compose up -d --build
```

The script creates local data directories, four randomly generated secrets in `.secrets/` (directory mode 700, files mode 600); `data/public` is mode 755 so the Nginx user can read public files, and an ignored `.env` containing the current UID and GID if absent. Existing secrets and `.env` are preserved. Docker Compose runs PHP, cron and MariaDB as that UID/GID so file-backed secrets and bind mounts are accessible without changing host permissions. Run the script as the same non-root user who runs Compose. The script checks that the effective Compose `LOCAL_UID` and `LOCAL_GID` match that user, including environment overrides; do not publish `.env` or `.secrets/`.

The database initialization script creates `backup` only when MariaDB initializes an empty data directory. Changing its secret later does not rotate the database account. Do not delete an existing database or regenerate its secrets to repair a failed initialization; inspect the logs and restore or repair it explicitly. Drupal installation and cron activation are covered by task 1.6.

After Drupal is installed, start cron with `docker compose --profile cron up -d cron`. Cron waits for MariaDB health, retries failures after 10 seconds and runs every 15 minutes after success. Check `docker compose --profile cron ps cron` and `docker compose logs cron` if it does not become healthy.

## `scripts/dev/seed.php`

This is a dev-only Drush script without SOPS. Start from a separately provisioned local site installed from the exported configuration; it writes content and accounts to that site's database and files to its public directory. It requires the `DRUPAL_DEV_FIXTURES=1` flag supplied only by the local Compose PHP service, a valid `OPENCLOUD_HOST`, and the read-only `scripts/dev` bind mount. It is excluded from production image build contexts. Never run it against staging or production data.

```sh
export OPENCLOUD_HOST=cloud.example.org
docker compose up -d --build php
docker compose exec php vendor/bin/drush php:script scripts/dev/seed.php
```

The fixed UUIDs identify two fixture role accounts (`fixture_news_author` and `fixture_news_editor`), two image media, one text document, two cloud documents (one unpublished), and ten news items (two unpublished). Generated account passwords are random and not printed; these accounts are role fixtures. URLs and document data are synthetic. The script validates new entities, reuses existing fixture UUIDs without overwriting edits, and refuses to take an existing user name or file path. If a prior interrupted run left a file without its fixture UUID, inspect it before removing anything. The script checks required settings before creating data; running it again does not duplicate completed fixtures.
