# CHANGELOG 2026 VOL 02

Continuation of VOL 01, rotated at approximately 600 lines.

## 2026-12-11 — Record CKEditor UI acceptance and extend AI translation to news

- **Context:** Dot supplied final staging UI_RESULT; owner confirmed real Word clipboard works and requested AI translation of news alongside pages.
- **Change:** Record step 2 acceptance in tested scope and extend SPEC, ROADMAP, AI_CONTEXT and PoC scope to optional news translations; retain Ukrainian-only D7 migration.
- **Verification:** Reviewed final UI report and Git language/role settings. No runtime tests or deployment by ChatGPT.
- **Risks:** AI integration, publication isolation, access, HTML and news SEO/listing checks pending. Gemini Provider lacks advisory coverage. No original news publication workflow change authorized.
- **Rollback:** Revert documentation commit; no runtime changes.

## 2026-12-11 — Add temporary staging administrator

- **Context:** The owner requested a separate local administrator for staging UI acceptance.
- **Change:** Create `ui-administrator` with the administrator role and store its randomly generated credential with the existing synthetic accounts in the owner-only tmpfs file. Extend the phase 4 cleanup procedure to block this account and revoke its sessions.
- **Verification:** The account is active, has the administrator role, is not uid 1, and passed HTTP login through `/user/login`. The credential file remains owner-only.
- **Risks:** The administrator has full site privileges while active. Disable local login for P4.1/P4.2 Entra tests and, after P4.5 before the phase 4 gate, block this account and revoke its sessions along with the other synthetic accounts.
- **Rollback:** Block `ui-administrator` and revoke its sessions through Drupal; preserve associated content pending separate review.

## 2026-12-11 — Deploy security and CKEditor staging release (P2.5.3, partial)

- **Context:** The owner approved the temporary staging password exception and the PHP 8.5 / Alpine 3.24 security update. The deployed build is Git commit `facc4568b6cf9371d94a2ab5c8c0c14eaf299536`.
- **Change:** Deploy PHP/cron image `ghcr.io/mzhk-repo/drupal-php@sha256:2ef23cd292ce5c4108a7e43623468965ca1416b0ee62dd4d4dbf17794a80463f` and Nginx image `ghcr.io/mzhk-repo/drupal-nginx@sha256:28655a4b1d563588b3c2fa745f7ef85abf600e62251320039182e58002ed560a`, with configs `7c6c7601d417a6c8`. Enable the approved local password exception on staging and create three synthetic editorial users. Assign synthetic draft 3 to the content editor, from uid 1; draft 4 remains uid 1.
- **Verification:** Pre-release database dump `/srv/drupal/backups/db/p253-pre-release-20261211104035.sql.gz` passed gzip validation; the operator reported a validated persistent-files archive containing public and private. All four services healthy at 1/1, Drupal bootstrap and DB connected, `drush deploy` had no updates, config changes or hooks, and config status is clean. Home, news, login and `/healthz` returned 200. All three users passed actual HTTP password login and role checks; published cloud media 1 is viewable by each. OIDC redirected to Microsoft, but full interactive Entra login remains unverified. Composer audit was clean; Trivy database 2026-12-11 reported zero HIGH/CRITICAL OS findings in PHP, PHP-dev and Nginx, with five known Drupal fixture findings retained. PHP/Nginx asset hashes matched and Core patch checksum checks passed. Unit: 45 tests, 226 assertions, one deprecation; Kernel: 10 tests, 182 assertions. PHPCS, PHPStan, Hadolint, ShellCheck, targeted Yamllint and Gitleaks passed.
- **Risks:** Local passwords are enabled for all staging users with usable passwords, as approved; disable for P4.1/P4.2 tests and before the phase 4 Quality Gate, block synthetic accounts and revoke their sessions. UI acceptance and interactive SSO remain pending; Gin admin narrow-screen overflow is owner-accepted. Nginx initially failed with `host not found in upstream "php"` during parallel startup; after PHP was healthy, a forced Nginx task converged. The temporary rendered deployment manifest pins the existing MariaDB digest; future stack deployments must provide the new image digests, config revision and desired cron replica count. Production unchanged.
- **Rollback:** Disable the local-login flag and redeploy PHP. For release rollback, restore the prior PHP/cron digest `sha256:e76888001cc01f4b682631c53afca3997980db7bd06a28c3d39b4b9203ba51fd`, Nginx digest `sha256:c082aa9f3b698bf48578bcebe3712165f3b1bb830f7fafca938b10b280a8fb35`, and prior settings/Nginx configs `d7f376b599ffc33b`. Review DB and content changes and backups before any restore; do not delete user content.

