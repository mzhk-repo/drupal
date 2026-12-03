# Operations runbook

## Staging bring-up (P1.7, preparation)

The intended stack is `drupal-stg`; do not use production secrets or existing databases. The stack definition is a draft and must not be deployed until the requirements below are resolved and verified.

- Select the staging hostname and configure its Cloudflare Tunnel route to `http://traefik:80`. Disable Cache Everything, Rocket Loader and Always Online for that hostname; bypass cache for `SESS*` and `SSESS*` cookies.
- Ensure Traefik trusts forwarded headers only from the actual cloudflared source. On 2026-12-02, cloudflared was observed at `10.0.1.11` on `proxy-net` (`10.0.1.0/24`), while the running Traefik service trusted `172.23.0.0/16`. Its task IP can change. Changing trust on the shared Traefik affects other services and requires a separate approved, reviewed change.
- The current Nginx and Drupal settings do not yet implement the staging reverse-proxy and trusted-host contract. Configure and validate client IP and HTTPS handling before exposing the site. The Nginx deny-list is still scheduled for task 4.4.
- Prepare `/srv/drupal/data/{mariadb,public,private,run}`, `/srv/drupal/migration/{source,reports}`, `/srv/drupal/backups/{db,borg}` and `/srv/drupal/releases` on the labelled node. The PHP image runs as UID/GID 82, MariaDB uses UID/GID 999; set ownership and access deliberately before deployment. Protect private data and secrets from other users. Do not reuse live data.
- Confirm registry image names and publish the matching PHP and Nginx images from the same reviewed commit. Make both images readable by the Swarm node.
- Create four separate external staging Swarm secrets containing fresh values. The backup password must contain only lowercase hexadecimal characters, as required by `docker/mariadb/initdb.d/10-backup-user.sh`. Record secret names, never values. The stack grants secret access to the service UID.
- Set `DRUPAL_PHP_IMAGE`, `DRUPAL_NGINX_IMAGE`, `STAGING_HOST`, `STG_MARIADB_ROOT_SECRET`, `STG_DRUPAL_DB_SECRET`, `STG_DRUPAL_BACKUP_SECRET` and `STG_DRUPAL_SALT_SECRET` for rendering and deployment. Review `docker stack config -c docker-stack.yml` first. No host ports are published by the stack.
- Start with cron at zero replicas. After MariaDB and PHP are healthy, install from `config/sync` on a new empty staging database with `drush site:install --existing-config`, check `drush config:status`, run `drush deploy`, and then enable cron. Verify task errors with `docker service ps --no-trunc`, all expected replicas and health, external HTTPS, absolute URLs and client IP forwarding.

Rollback a first staging bring-up by removing the `drupal-stg` stack only after reviewing its state. Preserve the data directories and secrets; do not remove shared Traefik, Tunnel or `proxy-net`.

For the first installation only, an administrator may prepare directories as root after confirming `/srv/drupal` does not exist:

```sh
if [ -e /srv/drupal ]; then
  printf '%s\n' '/srv/drupal already exists: stop and inspect it.'
else
  install -d -m 0755 /srv/drupal /srv/drupal/data
  install -d -m 0700 -o 999 -g 999 /srv/drupal/data/mariadb
  install -d -m 0755 -o 82 -g 82 /srv/drupal/data/public
  install -d -m 0700 -o 82 -g 82 /srv/drupal/data/private /srv/drupal/data/run
  install -d -m 0700 /srv/drupal/migration /srv/drupal/migration/source /srv/drupal/migration/reports
  install -d -m 0700 /srv/drupal/backups /srv/drupal/backups/db /srv/drupal/backups/borg /srv/drupal/releases
  stat -c '%n %u:%g %a' /srv/drupal/data /srv/drupal/data/mariadb /srv/drupal/data/public /srv/drupal/data/private /srv/drupal/data/run
fi
```
