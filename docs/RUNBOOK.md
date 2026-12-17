# Operations runbook

## P3.1 indexing and sitemap preparation

The repository prepares a case-sensitive Nginx indexing policy: only `DEPLOY_ENVIRONMENT=production` omits the global `X-Robots-Tag`; an empty or other value returns `noindex, nofollow`. Deploy the matching Nginx image, template Swarm config and `NGX_DEPLOY_ENVIRONMENT` service input together: the image normalizes the input before template expansion. Do not update the mounted config independently. Inspect the rendered service configuration without printing secret values. Verify headers through the agreed ingress and external HTTPS endpoint, including cached responses; image-only checks do not establish this behavior.

To repeat the image-only policy check, set `NGINX_TEST_IMAGE` to an already available Nginx image containing `nginx`, `envsubst`, `nc` and `sh`, then run `python3 tests/test-nginx-indexing.py`. This checks the repository normalizer and map without deploying a service; it does not replace testing the built image and ingress.

Swarm cron uses `https://$DRUPAL_TRUSTED_HOST` as the Drush URI. Verify the resulting sitemap URL origins and automatic cron regeneration after configuring the SEO modules. The approved Drupal configuration, translated site names and runtime checks are still pending. The header does not replace access control; preserve Canvas drafts 12 and 13.

### Prepare staging indexing protection before configuring Drupal SEO

This preliminary operation changes only staging Nginx. It publishes the reviewed, scanned local Nginx image to the project's existing private registry and creates matching versioned Swarm configs. The later full release must use the new image and config revision, or a later reviewed pair, so that it cannot undo this protection. The PHP, cron and MariaDB services, secrets and content are not intentionally changed. The update causes a short Nginx interruption. Authenticate to the registry as the operator first; do not put credentials in commands or reports.

Set `STAGING_URL` to the actual public HTTPS origin and `SWARM_BASE_URL` to the approved direct ingress origin described in ROADMAP §1.1. On the current staging topology `http://traefik` resolves on `drupal-net`, not on the host; direct ingress requests below execute inside the current local `drupal_nginx` container. The public HTTPS requests run on the manager. Direct HTTP ingress checks establish status and headers only; do not use this origin as proof of public HTTPS canonical URLs. Stop if either origin is unknown or ingress TLS/Host verification fails. Run the following as one Bash session on the staging manager. It checks the exact reviewed image and scan report; if they no longer match, stop and repeat the image validation. It refuses a known production environment or unexpected running Nginx image. The owner conditionally deferred exactly six Trivy fixture records (four unique CVEs) to P4.4; the reviewed report hash and exact record tuples below are mandatory. All other findings block this procedure; no scanner exclusion is used. The official advisories are SA-CORE-2026-017, SA-CORE-2026-004, SA-CORE-2024-007 and SA-CORE-2024-008; the locked 11.4.14 is outside their affected ranges. The gate is specific to this image/report, not a general exception.

