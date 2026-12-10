# CHANGELOG 2026 VOL 01

## 2026-12-10 — Prepare independent image audit

- **Context:** Continue the Composer security fix and prepare the staging Nginx image for independent review.
- **Change:** Narrow the Composer package constraint to `~2.11.4` without changing locked versions; read the media filter configuration through its public API in the editor kernel test. Prepared scan reports outside the repository.
- **Verification:** Composer lock refresh changed only its content hash; Composer audit found no advisories. PHPStan passed and PHPCS passed for the changed test. Trivy scanned staging Nginx by digest and local production and development PHP targets.
- **Risks:** Strict Composer validation still reports the existing exact OIDC constraint; changing it awaits owner approval. The changed kernel test has not been rerun. Image findings require independent applicability review; no staging deployment was performed.
- **Rollback:** Revert the constraint, lock hash and test changes together.

## 2026-12-10 — Patch Composer security advisory

- **Context:** Address Composer advisory GHSA-9hpw-685q-356f affecting 2.11.3 and earlier versions in the affected release range.
- **Change:** Raise the minimum `composer/composer` version to 2.11.4, update only that locked package, and explicitly update the build-stage Composer executable to 2.11.4 because the freshly pulled `composer:2.11` image still supplied 2.11.3. Preserve the existing OIDC constraint and other locked packages.
- **Verification:** Targeted lock resolution changed one package and no transitive packages; the CMS Installer and Core Dev constraints accept the result. Rebuilt PHP, development PHP and Nginx images from pulled bases. Composer audit reported no advisories; production and development platform requirements, PHPCS, Hadolint, ShellCheck, repository YAML lint, 44 unit tests and six kernel tests passed. The unit suite reported one deprecation; the functional suite had no tests.
- **Risks:** `composer validate --strict` still fails on the pre-existing exact OIDC version warning, and PHPStan reports two pre-existing errors in `BasicHtmlEditorTest.php`; both were reproduced with the previous development image. Trivy reported five findings in a Drupal 9.8.0 test fixture in each image, plus 33 high/critical OS-package findings in the freshly pulled Nginx base; runtime applicability and remediation need separate review. No Trivy exclusions were added. Images were built locally; no deployment or runtime acceptance was performed.
- **Rollback:** Revert the Composer constraint, lock-file and Dockerfile changes together and rebuild; doing so restores the affected version and its known advisory.

## 2026-12-10 — Accept ordinary-page AI PoC limitations (P2.5.3, partial)

- **Context:** The isolated `ai_translate` evaluation identified limitations in regeneration, partial-failure reporting and external-link handling.
- **Change:** Record the owner's acceptance of these limitations for the isolated PoC only.
- **Verification:** Owner decision; no further UI or runtime verification is implied.
- **Risks:** HTML safety, media handling, error scenarios, reproducibility and manual acceptance remain unverified; this decision does not authorize production use.
- **Rollback:** Revert this entry and the corresponding owner-decision notes.

## 2026-12-10 — Evaluate ordinary-page AI translation (P2.5.3, partial)

- **Context:** Evaluate `ai_translate` using the existing isolated Gemini PoC and synthetic content.
- **Change:** Enable `ai_translate` 1.4.5 only in the disposable site, configure draft status, editor permission, a preservation prompt and a synthetic allowed host; document findings and add task 2.5.3 to the Phase 2 gate and AC-14 mapping.
- **Verification:** A synthetic page produced an unpublished English translation while its Ukrainian source remained published and unchanged. The default AI URL filter removed a synthetic external link; after explicitly allowing that host, a separate test retained it. Existing translations were rejected for regeneration. Simulated failed fields still resulted in a successful saved draft containing copied source content. Anonymous access was denied. A simple Canvas translation succeeded after enabling the proxy; a later request failed with a Gemini high-demand error.
- **Risks:** Regeneration and partial-failure behavior do not satisfy the proposed workflow without an owner decision. Full HTML, media, timeout, manual UI acceptance, reproducible export and staging remain unverified. The shared AI host allowlist and prompt affect Canvas as well as ordinary pages; `basic_html` does not allow tables or arbitrary classes.
- **Rollback:** Restore the isolated PoC database/configuration or discard it; revert the associated documentation and roadmap changes. No project configuration was exported and no staging or production data changed.

## 2026-12-10 — Close Canvas AI translation PoC (P2.5.2)

- **Context:** The owner reported that all task 2.5.2 scenarios passed, there were no expenses, and requested closure of the entire task.
- **Change:** Mark task 2.5.2 complete and record the owner's acceptance in the roadmap, PoC report and context.
- **Verification:** Owner-reported scenario results and zero expenses; individual evidence and provider billing were not independently reviewed.
- **Risks:** The agent did not verify a hard no-paid-overage control or reproducibility from Git. AI packages and configuration remain outside the repository and have not been deployed to staging or production; Gemini Provider lacks Drupal security advisory coverage.
- **Rollback:** Restore the prior task status and acceptance notes in the documentation.

## 2026-12-10 — Record Canvas AI manual acceptance (P2.5.2, partial)

- **Context:** The owner reported that the isolated Canvas AI `UI_READY` manual acceptance scenario can be considered passed.
- **Change:** Record the reported UI acceptance in the PoC, roadmap and context; keep task 2.5.2 open for its remaining criteria.
- **Verification:** Owner-reported result; individual check results, actual build and role, and supporting evidence were not independently reviewed.
- **Risks:** Actual API spend, prevention of paid overage, negative scenarios and configuration reproducibility remain unverified. The isolated PoC does not establish staging or production acceptance.
- **Rollback:** Revert this entry and the corresponding documentation updates.

## 2026-12-09 — Exercise Gemini translation in isolation (P2.5.2, partial)

- **Context:** The owner prepared an institution-controlled free Gemini API project and supplied the key locally for the approved synthetic-content PoC.
- **Change:** Configure a Drupal Key file provider and Gemini chat in the disposable site; prepare a loopback-only UI and a synthetic non-admin editor for operator acceptance. Relax one-time login access only inside the disposable UI container.
- **Verification:** Gemini model discovery succeeded after the operator corrected the key. Gemini 2.5 Flash-Lite returned HTTP 404 for new users despite appearing in discovery; Gemini 3.1 Flash-Lite translated one synthetic Ukrainian sentence into English while retaining its paragraph tag. A synthetic invalid key produced HTTP 400; no configured provider produced the expected unavailable result. The isolated site home and login returned 200; the synthetic editor had the checked Canvas permissions and zero `administer *` permissions.
- **Risks:** Provider-side spend, quota exhaustion, timeout, draft preservation, UI acceptance and production suitability remain unverified. Provider exceptions may be logged. The PoC key was initially created with inherited ACL entries; the file's ACL was corrected to owner access plus read access for UID 82, and its containing directory restricted traversal. No key value was printed.
- **Rollback:** Stop and discard the disposable PoC, revoke the PoC key in Google and remove its local secret file after use; revert this documentation entry if needed.

## 2026-12-09 — Prepare isolated Gemini translation PoC (P2.5.2, partial)

- **Context:** The owner approved the isolated PoC with synthetic or public non-sensitive text, including the identified provider coverage and unpaid API data-processing risks, and reported an institution-controlled free project is available.
- **Change:** Install Drupal AI 1.5.3, Gemini Provider 1.1.1 and their dependencies in a disposable site copy; prepare an operator-only local key setup. No project dependencies or staging configuration were changed.
- **Verification:** Composer installed 20 packages and reported no advisories. Drupal enabled `ai`, `key`, `gemini_provider` and `canvas_translate_ai` in the isolated database. With no provider configured, the translator reported unavailable and rejected a synthetic request. The temporary wizard passed Bash syntax and ShellCheck with two existing template diagnostics excluded.
- **Risks:** Google project ownership and billing state are owner-reported and still require operator verification. No real API request, provider failure test or UI acceptance has occurred. Gemini Provider has no Drupal security advisory coverage.
- **Rollback:** Discard the temporary PoC container and image after use, revoke any PoC key and remove its local secret file; revert this documentation entry.

## 2026-12-09 — Assess Google AI translation candidate (P2.5.2, partial)

- **Context:** The owner selected Google AI Studio / Gemini API as the sole initial candidate for Canvas AI translation.
- **Change:** Document provider requirements, privacy and security constraints, and a Composer resolution performed on temporary copies.
- **Verification:** Official Google and Drupal sources were reviewed. Composer resolved 20 additional packages on copies with scripts and plugins disabled; audit of the temporary lock reported no advisories.
- **Risks:** Gemini Provider is not covered by Drupal's security advisory policy; unpaid Google API content may be used to improve products and reviewed by humans. University ownership, the zero-cost boundary, actual package installation and runtime integration remain unverified. No new package or API credential was added to the project.
- **Rollback:** Remove the assessment and this entry; retain the owner's candidate decision if still applicable.

