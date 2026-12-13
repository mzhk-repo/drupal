# AI_CONTEXT.md

Compact orientation for AI agents. `docs/SPEC.md`, `docs/ROADMAP.md`, and applicable ADRs take precedence over this summary. Read the relevant source sections before making decisions; verify the actual repository and runtime state.

## Project Summary

A university portal is planned to replace Drupal 7 with Drupal 11, preserving the news archive and redirects. Local Compose, image definitions, Composer and exported site configuration are present; installation has been validated in an isolated local environment, and a staging Swarm stack is deployed. See the roadmap for current task status.

## Key Decisions

- The owner accepts a temporary standard Drupal password login on staging with `DEPLOY_ENVIRONMENT=development` and `DRUPAL_STAGING_LOCAL_LOGIN=1`; it permits all accounts with local passwords and defaults off. Host `SERVER_ENV=dev` maps to `development`; `production` maps to `production`. Disable the exception during P4.1/P4.2 Entra checks and after P4.5, before the phase 4 Quality Gate; block synthetic users, including `ui-administrator`, and revoke their sessions. This mode is active on staging as of 2026-12-11; four synthetic accounts passed local UI login.

- Ukrainian is primary; English covers static pages, menus and optional explicitly requested news translations (owner decision 2026-12-11). D7 migration remains Ukrainian-only.
- A temporary `d7_source` schema in the same MariaDB instance supplies migration data; remove it after cut-over and stabilization. Retain the agreed news and file migration and redirect checks.
- Staging-first testing (owner decision, 2026-12-10): the existing staging `drupal` stack is ephemeral and dedicated to testing. Test all changes directly on staging by default; do not deploy an additional isolated stack, clone the site, or bring up a separate Compose test environment unless the owner explicitly instructs it. Routine staging test deployments within the approved task do not require a separate environment-selection approval. Keep normal automated checks, PHPUnit-managed test databases, synthetic fixtures, deployment verification and rollback safeguards; never point destructive test routines at the active site database or delete existing data/secrets without explicit authorization. Production remains separately authorized. If a test cannot safely run on staging, report the blocker and request an explicit decision rather than silently creating another stack.
- Dev/stage and production use the same `drupal` stack, resource names, variables, manifests and scripts in separate Swarm clusters; values and data differ. Staging was migrated to this naming on 2026-12-04. Local Compose is a development tool.
- SMTP, Drupal system email and email forms are outside MVP; `drush uli` provides emergency `uid=1` access.
- OpenCloud structured lists are generated server-side and saved as HTML. Editors select a configured type and source and trigger manual refresh; developers configure mappings and optional schedules. On failure retain the last successful result and report the error to editors. Files open directly in OpenCloud.

## Architecture Snapshot

Swarm staging: Cloudflare Tunnel → Traefik → Nginx → PHP-FPM, with MariaDB and a separate cron service. `tunnel-net` connects cloudflared to Traefik; a dedicated staging ingress overlay connects Traefik to Nginx; the application overlay connects Drupal services and permits outbound HTTPS. Bind mounts under `/srv/drupal/data/` hold MariaDB, public and private data. Production infrastructure remains planned. See `docs/SPEC.md` §§3–4 and `docs/ROADMAP.md` decisions D5 and D10 for details.

## Tech Stack

