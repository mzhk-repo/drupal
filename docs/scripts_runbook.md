# Script runbook

## `scripts/smoke.sh config`

Run from the project checkout on the Swarm node hosting the single running `drupal_php` container, with Drupal installed. Compose is not supported by this mode.

```sh
./scripts/smoke.sh config
```

The category 1a read-only check recursively compares YAML hashes in the container and checkout (including language collections), requires `drush config:status --format=list` to be empty, and parses the container export using the existing Symfony YAML dependency. Exact credential keys (`client_secret`, `password`, `hash_salt`, case-insensitive) are checked at every nesting level, including quoted keys. YAML null placeholders and the exact non-secret Webform element ID `element.excluded_elements.password: password` in the root `webform.settings.yml` are allowed. No exception applies to another value, path, file or language override. Any other non-null credential value, unreadable or invalid YAML, hash mismatch or command failure returns exit 1. Configuration values and parser errors are not printed. The scan is limited to these keys and does not replace Gitleaks or manual export review.

Unknown modes or incorrect argument counts print usage and exit 2. The dispatcher implements `config` and `seo`. Before importing to resolve drift, inspect the differences, identify changes to preserve, arrange the approved rollback protection, and obtain owner approval. Preserve existing Canvas drafts and the accepted P2.5.3/P2.5.4 configuration and restrictions; do not import an unreviewed diff. Run the smoke check twice after approved recovery. Test synthetic credential fixtures outside the real export. Cover nulls, exact Webform exception, wrong file (including language override), wrong path/value, quoted and nested keys, lists, case variants, empty string/false/zero, malformed YAML and read/command failures. Use the locked Symfony YAML parser and the exact smoke predicate in a disposable fixture directory without mutating the real export or active DB; record actual and expected exit codes, never values. The 2026-12-16 independent PyYAML-to-PHP 20-case pass is predicate-level evidence, not a substitute for real Symfony parsing. Subsequent operator evidence records 14 Symfony YAML cases, unreadable-file scanner exit 4, two modeled Docker failures and two clean smoke exits 0 on final release 7edda735 (see active changelog). No repeat UI drift or destructive fixture is required for acceptance.

## `scripts/smoke.sh seo` (P3.1)

Category 1a, anonymous and read-only. Run on the Swarm node hosting the single running `drupal_php` container, after verifying the target Docker context, release and services. Requires host curl and jq, and the existing PHP DOM/libxml extensions in that container. The script does not run Drush, regenerate a sitemap, change configuration, or access secrets.

```bash
export STAGING_URL='https://<approved-public-host>'
export NEWS_URL="$STAGING_URL/<approved-published-news-alias>"
scripts/smoke.sh seo "${SWARM_BASE_URL:?}"
```

Replace placeholders before running. `SWARM_BASE_URL` is an HTTP(S) ingress origin without a path, query or fragment. When it differs from the public HTTPS origin, set `STAGING_URL` to that public origin. For each public URL the check requests the corresponding path on the ingress, using the public Host header and without spoofing forwarding headers or disabling TLS verification. If the agreed ingress cannot reproduce the public HTTPS scheme, stop and report the blocker rather than bypassing trust. `NEWS_URL` must be an agreed published news URL on that public origin, with no query or fragment.

Checks HTTP 200 without following redirects; exactly one matching HTTPS canonical (exact news URL; the homepage may omit its final slash) and one nonempty robots tag, nonempty OG title/type and OG URL exactly matching canonical; nonempty homepage OG description; news OG description may be absent or empty because news body is optional; nonempty DC.* on news; valid JSON in every JSON-LD script, including the expected CollegeOrUniversity or NewsArticle type. The XML parser requires the sitemap namespace, rejects DTDs, and handles an ordinary URL set or a sitemap index with same-origin child URL sets. Requires the news URL and at least one UK/EN alternate pair with distinct URLs and a self-reference; all inspected location and alternate links must use the public origin. Requests are bounded by 30 seconds and 50 MiB each. Temporary response files are private and removed on exit. Missing metadata, malformed JSON/XML, wrong origins, non-200 HTTP and parser/command failures return exit 1; incorrect mode/argument count returns exit 2.

