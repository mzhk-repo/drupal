# Operations runbook

## Staging bring-up (P1.7)

Staging uses the `drupal` stack and `drupal-net` ingress as of 2026-12-04. The old `drupal-stg` stack was removed after its MariaDB stopped. Never run two MariaDB instances against the same bind source. The Traefik attachment to `drupal-net` was applied directly and must be reconciled in Traefik deployment configuration. Never repeat site installation against the existing database.

- The user selected `site.pinokew.buzz` and its Cloudflare Tunnel route points to `http://traefik:80`; external HTTP 200 has been observed. On 2026-12-03 the user confirmed the Cloudflare cache, Rocket Loader, Always Online and cookie bypass settings were configured and verified.
- Traefik and cloudflared now communicate through the dedicated external `tunnel-net`; Traefik trusts its subnet in addition to its pre-existing range. Cloudflared uses `monitoring_net` for VictoriaMetrics scraping and is no longer on `proxy-net`. Shared ingress changes require explicit production authorization.
- The target Nginx and Traefik ingress overlay is `drupal-net`; the current staging overlay is `drupal-net`. HTTPS and client IP forwarding were verified on the current staging topology. Full Nginx hardening remains task 4.4.
- Prepare `/srv/drupal/data/{mariadb,public,private,run}`, `/srv/drupal/migration/{source,reports}`, `/srv/drupal/backups/{db,borg}` and `/srv/drupal/releases` on the labelled node. The PHP image runs as UID/GID 82, MariaDB uses UID/GID 999; set ownership and access deliberately before deployment. Protect private data and secrets from other users. Do not reuse live data.
- Staging uses PHP and Nginx images from commit `569cf758a97f043055c2cede0d67527f530c4e3a` pinned by digest. Both packages are private; provide registry authentication. Versioned Swarm configs mount settings and the Nginx template. The Nginx log fix was applied separately: before a full stack deployment, create or verify both versioned configs for the newly calculated `DRUPAL_CONFIG_REV` and render the stack; preserve the live replica counts.
- Provide five external Swarm secrets, including the Entra client secret, using the same resource naming convention in each isolated environment and distinct secret values. The backup password must contain only lowercase hexadecimal characters, as required by `docker/mariadb/initdb.d/10-backup-user.sh`. Record secret names, never values.
- Set `DRUPAL_PHP_IMAGE`, `DRUPAL_NGINX_IMAGE`, `SITE_DOMAIN`, `MARIADB_ROOT_SECRET_NAME`, `DRUPAL_DB_SECRET_NAME`, `DRUPAL_BACKUP_SECRET_NAME`, `DRUPAL_SALT_SECRET_NAME`, `ENTRA_CLIENT_SECRET_NAME`, `DRUPAL_INGRESS_CIDR`, `TUNNEL_NET_CIDR`, `DRUPAL_CONFIG_REV`, `DRUPAL_NGINX_REPLICAS` and `DRUPAL_CRON_REPLICAS`. For OIDC also set `ENTRA_TENANT_ID`, `ENTRA_CLIENT_ID` and the explicitly approved `DRUPAL_OIDC_POC` value. Render with `docker stack config -c docker-stack.yml`; deploy only after environment-specific approval. No host ports are published.
- Start with cron at zero replicas. After MariaDB and PHP are healthy, install from `config/sync` on a new empty staging database with `drush site:install --existing-config`, check `drush config:status`, run `drush deploy`, and then enable cron. Verify task errors with `docker service ps --no-trunc`, all expected replicas and health, external HTTPS, absolute URLs and client IP forwarding.

Rollback a first staging bring-up by removing the `drupal` stack only after reviewing its state. Preserve the data directories and secrets; do not remove shared Traefik, Tunnel or `proxy-net`.

For emergency administrator access, run locally. Treat the generated one-time login URL as a secret and do not paste it into logs or chat.
```sh
docker exec $(docker ps -q -f label=com.docker.swarm.service.name=drupal_php) vendor/bin/drush uli --uid=1 --uri="https://${SITE_DOMAIN}"
```

Before rendering or deploying, derive the non-secret configuration values from the actual networks and tracked files:

On 2026-12-04 both Swarm configs for revision `727957288c94d49d` were verified byte-for-byte against the corresponding files. Nginx mounts that revision; PHP and cron mount an earlier settings config with identical content. Recompute the revision after any file change and verify both referenced configs before deploying. Operator changes to `canvas.js_component.fef` and `gin.settings` were exported from staging and included in the current images. `drush config:status` was clean after the update.

```sh
export DRUPAL_INGRESS_CIDR="$(docker network inspect "${DRUPAL_INGRESS_NETWORK:-drupal-net}" --format '{{(index .IPAM.Config 0).Subnet}}')"
export TUNNEL_NET_CIDR="$(docker network inspect "${TUNNEL_NET_NAME:-tunnel-net}" --format '{{(index .IPAM.Config 0).Subnet}}')"
export DRUPAL_CONFIG_REV="$(cat docker/drupal/settings.php docker/nginx/templates/default.conf.template | sha256sum | cut -c1-16)"
```

Select the image digests, hostname, current staging secret names and replica counts explicitly. To identify the names currently used without reading their values, inspect each service's secret references, for example `docker service inspect drupal_mariadb --format '{{range .Spec.TaskTemplate.ContainerSpec.Secrets}}{{.File.Name}}={{.SecretName}}{{println}}{{end}}'`. Preserve existing secrets and data; do not replace an initialized database or reuse a stale backup secret.

### OpenCloud share host

Set `OPENCLOUD_HOST` to the exact OpenCloud DNS hostname in each environment before deploying PHP and cron. Use only the hostname, without scheme, port, path or credentials. An empty or mismatched value rejects every `cloud_document` save. Existing public share tokens remain usable in OpenCloud independently of Drupal publication. The media display shows the document name until the stable `/doc/{mid}` route is implemented in task 3.2. In isolated upgrade rehearsal, enabling `media_entity_link` updated translated configuration after import; a second `drush config:import` restored the exported configuration and a clean `config:status`. Review the configuration differences before any repeat import.

### Consolidate news roles before configuration import

If an environment has already imported `news_moderator`, transfer its assignments to `news_editor` **before** importing the configuration that removes the old role. Drupal removes old role references when the role is deleted. The owner approved merging the roles; `news_editor` also receives permission to delete any news. Review the target environment and obtain its deployment authorization first. Skip this transfer only when the old role was never installed there. If the command reports a missing role, stop and investigate before importing. In the target stack, run:

```sh
docker exec "$(docker ps -q -f label=com.docker.swarm.service.name=drupal_php)" \
  vendor/bin/drush php:eval 'if (!\Drupal\user\Entity\Role::load("news_moderator") || !\Drupal\user\Entity\Role::load("news_editor")) { throw new \RuntimeException("Required roles missing; stop before configuration import."); } $storage=\Drupal::entityTypeManager()->getStorage("user"); $ids=$storage->getQuery()->accessCheck(FALSE)->condition("roles", "news_moderator")->execute(); foreach ($ids as $id) { $u=$storage->load($id); if (!$u->hasRole("news_editor")) { $u->addRole("news_editor")->save(); } } echo "Accounts considered: " . count($ids) . PHP_EOL;'
```

After the approved configuration import, verify that `news_moderator` is gone and the affected accounts retain `news_editor`. The transfer is safe to rerun while the old role exists; it does not remove other roles.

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