## 2026-12-09 — Accept Canvas multilingual workflow (P2.5.1)

- **Context:** The owner reported that the complete manual staging scenario passed and approved Canvas with Canvas Translate for multilingual pages, retaining ordinary pages as fallback.
- **Change:** Close task 2.5.1 and record the editorial decision and fallback in the PoC and context.
- **Verification:** Owner-reported acceptance; the individual results, tested role and supporting evidence were not independently reviewed.
- **Risks:** Canvas Translate remains a beta exception. Production activation requires separate approval; task 2.5.2 remains open.
- **Rollback:** Restore the previous roadmap status and editorial decision in the documentation.

## 2026-12-09 — Record Canvas acceptance and AI provider candidate

- **Context:** The owner reports the full task 2.5.1 manual scenario passed and selected Google AI Studio as the sole initial candidate for task 2.5.2.
- **Change:** Record the reported acceptance and candidate in the PoC, context and roadmap.
- **Verification:** Owner-reported result; individual checks and supporting evidence were not independently reviewed.
- **Risks:** The final editorial choice and Google API eligibility, institutional control, privacy, zero-cost enforcement and integration remain to be confirmed. No provider or module was enabled by this documentation update.
- **Rollback:** Revert this entry and the corresponding documentation updates.

## 2026-12-09 — Deploy Canvas translation candidate to staging (P2.5.1, partial)

- **Context:** The owner authorized all 145 English overrides on staging and selected the repository Basic HTML settings over the differing staging settings.
- **Change:** Deploy the `canvas251-20261209` PHP and Nginx images to the staging `drupal` stack and import the candidate configuration. The operator supplied a persistent-file backup; a pre-release database dump was created during maintenance.
- **Verification:** The file archive was readable and the database dump passed `gzip -t`. PHP and Nginx image digests are `sha256:873728cb331a0d85ac8cf9da5043af1c8c0970cfdac63865ddf2c3d4193aa6c8` and `sha256:59c8a4971cc772655563d26d32450cbb306cdf49c4d2c6e745419dcf5d8aee77` respectively. `drush deploy` succeeded; after reviewing and reimporting the English `user.mail` trailing newline altered by locale, configuration status was clean. All four services were 1/1 healthy, home and login returned HTTP 200, Canvas Translate was enabled, all five Canvas source fields were translatable and 145 English overrides were present.
- **Risks:** Nginx initially failed with `host not found in upstream "php"` while PHP was starting, leaving its update paused; a forced new task converged after PHP became healthy. Manual operator acceptance and the owner editorial decision are pending. Neither backup has been restore-tested.
- **Rollback:** Review content compatibility and restore the previous image pair and, if needed, the database and persistent files from the pre-release backups; image rollback alone does not reverse the import.

## 2026-12-09 — Export Canvas translation candidate (P2.5.1, partial)

- **Context:** The owner accepted all 145 Drupal-generated English configuration overrides and authorized staging deployment. The owner also selected restoring repository Basic HTML settings over the two differing staging settings.
- **Change:** Export Canvas Translate, multilingual page, editor permission and language switcher configuration through Drush, including English overrides. Add a final newline to the English cancellation email body through Drupal's configuration API so its YAML passes the repository lint rule.
- **Verification:** An isolated import of the candidate returned clean configuration status; recursive comparison confirmed the export matches the temporary candidate apart from `.gitkeep`. Yamllint and Gitleaks passed. The PHP and Nginx images tagged `canvas251-20261209` were built and pushed. Manual UI acceptance is pending.
- **Risks:** The broader Basic HTML media type and view mode settings currently on staging will be replaced by the repository's settings when the candidate is imported. Deployment was stopped before maintenance because a verified persistent-file backup was not available and the private directory was not readable by the agent. Staging deployment has not yet been performed; no production deployment is authorized.
- **Rollback:** Restore compatible prior images and database from the reviewed pre-release backup when necessary; do not assume image rollback alone undoes a configuration import.

## 2026-12-09 — Investigate Canvas translation configuration (P2.5.1, partial)

- **Context:** Continue the Canvas Translate and multilingual pages task and investigate the 145 generated configuration objects.
- **Change:** Add validation and a storage guard for aliases that shadow Canvas routes; document the configuration comparison and isolated candidate.
- **Verification:** A control export before and after module enablement found 145 English overrides added and one default configuration changed; the latter enabled the module. On a second isolated database, installation from the complete candidate followed by configuration import produced a clean status. The alias kernel test passed with 14 assertions and upstream deprecations; targeted PHPCS and PHPStan passed. A read-only staging alias count was zero.
- **Risks:** The 145 locale overrides include unrelated configuration, including unused email templates; their inclusion is undecided. The candidate remains outside `config/sync`. Actual UI translation, editor access and staging deployment remain unverified; the owner must decide the editorial workflow.
- **Rollback:** Revert the alias guard, its test and this documentation entry. No live aliases were altered.

## 2026-12-09 — Prepare Canvas translation acceptance (P2.5.1, partial)

- **Context:** The owner approved the Canvas Translate beta exception and assigned manual UI acceptance to the operator.
- **Change:** Add an operator checklist and connect task 2.5.1 to the Phase 2 gate and AC-14 dependencies.
- **Verification:** Reviewed the installed module's declared dependencies and setup instructions. After Docker access was granted, an isolated site was installed and a preliminary configuration was exported to a temporary directory; `composer audit --locked` reported no advisories. No configuration was copied into the repository.
- **Risks:** Canvas Translate, fallback, permissions and alias protection remain unimplemented in the repository; acceptance and the owner decision remain pending. The module requires translatable Canvas base fields to avoid overwriting source content. The preliminary export and its reproduction have not been reviewed or verified.
- **Rollback:** Revert this entry and the associated checklist and roadmap dependency updates.

## 2026-12-08 — Evaluate Canvas multilingual editing (P2.5)

- **Context:** Evaluate Canvas, translations and non-administrator editing for roadmap R6.
- **Change:** Document the PoC and choose ordinary Drupal pages as a temporary multilingual fallback; record the missing fallback configuration and the `/canvas` alias collision for follow-up.
- **Verification:** On isolated MariaDB and a local browser, a temporary non-admin role created, edited and published Canvas pages; an administrator translated a Canvas title in Drupal. API-written component translations rendered in both languages with correct `hreflang`, canonical URLs and a temporary language switcher. A temporary ordinary page rendered Ukrainian and English body text with matching alternates and canonicals. The `/canvas` alias collision was reproduced, removed in isolation and recreated; staging had no exact matching alias during a read-only query.
- **Risks:** Component translations were injected through API, not created in Canvas UI; the fallback content type, switcher and permissions are not in the repository export. A temporary local-only authentication modification was used for the synthetic editor login; Entra and staging editorial acceptance remain unverified. Canvas Translate beta remains disabled.
- **Rollback:** Remove the PoC report and restore the previous roadmap and context entries.

## 2026-12-08 — Add local development fixtures (P2.4)

- **Context:** Provide repeatable dev-only news, media and editorial-role examples after tasks 2.2 and 2.3.
- **Change:** Add a guarded Drush seed script with stable UUIDs and a read-only local Compose mount; document setup, synthetic hosts, accounts and recovery after an interrupted run.
- **Verification:** On an isolated MariaDB installation and separate Compose project, reruns retained 10 news, 2 image, 1 document, 2 cloud media and both role accounts; publication statuses were checked. Missing dev guard and missing hostname failed before writes. PHPCS and targeted PHPStan passed. PHP and Nginx production targets built without the script; the project Compose configuration contains the read-only mount and guard.
- **Risks:** The main local Compose project was not started. Fixture users have random passwords and share URLs are synthetic. OIDC's calculated display-name field cannot be validated for a user before its first save, so the script validates the relevant user fields individually.
- **Rollback:** Remove fixture entities and files only after verifying their UUIDs and confirming that their content is disposable; revert the script, local Compose mount and documentation.

## 2026-12-08 — Accept task 2.3 on staging

- **Context:** The owner reported successful completion of all manual acceptance checks for task 2.3 on staging.
- **Change:** Mark task 2.3 complete and record the owner's acceptance in the context and roadmap.
- **Verification:** Owner-reported acceptance; the individual checks were not independently repeated in this documentation update.
- **Risks:** The stable `/doc/{mid}` route remains task 3.2.
- **Rollback:** Restore the previous task status and context entry.

## 2026-12-08 — Document staging stack redeployment