```bash
(
cd /opt/drupal
set -euo pipefail
exec 9>/tmp/drupal-staging-deploy.lock
flock -n 9 || { echo 'Another staging deployment is active; stop.' >&2; exit 1; }
test "${SERVER_ENV:-}" = dev
test "$(docker info --format '{{.Swarm.ControlAvailable}}')" = true
test "$(docker service inspect drupal_php --format '{{range .Spec.TaskTemplate.ContainerSpec.Env}}{{if eq . "DEPLOY_ENVIRONMENT=development"}}{{println .}}{{end}}{{end}}')" = 'DEPLOY_ENVIRONMENT=development'
test "$(docker service inspect drupal_nginx --format '{{.Spec.TaskTemplate.ContainerSpec.Image}}')" = 'ghcr.io/mzhk-repo/drupal-nginx@sha256:470d1c14743e87e4180b7e5df1bdcd9b76d536623b28e1091a601a0d05a3d165'
test "$(docker image inspect drupal-p31-indexing-fixed:local --format '{{.Id}}')" = 'sha256:311b17f202613e00bcacba84d74dd1c720d21e07868161fb0517fdfc76d2c65f'
test "$(docker run --rm --network none --entrypoint sha256sum drupal-p31-indexing-fixed:local /etc/nginx/templates/default.conf.template | cut -d ' ' -f1)" = "$(sha256sum docker/nginx/templates/default.conf.template | cut -d ' ' -f1)"
test "$(docker run --rm --network none --entrypoint sha256sum drupal-p31-indexing-fixed:local /docker-entrypoint.d/19-indexing.envsh | cut -d ' ' -f1)" = "$(sha256sum docker/nginx/19-indexing.envsh | cut -d ' ' -f1)"
test -r /tmp/drupal-p31-nginx-fixed-trivy.json
jq -e '.Metadata.ImageID == "sha256:311b17f202613e00bcacba84d74dd1c720d21e07868161fb0517fdfc76d2c65f" and .Metadata.OS.Family == "alpine"' /tmp/drupal-p31-nginx-fixed-trivy.json >/dev/null
jq -e 'any(.Results[]?; .Class == "os-pkgs" and .Type == "alpine")' /tmp/drupal-p31-nginx-fixed-trivy.json >/dev/null
jq -e '[.Results[]? | select(.Class == "os-pkgs") | .Vulnerabilities[]?] | length == 0' /tmp/drupal-p31-nginx-fixed-trivy.json >/dev/null
test "$(sha256sum /tmp/drupal-p31-nginx-fixed-trivy.json | cut -d ' ' -f1)" = '83220fcee4b672a96507a3c5684931bb7e5e454a3e835b951269fdedb0f5c037'
jq -e --arg target 'var/www/html/web/core/modules/package_manager/tests/fixtures/fake_site/vendor/composer/installed.json' --argjson expected '[["CVE-2026-132165","drupal/core","9.8.0","CRITICAL"],["CVE-2026-9082","drupal/core","9.8.0","CRITICAL"],["CVE-2024-55637","drupal/core","9.8.0","HIGH"],["CVE-2024-55638","drupal/core","9.8.0","HIGH"],["CVE-2024-55637","drupal/core-recommended","9.8.0","HIGH"],["CVE-2024-55638","drupal/core-recommended","9.8.0","HIGH"]]' '
  .Results as $results |
  ($results | type == "array" and length > 0) and
  ([$results[] as $r | ($r.Vulnerabilities // [])[] |
    {target: $r.Target, class: $r.Class, record: [.VulnerabilityID, .PkgName, .InstalledVersion, .Severity]}] as $actual |
    ($actual | all(.target == $target and .class == "lang-pkgs")) and
    ([$actual[].record] | sort) == ($expected | sort))
' /tmp/drupal-p31-nginx-fixed-trivy.json >/dev/null
: "${STAGING_URL:?Set the public HTTPS origin}"
: "${SWARM_BASE_URL:?Set the approved direct ingress origin}"
[[ "$STAGING_URL" =~ ^https://[[:alnum:].-]+(:[0-9]+)?$ ]]
[[ "$SWARM_BASE_URL" =~ ^https?://[[:alnum:].-]+(:[0-9]+)?$ ]]
# Keep rollback evidence local; service specs may contain sensitive metadata.
umask 077
P31_EVIDENCE=$(mktemp -d /tmp/drupal-p31-evidence.XXXXXXXX)
printf 'Local evidence directory (do not share raw specs): %s\n' "$P31_EVIDENCE"
docker service inspect drupal_nginx > "$P31_EVIDENCE/nginx-before.json"
snapshot_other_services() {
  local phase=$1 service
  for service in php cron mariadb; do
    docker service inspect "drupal_$service" --format '{{json .Spec}}' > "$P31_EVIDENCE/$service-$phase.spec"
    docker service ps "drupal_$service" --filter desired-state=running --format '{{.ID}} {{.CurrentState}}' |
      awk '{print $1}' > "$P31_EVIDENCE/$service-$phase.tasks"
    test "$(wc -l < "$P31_EVIDENCE/$service-$phase.tasks")" -eq 1
  done
}
snapshot_other_services before
scripts/smoke.sh config
P31_HEADERS="$P31_EVIDENCE/headers"
P31_FIXTURE='/core/modules/package_manager/tests/fixtures/fake_site/vendor/composer/installed.json'
check_http() {
  local expected=$1 url=$2 status container
  shift 2
  if [[ "$url" == "$SWARM_BASE_URL/"* ]]; then
    container=$(docker ps --filter label=com.docker.swarm.service.name=drupal_nginx --format '{{.ID}}')
    [[ "$container" =~ ^[[:xdigit:]]+$ ]]
    status=$(docker exec "$container" curl --disable --silent --show-error --max-time 30 --proto '=http,https' \
      --dump-header /dev/stderr --output /dev/null --write-out '%{http_code}' "$@" -- "$url" 2> "$P31_HEADERS")
  else
    status=$(curl --disable --silent --show-error --max-time 30 --proto '=http,https' \
      --dump-header "$P31_HEADERS" --output /dev/null --write-out '%{http_code}' "$@" -- "$url")
  fi
  test "$status" = "$expected"
  printf 'HTTP %s: %s\n' "$status" "$url"
}
check_http 200 "$STAGING_URL/"
check_http 200 "$SWARM_BASE_URL/" --header "Host: ${STAGING_URL#https://}"
check_http 404 "$STAGING_URL$P31_FIXTURE"
check_http 404 "$SWARM_BASE_URL$P31_FIXTURE" --header "Host: ${STAGING_URL#https://}"
# Confirm the actual PHP runtime, not fixture metadata.
P31_PHP=$(docker ps --filter label=com.docker.swarm.service.name=drupal_php --format '{{.ID}}')
[[ "$P31_PHP" =~ ^[[:xdigit:]]+$ ]]
docker exec "$P31_PHP" php -r 'require "/var/www/html/vendor/autoload.php"; foreach (["drupal/core","drupal/core-recommended"] as $p) { if (Composer\InstalledVersions::getPrettyVersion($p) !== "11.4.14") { exit(1); } }'
printf 'Drupal core and core-recommended: 11.4.14\n'
# This Drush version emits empty stdout and one success line on stderr when no
# updates are pending. Reject JSON output, warnings and unexpected messages.
check_pending_updates() {
  local phase=$1
  docker exec "$P31_PHP" vendor/bin/drush --uri="$STAGING_URL" updatedb:status --format=json \
    > "$P31_EVIDENCE/updates-$phase.json" 2> "$P31_EVIDENCE/updates-$phase.stderr"
  test ! -s "$P31_EVIDENCE/updates-$phase.json"
  test "$(wc -l < "$P31_EVIDENCE/updates-$phase.stderr")" -eq 1
  grep -Fxq ' [success] No database updates required.' "$P31_EVIDENCE/updates-$phase.stderr"
  printf 'Pending database updates (%s): none\n' "$phase"
}
check_pending_updates before

P31_REV=$(cat docker/drupal/settings.php docker/nginx/templates/default.conf.template | sha256sum | cut -c1-16)
P31_OLD_CONFIG=$(docker service inspect drupal_nginx --format '{{range .Spec.TaskTemplate.ContainerSpec.Configs}}{{if eq .File.Name "/etc/nginx/templates/default.conf.template"}}{{.ConfigName}}{{end}}{{end}}')
test -n "$P31_OLD_CONFIG"
for P31_PAIR in "drupal-settings-${P31_REV}:docker/drupal/settings.php" "drupal-nginx-${P31_REV}:docker/nginx/templates/default.conf.template"; do
  P31_NAME=${P31_PAIR%%:*}; P31_FILE=${P31_PAIR#*:}
  if ! docker config inspect "$P31_NAME" >/dev/null 2>&1; then docker config create "$P31_NAME" "$P31_FILE" >/dev/null; fi
  python3 - "$P31_NAME" "$P31_FILE" <<'PYCONFIG'
import base64
import json
from pathlib import Path
import subprocess
import sys

name, filename = sys.argv[1:]
try:
    result = subprocess.run(
        ["docker", "config", "inspect", name], check=True,
        stdout=subprocess.PIPE, stderr=subprocess.DEVNULL,
    )
    config = json.loads(result.stdout)
    actual = base64.b64decode(config[0]["Spec"]["Data"], validate=True)
    expected = Path(filename).read_bytes()
except (OSError, subprocess.SubprocessError, ValueError, KeyError, IndexError, TypeError):
    raise SystemExit("Unable to verify Swarm config: " + name)
if actual != expected:
    raise SystemExit("Swarm config differs from repository file: " + name)
PYCONFIG
done
P31_TAG="ghcr.io/mzhk-repo/drupal-nginx:p31-indexing-$(date +%Y%m%d%H%M%S)"
docker tag drupal-p31-indexing-fixed:local "$P31_TAG"
docker push "$P31_TAG"
P31_IMAGE=$(docker image inspect "$P31_TAG" --format '{{range .RepoDigests}}{{println .}}{{end}}' | grep '^ghcr.io/mzhk-repo/drupal-nginx@sha256:' | head -n 1)
[[ "$P31_IMAGE" =~ ^ghcr\.io/mzhk-repo/drupal-nginx@sha256:[[:xdigit:]]{64}$ ]]
# Pull the published digest and verify the platform image is the scanned local ID.
docker pull "$P31_IMAGE"
test "$(docker image inspect "$P31_IMAGE" --format '{{.Id}}')" = 'sha256:311b17f202613e00bcacba84d74dd1c720d21e07868161fb0517fdfc76d2c65f'
printf 'New image: %s\nNew config revision: %s\nPrevious Nginx config: %s\n' "$P31_IMAGE" "$P31_REV" "$P31_OLD_CONFIG"
docker service update --with-registry-auth --image "$P31_IMAGE" \
  --env-add NGX_DEPLOY_ENVIRONMENT=development --config-rm "$P31_OLD_CONFIG" \
  --config-add "source=drupal-nginx-${P31_REV},target=/etc/nginx/templates/default.conf.template,mode=0444" drupal_nginx
docker service ps drupal_nginx --no-trunc
docker stack services drupal
docker ps --filter label=com.docker.stack.namespace=drupal --format '{{.Label "com.docker.swarm.service.name"}} {{.Status}}'

# Verify the actual running image and matching template after convergence.
test "$(docker service inspect drupal_nginx --format '{{.Spec.TaskTemplate.ContainerSpec.Image}}')" = "$P31_IMAGE"
P31_NGINX=$(docker ps --filter label=com.docker.swarm.service.name=drupal_nginx --format '{{.ID}}')
[[ "$P31_NGINX" =~ ^[[:xdigit:]]+$ ]]
test "$(docker inspect "$P31_NGINX" --format '{{.Image}}')" = 'sha256:311b17f202613e00bcacba84d74dd1c720d21e07868161fb0517fdfc76d2c65f'
printf 'Running Nginx image ID: %s\n' "$(docker inspect "$P31_NGINX" --format '{{.Image}}')"
test "$(docker exec "$P31_NGINX" sha256sum /etc/nginx/templates/default.conf.template | cut -d ' ' -f1)" = "$(sha256sum docker/nginx/templates/default.conf.template | cut -d ' ' -f1)"
for P31_SERVICE in nginx php cron mariadb; do
  P31_CONTAINER=$(docker ps --filter "label=com.docker.swarm.service.name=drupal_$P31_SERVICE" --format '{{.ID}}')
  [[ "$P31_CONTAINER" =~ ^[[:xdigit:]]+$ ]]
  test "$(docker inspect "$P31_CONTAINER" --format '{{.State.Health.Status}}')" = healthy
done
snapshot_other_services after
for P31_SERVICE in php cron mariadb; do
  cmp "$P31_EVIDENCE/$P31_SERVICE-before.spec" "$P31_EVIDENCE/$P31_SERVICE-after.spec"
  cmp "$P31_EVIDENCE/$P31_SERVICE-before.tasks" "$P31_EVIDENCE/$P31_SERVICE-after.tasks"
  printf '%s service spec and running task ID: unchanged\n' "$P31_SERVICE"
done
scripts/smoke.sh config
check_pending_updates after
check_robots() {
  # Strip HTTP CRLF before matching; require exactly one global restriction header.
  test "$(tr -d '\r' < "$P31_HEADERS" | grep -ic '^x-robots-tag:')" -eq 1
  tr -d '\r' < "$P31_HEADERS" | grep -iE '^x-robots-tag:[[:space:]]*noindex,[[:space:]]*nofollow[[:space:]]*$'
}
P31_CACHE_HIT=0
for P31_URL in "$STAGING_URL/" "$STAGING_URL/"; do
  check_http 200 "$P31_URL"
  check_robots
  tr -d '\r' < "$P31_HEADERS" | grep -iE '^(HTTP/|cf-cache-status:|age:)' || true
  if tr -d '\r' < "$P31_HEADERS" | grep -qiE '^cf-cache-status:[[:space:]]*HIT[[:space:]]*$'; then P31_CACHE_HIT=1; fi
done
check_http 200 "$SWARM_BASE_URL/" --header "Host: ${STAGING_URL#https://}"
check_robots
check_http 404 "$STAGING_URL$P31_FIXTURE"
check_robots
check_http 404 "$SWARM_BASE_URL$P31_FIXTURE" --header "Host: ${STAGING_URL#https://}"
check_robots
if [[ "$P31_CACHE_HIT" != 1 ]]; then
  echo 'PARTIAL: no observed cache HIT; owner decision or further cache verification required before SEO activation.'
else
  echo 'Observed cache HIT with the required restriction header.'
fi
)
```

