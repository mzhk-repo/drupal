# Script runbook

## `scripts/smoke.sh config`

Run from the project checkout on the Swarm node hosting the single running `drupal_php` container, with Drupal installed:

```sh
./scripts/smoke.sh config
```

The read-only check compares YAML hashes in the PHP container and checkout, requires `drush config:status` to report no active configuration differences, and rejects populated credential fields (`client_secret`, `hash_salt` and the mailer password) in exported YAML. Null schema placeholders are allowed. A non-zero exit means the configuration needs review; export intended Drupal changes with Drush and review the resulting files before rerunning. Do not add secrets to `config/sync` or use this check as a substitute for reviewing configuration exports. The credential scan is limited to the specified keys and does not replace a secrets scanner.

Unknown modes print usage and exit with status 2. This dispatcher currently implements only `config`; additional modes are added with their roadmap tasks.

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