- **Context:** The owner needs runnable staging redeployment commands for the CKEditor correction.
- **Change:** Add a manual procedure covering release images, existing Swarm configuration and secrets, maintenance, cron, pre-release database dump, deployment, configuration review and health checks, with stop and recovery boundaries.
- **Verification:** Checked all ten Bash blocks with `bash -n`, rendered the stack with the current staging network and secret names plus placeholder image references, and confirmed the MariaDB image has `mariadb-dump` and the backup secret is readable. No service state was changed.
- **Risks:** The manual sequence, maintenance response, backup and rollback have not been rehearsed as a complete deployment; restore compatibility and interactive CKEditor acceptance remain to be verified.
- **Rollback:** Remove the staging redeployment section and this entry.

## 2026-12-08 — Fix Basic HTML Media Library toolbar (P2.3 partial)

- **Context:** Staging acceptance found the Media Library button missing and the Basic HTML form rejected the invalid `drupalInsertMedia` toolbar item.
- **Change:** Use Core's `drupalMedia` item, configure `media_media` with view mode override disabled and export Drupal's normalized Basic HTML restrictions and allowed media type through Drush.
- **Verification:** Core `CKEditor5::validatePair` initially reported three violations (invalid toolbar item, missing media plugin settings and unsupported `data-view-mode`); after correction it reported zero. A kernel regression test failed before the fix and passed afterward (1 test, 6 assertions). In an isolated site, cache rebuild succeeded, Basic HTML settings saved in a browser, config status was clean after export, and the news editor displayed the Media button and opened the cloud document dialog. PHPCS passed.
- **Risks:** The fix has not been deployed to staging or production; task 2.3 remains open for owner acceptance. The `/doc/{mid}` redirect remains task 3.2.
- **Rollback:** Restore the previous two exported configuration files and remove the regression test; the previous toolbar configuration fails CKEditor validation.

## 2026-12-08 — Deploy cloud document configuration to staging (P2.3 partial)

- **Context:** The owner deployed the prepared task 2.3 images and imported Drupal configuration to staging.
- **Change:** Record the observed staging state and retain the interactive editor acceptance gate.
- **Verification:** PHP and cron use image digest `sha256:1ac4809cb75bd6dd6c36b7443652c5a16d5500b76cfe10f071db5fbd11f3adec`; Nginx uses `sha256:b04b73c9fcdace9ff993a8e901e5259a0730a307c5fbe10a07c4b27504b143e9`. All four services were 1/1 healthy; `config:status` was clean, `cloud_document` used source `link` and `field_share_url`, PHP and cron had the expected OpenCloud host, and home and login returned HTTPS 200.
- **Risks:** Interactive Media Library insertion and editing have not been verified; the stable `/doc/{mid}` route remains task 3.2. Do not remove existing media when rolling back configuration.
- **Rollback:** The operator must review compatibility of existing content and configuration before restoring previous images and database/configuration from an appropriate backup.

## 2026-12-07 — Consolidate news roles and preserve aliases (P2.2)

- **Context:** Follow up the task 2.2 audit. The owner merged the identical editor and moderator roles and selected stable existing aliases on title changes.
- **Change:** Grant `news_editor` permission to delete any news, remove `news_moderator` and its actions, and set Pathauto `update_action: 0` for enabled node types. Document pre-import role assignment transfer and the later passive-redirect verification gate.
- **Verification:** Before the change, an isolated kernel test confirmed `update_action: 2` replaced the old alias. After the change, kernel tests passed (2 tests, 68 assertions), including unpublished status after reload, unique duplicate-title aliases and a stable alias after a title change. An isolated Drupal site independently confirmed the stable alias and tested transfer of a synthetic moderator before importing the role removal. PHPCS, PHPStan, Yamllint and Gitleaks passed; isolated `config:status` was clean.
- **Risks:** Existing moderator assignments must be transferred before importing the role removal; affected users then receive the editor's news deletion permission. Manual alias changes or news deletion can invalidate passive 301 targets. Staging and production were not changed; the Pathauto setting applies to all enabled node bundles.
- **Rollback:** Revert the exported configuration, tests and documentation; review user-role assignments before any future deployed rollback.

## 2026-12-07 — Configure OpenCloud document media (P2.3)

- **Context:** Prepare cloud document editing and prevent unsafe OpenCloud share URLs.
- **Change:** Add security-covered `media_entity_link` 2.0.7, exported media and editor configuration, editor permissions, a shared URL policy and field constraint with a presave guard. Pass `OPENCLOUD_HOST` to PHP and cron and document the fail-closed configuration.
- **Verification:** Unit and isolated MariaDB kernel tests passed (2 tests, 23 assertions); invalid entity saves were rejected. Export was produced by Drush and installed into a second empty database; upgrade from the preceding exported configuration was rehearsed on a third database. Both required reimport after translations and then had clean config status. CKEditor plugin, media filter and role configuration were checked programmatically. Composer audit, composer lint, composer stan and the PHP image build passed.
- **Risks:** Interactive CKEditor insertion and staging deployment remain unverified. The media display shows the name until task 3.2 implements the stable redirect. A missing or wrong host rejects all saves.
- **Rollback:** Restore the previous code, dependency lock, configuration and environment manifest together; preserve existing media and database data and assess config removal before importing an older revision.

## 2026-12-07 — Configure news, categories and aliases (P2.2)

- **Context:** Provide a Ukrainian news content type and public listing using existing media bundles and approved Pathauto dependencies.
- **Change:** Configure news fields and displays, category vocabulary, 25 MB image/document limits, editorial permissions, published-news view and dated transliterated Pathauto pattern. Export configuration with Drush; add a kernel test for published news and aliases.
- **Verification:** Kernel tests for news aliases and role permissions passed (2 tests, 68 assertions); PHPCS, PHPStan, Yamllint and Gitleaks passed. On an isolated site `/news` and the news alias returned HTTP 200, unpublished content was absent from the listing, the editor form contained all fields and Media Library buttons, and Basic HTML filtered a synthetic script. Drupal's field-derived size validator accepted synthetic 24 MiB file metadata and rejected 26 MiB for both media types. The export imported into a second empty database; after reimport following translation installation, config status was clean and no entity definition updates remained.
- **Risks:** Actual browser-based media upload and PHP/web-server enforcement of an oversized transfer were not exercised. Staging and production were not changed. Local installation still reports upstream translation warnings, and the Pathauto setting is limited to nodes.
- **Rollback:** Revert the exported configuration and kernel test; review existing news and media data before any configuration removal in a deployed environment.

## 2026-12-07 — Verify registration and emergency access (P2.1)

- **Context:** Follow up the independent audit of task 2.1 without changing staging or production.
- **Change:** Update the context date and record isolated verification of registration and uid-1 access.
- **Verification:** A disposable Drupal installation from the exported configuration reported `user.settings:register = admin_only` and an active uid 1. Anonymous HTTP `/user/register` returned 302 to `/user/login`, consistent with the owner-accepted OIDC behavior. A generated `drush uli` link established an authenticated uid-1 HTTP session; the link and cookie were not included in output or retained.
- **Risks:** The 302 response remains an owner-accepted deviation from the original 403/404 acceptance criterion. These checks used isolated data and do not establish the current runtime state of staging or production.
- **Rollback:** Revert this entry and the context date; no configuration or live data changes are involved.

## 2026-12-07 — Configure editorial roles and languages (P2.1)

- **Context:** Configure the existing `university_site` module, editorial roles and bilingual content without changing staging.
- **Change:** Enable English and content translation for Canvas pages and menu links; add three news roles with Basic HTML access, and remove `administer url aliases` from the existing content editor. Export configuration with Drush. Add a kernel test for all four editorial roles.
- **Verification:** The role test first failed for the missing roles and existing administrative permission, then passed with 28 assertions. PHPCS and PHPStan passed. An isolated installation reproduced the export on a second empty database; after importing configuration following translation installation, config status was clean and no entity definition updates remained. Gitleaks found no leaks in the export.
- **Risks:** The owner accepted `/user/register` returning 302 to the login page under the existing OIDC 403 redirect policy instead of 403/404. News content permissions await task 2.2; Canvas editing and multilingual behavior await 2.5. The changes have not been deployed to staging. The isolated installer reported two rejected upstream Ukrainian translation strings and missing translation files.
- **Rollback:** Revert the task's exported configuration and test; apply configuration changes only through an approved deployment, preserving existing site data.

## 2026-12-04 — Complete Phase 1 Quality Gate

- **Context:** The owner approved updating staging images with the exported operator configuration.
- **Change:** Update staging PHP, cron and Nginx to images built and published by the owner from commit `569cf758a97f043055c2cede0d67527f530c4e3a`, preserving the mounted Nginx logging config and existing data.
- **Verification:** All 292 sync YAML files in the PHP image matched the repository. New PHP, cron and Nginx tasks became healthy; all four services reported 1/1, HTTPS home and login returned 200, and `drush config:status` reported no differences. All five pre-commit hooks passed with the new Canvas export tracked. Existing clean-install and Compose timing evidence was not repeated.
- **Risks:** OIDC evidence limits and the exposed client secret remain owner-accepted; historical Nginx logs contain authorization codes. Reconcile Traefik ingress in its deployment configuration and measure full staging readiness in task 5.9.
- **Rollback:** Review the operator configuration and image pairing before any rollback; retain staging data and secrets. The previous image contains an older sync export.