Stop on any failed command or unhealthy task. Return the new image digest and config revision, service/task status, exact status/header/cache results and pass/fail for runtime version, pending updates, fixture access, config smoke and unchanged service spec/task comparisons. Keep raw specs and headers local; do not disclose cookies or sensitive metadata. These comparisons prove service/configuration isolation, not byte-for-byte database or content immutability; normal cron/editor activity may continue. No content writes or access to owner drafts are part of this operation. If no cache HIT is observed, do not activate SEO until the owner explicitly resolves that remaining acceptance gap. Two responses do not prove a cache hit: report the actual cache status, and leave cached-response acceptance pending if no hit was observed. After a failed Nginx update, `docker service rollback drupal_nginx` restores the immediately previous service spec only if no intervening service update occurred; inspect task errors and verify health and HTTPS after rollback. Preserve the published image and configs until the release is fully reconciled.

**2026-12-17 staging decision:** The operator later observed `HIT` with `noindex, nofollow` for `/core/misc/drupal.js`; the homepage remained `DYNAMIC`. The owner approved proceeding with P3.1 while homepage HTML cache HIT remains unverified. Do not claim that a cached HTML response was tested or change the cache policy to produce one.

## Testing environment policy

Staging-first testing (owner decision, 2026-12-10): the existing staging `drupal` stack is ephemeral and dedicated to testing. Test all changes directly on staging by default; do not deploy an additional isolated stack, clone the site, or bring up a separate Compose test environment unless the owner explicitly instructs it. Routine staging test deployments within the approved task do not require a separate environment-selection approval. Keep normal automated checks, PHPUnit-managed test databases, synthetic fixtures, deployment verification and rollback safeguards; never point destructive test routines at the active site database or delete existing data/secrets without explicit authorization. Production remains separately authorized. If a test cannot safely run on staging, report the blocker and request an explicit decision rather than silently creating another stack.