This is a smoke check, not full Schema.org/Google rich-results validation, a complete hreflang reciprocity audit, or proof that every draft is excluded. Separately verify the expected description on a published news item with body, its image metadata when an image exists, actual translated page/news/Canvas links, omission of unpublished translations and drafts, environment-specific robots policy, automatic cron generation, and configuration parity. Run twice, retain exact exit codes; test missing required DC/OG/JSON-LD, optional news description versus required homepage description, exact news canonical (including trailing slash), wrong or duplicate canonical, HTTP redirects/errors, malformed XML, external sitemap children and absent or invalid hreflang with synthetic fixtures only. A small sitemap should also satisfy the ROADMAP direct hreflang grep; a sitemap index requires checking its child URL sets.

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

## `scripts/ai-runtime-snapshot.sh`

Category 1a. On the verified staging Swarm manager, with the correct Docker context and `SERVER_ENV=dev`, run `bash scripts/ai-runtime-snapshot.sh`. Requires Bash, Docker, Git and jq. The script checks staging environment markers, captures pinned service image references, attached config names/IDs, service versions and replica counts, and atomically replaces the private Git-ignored `.local/ai-runtime-staging.json` only after successful capture. It does not read secret values or config contents, deploy, or modify services. Config revisions are represented by the actual attached config names; checkout HEAD is not image provenance. Replica counts are observations, not application health. Refresh after a verified release/rollback or when needed for runtime work; a failed capture leaves the previous snapshot untouched. Check timestamp and actual runtime before relying on it. Never commit the snapshot. Release and rollback evidence remains in CHANGELOG/RUNBOOK.


## `scripts/build-images.sh` — build-only profiles

Run on the approved build host after verifying Docker context, builder and clean checkout. Requires Bash, Git, Docker Buildx with `--no-cache-filter` support. Use unique tags (include SHA and timestamp). No registry writes, deployment, tests or scans are performed by this helper.

```bash
bash scripts/build-images.sh dev dev-<unique-tag> php-dev
bash scripts/build-images.sh acceptance <unique-tag>
bash scripts/build-images.sh security <unique-tag>
bash scripts/build-images.sh release <unique-tag>
```

Replace placeholders. DEV accepts php, nginx or php-dev; ACCEPTANCE and RELEASE build both runtime targets. SECURITY builds PHP, Nginx and php-dev together through `docker-bake.hcl`, refreshes base images and invalidates php-build, php-base, composer-bin and the Nginx stage as applicable; RELEASE disables all build cache. Bake shares the Dockerfile and context across targets, but actual stage reuse must be verified from the build log. If the installed builder lacks selective invalidation, stop rather than silently using stale packages or a full clean build. Verify matching assets and run applicable task tests separately. For a changed Bake definition inspect the resolved plan with `TAG=<unique-tag> docker buildx bake --file docker-bake.hcl --print security` (replace placeholder; use the same profile flags as the helper for a SECURITY plan). Groups: runtime = php/nginx; validation = php-dev only; security = all three. Capture raw stage logs and image IDs on the approved build. P3.2 reported one shared PHP extension compilation and 193.85 s for three outputs; see HARNESS for comparison limits. For ACCEPTANCE reuse eligible exact SECURITY artifacts without calling the build helper; verify source provenance, IDs, freshness and applicable gates before publishing.

For SECURITY/RELEASE and triggered ACCEPTANCE, use persistent private Trivy cache, refresh the DB once with `trivy image --download-db-only`, then scan both exact images with `trivy image --scanners vuln --skip-db-update --severity HIGH,CRITICAL --format json -o <private-report> <image>`. Verify DB freshness, successful scan and review all findings; fail closed on missing/invalid evidence. Only explicitly approved CVE/path deferrals apply, never blanket target exclusions. Run composer audit and applicable npm audit separately; Trivy inventory detection does not establish complete language advisory coverage. Confirm Alpine advisory repository in diagnostic logs (3.24 for the P3.2 candidate). For Composer CLI, compare the actual PHAR SHA-256 with the official version-specific release checksum; `self-update` may be a no-op, and an embedded digest is not independent provenance. Record expected/actual hash, source and image ID; stop on unexplained mismatch. Explicit build-time verification is a future improvement, not yet implemented. For weekly checks use the accepted registry digests without rebuilding. Record evidence before publishing; push unique tags only after required gates and verify registry manifest digests (e.g. docker buildx imagetools inspect), not merely local image IDs. No redundant pull solely for digest lookup. Keep existing deployment/rollback procedure. First host validation must include bash -n, ShellCheck, invalid arguments, dirty checkout rejection, cached repeat build, selective refresh and matched runtime assets; no tests against active DB.