## 2026-12-04 — Reconcile Phase 1 gate checks

- **Context:** The owner identified the staging configuration differences as administrator changes and requested a minimal completion of the Phase 1 checks without rebuilding production images.
- **Change:** Export staging configuration with Drush, copy the two changed exports into sync, exempt only exported YAML from Yamllint line length, and run Hadolint and PHPCS pre-commit hooks in existing Docker images. Document the development image and the remaining staging gate.
- **Verification:** All five pre-commit hooks passed; Yamllint checks confirmed long exported lines are allowed while trailing whitespace and long lines elsewhere are rejected. All 292 repository sync YAML files matched the Drush export byte-for-byte; Drupal StorageComparer reported no differences between that export and the active database. Gitleaks found no leaks in sync, and the two exported files did not contain the local environment values or mounted PHP secret values checked.
- **Risks:** The running immutable staging PHP image still contains the previous sync directory, so its ordinary `drush config:status` remains different. The Phase 1 gate remains pending until a separately approved image update and a clean live status. The owner retains the existing OIDC risk acceptance; no staging service was restarted.
- **Rollback:** Revert the hook and documentation changes; restore the previous exported files only after reviewing the operator's Drupal changes. Preserve live configuration and secrets.

## 2026-12-04 — Audit Phase 1 gate and staging configs

- **Context:** The owner accepted task 1.8 and requested a final Phase 1 audit before Phase 2.
- **Change:** Align OIDC selection and staging status across the specification and PoC report; record gate findings and future task handoffs. Create the missing staging settings Swarm config for the current shared revision without changing running services.
- **Verification:** Both configs for revision `727957288c94d49d` match their source files; PHP and cron still use an older settings config with identical contents. Staging reports four services 1/1 and HTTPS 200. Git history Gitleaks scan found no leaks with the existing synthetic fixture exception. `pre-commit --all-files` failed: Yamllint reported line lengths in exported YAML; host `hadolint` and `php` were unavailable. `drush config:status` reported `canvas.js_component.fef` only in the database and `gin.settings` different.
- **Risks:** The Phase 1 Quality Gate is not fully met; configuration differences must be understood before reconciliation, and the full pre-commit run remains unresolved. Owner-accepted OIDC evidence limitations, exposed credentials, historical log entries and operational follow-ups are mapped to future tasks in the roadmap.
- **Rollback:** Remove the added documentation and, if no longer referenced, the new settings Swarm config; preserve existing services, data and secrets.

## 2026-12-04 — Accept staging OIDC PoC (P1.8)

- **Context:** The owner accepted the staging PoC and the available tenant isolation evidence without an organizational cross-tenant account test.
- **Change:** Select `oidc 2.3.3` with the project Entra Realm, record staging migration and acceptance, and update the Nginx access log to omit query strings.
- **Verification:** The owner reported successful first and repeat Entra logins and uid-1 access; a verified token session contained 11 groups. Entra rejected an external personal account and the mapping count remained one. Composer audit reported no advisories; Nginx syntax passed and a staging request logged its path without its query. All four staging services reported 1/1.
- **Risks:** A foreign organizational tenant and guest account were not tested; secret-log scans were targeted, and historical Nginx logs contain authorization codes. The owner accepted continued use of the exposed client secret. Traefik's network attachment needs reconciliation with its deployment configuration. Production activation requires separate approval.
- **Rollback:** Revert documentation and Nginx template changes; reconcile the staging service configuration through an approved deployment. Preserve staging data and secrets.

## 2026-12-04 — Unify environment deployment names

- **Context:** The owner specified that staging and production use identical stack, network, secret and variable names, manifests, scripts and configuration, with only environment values and data differing.
- **Change:** Use the shared `drupal` stack and generic environment variables, router and config names; move OIDC environment/secret references into the common stack and remove the staging-only override. The PoC flag now has the same behavior in every environment and remains disabled unless explicitly set to `1`. Align the specification, roadmap and runbooks while recording the existing live staging names separately.
- **Verification:** Render the same stack with two synthetic environment-value sets and compare the resulting structures after normalizing those values; confirm existing database secrets and the Entra secret remain mounted. Validate Compose, Yamllint, PHP syntax and `git diff --check`; PHPUnit reports 43 cases and 211 assertions with the existing `sop/jwx` deprecation. No live deployment was performed.
- **Risks:** Existing staging still runs as `drupal-stg` on `drupal-stg-ingress`; deploying a second `drupal` stack against the same MariaDB bind mount could corrupt data. Migration requires separate approval, verified rollback and coordinated Traefik network changes. Identical resource names require separate Swarm clusters. Setting `DRUPAL_OIDC_POC=1` also enables validated callbacks in production; leave it unset there until explicitly approved. The common stack requires an external Entra secret name even when the PoC flag is off.
- **Rollback:** Revert these repository changes. Any future migration of live Swarm resources requires its own reviewed rollback; do not remove live data or secrets.

## 2026-12-04 — Prepare controlled OIDC staging PoC (P1.8 partial)

- **Context:** Complete the approved local signed-token PoC and prepare staging for review without changing it.
- **Change:** Use `client_secret_post`; supply tenant and client ID through runtime settings, disable email synchronization and automatic linking, and allow the validated Realm callback only with an explicit local/staging PoC flag. Export module configuration through Drush; permit a null or empty `client_secret` key in the roadmap acceptance criterion. Allow Drupal's empty-map YAML formatting in Yamllint. Add a staging override and review plan.
- **Verification:** In isolated Drupal/MariaDB, a temporary harness exercised the actual Realm, signed synthetic JWT, callback controller and authmap: JIT, repeated login, verified groups, email collision and uid-1 mapping checks passed; uid-1 `drush uli` worked and uid-2 reset was denied. The synthetic secret was readable as uid 82 with mode 0400. The configuration was exported by Drush, including two user displays added by OIDC; another clean database installed that final export with clean `config:status`. The export contained neither the synthetic tenant nor secret value. PHPUnit unit suite reported 43 cases and 211 assertions with the existing `sop/jwx` deprecation; the MariaDB kernel test passed with 8 assertions. PHPCS, PHPStan, targeted Yamllint, Composer validation/audit, Gitleaks history and change scan, Compose builds and synthetic merged-stack validation passed; Composer warned about the exact OIDC version pin.
- **Risks:** The endpoint was simulated and the callback controller called directly; real Entra, browser callback, groups verification on staging and a full staging rollback remain unverified. The full local integration harness was temporary. The exported configuration enables site-wide guards; staging and production were not changed. The PoC flag must remain unset in production.
- **Rollback:** Revert the settings, Compose, Drush-exported configuration, Realm and tests, staging draft and documentation; preserve existing data and secrets.

## 2026-12-04 — Guard external identity mappings (P1.8 partial)

- **Context:** Continue the development-only OIDC PoC with the callback still fail-closed.
- **Change:** Reject resolving or creating external uid-1 authmap entries, reject direct external uid-1 login finalization and OIDC linking of existing accounts, and restrict OIDC login/callback routes to the Entra realm. Add unit and MariaDB-backed Drupal kernel coverage.
- **Verification:** PHPUnit unit suite reports 42 cases and 199 assertions with the existing `sop/jwx` deprecation; the MariaDB kernel test passes with 8 assertions. PHPCS, targeted PHPStan and Yamllint pass. Real externalauth rejects uid-1 mappings and preserves ordinary registration and lookup. The real OIDC controller with a synthetic token source exercised JIT, repeat lookup and an email collision without linking the existing account. Browser login accepted uid 1 and rejected uid 2 after clearing an empty discovery cache.
- **Risks:** The synthetic controller experiment bypasses the Realm and is not a signed-token or Entra test. The contrib login subscriber produced duplicate email values after the collision; the intended safe policy remains unresolved. Verified-group provenance, tenant configuration, other authentication providers, callback/session edge cases and the root cause of the empty discovery cache remain unverified. Module activation changes site-wide authentication; do not deploy or enable it on staging.
- **Rollback:** Revert the guards, routes, tests and documentation; rebuild caches only in the affected development environment.

## 2026-12-03 — Guard local password and one-time login (P1.8 partial)