## Staging bring-up (P1.7)

Staging uses the `drupal` stack and `drupal-net` ingress as of 2026-12-04. The old `drupal-stg` stack was removed after its MariaDB stopped. Never run two MariaDB instances against the same bind source. The Traefik attachment to `drupal-net` was applied directly and must be reconciled in Traefik deployment configuration. Never repeat site installation against the existing database.

- The user selected `site.pinokew.buzz` and its Cloudflare Tunnel route points to `http://traefik:80`; external HTTP 200 has been observed. On 2026-12-03 the user confirmed the Cloudflare cache, Rocket Loader, Always Online and cookie bypass settings were configured and verified.
- Traefik and cloudflared now communicate through the dedicated external `tunnel-net`; Traefik trusts its subnet in addition to its pre-existing range. Cloudflared uses `monitoring_net` for VictoriaMetrics scraping and is no longer on `proxy-net`. Shared ingress changes require explicit production authorization.
- The target Nginx and Traefik ingress overlay is `drupal-net`; the current staging overlay is `drupal-net`. HTTPS and client IP forwarding were verified on the current staging topology. Full Nginx hardening remains task 4.4.
- Prepare `/srv/drupal/data/{mariadb,public,private,run}`, `/srv/drupal/migration/{source,reports}`, `/srv/drupal/backups/{db,borg}` and `/srv/drupal/releases` on the labelled node. The PHP image runs as UID/GID 82, MariaDB uses UID/GID 999; set ownership and access deliberately before deployment. Protect private data and secrets from other users. Do not reuse live data.
- Initial staging used PHP and Nginx images from commit `569cf758a97f043055c2cede0d67527f530c4e3a` pinned by digest; inspect the running services for current images. Both packages are private; provide registry authentication. Versioned Swarm configs mount settings and the Nginx template. The Nginx log fix was applied separately: before a full stack deployment, create or verify both versioned configs for the newly calculated `DRUPAL_CONFIG_REV` and render the stack; preserve the live replica counts.
- Provide the external Swarm secrets required by the current manifest, including Entra and Gemini API secrets, using the same resource naming convention in each isolated environment and distinct secret values. The backup password must contain only lowercase hexadecimal characters, as required by `docker/mariadb/initdb.d/10-backup-user.sh`. Record secret names, never values.
- Set `MARIADB_IMAGE`, `DRUPAL_PHP_IMAGE`, `DRUPAL_NGINX_IMAGE`, `SITE_DOMAIN`, `MARIADB_ROOT_SECRET_NAME`, `DRUPAL_DB_SECRET_NAME`, `DRUPAL_BACKUP_SECRET_NAME`, `DRUPAL_SALT_SECRET_NAME`, `ENTRA_CLIENT_SECRET_NAME`, `GEMINI_API_KEY_SECRET_NAME`, `DRUPAL_INGRESS_CIDR`, `TUNNEL_NET_CIDR`, `DRUPAL_CONFIG_REV`, `DRUPAL_NGINX_REPLICAS` and `DRUPAL_CRON_REPLICAS`. For OIDC also set `ENTRA_TENANT_ID`, `ENTRA_CLIENT_ID` and the explicitly approved `DRUPAL_OIDC_POC` value. Render with `docker stack config -c docker-stack.yml`; deploy only after environment-specific approval. No host ports are published.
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

