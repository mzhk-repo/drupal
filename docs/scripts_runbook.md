# Script runbook

## `scripts/dev-init.sh`

Run from the project checkout before starting the local Compose environment:

```sh
./scripts/dev-init.sh
docker compose up -d --build
```

The script creates local data directories, four randomly generated secrets in `.secrets/` (directory mode 700, files mode 600); `data/public` is mode 755 so the Nginx user can read public files, and an ignored `.env` containing the current UID and GID if absent. Existing secrets and `.env` are preserved. Docker Compose runs PHP, cron and MariaDB as that UID/GID so file-backed secrets and bind mounts are accessible without changing host permissions. Run the script as the same non-root user who runs Compose. The script checks that the effective Compose `LOCAL_UID` and `LOCAL_GID` match that user, including environment overrides; do not publish `.env` or `.secrets/`.

The database initialization script creates `backup` only when MariaDB initializes an empty data directory. Changing its secret later does not rotate the database account. Do not delete an existing database or regenerate its secrets to repair a failed initialization; inspect the logs and restore or repair it explicitly. Drupal installation and cron activation are covered by task 1.6.

After Drupal is installed, start cron with `docker compose --profile cron up -d cron`. Cron waits for MariaDB health, retries failures after 10 seconds and runs every 15 minutes after success. Check `docker compose --profile cron ps cron` and `docker compose logs cron` if it does not become healthy.