## 2026-12-11 — Simplify temporary staging login (P2.5.3, in progress)

- **Context:** The owner accepted `SERVER_ENV=dev` and authorized standard Drupal password authentication on staging until the phase 4 gate.
- **Change:** Replace the incomplete account-specific guard with an opt-in settings flag restricted to `DEPLOY_ENVIRONMENT=development`; restore the existing uid-1 authmap guard. Document the host mapping and temporary exception.
- **Verification:** The unit suite passed 45 tests and 226 assertions with one deprecation using a synthetic secret; PHPStan, PHPCS on changed classes, Yamllint and `git diff --check` passed. All three requested synthetic usernames were absent from staging when checked. `.editorconfig` and `.gitattributes` are tracked by Git.
- **Risks:** Enabling the exception permits password login for all local accounts with usable passwords. Final image scans, staging deployment, account provisioning, browser handoff and full acceptance remain pending. The staging login change has not yet been deployed.
- **Rollback:** Set `DRUPAL_STAGING_LOCAL_LOGIN=0` and redeploy the PHP service; block test accounts and revoke sessions before the phase 4 gate.

## 2026-12-10 — Begin security remediation and staging login guard (P2.5.3, incomplete)

- **Context:** The owner approved Guzzle 7.17.4, PSR-7 2.13.7 and PHP 8.5 Alpine security remediation.
- **Change:** Update only the two approved packages in the lock file. Try PHP 8.5 on Alpine 3.24 with package upgrades in both build and runtime stages so Trivy can evaluate its OS packages. Begin a default-disabled staging login guard, including authmap checks; the environment settings and account lifecycle are not wired up.
- **Verification:** Composer dry-run selected only the two approved lock updates, and a networked audit of the updated lock reported no advisories. Six guard unit tests passed with 27 assertions; PHPCS and PHPStan passed for the changed classes. Clean PHP-dev builds checked the Core patch, extensions and Composer platform requirements. The Alpine 3.24 images use PHP base digest `sha256:51414d5291758fe27f58a64c7e8a078465d32cc7dcef7bda803f5b36019802e0`; Trivy found no HIGH/CRITICAL OS findings in PHP, PHP-dev or Nginx with its 3.24 advisory repository.
- **Risks:** Trivy 0.76.2 reports an empty Alpine 3.25 advisory repository, so its zero OS findings do not establish coverage. The scanned images are preliminary, not final release artifacts. The staging login implementation is incomplete and must not be enabled or deployed. Account provisioning, complete negative tests and staging deployment remain pending. The host has `SERVER_ENV=dev` while the roadmap contract specifies `development`; owner clarification is pending. Composer generated untracked `.editorconfig` and `.gitattributes`; review them before handling. Prior staging security findings remain unresolved.
- **Rollback:** Revert the task-scoped lock and guard changes after review; no environment configuration was changed.

## 2026-12-10 — Integrate CKEditor validator patch on staging (P2.5.3, step 2, partial)