- **Context:** Protect the emergency account while the development-only OIDC callback remains fail-closed.
- **Change:** Decorate `user.auth` to permit password authentication only for uid 1; restrict `user.reset.login` to uid 1. Enabling the module activates these restrictions site-wide.
- **Verification:** PHPUnit reports 34 cases and 172 assertions with the existing `sop/jwx` deprecation; PHPCS and targeted PHPStan pass. In disposable Drupal/MariaDB, JSON login accepted the uid-1 password and rejected uid 2; `drush uli` authenticated uid 1, while uid 2 remained anonymous. The HTML form was not verified: the test installation had an empty display-variant cache after rebuild and the login page lacked its form after clearing that cache.
- **Risks:** Other authentication providers, existing uid-1 authmap mappings, complete callback/JIT integration, and browser form behavior remain unverified. These restrictions affect all local users when the module is enabled. Do not deploy or enable it on staging.
- **Rollback:** Revert the guard services, route subscriber, tests and documentation; rebuild Drupal caches in the affected development environment.

## 2026-12-03 — Exercise OIDC callback concurrency on MariaDB (P1.8 partial)

- **Context:** Continue the local PoC with an isolated Drupal installation, MariaDB and synthetic credentials.
- **Change:** Reject a client-secret file containing only whitespace; preserve nonempty secret bytes.
- **Verification:** Two HTTP workers read the same real Drupal session and invoked the Realm concurrently with MariaDB lock and key-value services: one synthetic token exchange occurred and the other callback was rejected. A deliberately expired lock was reclaimed. Stopping disposable MariaDB after a session read rejected the callback before exchange; an earlier attempt timed out at the test barrier. Missing, empty and whitespace-only secret files were rejected before exchange after the fix; whitespace had reached the synthetic endpoint before it.
- **Risks:** This temporary experiment uses a synthetic token endpoint and is not a retained automated regression test. It does not prove controller/authmap behavior, all backend failure cases, or production file permissions. Keep the callback fail-closed.
- **Rollback:** Revert the whitespace check and this documentation.

## 2026-12-03 — Guard OIDC subject and Realm secret (P1.8 partial)

- **Context:** Continue the local PoC while the callback remains fail-closed.
- **Change:** Reject a configured identity claim other than `sub` and require the token identity to match the verified subject. Remove the Realm form's secret input and clear its secret on submission and in configuration returned for storage.
- **Verification:** Synthetic tests first exposed acceptance of an alternative identity claim and storage of a submitted secret. PHPUnit reports 32 cases and 159 assertions with the existing `sop/jwx` deprecation; PHPCS and targeted PHPStan pass. On disposable MariaDB, save a Realm containing a synthetic secret through the Realm manager and run `drush config:export`; the Realm YAML exists and the synthetic secret is absent from the export.
- **Risks:** Existing active configuration is not cleaned by merely loading this Realm. Other secret sources, client-secret permissions, account integration, MariaDB concurrency and login/reset safeguards remain unverified. Do not enable the Realm.
- **Rollback:** Revert the subject and configuration changes, their tests and associated documentation.

## 2026-12-03 — Restrict OIDC discovery and endpoints (P1.8 partial)

- **Context:** Continue the local security PoC before enabling any callback.
- **Change:** Restrict Discovery, authorization, token and JWKS URLs to tenant-specific Microsoft public-cloud paths.
- **Verification:** Synthetic negative tests cover untrusted URLs; before the checks, Discovery, token and JWKS requests reached the HTTP client. The contrib JSON client disables redirects. PHPUnit reports 30 cases with the existing `sop/jwx` deprecation; PHPCS and targeted PHPStan pass.
- **Risks:** Real Entra metadata and custom signing key configurations remain unverified. MariaDB concurrency, subject enforcement, config export, account integration and guards remain incomplete. Do not enable the Realm.
- **Rollback:** Revert the endpoint restrictions, their tests and this documentation.

## 2026-12-03 — Check OIDC token issue time (P1.8 partial)

- **Context:** Continue the development-only OIDC PoC with signed synthetic tokens.
- **Change:** Require an integer `iat` no later than the current time; add cases for missing and future `iat` and future `nbf`.
- **Verification:** Observe the future `iat` reaching the fail-closed gate before the change; afterward PHPUnit reports 26 cases and 144 assertions, with the existing `sop/jwx` deprecation. PHPCS passes. The inherited validator rejects future `nbf`.
- **Risks:** Clock skew and real Entra tokens are unverified. Endpoint trust, MariaDB concurrency, identity integration, secret-free export, and login/reset safeguards remain incomplete; do not enable the Realm.
- **Rollback:** Revert this issue-time validation, its tests, and the associated documentation.

## 2026-12-03 — Extend OIDC token and replay checks (P1.8 partial)

- **Context:** Continue the development-only PoC with synthetic signed tokens and investigation of simultaneous callbacks.
- **Change:** Add RS256, expiration, tenant, subject, authorized-party and groups validation, disable refresh, and guard transaction consumption with a Drupal lock and expiring marker. Keep the callback fail-closed.
- **Verification:** Synthetic JWT tests check exact failure reasons and positive validation controls; a two-snapshot unit test reproduces the former duplicate exchange and passes with a mocked shared marker. PHPUnit reports 23 cases and 125 assertions with one PHP 8.5 `sop/jwx` deprecation; PHPCS and targeted PHPStan pass. Upstream 0.11.1, 0.12.0 and master still contain the deprecated parameter declaration.
- **Risks:** The positive control ends at the deliberate rejection gate. Real MariaDB-backed parallel callbacks, verified-groups consumption, callback/authmap integration and account guards remain unverified. The PHP 8.5 deprecation remains unresolved. Do not deploy or enable the Realm.
- **Rollback:** Revert the Realm and test changes and associated documentation; preserve existing staging and secrets.

## 2026-12-03 — Exercise OIDC transaction lifecycle (P1.8 partial)

- **Context:** Continue the approved development PoC without deploying to staging.
- **Change:** Bind one login transaction to session state, expire and consume it, send the stored PKCE verifier, read the client secret from its file, disable UserInfo, and compare a validated token's nonce. Continue to reject all callbacks after nonce verification.
- **Verification:** Ten plugin-interface unit cases with 53 assertions cover older versus newer state, verifier/challenge matching, transaction expiry, replay after failed token exchange, and synthetic RSA tokens with invalid signature, nonce, issuer, audience or expiration. PHPCS and targeted PHPStan pass. PHPUnit reports one PHP 8.5 deprecation from `sop/jwx` 0.11.1.
- **Risks:** Full token validation, required claims, tenant, groups, callback/authmap integration and account guards remain incomplete. The passing unit tests do not establish staging behavior or production readiness; do not enable the Realm.
- **Rollback:** Revert the transaction, tests and associated documentation; preserve the existing staging environment and secrets.

## 2026-12-03 — Extend OIDC authorization request tests (P1.8 partial)

- **Context:** Continue the approved development PoC with test-first checks of the Realm public interface.
- **Change:** Generate session-bound nonce and PKCE S256 challenge for authorization requests, enforce the three requested scopes, and reject a missing session. Keep the callback fail-closed.
- **Verification:** Record failing tests for a missing nonce, missing-session error and duplicated `openid` scope before addressing them; three unit tests with 12 assertions, PHP syntax, PHPCS and targeted PHPStan pass in the development image. PHPStan identified a Drupal dependency-serialization issue, which was corrected before the successful rerun.
- **Risks:** The callback rejects all requests; nonce and verifier exchange, replay protection, ID-token validation, groups, authmap integration, account guards and secret handling remain unimplemented and unverified. Do not deploy or enable this as a login provider.
- **Rollback:** Revert the Realm and unit-test changes and associated documentation; preserve data and staging.

## 2026-12-03 — Start OIDC development PoC (P1.8 partial)

- **Context:** The owner approved an isolated development PoC with the existing group-based specification and callback integration tests.
- **Change:** Lock `oidc 2.3.3` and its dependencies, add PHP GMP to the image build, and add a fail-closed Realm stub and initial unit test. The stub rejects every callback and is not a working authentication provider.
- **Verification:** Build the PHP development image, run Composer platform requirement and security advisory checks, and run the initial unit test. The initial red result was class-not-found, not an observed behavioral failure; the stub then passed that single rejection test.
- **Risks:** Required nonce, PKCE, token validation, groups provenance, externalauth/authmap integration, local account safeguards and secret handling are not implemented or verified. No staging deployment or production selection has occurred.
- **Rollback:** Revert the PoC dependency, Dockerfile, module, test and documentation changes; preserve staging and user data.

## 2026-12-03 — Record role assignment direction

- **Context:** The owner chose to retain the approved role assignment specification while evaluating OIDC implementation complexity.
- **Change:** Record manual role management as a fallback for separate consideration if group-based assignment proves excessively complex.
- **Verification:** Check the PoC handoff against the owner's direction; the specification and roadmap remain authoritative.
- **Risks:** The OIDC authentication and group assignment implementation is still unverified; no fallback decision has been made.
- **Rollback:** Remove the owner direction from the PoC report and this entry.

## 2026-12-03 — Reassess OIDC with proposed manual roles