### Redeploy the existing staging stack

The following is the manual staging procedure for the CKEditor configuration fix. Run it from the Swarm manager in one Bash session, with registry authentication already configured. It builds from the current working tree, including uncommitted changes: review `git status` and the diff first. Do not use these staging values on production. The deploy lock below coordinates operators using this same lock file; stop if another deployment or data-changing operation is active. Keep a verified recovery plan and sufficient disk space for a database dump and persistent files before starting. The temporary single-replica outage is expected.

1. Prepare a matching image pair and staging variables. Confirm the secret **names** against `docker service inspect`; never print or change their values. If the OpenCloud hostname, secrets, replica counts, OIDC settings or networks have changed since the current staging deployment, stop and reconcile them first.

```bash
cd /opt/drupal
exec 9>/tmp/drupal-staging-deploy.lock
flock -n 9 || { echo 'Another operator holds the deploy lock; stop.'; return 1 2>/dev/null || exit 1; }
umask 077

export SITE_DOMAIN=site.pinokew.buzz OPENCLOUD_HOST=cloud.pinokew.buzz
export DRUPAL_INGRESS_NETWORK=drupal-net DRUPAL_OIDC_POC=1
export MARIADB_ROOT_SECRET_NAME=drupal_stg_mariadb_root_v1
export DRUPAL_DB_SECRET_NAME=drupal_stg_db_v1
export DRUPAL_BACKUP_SECRET_NAME=drupal_stg_backup_v2
export DRUPAL_SALT_SECRET_NAME=drupal_stg_hash_salt_v1
export ENTRA_CLIENT_SECRET_NAME=drupal_stg_entra_client_v1
export ENTRA_TENANT_ID="$(docker service inspect drupal_php --format '{{range .Spec.TaskTemplate.ContainerSpec.Env}}{{println .}}{{end}}' | sed -n 's/^ENTRA_TENANT_ID=//p')"
export ENTRA_CLIENT_ID="$(docker service inspect drupal_php --format '{{range .Spec.TaskTemplate.ContainerSpec.Env}}{{println .}}{{end}}' | sed -n 's/^ENTRA_CLIENT_ID=//p')"
export DRUPAL_INGRESS_CIDR="$(docker network inspect drupal-net --format '{{(index .IPAM.Config 0).Subnet}}')"
export TUNNEL_NET_CIDR="$(docker network inspect tunnel-net --format '{{(index .IPAM.Config 0).Subnet}}')"
export DRUPAL_CONFIG_REV="$(cat docker/drupal/settings.php docker/nginx/templates/default.conf.template | sha256sum | cut -c1-16)"
export DRUPAL_NGINX_REPLICAS=1 DRUPAL_CRON_REPLICAS=0
# Preserve the existing database image; a routine Drupal release is not a database upgrade.
MARIADB_IMAGE="$(docker service inspect drupal_mariadb --format '{{.Spec.TaskTemplate.ContainerSpec.Image}}')" || exit 1
[[ "$MARIADB_IMAGE" =~ @sha256:[0-9a-f]{64}$ ]] || { echo 'Unpinned MariaDB image; stop.' >&2; exit 1; }
export MARIADB_IMAGE
export DRUPAL_RELEASE_TAG="ckeditor-fix-$(date +%Y%m%d%H%M%S)"
export DRUPAL_PHP_IMAGE="ghcr.io/mzhk-repo/drupal-php:${DRUPAL_RELEASE_TAG}"
export DRUPAL_NGINX_IMAGE="ghcr.io/mzhk-repo/drupal-nginx:${DRUPAL_RELEASE_TAG}"

# Record the exact previous image references for a reviewed rollback.
docker service inspect drupal_php drupal_nginx --format '{{.Spec.Name}} {{.Spec.TaskTemplate.ContainerSpec.Image}}'
docker service inspect drupal_php drupal_cron drupal_mariadb --format '{{.Spec.Name}} {{range .Spec.TaskTemplate.ContainerSpec.Secrets}}{{.File.Name}}={{.SecretName}} {{end}}'
test -n "$ENTRA_TENANT_ID" && test -n "$ENTRA_CLIENT_ID" && \
  docker config inspect "drupal-settings-${DRUPAL_CONFIG_REV}" >/dev/null && \
  docker config inspect "drupal-nginx-${DRUPAL_CONFIG_REV}" >/dev/null && \
  docker stack config -c docker-stack.yml >/dev/null && \
  echo 'Required environment and config references are present.'
```