## `test_php` — reusable test harness (existing-host validation reported)

Owner decision 2026-12-18: reusable Test Harness is the default for TDD, Unit/Kernel/Functional and static checks; existing staging is for integration acceptance, smoke, UI/E2E and final runtime verification. A dedicated test Swarm service on the same cluster is permitted within approved scope, not a full staging clone. Reuse php-dev and targeted mounts; no routine rebuild/deploy for mounted code changes. Never expose ports or staging credentials/data mounts; require proven separate PHPUnit database grants, filesystem and internal HTTP endpoint before Kernel/Functional. Reuse verified test_php; if isolation or source compatibility cannot be established, report the blocker. Existing AC/DoD and production approval remain unchanged.

Before first use verify actual Swarm context, image identity and source compatibility, isolated DB user grants and denied active DB access, test-only settings/secrets and mounts, writable temporary test sites and loopback HTTP identity. Use synthetic fixtures; limit resources; verify stop/restart and cleanup of only test-owned resources. Provisioning/recovery commands remain pending; existing-host invocation below is agent-reported and must not be treated as a fresh-install runbook.

P3.2 preflight (2026-12-18, agent/operator-reported): clean source `0c44d71c1420201ba88b328de4e6cd0e9250816c`; Buildx 0.39.1 supports selective invalidation; Bash syntax, ShellCheck, five invalid-argument cases and modeled dirty-checkout rejection passed. Staging four services 1/1; HTTPS `/` and `/healthz` 200. DEV 2/2: initial 45.90 s, warm 1.07 s, same image ID `sha256:3e124179cddb85ba247016085ee623d01c035d7ef831ce14746a4069407d8751` (42.9x for this unchanged-input repeat; not a cold-build baseline). Stage-level logs incomplete. SECURITY 0/1; no additional ACCEPTANCE/RELEASE builds. Initial Test Harness blockers resolved in checkpoint 2 (see below).


Checkpoint 2 (agent-reported): `drupal_test` uses the local php-dev image, dedicated `drupal_harness_test` DB/user with schema-only grants (synthetic create/drop and denied active DB read verified), test-only secret/settings, no published ports or staging data mounts, read-only custom module mount with matching file SHA-256. PHP router listens on loopback `127.0.0.1:8888`; HTTP marker verified shared filesystem. Writable public path fixed; Kernel 1 test/11 assertions/3.34 s, Functional 1/21/10.93 s, Unit/PHPCS/PHPStan smoke passed. Scale to zero and restart verified. Full staging data invariance and setup duration not measured. Host wrapper provisioning/recovery still needs reproducible documentation in iteration 6.

Existing host invocation (verify context, isolation, image and mounted source first; wait for 1/1 and HTTP readiness before tests):

```bash
docker service scale drupal_test=1
# Wait for 1/1 and verify test HTTP readiness.
/home/pinokew/.local/share/drupal-test-harness/test_php vendor/bin/phpunit -c phpunit.xml.dist --do-not-cache-result web/modules/custom/university_site/tests/src/Kernel/ShareUrlTest.php
# At session end, including on failure:
docker service scale drupal_test=0
```

The wrapper also accepts PHPCS/PHPStan commands. Do not assume wrapper availability on another host.

On php-dev refresh, derive the effective UID/GID from the actual image and align test-only service user, secret ownership and writable paths before Kernel/Functional execution. P3.2 required 82:82 rather than 33:33; do not hard-code this across future images. Recheck DB grants/denial, mounts and loopback readiness after the change; never change staging secret ownership. The five UID-related CKEditor failures were all covered by the successful targeted rerun (6 tests/100 assertions); no full rerun was required on the reported evidence. Fresh-host provisioning/recovery commands remain pending.