- **Context:** The owner approved the local Core patch and requested staging-first verification, editorial CSS delivery and preparation for manual acceptance.
- **Change:** Apply the reviewed patch during the shared Composer build after the project copy and autoload generation; verify Core 11.4.14, the patch, original files and patched files by SHA256. Verify the dev Composer install preserves both patched files. Include the patch in the build context without adding a runtime tool. Deploy preliminary PHP, cron and Nginx images to staging, configure both editors through Drupal APIs, and export four changed configuration entities with Drush. Prepare synthetic HTML and PNG fixtures and two unpublished staging draft pages.
- **Verification:** Wrong patch checksum and wrong Core version each stopped the build. PHP, dev and Nginx contain identical patched validator and editorial CSS hashes; PHP and Nginx `core`, `modules` and `themes` hashes matched. Project Kernel tests passed 10 tests/182 assertions and Core ValidatorsTest 53 tests/74 assertions using temporary PHPUnit SQLite databases; unit tests passed 44 tests/223 assertions with one deprecation. PHPCS, PHPStan, Hadolint, ShellCheck, project Yamllint, Composer strict validation and Gitleaks for exported configuration passed. Staging validated both CKEditor pairs, rejected real enabled and disabled plugin conflicts and removed tested unsafe HTML. Unpublished synthetic media was visible to an administrator but not rendered for anonymous access. Existing published cloud-document media is viewable by the three editorial roles, while content_editor cannot create it. All staging services reached 1/1; CSS returned HTTP 200 and the frontend CSS included its rules; library discovery included the editor dependency.
- **Risks:** Composer audit subsequently reported two Guzzle advisories affecting locked 7.17.0; updating requires owner approval. The preliminary staging image contains the previous sync export, so `config:status` shows the four intentional changes until a final image is built and deployed. The owner must arrange existing Entra test users with the editor roles; no role or authentication policy was changed. Computed CSS and remaining image, link, Word, Full HTML and OpenCloud UI scenarios await manual evidence. The exact cause of the earlier isolated UI CSS failure was not established. Gin admin narrow-screen overflow is accepted by the owner. No AI test or production deployment occurred.
- **Rollback:** Restore the prior PHP/cron and Nginx image digests recorded in the preceding security deployment entry and, after reviewing changes, reimport the previous Git configuration. Preserve staging data and secrets.

### Security findings discovered during final checks

Trivy found 19 HIGH OS-package findings in the preliminary staging PHP image based on Alpine 3.24.4; the preceding security image has none of those OS findings under the same database. Fixed package versions are listed in Trivy. Composer audit reported `PKSA-3vmw-783p-b41f` and `PKSA-qbjw-g7cw-56zd` for locked `guzzlehttp/guzzle` 7.17.0. Owner decisions on PHP base/package remediation or rollback and the separate Guzzle update were requested. Final deployment is blocked pending those decisions; the preliminary images and four intentional configuration differences remain on staging.

## 2026-12-10 — Approve CKEditor Core patch and document patch-free fallback

- **Context:** The owner chose the full 29-button configuration with the minimal reviewed Core validator patch, accepted admin-only narrow-screen Gin overflow, and requested separation of technical work from manual UI acceptance.
- **Change:** Record the approved build-time patch, exact-version/checksum/fail-closed integration contract, unselected 28-button fallback and retirement criteria in `docs/poc/basic-html-editor.md`; update AI_CONTEXT with the reported UI findings and owner decisions. Delegate manual browser acceptance to the operator or Dot.
- **Verification:** Static review of Drupal 11.4.14 plugin definitions, validator trait and existing patch; Dot-reported UI evidence reviewed. No patch-free runtime test, image build or deployment executed in this documentation iteration.
- **Risks:** Local patch maintenance, final export and regression checks, Editorial note and outstanding image/Media/link/Word/Full HTML UI scenarios remain pending. Gin exception applies only to narrow admin UI; public responsiveness is unchanged.
- **Rollback:** Revert this documentation-only commit if the owner changes the decision. No runtime state changed.

## 2026-12-10 — Prepare isolated editor UI access