Stop if any check fails. Verify both versioned config contents match the corresponding tracked files; config existence alone is insufficient:

```bash
python3 - <<'PYCONFIG'
import base64, json, os, pathlib, subprocess
revision = os.environ['DRUPAL_CONFIG_REV']
for name, filename in [(f'drupal-settings-{revision}', 'docker/drupal/settings.php'),
                       (f'drupal-nginx-{revision}', 'docker/nginx/templates/default.conf.template')]:
    config = json.loads(subprocess.check_output(['docker', 'config', 'inspect', name]))[0]
    if base64.b64decode(config['Spec']['Data']) != pathlib.Path(filename).read_bytes():
        raise SystemExit(f'{name} differs from {filename}; stop')
    print(f'{name}: matches {filename}')
PYCONFIG
```

Compare the rendered stack with the current service settings. Confirm `news_moderator` is absent or follow the role transfer section before any configuration import.

```bash
docker build --target php -t "$DRUPAL_PHP_IMAGE" . && \
  docker build --target nginx -t "$DRUPAL_NGINX_IMAGE" . && \
  docker push "$DRUPAL_PHP_IMAGE" && docker push "$DRUPAL_NGINX_IMAGE"
```

Stop on any build or push failure. Retain the previous image references, a compatible database backup and the persistent files needed for recovery. Confirm that there is no active write or competing deployment before proceeding.

2. Enable maintenance, verify anonymous HTTP 503, stop cron and wait for active writes to finish. A non-503 response is a stop condition; investigate caching or routing before taking the backup.

```bash
docker exec "$(docker ps -q -f label=com.docker.swarm.service.name=drupal_php)" \
  vendor/bin/drush state:set system.maintenance_mode 1 -y && \
  docker exec "$(docker ps -q -f label=com.docker.swarm.service.name=drupal_php)" vendor/bin/drush cache:rebuild
DRUPAL_MAINTENANCE_HTTP="$(curl -sS -o /dev/null -w '%{http_code}' "https://${SITE_DOMAIN}/")"
printf 'Anonymous HTTP: %s\n' "$DRUPAL_MAINTENANCE_HTTP"
test "$DRUPAL_MAINTENANCE_HTTP" = 503 && docker service scale drupal_cron=0
docker service ps drupal_cron --no-trunc
```

3. Create a restricted pre-release dump using the existing read-only backup account. This command reads the password only inside the MariaDB container and requires write access to `/srv/drupal/backups/db`; if access is denied, stop and arrange the approved access separately. It uses `pipefail` so a failed dump cannot be treated as successful. Verify the dump and independently ensure persistent-file backups are available.

```bash
set -o pipefail
DRUPAL_BACKUP_FILE="/srv/drupal/backups/db/pre_release_$(date +%Y%m%d%H%M%S).sql.gz"
docker exec "$(docker ps -q -f label=com.docker.swarm.service.name=drupal_mariadb)" \
  sh -c 'export MYSQL_PWD="$(cat /run/secrets/drupal_db_backup_password)"; exec mariadb-dump -u backup --single-transaction --quick drupal' \
  | gzip > "$DRUPAL_BACKUP_FILE" && \
  gzip -t "$DRUPAL_BACKUP_FILE" && ls -l "$DRUPAL_BACKUP_FILE"
```

Stop on any failure; do not deploy or restore an incomplete dump. A successful gzip check confirms archive integrity, not a rehearsed database restore.

4. Deploy the image pair with cron still at zero. Wait for the new PHP and Nginx tasks to be healthy, inspect exact task errors and confirm MariaDB remains healthy before running Drush. If the update pauses or a task fails, stop and investigate; retain maintenance mode and the backup.

```bash
docker stack deploy --with-registry-auth -c docker-stack.yml drupal
docker service ls --filter name=drupal
docker service ps drupal_php --no-trunc
docker service ps drupal_nginx --no-trunc
docker service ps drupal_mariadb --no-trunc
docker service ps drupal_cron --no-trunc
docker ps --filter label=com.docker.stack.namespace=drupal --format '{{.Label "com.docker.swarm.service.name"}} {{.Status}}'
```

5. Review the pending configuration differences, then run deployment and inspect the result. If config remains different, examine the differences before any repeat import; do not overwrite unreviewed staging changes. Run the CKEditor manual acceptance separately after reopening the site.

```bash
DRUPAL_PHP_CONTAINER="$(docker ps -q -f label=com.docker.swarm.service.name=drupal_php)"
docker exec "$DRUPAL_PHP_CONTAINER" vendor/bin/drush config:status
```

Review the pending differences before continuing:

```bash
docker exec "$DRUPAL_PHP_CONTAINER" vendor/bin/drush deploy -y && \
  docker exec "$DRUPAL_PHP_CONTAINER" vendor/bin/drush status --fields=bootstrap,db-status --format=list && \
  docker exec "$DRUPAL_PHP_CONTAINER" vendor/bin/drush config:status && \
  curl -sS -o /dev/null -w 'Anonymous maintenance HTTP %{http_code}\n' "https://${SITE_DOMAIN}/"
```

If deployment fails, the anonymous maintenance response is not 503, or the configuration differences are unexplained, stop. Returning only the images does not undo `updatedb` or a configuration import: assess the database and existing content against the pre-release backup before a coordinated restore of the previous PHP/Nginx pair and, when needed, the database and persistent files. Do not delete existing data or restart shared services as a shortcut.