- **Context:** Evaluate a proposed switch from Entra group synchronization to manual Drupal role administration while retaining secure single-tenant authentication.
- **Change:** Record which group features would be removed and which identity and local access controls remain in the OIDC PoC report; leave the authoritative specification and roadmap unchanged pending adoption.
- **Verification:** Review the `oidc 2.3.3` registration, UserInfo, local-login and reset-route source and published module status. No code or running service was changed.
- **Risks:** The ready modules assessed still do not establish all identity checks. Runtime authentication, emergency access and account lifecycle behavior remain unverified.
- **Rollback:** Remove the reassessment and this entry.

## 2026-12-03 — Research OIDC realm and fallback candidates

- **Context:** Investigate the task 1.8 OIDC blocker without changing live staging.
- **Change:** Extend the PoC report with upstream issue and merge request search, the `oidc` realm extension seam, `sop/jwx` claim validation, emergency login and reset-route analysis, and the third candidate `oauth_login_oauth2 3.1.1`.
- **Verification:** Inspect exact release source, local Drush and Drupal user routes, dependency source and public upstream metadata. Compare design options and record unverified runtime behavior.
- **Risks:** The proposed realm and independent access guards are not implemented or tested; nonce, PKCE, uid-1 isolation and reset behavior remain unverified on a running site. No module is selected; task 1.8 remains open.
- **Rollback:** Revert the report additions, this entry and the related context update.

## 2026-12-03 — Audit OIDC candidates and plan network bootstrap (P1.8 partial)

- **Context:** The owner provided a test Entra application and confirmed both requested callback URLs were registered; security advisories supersede older candidate versions.
- **Change:** Document the inspected release behavior, security blockers and pending runtime tests in `docs/poc/oidc.md`; update R2 and candidate versions, and specify automatic ingress overlay bootstrap in phase 5.
- **Verification:** Inspect exact `oidc 2.3.3` and `openid_connect 1.7` release source and advisory notes. Composer resolution for 1.7 succeeded; 2.3.3 requires missing GMP, with an ignore-GMP diagnostic resolving eight packages. Both resolutions and a separate audit of the current lockfile reported no advisories. The live staging overlay remains `drupal-stg-ingress`, while the edited stack default is `drupal-net`.
- **Risks:** Neither generic flow meets the nonce requirement; 1.7 also decodes the ID token without signature validation. OIDC runtime, emergency login, config export and full phase 1 quality gate remain unverified. No candidate was selected or installed. Switching ingress names requires coordinated Traefik connectivity.
- **Rollback:** Revert the report and associated specification, roadmap and context changes; preserve user edits and staging state.

## 2026-12-03 — Close staging bring-up with deferred timing evidence

- **Context:** The owner accepted responsibility for disk capacity and requested closure of task 1.7.
- **Change:** Close 1.7 and require per-service deployment timing and recorded AC-01 evidence during the staging drill in 5.9.
- **Verification:** Cross-check the decision against the staging audit and the existing 5.9 acceptance criterion; no services or data were changed.
- **Risks:** The initial full-stack deployment timing was not recorded, and disk sufficiency was not measured against an actual D7 dump. The later drill cannot establish the initial deployment time.
- **Rollback:** Reopen 1.7 and revert the associated roadmap and context updates and this entry.

## 2026-12-03 — Audit staging acceptance (P1.7, partial)

- **Context:** Audit the staging acceptance criteria and global DoD without restarting services or changing data.
- **Change:** Document staging stack variable names in `.env.example` and record the outstanding acceptance evidence.
- **Verification:** All four current tasks were 1/1 healthy with successful recent healthchecks; HTTPS returned 200 with an absolute HTTPS URL, config status was clean, and MariaDB and PHP exposed no published ports. `/srv/drupal` had 363435380736 bytes available. Yamllint on the stack, Hadolint on the Dockerfile and Gitleaks on Git history passed. Cloudflare settings were confirmed by the owner. Earlier evidence records cron task creation to running in 74 seconds, not the initial full-stack deployment timing. The user expects the initial D7 sample to contain only a few news items.
- **Risks:** The initial deployment-to-healthy time for all services is not established; the D7 sample dump size and required margin are unknown, so disk sufficiency cannot yet be established. The full working-tree Gitleaks scan was interrupted; task 1.7 remains open.
- **Rollback:** Revert this entry, the associated context update and variable names in `.env.example`.

## 2026-12-03 — Deploy Coffee security update and PHP assertions

- **Context:** Coffee 2.0.1 is affected by SA-CONTRIB-2026-357; staging enabled PHP assertions.
- **Change:** Update the lockfile to Coffee 2.0.2, build and publish matching images, and update staging PHP and cron to `ghcr.io/mzhk-repo/drupal-php@sha256:6d99cea0fde6bac416be2d7ad375d99899576102d6b3f55ff742d1f1731be6a6` and Nginx to `ghcr.io/mzhk-repo/drupal-nginx@sha256:72c87e17abee911f8f7b63da5cafb36704b9b4cd37514d28b20f7d4f2f2a7094`.
- **Verification:** Composer resolved one package update and reported no advisories. Both images built; staging reports Coffee 2.0.2 enabled and `zend.assertions=-1` in CLI, FPM configuration and cron. `drush deploy` succeeded without the Canvas assertion warning, with no pending database updates or config imports; config status was clean. All four services reached 1/1 healthy and HTTPS returned 200.
- **Risks:** This does not establish full security or functional acceptance. Image rollback does not reverse database changes; this deployment reported no pending updates.
- **Rollback:** Restore PHP and cron image digest `sha256:6d1dce07caba4277b038eb3368f79a1fb51ad801d8c2cd6e2fa375eb66b2beb3` and Nginx digest `sha256:07ac748e7ae99cf390992cbb8614ebdcaabb56a9da8131e8a9623b6f03cbb96c`; the old Coffee version is vulnerable.

## 2026-12-03 — Disable PHP assertions in image configuration

- **Context:** Canvas warned about assertions during staging deployment. The user confirmed Cloudflare settings were configured and verified.
- **Change:** Set `zend.assertions = -1` in the shared PHP configuration inherited by production and development images.
- **Verification:** Existing staging CLI, FPM configuration and cron CLI report `1`; all four services report 1/1 replicas. Production and development images built locally and report `-1` in CLI and FPM configuration; production FPM configuration validation succeeded. Live acceptance remains pending.
- **Risks:** Running staging containers retain the old configuration until a new image is deployed; health and configuration cleanliness were not rechecked in this change.
- **Rollback:** Revert the PHP configuration change; for a staging deployment restore the prior PHP and cron image and preserve data and secrets.

## 2026-12-04 — Migrate staging for OIDC PoC (P1.8, partial)

- **Context:** The owner approved migration of the test staging stack and accepted loss of staging data without backup or rollback preparation.
- **Change:** Replace `drupal-stg` with `drupal`, attach Traefik to `drupal-net`, retain existing database secrets, and deploy the OIDC PoC images by digest with the PoC flag enabled. Enable cron after `drush deploy`.
- **Verification:** The old MariaDB container stopped before the new stack started. All four services reached 1/1; `drush deploy` succeeded, configuration status was clean, and home and login returned HTTPS 200. The owner reports successful first and repeat Entra logins and emergency uid-1 access; one authmap entry exists after login, without a pre-login count.
- **Risks:** Historical Nginx logs contain two OIDC authorization code parameters. The owner approved a staging Nginx config update; syntax validation passed and a staging request confirmed the original path is logged without its query. A later real Entra session contained 11 verified ID-token groups; an outside personal account was rejected by Entra and no new authmap entry appeared. A targeted scan of recent service logs found no code parameters or JWT patterns. Cross-tenant token rejection by Drupal, invited guest behavior and exhaustive secret-log review remain unverified. The owner accepted continuing with a client secret exposed in conversation. Traefik has a live network attachment that must be retained in its deployment configuration.
- **Rollback:** No rollback was prepared, as agreed by the owner.

## 2026-12-03 — Bring up Drupal staging (P1.7, partial)