- **Context:** Prepare the existing loopback-only CKEditor test site for role-based manual acceptance.
- **Change:** Mounted a temporary isolated-only reset-login access class allowing synthetic UIDs 1–4, preserving the original project authentication policy in Git, staging and production. Preserved the isolated files before replacing its PHP container; no additional stack was created.
- **Verification:** The administrator and three synthetic editorial users were active with the intended roles. Individually consumed test links authenticated as the expected UID; fresh links were then generated for the owner. Nginx and PHP listen on loopback only.
- **Risks:** The temporary reset-login exception changes the isolated environment's authentication behavior and does not test Entra. The CKEditor patch and configuration remain experimental; browser acceptance and patch review are pending.
- **Rollback:** Stop the disposable UI containers and restore the prior PHP container and original reset-login class if the isolated site must return to the original policy. Do not use the temporary exception in staging or production.

## 2026-12-10 — Adopt staging-first testing policy

- **Context:** The owner designated the existing staging stack as ephemeral and dedicated to testing, and instructed agents not to deploy separate isolated stacks without explicit direction.
- **Change:** Record staging-first testing in AGENTS, SPEC, ROADMAP strategy, AI_CONTEXT and RUNBOOK; align the remaining P2.5.3 steps and CKEditor implementation handoff. Preserve historical isolated-test evidence.
- **Verification:** Documentation consistency reviewed; no application, configuration, infrastructure or runtime state changed.
- **Risks:** Staging tests can affect the shared test site; retain synthetic data, PHPUnit test database separation, recovery safeguards and explicit approval for destructive data operations. Production authorization is unchanged.
- **Rollback:** Revert this documentation-only policy commit if the owner changes the testing policy.

## 2026-12-10 — Prepare CKEditor Core patch for review (P2.5.3, step 2, partial)

- **Context:** Enabling all requested native toolbar plugins exposed Drupal Core 11.4.14's empty disabled-plugin list behavior in CKEditor validation. The owner requested a minimal Core patch for independent review.
- **Change:** Prepare `patches/drupal/ckeditor5-empty-disabled-plugins.patch`, retain the synthetic HTML fixture, and prepare editorial CSS and expanded kernel checks. An experimental configuration was exported only to `/tmp/drupal-editor-isolated/export`; it was not exported to Git or deployed. The patch is not wired into the image build.
- **Verification:** With the patch mounted into an isolated development container, both experimental text format/editor pairs passed `CKEditor5::validatePair()`, the project Kernel suite passed 9 tests with 174 assertions, and Core `ValidatorsTest` passed 53 tests with 74 assertions. An installation from the experimental export succeeded on a second empty database; post-install translations changed two unrelated entries, which were reimported to obtain clean config status. The fixture passed checked server filter assertions and tested script, event, inline style and JavaScript URL inputs were removed. PHPCS and PHPStan passed on the project module. An accessible image media entity outside `allowed_media_types` rendered by UUID through the full Basic HTML filter chain in isolation; the setting is not a server-side bundle restriction. Upstream issue: https://www.drupal.org/project/drupal/issues/3309036.
- **Risks:** The patch needs separate review and build integration; without it the full toolbar cannot be validated. Review and export the final configuration via Drush, test editor UI, role-specific media access and complete the global DoD before deployment. The media test does not establish behavior for inaccessible media. An isolated loopback-only editor UI uses the experimental export and temporarily mounted patch; UI acceptance is pending and editor test accounts require separately arranged access. The AI round-trip was not tested.
- **Rollback:** Revert the task-scoped draft, patch and fixture; discard the isolated database. No staging or production change was made.

## 2026-12-10 — Record security UI acceptance and research expanded CKEditor toolbar (P2.5.3, step 2)

- **Context:** The owner reported that the remaining security deployment UI checks and acceptance passed and requested the full safe native CKEditor 5 toolset for editorial formatting.
- **Change:** Record owner-reported acceptance and add `docs/poc/basic-html-editor.md` with the exact Drupal 11.4.14 plugin matrix, candidate toolbar, security/media constraints, synthetic HTML and validation handoff.
- **Verification:** Inspected project configuration and exact upstream release source; identified 29 native toolbar IDs and the distinction between Media Library selection and server-side media access. No interactive or runtime test was independently executed.
- **Risks:** Toolbar configuration, class/ID/ARIA support, media constraints, HTML round-trip and AI translation require runtime validation. No package, role or exported configuration was changed. Task 2.5.3 remains open.
- **Rollback:** Revert this documentation-only commit; no environment state changed.