6. Only after successful Drush, clean configuration and healthy PHP/Nginx/MariaDB, restore cron, remove maintenance mode and check all four services and public HTTPS. Stop if cron fails to become healthy; inspect `docker service ps drupal_cron --no-trunc` before proceeding. Release the lock when the operation is complete.

```bash
docker service scale drupal_cron=1
export DRUPAL_CRON_REPLICAS=1
docker service ps drupal_cron --no-trunc
docker ps --filter label=com.docker.stack.namespace=drupal --format '{{.Label "com.docker.swarm.service.name"}} {{.Status}}'
```

Only after confirming cron is 1/1 and healthy, continue:

```bash
docker exec "$DRUPAL_PHP_CONTAINER" vendor/bin/drush state:set system.maintenance_mode 0 -y && \
  docker exec "$DRUPAL_PHP_CONTAINER" vendor/bin/drush cache:rebuild
curl -sS -o /dev/null -w 'Home HTTP %{http_code}\n' "https://${SITE_DOMAIN}/"
curl -sS -o /dev/null -w 'Login HTTP %{http_code}\n' "https://${SITE_DOMAIN}/user/login"
docker exec "$DRUPAL_PHP_CONTAINER" vendor/bin/drush config:status
flock -u 9
exec 9>&-
```

The commands above are a manual procedure, not the future automated release script. Anonymous maintenance behavior, backup restoration, CKEditor acceptance and the full staging deployment time must be verified separately. Task 2.3 remains open until the owner accepts the editor workflow.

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

## P2.6 staging release reconciliation (2026-12-16)

On `pinokew`, `/opt/drupal/.env` temporarily stores staging deployment inputs alongside the existing local Compose settings. It is Git-ignored and must remain owner-readable only (`0600`); it contains sensitive values, so never print, commit or distribute it. Docker Secret values remain in Swarm Secrets; the file stores their names. The owner intends to migrate the environment contract to SOPS-encrypted `env.<env>.enc` in the relevant roadmap phase. `docker stack deploy` does not automatically load this file: supply reviewed variables explicitly and validate the rendered stack privately without exposing its contents. Do not blindly source the file or reuse it for production. After a successful service image update, reconcile the relevant image input with the deployed digest.

Final reported staging release (2026-12-16; implementation `7edda735`, evidence `abab61ce`): PHP/cron `sha256:dbdbdab7a775e8e889cdcb30d489061656b4fe9fbd03b28f6d699483617b0614`, Nginx `sha256:470d1c14743e87e4180b7e5df1bdcd9b76d536623b28e1091a601a0d05a3d165`, MariaDB `mariadb:11.4@sha256:221c31c85c2243416cd7067326bc803694243bcf1d1edd3e655bee3e3124a476`. Private allowlisted stack render reportedly matches live image references, replicas, declared environment and secret names. Four services 1/1. Controller hash reportedly matches tested patch; this does not independently attest build source or full network/deployment execution. Previous digests in historical entries are rollback evidence only.

The manifest requires `MARIADB_IMAGE` without mutable default. Preserve the exact approved running reference in protected staging inputs. Required-value expansion rejects absence/empty, not incorrect digest format; verify digest syntax and live parity before full deployment. Initial installation requires a separately reviewed 11.4 digest. Do not update or restart MariaDB merely to reconcile inputs. Database upgrade is a separate reviewed operation. Full network/config parity and deployment execution remain future release checks.

Before any full stack deployment on the approved staging manager, inspect only the live image references, replica counts, config references and secret names; never read secret values. Compare against the actual persistent deployment inputs, not historical examples:

```bash
cd /opt/drupal
docker stack services drupal
docker service inspect drupal_php drupal_cron drupal_nginx drupal_mariadb --format '{{.Spec.Name}} {{.Spec.TaskTemplate.ContainerSpec.Image}}'
docker service inspect drupal_php drupal_cron drupal_nginx --format '{{.Spec.Name}} {{range .Spec.TaskTemplate.ContainerSpec.Configs}}{{.ConfigName}} {{end}}'
docker service inspect drupal_php drupal_cron drupal_mariadb --format '{{.Spec.Name}} {{range .Spec.TaskTemplate.ContainerSpec.Secrets}}{{.File.Name}}={{.SecretName}} {{end}}'
```

Set the actual full pinned image reference for PHP/cron in `DRUPAL_PHP_IMAGE`, Nginx in `DRUPAL_NGINX_IMAGE`, and the unchanged approved MariaDB 11.4 digest reference in `MARIADB_IMAGE`; verify registry manifests, source checkout and compatible image pair. Ensure PHP and cron use the same digest. Preserve the current network, secret references (including `GEMINI_API_KEY_SECRET_NAME`), config revision, replica counts and approved staging login/environment settings (`DEPLOY_ENVIRONMENT=development`, `DRUPAL_STAGING_LOCAL_LOGIN`, `DRUPAL_OIDC_POC`). The older bring-up/CKEditor examples are historical; do not blindly reuse them. Validate the rendered stack privately with `docker stack config -c docker-stack.yml`, compare its intended images/configs/secrets/networks and non-secret settings to the live service specs, and stop on unexpected changes. Do not persist or print a rendered manifest containing sensitive values. Confirm both mounted Swarm config bytes against the reviewed files, and record the actual deployment input location and reviewed image provenance. Reconcile persistent deployment inputs before the next stack deployment; no stack redeploy is required solely to perform this comparison. Production remains separate.

