# AI_STATE

Last updated: 2026-12-19
Source checkpoint: `e7ef57ee8023aac8a207677f926af036830a225d` (candidate source, not a claim about current checkout)
Task: P3.2 — DocRedirectController
Status: in_progress (GREEN; SECURITY and staging acceptance pending)

## Previous milestone

P3.1 SEO accepted; implementation `bbb813f`, closure `389ef98`. Phase 1 and Phase 2 accepted within documented staging scope. No production authorization. See ROADMAP and active changelog for acceptance evidence and limitations.

## Build workflow checkpoint

Owner approved profile-based build/security policy before P3.2. Build helper DEV execution and timings reported below; SECURITY selective refresh and Trivy remain unverified. No staging deployment or production approval.

## P3.2 preflight and DEV checkpoint

P3.2 preflight (2026-12-18, agent/operator-reported): clean source `0c44d71c1420201ba88b328de4e6cd0e9250816c`; Buildx 0.39.1 supports selective invalidation; Bash syntax, ShellCheck, five invalid-argument cases and modeled dirty-checkout rejection passed. Staging four services 1/1; HTTPS `/` and `/healthz` 200. DEV 2/2: initial 45.90 s, warm 1.07 s, same image ID `sha256:3e124179cddb85ba247016085ee623d01c035d7ef831ce14746a4069407d8751` (42.9x for this unchanged-input repeat; not a cold-build baseline). Stage-level logs incomplete. SECURITY 0/1; no additional ACCEPTANCE/RELEASE builds. 

## Test Harness checkpoint

Checkpoint 2 (agent-reported): `drupal_test` uses the local php-dev image, dedicated `drupal_harness_test` DB/user with schema-only grants (synthetic create/drop and denied active DB read verified), test-only secret/settings, no published ports or staging data mounts, read-only custom module mount with matching file SHA-256. PHP router listens on loopback `127.0.0.1:8888`; HTTP marker verified shared filesystem. Writable public path fixed; Kernel 1 test/11 assertions/3.34 s, Functional 1/21/10.93 s, Unit/PHPCS/PHPStan smoke passed. Scale to zero and restart verified. Full staging data invariance and setup duration not measured. Host wrapper provisioning/recovery still needs reproducible documentation in iteration 6.

## P3.2 implementation checkpoint

Checkpoint 3 (2026-12-19, agent-reported): candidate `e7ef57ee8023aac8a207677f926af036830a225d` (GitHub HEAD independently confirmed at checkpoint); clean checkout reported, `drupal_test` scaled to zero. RED 1 Functional test/2 assertions/15.99 s (missing route 404 instead of 302). GREEN 1 Functional test/35 assertions/15.91 s, including 403/404 and unrelated route; Unit+Kernel 2 tests/25 assertions; composer lint, composer stan, changed YAML Yamllint and targeted Gitleaks passed. No external redirects in final run. Five earlier Functional reruns and two further reruns after subscriber introduction were reported; do not infer total elapsed time. Route-specific main-request subscriber `DocRedirectResponseSubscriber` priority -1 follows core FinishResponseSubscriber priority 0, adds no-store/max-age=0 preserving other directives; kill switch and TrustedRedirectResponse retained. DEV 2/2, SECURITY 0/1; no additional builds/deploys. Full PHPUnit suite, full security scan and staging acceptance not performed.

Iteration 4 blocked on security findings. The first SECURITY pair was invalid because the handoff created the source worktree under umask 077; Nginx could not read its files. The owner approved a replacement. The replacement built candidate `e7ef57e` in 233.62 s; PHP/Nginx source and compiled assets matched, and Trivy reports identify the exact local images. Private evidence: `/tmp/drupal-p32-security.1abG5vm3`. Trivy reports seven known fake-site fixture records per image and no OS HIGH/CRITICAL, subject to independently confirming the Alpine advisory repository. Composer audit returned exit 1 for runtime and all dependencies: runtime has 40 advisories including one critical, 17 high, and Drupal SA-CORE-2026-020 (title says critical; severity field absent). npm runtime/all audit returned 0. SECURITY is not accepted; runtime advisories require assessment and remediation or individual owner decisions. No staging deployment. DEV 2/2; two SECURITY cycles used, second explicitly approved. Iteration 6 retains harness recovery documentation.

## Runtime

Read `.local/ai-runtime-staging.json` if available; refresh with `bash scripts/ai-runtime-snapshot.sh` on the verified staging manager when runtime evidence is needed. No snapshot was captured during this documentation migration. Previous accepted image/config references and rollback digests remain in the [pre-migration checkpoint](https://github.com/mzhk-repo/drupal/blob/dc60730ca71dbf25a7e6a79ecb0068da7c363c68/docs/AI_CONTEXT.md#current-staging-baseline) and release evidence; do not infer current runtime from them.

## Blockers / handoffs

SECURITY remediation candidate `aec2ec3a80e4d3fb2daa242d0079f654efebb674`: Drupal 11.4.15 and 36 dependency updates; owner accepted Symfony Cache 7.4.27. Operator reviewed Composer CLI 2.11.4 official advisories and releases and accepted retaining it. SECURITY Bake built PHP, Nginx and php-dev in 193.85 s with a single PHP extension compilation; source/assets matched and runtime Composer inventory matched the lock. Runtime/full Composer audit returned 0. Test Harness switched to php-dev image and UID 82:82 with test-secret ownership adjusted; DB isolation and loopback filesystem rechecked. Initial 37-test run had five CKEditor failures due to UID 33 being unable to read config; after correction, targeted P3.2/CKEditor rerun passed 6 tests/100 assertions. Harness scaled to 0. Evidence under `/tmp/drupal-p32-bake-security.cub1ggqj`. Both Trivy reports matched the exact runtime image IDs, detected Alpine repository `3.24`, and contained only the seven previously deferred fake-site fixture records; no OS HIGH/CRITICAL findings. Composer self-update was a no-op, so installed CLI artifact integrity remains unverified. No registry push or staging deployment.

SECURITY checkpoint continuation: local PHP-dev `/usr/local/bin/composer` is a readable PHAR with embedded SHA-512 signature and SHA-256 `564e8ef1c09f08d3e3244b652e61379ee5153a8ea014debce0490ac9f81ec8de`; comparison against the official 2.11.4 checksum is pending operator evidence (`P3.2-COMPOSER-PHAR-CHECKSUM`). Initial log lists exactly five BasicHtmlEditorTest failures; the rerun selected those five methods and DocRedirectControllerTest and passed all six, leaving no other reported failures or errors from the original 37-test run. For future Harness provisioning derive UID/GID from the php-dev image and assign the test secret accordingly; independently verify the Composer artifact at build time in a later change. Acceptance candidates remain local PHP `sha256:082d2f7caf1af88f6fda7df47f21869b63ecb30a3daf6cfb12f248a567fa54bf` and Nginx `sha256:615742349589edca9fd47f54d9b559315644c2331fe2c9020ea7490405b5edf5`.

## Maintenance

Update at meaningful checkpoints, before handoffs or pausing unfinished work. Record task ID, status, relevant commit/dirty state, verified results, remaining checks, blockers, pending approvals and next action. Do not duplicate release history, secrets or runtime digests. ROADMAP remains authoritative for task status; reconcile discrepancies rather than silently overwriting them.