Target: Drupal Core 11.4 using the `standard` profile, Canvas and selected Drupal CMS 2.2 components; PHP 8.5.x, Composer 2.11.x, Nginx, MariaDB 11.4, Docker Swarm, Entra OIDC, OpenCloud, SOPS/age and Borg. Starter, Blank and the full CMS recipe set are excluded. Sources: [Drupal PHP requirements](https://www.drupal.org/docs/getting-started/system-requirements/php-requirements), [Composer requirements](https://www.drupal.org/docs/getting-started/system-requirements/composer-requirements), [CMS template](https://packagist.org/packages/drupal/cms).

2026-12-01 Composer resolution: CMS template/installer 2.2.10, core 11.4.14, PHP 8.5.13, Composer 2.11.3, Drush 13.8.1. Direct contrib: Pathauto 1.16.0, Metatag 2.2.8, Schema.org Metatag 3.1.0, Simple XML Sitemap 4.2.3; their selected stable releases are covered by Drupal's security advisory policy. `composer audit` found no reported advisories for the lock at that time. The CMS template also requires Canvas Translate 1.0.0-beta1, which has no stable security-covered release; treat this as an unresolved security risk, not as cleared by audit. Other Drupal modules locked: Canvas 1.13.0, Configuration Language Lock 1.0.2, CTools 4.1.2 and Token 1.18.0 have security-covered stable releases; Recipe Locale 1.0.0 coverage was not verified. The CMS Installer 2.2.10 is security-covered. Exact transitive versions are in `composer.lock`.

2026-12-10 security update: the Composer package and build/dev executable were updated to 2.11.4 for GHSA-9hpw-685q-356f. The `composer:2.11` image still supplied 2.11.3 at verification, so the build stage explicitly self-updates to 2.11.4. `composer audit --locked` reported no advisories; see the changelog for the remaining check limitations.

The Composer package constraint is `~2.11.4`, with locked package versions unchanged. PHPStan passes after the Basic HTML editor test reads filter configuration through its public API.

2026-12-10 follow-up: the owner approved `drupal/oidc: ~2.3.3` with locked 2.3.3; strict Composer validation and six Kernel tests passed. Security images were deployed to staging: PHP and cron digest `sha256:ec2c3f40f254e23d55c094544c57d840d8859913a426395a362a373318efe485`, Nginx digest `sha256:5bf03db473b5f3640c638b03badc07809fc5ee156180307ca43604a60bef33db`, Swarm config revision `d7f376b599ffc33b`. All four services were healthy and HTTPS checks passed; OIDC redirected to Microsoft; the owner subsequently marked all six items in the manual Entra acceptance checklist (direct login, callback, account and roles, logout, repeat login, no duplicate user) as passed. This is owner-reported UI acceptance. A read-only authmap check found one Entra mapping to an active account, no uid-1 or orphan mapping and no other account sharing its email; separate accounts with different emails are not excluded. Drupal database log entries confirmed the actual client IP for normal and spoofed forwarded-header HTTPS requests. After owner authorization, the two Canvas differences were imported from Git; config status is clean. The published Canvas page, home, news and login returned HTTP 200; the owner subsequently reported that all UI verification and acceptance checks passed on 2026-12-10. Individual browser evidence was not supplied; security maintenance is accepted within the agreed scope. See the active changelog for verification and rollback.

Task 1.8 selects `oidc 2.3.3` with the project Entra Realm following the owner-accepted staging PoC. Staging `drupal` on `drupal-net` passed real Entra login, repeat login, verified ID-token groups and emergency access; the owner accepted the tenant-isolation evidence without an organizational cross-tenant test. The flag `DRUPAL_OIDC_POC=1` is enabled only on staging; production activation requires separate approval. Historical Nginx logs contained authorization codes; staging now omits query strings. The Traefik network attachment still needs reconciliation with its deployment configuration. See `docs/poc/oidc.md` for evidence and limitations.

The Phase 1 Quality Gate passed on 2026-12-04 using prior isolated Compose and clean-install evidence and the owner-accepted OIDC PoC. All five pre-commit hooks passed, and staging on images from commit `569cf758a97f043055c2cede0d67527f530c4e3a` reports a clean `drush config:status`, four healthy services and HTTPS 200. Both Swarm configs for revision `727957288c94d49d` match the current files; PHP and cron mount the byte-identical earlier settings config. See the roadmap gate for remaining risks and follow-up tasks.

## Security Constraints

The Nginx configuration is a task 1.4 skeleton and is not production-hardened; deny-list and security checks are scheduled for task 4.4. The image copies `docker/drupal/settings.php`, which reads secret files and was used for an isolated site installation.

Before the 2026-12-10 security deployment, Trivy reported 33 HIGH/CRITICAL OS-package findings in the former staging Nginx image. The replacement clean build reports zero such OS findings. The five Drupal 9.8.0 fixture metadata findings remain; the project locks Drupal 11.4.14. Fixture removal is deferred to task 4.4, with HTTP access blocked and no scanner exceptions.

The deployed staging Nginx security build uses the upstream `nginx/nginx-unprivileged` namespace and updated Alpine packages. Trivy reported no HIGH/CRITICAL OS findings in that build; five Drupal 9.8.0 fixture metadata findings remain. The Nginx configuration denies HTTP access to test directories. See the active changelog and staging security deployment preparation in `docs/RUNBOOK.md`.

- The repository is public. Never commit plaintext secrets or other sensitive data; review exports and other changes before committing and use the SOPS/age secret-management contract. Do not change production without explicit authorization.
- Entra SSO is single-tenant; isolate the local `uid=1` account. Validate identity and role changes against the specification.
- OpenCloud fetching requires HTTPS, an exact allowed host, redirect checks, timeouts, response-size limits and sanitized output. Public share links do not protect confidential documents.
- Keep MariaDB and PHP off public ports; preserve trusted-proxy and network boundaries. See `docs/SPEC.md` §§2.2, 4 and 6.

## Repository Structure

`Dockerfile` defines production PHP, development PHP and Nginx targets; `docker/php/` and `docker/nginx/` contain their configuration. Local Compose uses file secrets and host UID/GID from `scripts/dev-init.sh`; see `docs/scripts_runbook.md`. `config/sync/` contains exported configuration; `.github/workflows/` remains a skeleton. See roadmap §1.3 for the target tree.

## Important Documents

- `docs/SPEC.md`: requirements, architecture, security and acceptance criteria.
- `docs/ROADMAP.md`: implementation order, decisions, task dependencies and validation; appendix B lists unresolved questions.
- `CHANGELOG.md` and its active volume: recent changes and verification.
- `AGENTS.md` and `docs/agents/`: repository agent and issue-tracker conventions.
- `docs/adr/` and `GLOSSARY.md`: domain decisions and terminology if present.

## Implementation Rules for AI Agents

- Inspect the relevant source sections, current state and dependencies; keep changes minimal and preserve unrelated work.
- Follow the roadmap's approved tooling, task acceptance criteria and testing rules. Treat planned commands as contracts, not proof of working software.
- Export Drupal configuration with Drush; do not edit `config/sync` or `vendor/` manually. Do not add modules or packages outside the approved specification without a decision.
- Update the active changelog and this summary when material project context changes. Report verification and remaining uncertainty explicitly.

## Known Assumptions

Targets in the specification are not runtime evidence. Capacity, TTFB, infrastructure and implementation details still need the roadmap's PoCs and acceptance checks; OIDC production activation remains unapproved. The proposed test-only tools in roadmap D6 require approval.

## Task 2.1: Editorial roles and languages

The repository export defines Ukrainian as default and English with `/en`, and enables content translation for existing Canvas pages and menu links. `news_editor` and `news_author` can use Basic HTML and have no `administer *` permissions; the existing `content_editor` also lost `administer url aliases`. The owner merged `news_moderator` into `news_editor`; migrate any existing role assignments before importing the removal as described in `docs/RUNBOOK.md`. Full HTML remains administrator-only. The owner accepted `/user/register` returning 302 to `/user/login` under the existing OIDC policy instead of the task's 403/404 criterion. This was validated in isolated databases; staging has not received these changes. Canvas editing and multilingual PoC findings and remaining rollout work are described in task 2.5.

## Task 2.5: Canvas multilingual PoC

On 2026-12-11 P2.5.3 was deployed to staging with shared Gemini 3.1 Flash-Lite translation for page, news and Canvas. Canvas PATCH saves are serialized, publishing preserves valid `NULL` component inputs and URL protection now runs on every tagged provider request rather than only the first reused-provider item in a bulk batch. Final PHP/cron digest `sha256:6f58ca93a9abb0c0a6b9c3909a11c1c383dd4b3691e24a27d1cc92f891ea0a05` and Nginx digest `sha256:b8ecbef6799f53b03e60fa70830784504442751b9722b2eb580b1ccfb0993ff0` are deployed; all services are healthy and `config:status` is clean. A fresh seven-field Canvas page preserved a percent-encoded Meta description URL through forced-cache-miss bulk AI, 7/7 reload and publish. Extension tests pass 40/40; Canvas Translate/AI Kernel workflow passes 40 tests/775 assertions. The subsequent 2026-12-12 release fixes completeness/readback; see final acceptance below.

On 2026-12-12 the operator build/deploy completed the Canvas readback fix: Review queue completeness reads draft values, and existing EN translations are no longer treated as empty merely because their stored text equals source. Draft values remain authoritative, so partial drafts stay partial; no extra keyvalue provenance or migration is needed. PHP/cron `sha256:7696fd2e726003b0eabbc23ea9f841e1bbb1a75f3c30e12f3a3466740fb3d981` is deployed with unchanged Nginx; staging reports workspace 7/7 and queue percent 100. The generated JS bundle is unchanged. Operator UI confirmation passed on 2026-12-13. On 2026-12-13 the owner accepted P2.5.3 and confirmed zero Gemini costs. Dot's final Canvas UI_RESULT on commit `2736bf66c40dda0571e35b7b5e43c6bdddcfa4ae` passed 8/8: Review queue 100%, workspace 7/7, Title/Meta description present, internal and both external URLs exact (percent encoding/query/fragment), reload persistence, one-component edit and EN-only republish, all existing values preserved, UK unchanged. The EN frontend reflected the edit. Partial draft 1/7 = 14% was covered by the reported passing Kernel regression, not manually tested. PHP/cron `sha256:7696fd2e726003b0eabbc23ea9f841e1bbb1a75f3c30e12f3a3466740fb3d981`; Nginx `sha256:3136709ac1e00940606c578f76a42301e5c05541602e0a24b1ad418bad66c624`. Runtime and billing evidence is operator/owner-reported, not independently rerun by ChatGPT. P2.5.3 is closed; next P2.5.4, then P2.6 and Phase 2 Quality Gate.

Accepted staging limits: no regeneration over an existing translation; potentially incomplete draft on provider failure requires editorial review; Gemini Provider lacks advisory coverage and Canvas Translate is beta; narrow Gin admin overflow accepted; one PHPUnit deprecation and historical synthetic Gitleaks fixture are non-blocking. Five Drupal fake-site Trivy findings remain scheduled for P4.4. Review URL guard edge cases (no source URLs and token attribute context), Full HTML and role/security policy in P4.5; review pinned patches on dependency updates; SOPS reconciliation remains planned. No production authorization. Separate first AI launch as news_editor was not observed in UI (server access and manual edit passed); external OpenCloud document retrieval and index SEO remain outside this acceptance (P3.2/P3.1 and P6.6 as applicable).

During the 2026-12-11 P2.5.3 UI test, a browser with a previous Entra session returned a generic error on login/content routes; PHP logged `TypeError: Drupal\oidc\JsonWebTokens::getRefreshToken(): ... null returned` (`JsonWebTokens.php:173`). Clean browser local login worked. Root cause not established; investigate missing refresh token/session lifecycle in P4.1 with temporary staging local login disabled, preserving single-tenant policy and no `offline_access` unless separately approved.

On 2026-12-11 the owner approved the combined page/news AI dependency plan, Gemini Provider advisory-coverage exception and standard AI Translate partial-draft behavior for staging. Composer files contain 20 additions with no updates or removals; strict validation and locked audit passed. The owner later required exact preservation of arbitrary external HTTP/HTTPS URLs. The final implementation protects source URLs rather than trusting their domains, keeps HostnameFilter/XSS filtering enabled and rejects AI-added/reordered URLs. `user.mail` remains unchanged. SOPS reconciliation remains planned. The owner confirmed no paid overages; this was not independently verified.

Task 2.5.1 was deployed to staging on 2026-12-09 with the owner-approved `canvas_translate` beta, ordinary pages, editorial permissions, a language switcher and alias protection. Configuration status was clean, four services healthy, and home and login returned HTTP 200. The owner reports that the complete manual scenario passed and approved Canvas with Canvas Translate for multilingual pages, retaining ordinary pages as fallback; individual test evidence was not supplied. For task 2.5.2 the owner selected Google AI Studio / Gemini API, reported all scenarios passed with no expenses and requested closure on 2026-12-10. The agent verified an isolated PoC, not the billing evidence or reproducibility from Git; AI packages and configuration were not added to the repository or deployed to staging or production. See `docs/poc/canvas-multilingual.md` and `docs/poc/canvas-ai-google.md` for test boundaries.

Task 2.5.3 evaluated `ai_translate` 1.4.5 only in the isolated PoC. Existing translations cannot be regenerated; a simulated failed-field save created an untranslated draft and returned success. AI output filtering removed an external link unless its host was explicitly allowed. The owner accepted these limitations for the isolated PoC; manual acceptance and other safety checks remain pending. See `docs/poc/page-ai-translation.md`. The owner requested step 2 with the broadest safe native CKEditor 5 toolbar for both text formats. Exact Drupal 11.4.14 plugin, filter and media research and a synthetic validation fixture are in `docs/poc/basic-html-editor.md`; the isolated UI report confirmed 29 buttons in both formats, tested Basic HTML structure and role checks, but Editorial note failed and image/Media and other browser scenarios remain incomplete. The owner approved retaining the minimal Core validator patch with all 29 tools and accepted narrow-screen Gin admin-only overflow as non-blocking. A patch-free 28-button fallback is documented but untested and not selected. Isolated UI findings are superseded by staging acceptance below.

Step 2 staging release uses build commit `facc4568b6cf9371d94a2ab5c8c0c14eaf299536`, PHP/cron digest `sha256:2ef23cd292ce5c4108a7e43623468965ca1416b0ee62dd4d4dbf17794a80463f` and Nginx digest `sha256:28655a4b1d563588b3c2fa745f7ef85abf600e62251320039182e58002ed560a`. On 2026-12-11 all four services were healthy, config status clean and three synthetic editorial accounts passed HTTP password login. Composer audit was clean and Trivy found zero HIGH/CRITICAL OS findings in PHP, PHP-dev and Nginx; five known Drupal fixture findings remain. The Core patch and asset hashes were verified. Draft 3 belongs to the synthetic content editor; draft 4 remains administrator-owned. Dot's final staging UI_RESULT reports seven passes and one partial; on 2026-12-11 the owner confirmed real Microsoft Word clipboard works. Step 2 accepted in tested scope. Basic HTML structure, PNG alt/caption/resize, Editorial note (3.33px border, 16px padding), Media embed, Full HTML table width and URL persistence, role access and interactive Entra login passed. External OpenCloud access, author save of own draft and format-specific Word evidence were not established. Formal P4.1/P4.2 remains separate. AI integration was subsequently approved, deployed and accepted; see final P2.5.3 acceptance above. See the active changelog for recovery and evidence.

## Task 2.5.4: Canvas component library and theme foundation (planned)

Owner approved the scope and architecture on 2026-12-13: generate independent `university_theme` from Mercury StarterKit, keep Gin for administration, extend Canvas with Palette SDC, avoid duplicate choices without breaking existing component references, allow editor-local styling but keep global design/code restricted, use a pinned Node/npm build stage with identical compiled assets in PHP/cron and Nginx and no Node/npm in runtime. Representative manual acceptance is limited to Section/Container, Columns, Hero, Rich Text and Accordion on one synthetic bilingual staging page; other components need registration/availability checks only. No final branding, Webform functionality, full CMS recipes or production. Mercury/Palette 1.0.6 resolved in agent-reported dry-run; Q11 approves Webform 6.3.2 solely as mandatory Palette technical dependency. No forms, publishing, SMTP/email handlers, editorial Webform management rights or optional Webform submodules; hide Webform/Webform Popup using supported mechanisms, verify anonymous route access and include Webform in security audits. Stage A remains partial; no permission to start B. Preserve Canvas 1.13.0 / Canvas Translate beta1 and checksum-pinned patches; run P2.5.3 regressions. P2.5.3 remains accepted; P2.6 and Phase 2 Quality Gate follow P2.5.4. No implementation or runtime validation yet.

Agent-reported Composer 2.11.4 / PHP 8.5.13 dry-run on temporary copies from planning SHA a6f2008, with --no-plugins --no-scripts, exit 0: 14 additions, 0 updates/removals; input checksums unchanged. Selected drupal/mercury 1.0.6, drupal/canvas_palette 1.0.6, drupal/cva 1.0.2, drupal/webform 6.3.2; levmyshkin/accordion 3.4.1, coloris 1.0.0, count-up.js 2.8.0, glightbox 3.3.1, jquery-mb-ytplayer 3.3.10, parallaxjs v1.5.1, splide 4.1.3, sticky-js 1.3.0, tiny-slider 2.9.5, vidbg 2.1.0. Palette Composer and Drupal manifests require Webform. Audit skipped; metadata freshness, plugin-enabled resolution, CVA advisory coverage, JS package provenance/licenses/advisories and Node compatibility across Mercury lock remain unverified. No independent dry-run/log inspection by ChatGPT.

## Task 2.4: Local fixtures

`scripts/dev/seed.php` populates a disposable local Drupal database with fixed-UUID editorial, media and news fixtures; the PHP Compose service mounts it read-only and provides its development-only guard. Set `OPENCLOUD_HOST` to a synthetic valid hostname before creating the local PHP service. Isolated Compose and MariaDB checks confirmed repeatability; production PHP and Nginx images excluded the script. Fixture share links are synthetic.

## Task 2.3: OpenCloud document media

The repository config defines `cloud_document` using `media_entity_link` 2.0.7 and a required share URL. The `university_site` constraint and presave guard use one URL policy: HTTPS, the exact `OPENCLOUD_HOST`, port 443 or no explicit port, and `/s/<token>`; missing host fails closed. PHP and cron receive the host through the environment. Basic HTML has a Media Library button and permits this media type. Its default display shows its name; the stable redirect is planned in task 3.2. On 2026-12-08 staging imported this configuration; PHP and cron received the OpenCloud hostname, all four services were healthy, config status was clean, and the home and login pages returned HTTP 200. The owner confirmed that all task 2.3 manual acceptance checks passed on staging on 2026-12-08. The stable document redirect remains task 3.2.

## Task 2.2: News

The repository export defines Ukrainian news with Basic HTML, image and multiple document media references, and `news_category`. Pathauto generates `/news/YYYY-MM-DD/<transliterated-title>` and preserves an existing node alias on title or date changes; this setting applies to all enabled node bundles. Manual alias changes or node deletion can still invalidate passive 301 targets, so recheck them during task 3.10. `/news` lists published news. Existing image and document media fields have a 25 MB limit. Authors edit their own news; editors can edit and delete any news. Kernel, HTTP and isolated configuration-import checks passed; interactive media uploads and staging deployment remain unverified.

## Task 1.6: Base installation verified in isolation

Task 1.6 is complete for the agreed Core standard-profile approach. A previous disposable CMS installer attempt failed when it tried to modify a read-only `composer.json`; production code must remain immutable. The setup adds `docker/drupal/settings.php` and mounts `config/sync` into PHP and cron.

The user selected the base Drupal installation path and approved additional packages listed in `docs/SPEC.md` §3.2. A local image was built and the requested modules, Canvas 1.13.0 and Gin admin theme were enabled on a disposable standard-profile site. Canvas Translate remains disabled. No separate email stack is requested. Conditional packages remain deferred until their conditions are met.

Configuration including Canvas was exported with Drush and reproduced on a clean local database using `site:install --existing-config`; `config:status` was clean. On 2026-12-02 the current Compose file was verified in an isolated project: Nginx returned HTTP 200 for `/` and `/user/login`, cron became healthy in 61.4 seconds and retried successfully 12.8 seconds after MariaDB was restored. `automated_cron`, `announcements_feed` and user email notifications are disabled; Update Status (`update`) is enabled with an empty notification address list, and `layout_builder` is required by Dashboard and Navigation. Use `drush uli` for emergency administrator access. Gitleaks passes with a single fingerprint exception for a synthetic historical fixture. Canvas and multilingual PoC evidence and remaining rollout work are recorded under task 2.5. Never run `drush sql:drop` against existing user data.

## Task 1.7: Staging bring-up

The current Swarm manager `pinokew` is labelled `drupal=primary`; another registered node was down. On 2026-12-03 images from commit `67d1279` were published to private GHCR packages. With explicit approval, Traefik and cloudflared moved to a dedicated `tunnel-net`; cloudflared also joined `monitoring_net`. Drupal staging uses a separate ingress overlay shared only by Traefik and its Nginx; proxy settings are mounted as versioned Swarm configs over the immutable images. The site was installed on a new staging database, `drush deploy` succeeded, config status was clean, and HTTPS home and login returned 200 with client IP verified. The user reports Cloudflare cache, Rocket Loader, Always Online and cookie bypass settings configured and verified. On 2026-12-03 the PHP and Nginx images were updated for Coffee 2.0.2 and `zend.assertions=-1`. Staging CLI, FPM configuration and cron CLI reported `-1`; `drush deploy` completed without the Canvas assertion warning. The final audit observed all four services 1/1 healthy, clean config status, HTTPS 200, an absolute HTTPS URL, no MariaDB or PHP published ports, and 339 GiB available on `/srv/drupal`. The owner closed task 1.7 while deferring the unmeasured initial deployment timing to the staging drill in 5.9; the administrator accepts responsibility for disk capacity. User data and secrets must be preserved.

The staging stack and ingress are now `drupal` and `drupal-net`; the old stack was removed. Never run two MariaDB services against the same bind mount. Phase 5 bootstrap must create the overlay idempotently and verify Traefik connectivity.

## Open Questions

Q1–Q6 were confirmed on 2026-12-01. OpenCloud source structures, listing integration and scheduling details, and the exact load-test pacing and duration remain to be designed and verified. For other unresolved decisions see roadmap appendix B.

| Question | Status | Decision |
| --- | --- | --- |
| Q1 | Confirmed | Ukrainian primary; English for static pages, menus and optional news translations. |
| Q2 | Confirmed | Up to 10,000 news items and 20 GB of files; temporary `d7_source` schema. |
| Q3 | Confirmed | One isolated dev/stage stack mirroring production. |
| Q4 | Confirmed | Up to 50,000 views/day, 200 concurrent visitors, ~95% anonymous; 99.5% monthly availability, RPO 24 h, RTO 4 h. |
| Q5 | Confirmed | No SMTP or system email in MVP; contacts are static. |
| Q6 | Confirmed | Server-generated OpenCloud lists with manual or developer-scheduled refresh. |

## Last Updated

2026-12-13