## 2026-12-10 — Reconcile staging Canvas configuration and verify identity controls

- **Context:** The owner attributed the two Canvas configuration differences to operator changes and authorized restoring the Git export on staging.
- **Change:** Saved the two active values in a restricted temporary directory and imported the export; Drush updated only `canvas.asset_library.global` and `canvas.js_component.fef`.
- **Verification:** `drush config:status` is clean and all four staging services are healthy. Home, news, login and the one published Canvas page returned HTTP 200; the anonymous Canvas editor redirected. Two unique HTTPS 404 requests generated Drupal database log entries whose logger context uses `Request::getClientIp()`; both normal and spoofed `X-Forwarded-For` requests recorded the real public source, not the spoofed address. Read-only authmap aggregation found one Entra mapping to one active user, no uid-1 or orphan mapping and no other account with the mapped account's email. No identity details were recorded.
- **Risks:** HTTP checks do not establish interactive Canvas editing or full browser acceptance. Authmap and email checks do not rule out separate duplicate accounts with different email addresses; the owner's Entra checklist remains reported evidence. UI verification handoff was not sent because no authorized Dot channel was available.
- **Rollback:** Restore the two saved active values using Drupal configuration APIs after review if rollback is approved; avoid importing unrelated configuration.

## 2026-12-10 — Reconcile security deployment documentation and record owner Entra checklist

- **Context:** Independent Git review of the security release at `06dd781e071c3cc8b4ad59274e3a3619b8ea82d7` identified stale present-tense statements in the context and runbook. The owner marked all six Entra manual checklist items in ChatGPT.
- **Change:** Reconcile the current Nginx scan/deployment state and fixture deferral in `docs/AI_CONTEXT.md`, clarify the historical local image and rollback references in `docs/RUNBOOK.md`, and record owner-reported direct login, callback, account/roles, logout, repeat login and no duplicate user.
- **Verification:** Inspected the Git configuration and prior deployment changelog. Owner checklist selections are reported evidence only; no independent browser, authmap, database, or runtime check was performed by ChatGPT.
- **Risks:** Drupal-level client IP and spoofed-header checks, independent authmap verification, and the two Canvas active/sync configuration differences remain unresolved. No configuration import, export, or deployment was performed.
- **Rollback:** Revert this documentation-only commit; no runtime state was changed.

## 2026-12-10 — Deploy security images to staging

- **Context:** The owner approved the OIDC constraint, fixture deferral and staging security deployment after validation. Build context was commit `e2d84f8240cffa56bcbaefc59d636ddceea05d1b` plus the OIDC constraint and lock-hash change.
- **Change:** Build PHP, development PHP and Nginx with `--no-cache --pull`. Deploy PHP and cron image `ghcr.io/mzhk-repo/drupal-php:security-20261210-e2d84f8@sha256:ec2c3f40f254e23d55c094544c57d840d8859913a426395a362a373318efe485` and Nginx image `ghcr.io/mzhk-repo/drupal-nginx:security-20261210-e2d84f8@sha256:5bf03db473b5f3640c638b03badc07809fc5ee156180307ca43604a60bef33db`. Mount byte-verified Swarm configs `drupal-settings-d7f376b599ffc33b` and `drupal-nginx-d7f376b599ffc33b`; Nginx image and config changed in the same service update.
- **Verification:** Strict Composer validation and audit, PHPStan, PHPCS, Hadolint, ShellCheck and project Yamllint passed. The clean dev image passed six Kernel tests (123 assertions) and 44 unit tests (223 assertions, one deprecation). Trivy 0.76.2 reported no HIGH/CRITICAL OS findings in the three clean images; each retained five Drupal 9.8.0 test fixture metadata findings. PHP and Nginx `core`, `modules` and `themes` file hashes matched. All four staging services reached 1/1 healthy; Drupal bootstrapped with database connected, Nginx config passed, HTTPS home, login, health and Drupal JS returned 200, fixture returned 404, and the OIDC entrypoint redirected to Microsoft. The Nginx logged client IP matched the request's public source IP.
- **Risks:** Full interactive Entra login and Drupal-level client IP remain unverified. `drush config:status` reported `canvas.asset_library.global` and `canvas.js_component.fef` different; their sync files are identical in the previous and new PHP images, but the time and cause of active configuration differences are unknown. No configuration import was performed. Future stack deployment must use the new image references and config revision. No production changes.
- **Rollback:** Restore the previous staging images `drupal-php:canvas251-20261209@sha256:873728cb331a0d85ac8cf9da5043af1c8c0970cfdac63865ddf2c3d4193aa6c8` and `drupal-nginx:canvas251-20261209@sha256:59c8a4971cc772655563d26d32450cbb306cdf49c4d2c6e745419dcf5d8aee77` together with prior settings and Nginx configs ending `727957288c94d49d`; verify service tasks and HTTPS after rollback.