- **Context:** The user prepared staging storage and approved an isolated Traefik-to-Drupal overlay on the shared host.
- **Change:** Create staging secrets and isolated ingress, install the site on a new staging database, run `drush deploy`, enable cron, and mount versioned Drupal and Nginx configs over the immutable images. Restrict trusted hosts and forwarded headers to the staging path; deny direct PHP scripts other than `index.php`, hidden files and selected configuration extensions. Keep the initial replica counts explicit on every stack deploy.
- **Verification:** Initial database bootstrap failed with task exit 127 because the executable init config could not call the entrypoint's shell function. Mounting it as non-executable was verified against the MariaDB entrypoint and a fresh isolated installation; the partially initialized staging DB was preserved, the backup user was created and its read-only privileges and login were checked. A password hash appeared during diagnostics; the backup secret and password were rotated. Drupal installation and deploy succeeded, config status was clean, and all four services reached 1/1 healthy. For the final update, new cron task creation at 13:09:51 and running status at 13:11:05 Kyiv time were observed. HTTPS home and login returned 200; HTTPS URL generation and the client IP were checked, including a spoofed forwarding header. Isolated checks covered trusted and untrusted proxies, host rejection and denied config access. Existing DSpace, Grafana and OpenCloud responses remained at their baseline values after the Traefik update.
- **Risks:** Cloudflare cache rules, Rocket Loader, Always Online and cookie bypass remain for user verification; task 1.7 remains open. Canvas reported PHP assertions enabled during `drush deploy`. The staging Nginx restrictions are not a substitute for task 4.4 security hardening. PHP and Nginx images precede the mounted proxy configs. Shared ingress source changes remain uncommitted.
- **Rollback:** Review and remove only the staging stack if necessary; preserve its database and secrets. Revert the Drupal and Traefik ingress configuration separately after verifying no service depends on it.

## 2026-12-03 — Isolate Tunnel-to-Traefik ingress (P1.7, partial)

- **Context:** The user approved a dedicated transit overlay and cloudflared access to the monitoring network on the shared production host.
- **Change:** Create `tunnel-net`, attach Traefik, add the transit subnet to its existing forwarded-header trust, and move cloudflared from `proxy-net` to `tunnel-net` and `monitoring_net`. Update the source configuration and orchestrator in the respective repositories.
- **Verification:** Both services converged and their containers became healthy. DSpace and OpenCloud returned 200 and Grafana 302, matching baseline. VictoriaMetrics reached cloudflared metrics and reported `up=1`; transit network membership was inspected. Compose rendering, ShellCheck and syntax checks passed.
- **Risks:** Cloudflared can reach services on `monitoring_net`; both ingress services have one replica. The pre-existing Traefik trusted range was retained. Drupal staging, its proxy settings, secrets and directory ownership remain pending.
- **Rollback:** Coordinate cloudflared then Traefik service rollbacks and restore their source configuration before removing an unused transit network; preserve existing services and data.

## 2026-12-03 — Publish staging images (P1.7, partial)

- **Context:** The user confirmed the staging hostname and GHCR image names, and proposed a dedicated Tunnel-to-Traefik overlay network.
- **Change:** Push the PHP and Nginx images from commit `67d1279` to their GHCR packages; record the hostname, package visibility and outstanding staging requirements.
- **Verification:** Registry push returned PHP digest `sha256:6d1dce07caba4277b038eb3368f79a1fb51ad801d8c2cd6e2fa375eb66b2beb3` and Nginx digest `sha256:07ac748e7ae99cf390992cbb8614ebdcaabb56a9da8131e8a9623b6f03cbb96c`; both manifests were readable and GHCR reported both packages private. Nginx initially returned `unknown blob`, then succeeded when pushed as `linux/amd64`.
- **Risks:** Staging is not deployed. Directory ownership changes failed with `Operation not permitted`; a host administrator must perform them. VictoriaMetrics currently scrapes cloudflared through `proxy-net`; the proposed network migration must preserve that connection. Shared Traefik/Tunnel network changes, Drupal proxy configuration, secrets and live acceptance remain pending.
- **Rollback:** Leave the published packages intact unless explicitly instructed otherwise; revert the documentation entry and associated context changes if needed.

## 2026-12-02 — Prepare staging Swarm stack (P1.7, partial)

- **Context:** Prepare staging on the existing shared Swarm node and identify ingress prerequisites.
- **Change:** Label node `pinokew` with `drupal=primary`; add a draft four-service Swarm stack and staging runbook. Build local PHP and Nginx images from commit `67d1279`.
- **Verification:** Inspect Swarm, network, service configuration and image builds; render the stack with placeholder values and run Yamllint and `git diff --check`.
- **Risks:** No staging deployment or registry push was performed. Staging hostname, secret and storage preparation, registry destination, and shared Traefik forwarded-header trust remain unresolved. Nginx and Drupal proxy handling are not yet configured; Nginx security hardening remains pending. The shared host has limited available memory and swap is full.
- **Rollback:** Remove the node label with `docker node update --label-rm drupal pinokew` after verifying no service depends on it; revert the draft stack, runbook, context and this entry. Preserve other services, networks, data and secrets.

## 2026-12-02 — Enable Update Status without email notifications

- **Context:** Keep Drupal Core Update Status enabled in the project while email remains outside MVP.
- **Change:** Enable `update` and export an empty notification email list; align project documentation and task 1.6 acceptance criteria.
- **Verification:** Reinstall from exported configuration on an isolated clean database; Update Status is enabled, both its email list and user notification flags are empty, and `config:status` is clean.
- **Risks:** Live update checks and staging or production deployment remain unverified; earlier Ukrainian translation warnings persist.
- **Rollback:** Disable `update` through Drupal, export the configuration and revert the associated documentation changes.

## 2026-12-02 — Complete standard-profile installation (P1.6)

- **Context:** Accept Drupal Core 11.4 with the standard profile, Canvas and selected CMS components; exclude Starter, Blank and the full CMS recipe set.
- **Change:** Export configuration with `automated_cron`, `announcements_feed`, `update` and user email notifications disabled; retain `layout_builder` for Dashboard and Navigation. Align installation documentation and add a Gitleaks fingerprint exception for the synthetic fixture in the first commit.
- **Verification:** On 2026-12-02 at 22:49 EET, use an isolated project with the current Compose file, separate data and secrets, existing local images and port 18090. Install `--existing-config` into an empty DB; `/` and `/user/login` returned HTTP 200 and `config:status` was clean. Cron became healthy in 61.4 seconds; after a simulated MariaDB outage its retry succeeded 12.8 seconds after restart. After disabling user notifications, repeat the clean-database installation and HTTP/configuration checks; zero user notifications were enabled, and cron started at 22:55 EET and became healthy in 61.3 seconds. Gitleaks history and 287 exported YAML files passed; no generated test secret values matched. Compose config, Yamllint, Hadolint and `git diff --check` passed.
- **Risks:** Two upstream Ukrainian translation strings were rejected; Canvas interactive editing and multilingual behavior are deferred to task 2.5. Staging and production remain unverified. The Gitleaks exception covers one historical synthetic fixture only.
- **Rollback:** Restore the prior Drupal configuration through Drupal and export it; revert the documentation and specific Gitleaks exception while preserving existing data and secrets.

## 2026-12-02 — Verify local routing and repair cron startup

- **Context:** Verify the isolated Drupal installation through Nginx, cron and Canvas.
- **Change:** Make Compose cron wait for healthy MariaDB and retry failed runs after 10 seconds; document the local cron behavior.
- **Verification:** An isolated Compose project returned HTTP 200 through Nginx for the home page, login and an API-created Canvas page; an authenticated editor route returned 200. Cron became healthy after the change. A core performance recipe applied successfully. Compose configuration resolved the expected cron command and dependency.
- **Risks:** Interactive Canvas editing, multilingual behavior, CMS site templates and the production environment remain unverified. The isolated cron check used an equivalent temporary Compose configuration.
- **Rollback:** Revert the cron command, dependency and documentation changes; preserve local databases and secrets.

## 2026-12-02 — Document public repository security

- **Context:** The repository is public, including its exported Drupal configuration.
- **Change:** Document the prohibition on committing plaintext secrets and sensitive data, the need to review changes, and the existing SOPS/age workflow.
- **Verification:** Review the updated documentation and check the diff for whitespace errors.
- **Risks:** Documentation does not replace reviewing changes or scanning for secrets.
- **Rollback:** Revert the corresponding documentation changes and this entry.

## 2026-12-02 — Enable Drupal Canvas

- **Context:** Enable the requested visual editor in the standard-profile baseline.
- **Change:** Enable the existing Canvas 1.13.0 package and export its configuration; leave Canvas Translate disabled.
- **Verification:** Reinstall the exported configuration on a clean isolated database; Canvas is enabled and configuration status is clean. Scan 291 YAML files for the local test secret values with no matches.
- **Risks:** Canvas editing, permissions and multilingual behavior remain unverified; two upstream Ukrainian translation strings were rejected during installation.
- **Rollback:** Disable Canvas through Drupal and export the resulting configuration; revert the associated documentation changes.

## 2026-12-02 — Install and reproduce base Drupal configuration