For the P2.6 AI prompt correction, the base prompt in `ai.ai_prompt.ai_translate__ai_translate_default` remains the approved P2.5.3 text; the English language override was restored via Drupal API and exported in P2.6. The base and EN prompt match in Git. If drift recurs, verify the installed provider's prompt selection first. After a protected staging backup and owner approval, use the Drupal language config API to restore only the English `prompt` from the reviewed base config; preserve other override keys. Do not manually edit exported YAML. Export through Drush into a temporary directory, review all differences (including regenerated Canvas versions) before copying the generated export into Git, and stop on unrelated regressions. Rebuild/deploy the reviewed export and confirm clean smoke twice, effective prompt parity after cache rebuild/import, and targeted ordinary page/news and Canvas translation behavior with synthetic drafts only. Do not alter Canvas pages 12/13. If language updates regenerate the bundled override again, diagnose the source rather than repeatedly importing. See AI_CONTEXT for acceptance limits.

## Temporary staging password login

The owner permits ordinary Drupal password login for staging accounts with usable passwords. On the staging host, verify `SERVER_ENV=dev`, set `DEPLOY_ENVIRONMENT=development` and `DRUPAL_STAGING_LOCAL_LOGIN=1` for the PHP service through the reviewed deployment. Other local accounts are also eligible. Production maps `SERVER_ENV=production` to `DEPLOY_ENVIRONMENT=production` and must not use this exception. Disable it during Entra acceptance in P4.1/P4.2 and after P4.5, before the phase 4 Quality Gate, by removing the flag or setting it to `0` and deploying the PHP service. Block the synthetic users and revoke their active sessions; verify non-uid-1 local login is denied. Preserve accounts and related content until separately reviewed. The narrow-screen Gin admin overflow is accepted by the owner.

For the phase 4 gate, set `DRUPAL_STAGING_LOCAL_LOGIN=0` in the deployment environment and reconcile the stack. After the new PHP task is healthy, block the four synthetic accounts, including the staging administrator, and revoke their sessions through Drupal:

```bash
docker exec "$(docker ps -q -f label=com.docker.swarm.service.name=drupal_php)" \
  vendor/bin/drush php:eval '$storage=\Drupal::entityTypeManager()->getStorage("user"); foreach (["ui-content-editor", "ui-news-editor", "ui-news-author", "ui-administrator"] as $name) { foreach ($storage->loadByProperties(["name"=>$name]) as $account) { $account->block()->save(); \Drupal::service("session_manager")->delete($account->id()); } }'
```

Confirm the flag is disabled, each account is blocked, its sessions are gone, non-uid-1 password login is rejected, and uid-1 emergency access still works. Do not delete the accounts or associated content. During P4.1/P4.2, disable the flag for the Entra tests and re-enable it only after those tests if still needed.

## Staging Nginx security deployment preparation

On 2026-12-10 the security release was applied to staging. PHP and cron use `ghcr.io/mzhk-repo/drupal-php:security-20261210-e2d84f8@sha256:ec2c3f40f254e23d55c094544c57d840d8859913a426395a362a373318efe485`; Nginx uses `ghcr.io/mzhk-repo/drupal-nginx:security-20261210-e2d84f8@sha256:5bf03db473b5f3640c638b03badc07809fc5ee156180307ca43604a60bef33db`. Both settings and Nginx config names use revision `d7f376b599ffc33b`. These references are historical rollback evidence only; do not use them as current deployment inputs. Follow the P2.6 staging release reconciliation below.

Target only the staging `drupal` Swarm. Obtain owner approval before publishing or updating the service. The earlier local candidate `drupal-nginx-security:local` was validated in isolation; the security release was subsequently published and deployed as recorded above. Record the exact commit and build provenance, confirm that its Drupal web assets are compatible with the staging PHP image, and repeat image scanning and smoke checks for the final artifact. The mutable base tag and Alpine repositories mean a later build may differ.

Before deployment record `docker service inspect drupal_nginx --format '{{.Spec.TaskTemplate.ContainerSpec.Image}}'` and the mounted config name with `docker service inspect drupal_nginx --format '{{json .Spec.TaskTemplate.ContainerSpec.Configs}}'`. For the historical 2026-12-10 security release, the prior references were image `ghcr.io/mzhk-repo/drupal-nginx:canvas251-20261209@sha256:59c8a4971cc772655563d26d32450cbb306cdf49c4d2c6e745419dcf5d8aee77` and config `drupal-nginx-727957288c94d49d`; recheck them immediately before the change. Build and publish a uniquely tagged Nginx image, record its registry digest, and create a new versioned Swarm config from `docker/nginx/templates/default.conf.template`. Verify the config bytes match the reviewed file. Update `drupal_nginx` with the new image digest and new config together; the existing config mount overrides the template baked into the image. Preserve existing environment, networks, labels and healthcheck. Reconcile the persistent stack deployment configuration so a later deployment does not restore the old image or config.

Stop on a failed or paused update. Check `docker service ps drupal_nginx --no-trunc`, replica and health status, home/login HTTPS, a Drupal static asset, the test fixture 404, FastCGI, forwarded scheme and trusted client IP through the actual ingress. If acceptance fails, roll back the service to its recorded image **and** config together using the recorded prior service specification; verify the task and ingress again. `docker service rollback drupal_nginx` is suitable only if its previous specification is confirmed to be that recorded state. Do not change PHP, data or production as part of this Nginx-only deployment.