## 2026-12-10 — Complete Composer strict validation

- **Context:** The owner approved widening the OIDC patch constraint and deferring removal of packaged test files to task 4.4.
- **Change:** Set `drupal/oidc` to `~2.3.3`; only the lock content hash changed and the installed version remains 2.3.3. Record the fixture investigation and regression gate in the roadmap; keep HTTP protection and all five fixture findings visible.
- **Verification:** Composer strict validation succeeded. With a disposable database and synthetic secret, the existing development image and current custom module passed six Kernel tests (123 assertions) and 44 unit tests (223 assertions, one deprecation). PHPStan, PHPCS and Hadolint passed.
- **Risks:** Clean image builds and staging deployment acceptance require separate evidence. The fixture metadata remains in production targets; no Trivy exceptions were added.
- **Rollback:** Restore the exact OIDC constraint and regenerate the lock hash; this restores the strict-validation warning.

## 2026-12-10 — Update Nginx security base

- **Context:** The staging image used the former `nginxinc/nginx-unprivileged` Docker Hub namespace, which upstream moved to `nginx/nginx-unprivileged`; the old stable tag stopped receiving current releases. Staging Nginx 1.30.6 image `ghcr.io/mzhk-repo/drupal-nginx:canvas251-20261209@sha256:59c8a4971cc772655563d26d32450cbb306cdf49c4d2c6e745419dcf5d8aee77` had 28 HIGH and 5 CRITICAL OS findings.
- **Change:** Use `nginx/nginx-unprivileged:stable-alpine`, update Alpine packages during the build and return to UID 101. Deny HTTP access to test directories. Base digest `sha256:46616058d7d2fc49ef4c690a474cff668ad5a97e161e1e76b71d66a764c24330` supplied Nginx 1.30.9 on amd64. Local image ID `sha256:2db1ac814366a905cf8112a290fa3ab3f9a55a4ae33791bbf20fa4fa0ffb4ecd`.
- **Verification:** Trivy 0.76.2 with database updated 2026-12-10 reported zero HIGH/CRITICAL OS findings after package upgrade; the five findings in Drupal 9.8.0 test fixture metadata remain. Nginx configuration test and Hadolint passed; UID 101, health endpoint, Drupal JS, fixture 404, and FastCGI to synthetic PHP-FPM were checked in isolation. A repeat cached build produced the same image ID. Config has no active HTTP/2, HTTP/3, TLS, mail, resolver or dynamic module loading. Traefik service labels use web and port 8080.
- **Risks:** Fixture is test metadata rather than the installed Drupal version, but remains in the images. Broad removal of test directories was deferred pending runtime regression evidence. Full application, real trusted client IP chain, clean reproducibility and staging health remain unverified. Mutable tags and Alpine package repositories can change subsequent builds. Strict Composer validation still has an unrelated OIDC warning. Deployment requires a new Swarm config as well as the image; no deployment performed.
- **Rollback:** Restore the previous Nginx image and previous versioned Nginx config together; see the staging security deployment section in `docs/RUNBOOK.md`.