- **Context:** Complete local installation work for task 1.6 using the selected base profile and approved modules.
- **Change:** Export the standard-profile configuration after enabling the requested modules and Gin administrative theme; document clean database installation and the required follow-up import.
- **Verification:** Build a PHP development image from the lockfile; install in an isolated database, export 229 YAML files and find no test secret values; reproduce on a second empty database. Eight Gin blocks changed during translation import; after `config:import`, `config:status` was clean. PHP development server returned HTTP 200 for `/` and `/user/login`; Drush cron exited successfully.
- **Risks:** Two upstream Ukrainian translation strings were rejected as malformed HTML. Nginx routing, Compose cron health and CMS recipe or Canvas behavior remain unverified; the standard profile differs from the originally specified CMS recipe.
- **Rollback:** Remove the exported configuration and revert the associated documentation changes; preserve existing local databases and secrets.

## 2026-12-02 — Approve additional portal modules

- **Context:** Select the base installation path and requested editorial modules for task 1.6.
- **Change:** Add 17 requested packages to Composer and the specification, with their two resolved Drupal dependencies; defer the conditional packages and separate email stack.
- **Verification:** Resolve dependencies in an isolated Composer workspace; Composer reports 19 installs, no updates or removals, and no known advisories during resolution.
- **Risks:** Packages have not been installed or enabled and their security coverage and runtime behavior remain unverified; task 1.6 is incomplete.
- **Rollback:** Revert the corresponding Composer, specification and context changes and this entry.

## 2026-12-02 — Record pending CMS composition decision

- **Context:** Preserve task 1.6 findings for a new agent session.
- **Change:** Summarize the installer failure, dependency choices, partial settings and outstanding validation in `docs/AI_CONTEXT.md`.
- **Verification:** Cross-check the summary against the P1.6 changelog, Composer resolution logs and current configuration; check whitespace and document length.
- **Risks:** No CMS composition decision or installation acceptance has been made.
- **Rollback:** Remove this entry and the corresponding context update.

## 2026-12-02 — Tighten local Compose validation (P1.5)

- **Context:** Address gaps in local startup, identity and backup privilege verification.
- **Change:** Validate effective UID/GID against the current user, document both variables, explicitly select InnoDB, update README and compare the full backup grant set.
- **Verification:** In an isolated fresh Compose project, all three services became healthy within 22 seconds after startup; first successful health checks took 10.30 seconds for MariaDB, 10.20 for PHP and 10.23 for Nginx after each container started. Exact grants and InnoDB passed. ShellCheck, Yamllint, UID/GID negative cases and idempotency passed.
- **Risks:** Timing excludes image build and does not prove staging or production readiness. Existing local `.env` files with missing or mismatched IDs must be corrected manually.
- **Rollback:** Revert the P1.5 validation, configuration, documentation and test changes; preserve local data and secrets.

## 2026-12-02 — Prepare Drupal installation settings (P1.6, partial)

- **Context:** Prepare file-based Drupal secrets and test installation in a disposable local Compose project.
- **Change:** Add container settings and configuration sync mount; exclude secrets from the image. Keep task 1.6 open pending a decision about the CMS template dependencies.
- **Verification:** PHP syntax, Yamllint and Hadolint passed; an isolated CMS installer attempt failed when the installer tried to modify a read-only Composer project. Composer resolution showed 57 new packages for Starter and 56 for Blank, including modules outside the approved list.
- **Risks:** Installation, configuration export, clean-database reproduction and cron remain unverified. The isolated test database is partially initialized; do not use it as a baseline. The existing local stack was not changed.
- **Rollback:** Revert the P1.6 settings, Dockerfile, Compose and build-context changes; preserve unrelated files and databases.

## 2026-12-02 — Add local Compose environment (P1.5)

- **Context:** Prepare isolated local development services before Drupal installation.
- **Change:** Add local Compose services, health checks, development secrets initialization, MariaDB settings and restricted backup user; document the local workflow.
- **Verification:** ShellCheck, Yamllint and Compose config passed; in an isolated project, three services became healthy, HTTP health and cross-service TCP checks passed, secrets and public mount were accessible, backup grants were inspected and CREATE was denied. Secret initialization was idempotent.
- **Risks:** Drupal installation and cron are pending task 1.6. Local file secrets require matching UID/GID and are not a production secret mechanism. Existing MariaDB data is not reinitialized.
- **Rollback:** Stop the local project and revert the P1.5 files; preserve local secrets and data unless intentionally removed.

## 2026-12-01 — Build Drupal PHP and Nginx images (P1.4)

- **Context:** Prepare a local multi-stage build for the Drupal application and web server.
- **Change:** Add PHP 8.5 extension build, separate production and development Composer stages, non-root PHP-FPM and unprivileged Nginx configuration, and a restrictive build context.
- **Verification:** Hadolint passes; PHP, PHP-dev and Nginx targets build locally. Verify PHP extensions, FPM configuration and startup, production/dev tool separation, dev quality commands, Nginx template rendering, syntax and isolated `/healthz` response.
- **Risks:** Nginx deny-list and security acceptance are deferred to task 4.4; the site and Swarm deployment remain untested. Local `settings.php` is excluded from the build context and task 1.6 must define a secret-free application configuration path. Base image tags are not digest-pinned until task 5.1.
- **Rollback:** Revert the P1.4 Dockerfile, build context, configuration and documentation changes; preserve unrelated work.

## 2026-12-01 — Configure development quality checks (P1.3)

- **Context:** Establish Drupal-aware local quality tools and a pre-commit feedback loop.
- **Change:** Add development-only QA dependencies, PHPCS and PHPStan configuration, three PHPUnit suites, Composer scripts and five pre-commit checks; document prerequisites and test isolation.
- **Verification:** Run Composer validation, audit, lint, analysis and empty suites in an isolated PHP 8.5 container; exercise PHPUnit discovery and negative PHPCS/PHPStan fixtures; validate pre-commit, YAML, ShellCheck, Hadolint and staged Gitleaks secret detection in a temporary repository.
- **Risks:** Kernel and functional tests need the future dev stack and a disposable database. The Gitleaks hook scans staged changes only; CI needs a separate repository scan. Canvas Translate beta remains outside stable Drupal security coverage.
- **Rollback:** Revert the P1.3 configuration, dev dependencies, Composer scripts and documentation changes; preserve unrelated work.

## 2026-12-01 — Initialize Drupal CMS Composer project (P1.2)

- **Context:** Establish the selected CMS, core, PHP and Composer version lines and a reproducible dependency lock.
- **Change:** Initialize from CMS 2.2.10, constrain core to 11.4 and PHP to 8.5, add approved contrib packages and Drush, and document resolved versions and security coverage. Update the specification and roadmap to PHP 8.5 and Composer 2.11.
- **Verification:** In an isolated PHP 8.5.13 / Composer 2.11.3 container with GD, `composer validate --strict`, `composer audit` and `composer check-platform-reqs` pass; a clean `composer install --no-dev` from the lock succeeds with Drush present; review package coverage.
- **Risks:** The upstream template requires Canvas Translate 1.0.0-beta1, which lacks a stable release covered by Drupal security advisories. The actual PHP-FPM image, site installation and OIDC integration remain unverified.
- **Rollback:** Revert the P1.2 Composer, scaffold, ignore and documentation changes; preserve prior project work.

## 2026-12-01 — Complete repository skeleton (P1.1)

- **Context:** Prepare the repository and agent guidance for the planned Drupal portal.
- **Change:** Add the directory skeleton, ignore rules, empty environment example, README and four project skills; extend agent instructions and project context; mark roadmap task 1.1 complete.
- **Verification:** Validate skill frontmatter and lengths, required files, empty environment values, ignore and allow rules, and the task's documentation checks.
- **Risks:** The application, build tooling, runtime and project skills have not yet been exercised in an implemented Drupal environment.
- **Rollback:** Revert the P1.1 files and documentation changes; retain earlier unrelated work.

## 2026-12-01 — Add AI project context

- **Context:** Provide a concise entry point for future AI agents.
- **Change:** Add an English context summary with source precedence, planned architecture, security constraints, confirmed decisions and unresolved questions.
- **Verification:** Check document references, length, Q1–Q6 coverage and whitespace.
- **Risks:** The summary can become stale as implementation progresses; source documents and observed state take precedence.
- **Rollback:** Remove `docs/AI_CONTEXT.md` and this changelog entry.

## 2026-12-01 — Confirm portal requirements Q1–Q6

- **Context:** Confirm the portal requirements and resolve related specification and roadmap conflicts.
- **Change:** Record the agreed environments, load profile, migration scope, language and email policy, and OpenCloud structured-list update workflow; align task 3.12 and AC-13.
- **Verification:** Review cross-references and check the documentation diff for whitespace errors.
- **Risks:** OpenCloud listing integration, actual folder structures, scheduling details, and the load profile require validation during implementation.
- **Rollback:** Revert this entry and the associated changes in `docs/SPEC.md` and `docs/ROADMAP.md`.

## yyyy-mm-dd — Commit name

- **Context:** 
- **Change:** 
- **Verification:** 
- **Risks:** 
- **Rollback:** 

