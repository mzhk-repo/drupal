# Operations runbook

## Staging bring-up (P1.7)

The `drupal-stg` stack is running on the labelled node with a separate database and secrets. The site has been installed from exported configuration. Never repeat installation against that database; use a new empty database for reproduction.

- The user selected `site.pinokew.buzz` and its Cloudflare Tunnel route points to `http://traefik:80`; external HTTP 200 has been observed. On 2026-12-03 the user confirmed the Cloudflare cache, Rocket Loader, Always Online and cookie bypass settings were configured and verified.
- Traefik and cloudflared now communicate through the dedicated external `tunnel-net`; Traefik trusts its subnet in addition to its pre-existing range. Cloudflared uses `monitoring_net` for VictoriaMetrics scraping and is no longer on `proxy-net`. Shared ingress changes require explicit production authorization.
- Staging Nginx and Traefik use a dedicated `drupal-stg-ingress` overlay. The Nginx and Drupal settings trust the staging ingress and transit subnets; the hostname is restricted. HTTPS and client IP forwarding were verified. The Nginx rules block direct PHP scripts other than `index.php`, hidden paths and selected configuration extensions; full security hardening remains task 4.4.
- Prepare `/srv/drupal/data/{mariadb,public,private,run}`, `/srv/drupal/migration/{source,reports}`, `/srv/drupal/backups/{db,borg}` and `/srv/drupal/releases` on the labelled node. The PHP image runs as UID/GID 82, MariaDB uses UID/GID 999; set ownership and access deliberately before deployment. Protect private data and secrets from other users. Do not reuse live data.
- The PHP and Nginx images from commit `67d1279` were pushed to `ghcr.io/mzhk-repo/drupal-php:67d1279` and `ghcr.io/mzhk-repo/drupal-nginx:67d1279`. Both packages were observed private; provide the Swarm deployment with appropriate registry authentication. Versioned Swarm configs mount the reviewed settings and Nginx template over the image files.
- Create four separate external staging Swarm secrets containing fresh values. The backup password must contain only lowercase hexadecimal characters, as required by `docker/mariadb/initdb.d/10-backup-user.sh`. Record secret names, never values. The stack grants secret access to the service UID.
- Set `DRUPAL_PHP_IMAGE`, `DRUPAL_NGINX_IMAGE`, `STAGING_HOST`, `STG_MARIADB_ROOT_SECRET`, `STG_DRUPAL_DB_SECRET`, `STG_DRUPAL_BACKUP_SECRET`, `STG_DRUPAL_SALT_SECRET`, `STG_INGRESS_CIDR`, `TUNNEL_NET_CIDR`, `STG_CONFIG_REV`, `STG_NGINX_REPLICAS` and `STG_CRON_REPLICAS` for rendering and deployment. Derive the CIDRs from `docker network inspect` and derive the config revision from the settings and Nginx template content. Explicitly set both replica variables to `1` for the installed site; `0` is appropriate during a fresh installation. Review `docker stack config -c docker-stack.yml` first. Use `docker stack deploy --with-registry-auth -c docker-stack.yml drupal-stg` for the private registry. No host ports are published by the stack.
- Start with cron at zero replicas. After MariaDB and PHP are healthy, install from `config/sync` on a new empty staging database with `drush site:install --existing-config`, check `drush config:status`, run `drush deploy`, and then enable cron. Verify task errors with `docker service ps --no-trunc`, all expected replicas and health, external HTTPS, absolute URLs and client IP forwarding.

Rollback a first staging bring-up by removing the `drupal-stg` stack only after reviewing its state. Preserve the data directories and secrets; do not remove shared Traefik, Tunnel or `proxy-net`.

For emergency administrator access, run locally. Treat the generated one-time login URL as a secret and do not paste it into logs or chat.
```sh
docker exec $(docker ps -q -f label=com.docker.swarm.service.name=drupal-stg_php) vendor/bin/drush uli --uid=1 --uri=https://site.pinokew.buzz 
```

Before rendering or deploying, derive the non-secret configuration values from the actual networks and tracked files:

```sh
export STG_INGRESS_CIDR="$(docker network inspect "${STG_INGRESS_NETWORK:-drupal-stg-ingress}" --format '{{(index .IPAM.Config 0).Subnet}}')"
export TUNNEL_NET_CIDR="$(docker network inspect "${TUNNEL_NET_NAME:-tunnel-net}" --format '{{(index .IPAM.Config 0).Subnet}}')"
export STG_CONFIG_REV="$(cat docker/drupal/settings.php docker/nginx/templates/default.conf.template | sha256sum | cut -c1-16)"
```

Select the image digests, hostname, current staging secret names and replica counts explicitly. To identify the names currently used without reading their values, inspect each service's secret references, for example `docker service inspect drupal-stg_mariadb --format '{{range .Spec.TaskTemplate.ContainerSpec.Secrets}}{{.File.Name}}={{.SecretName}}{{println}}{{end}}'`. Preserve existing secrets and data; do not replace an initialized database or reuse a stale backup secret.

### Dedicated tunnel network

The approved external Swarm overlay `tunnel-net` connects only Traefik and cloudflared. Docker administrators can attach other services to an overlay, so maintain the two-service membership as an access-control requirement. The Traefik Swarm orchestrator discovers its CIDR and adds it to the existing trusted range.

VictoriaMetrics scrapes `cf_tunnel_tunnel:2000` via `monitoring_net`. Cloudflared can also reach other services on that network. Direct metrics access and `up=1` were observed after the transition.

1. Review persistent changes in the Traefik and cloudflared repositories and their deployment configuration. Traefik retains `proxy-net` and joins `tunnel-net`; the orchestrator adds the transit CIDR to `forwardedHeaders.trustedIPs` without removing the existing range.
2. Create the reviewed overlay and deploy Traefik first. Confirm the task is running, retains its `proxy-net` attachment, joins `tunnel-net` with the `traefik` DNS alias and serves existing routes.
3. Ensure cloudflared uses `tunnel-net` and `monitoring_net` rather than `proxy-net`, retaining its tunnel secret and existing `http://traefik:80` origin. After deployment, verify its task, metrics scrape and existing public routes. Both services currently have one replica, so replacement can cause a brief interruption.
4. Confirm forwarded HTTPS and client IP with controlled requests and logs, and inspect the network membership. Recheck existing applications and monitoring; then configure and verify the Drupal-side trusted host and reverse proxy separately.

If any existing route fails, restore cloudflared's previous service configuration first, then restore Traefik's previous configuration and recheck routes. Remove the new network only after verifying no service uses it. Do not change the shared trust range to all of `proxy-net`.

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
