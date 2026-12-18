# AI_CONTEXT.md

Compact orientation for AI agents, not a release history. Read `AGENTS.md`, the relevant `docs/SPEC.md` and `docs/ROADMAP.md` sections, applicable skills/ADRs, and recent active changelog entries. Source contracts take precedence; verify Git and runtime state. Historical releases, test counts, recovery steps and evidence belong in CHANGELOG and PoC documents.

## Project and architecture

- Replace Drupal 7 with Drupal 11, preserving the news archive, files, aliases and migration redirects. Standard profile with selected Drupal CMS components; no full CMS recipe set.
- Ukrainian primary; English for static pages, menus and optional explicitly requested news translations. D7 migration is Ukrainian-only.
- Swarm staging: Cloudflare Tunnel → Traefik → Nginx → PHP-FPM; separate MariaDB and cron. `tunnel-net` connects cloudflared/Traefik, `drupal-net` connects Traefik/Nginx, and the application overlay permits outbound HTTPS. PHP and MariaDB have no public ports.
- Stack name `drupal` and resource/variable contracts are shared across isolated staging and production clusters; values and data differ. Persistent bind mounts under `/srv/drupal/data/`. Never run two MariaDB services against the same bind source. Swarm manager is labelled `drupal=primary`; verify actual context before operations.
- Staging public origin: `https://site.pinokew.buzz`. Direct ingress origin must be established on the actual host (ROADMAP §1.1); do not assume published ports or route through Cloudflare for direct-ingress checks.
- Production not authorized. Entra, OpenCloud, SOPS/age, Borg and full deployment automation follow ROADMAP; do not treat planned contracts as runtime evidence.

## Rules that remain in force

- Staging-first (2026-12-10) and Swarm-only integration/deployment/acceptance from P2.6 (2026-12-16). Use the existing staging stack; no additional stack, clone or Compose prerequisite without explicit approval. Static checks, builds/probes and php-dev/CI tests with separate PHPUnit databases are permitted. Routine staging tests within approved scope still require deployment/rollback safeguards.
- Preserve unrelated changes, data, secrets and editorial drafts; never run destructive tests against the active database or repeat site installation. Production operations require separate explicit authorization.
- Export Drupal configuration through Drush; never manually edit `config/sync` or `vendor/`. No unapproved dependencies or patches outside SPEC §§0.3, 3.2. Review complete diffs, run applicable DoD, record evidence and remaining limitations. Do not repeat accepted tests without a regression reason.
- **Temporary local environment contract:** until SOPS + age is implemented, keep reviewed staging environment, deployment and validation inputs in the existing local, Git-ignored `.env` with mode 0600. Reuse these values rather than requiring repeated manual entry; use `STAGING_URL`, the verified `SWARM_BASE_URL`, `NEWS_URL` when applicable and `SERVER_ENV`. Load only required non-secret keys for diagnostics; never source an untrusted file or print its contents. Existing temporary handling of sensitive inputs is not permission to commit secrets, expose them in logs, or replace runtime Swarm secret files. Migrate to the approved SOPS/age contract in Phase 4; keep `.env.example` names-only when adding keys.
- Public repository: no plaintext secrets in Git, exports, artifacts or reports. `settings.php` reads runtime secret files. Preserve trusted-proxy/network boundaries and immutable runtime images.
- Use roadmap validation contracts and approved tools. Runtime reports from operators/owners are documented evidence, not independently reproduced tests.

## Current stack and content contracts

- Locked baseline: Drupal 11.4.14, PHP 8.5.x (8.5.13 previously recorded), Composer 2.11.4, Drush 13.8.1, MariaDB 11.4, Nginx unprivileged Alpine. Exact package versions in `composer.lock`; confirm runtime separately.
- Canvas 1.13.0 + Canvas Translate 1.0.0-beta1, Canvas Palette 1.0.6, CVA 1.0.2; independent `university_theme` generated from Mercury StarterKit; Gin 5.0.16 admin. Pinned Node/npm build stage, matching compiled assets in PHP/cron and Nginx, no Node/npm runtime. Editor-local styling allowed; global design/code restricted. Ordinary pages remain fallback.
- AI 1.5.3, AI Translate 1.4.5, Gemini Provider 1.1.1; shared Gemini 3.1 Flash-Lite for page/news/Canvas. No regeneration over existing translations; provider failures may leave partial drafts requiring editorial review. Canvas saves serialized; valid NULL inputs preserved; draft values authoritative for completeness; source-equal translated text is not inherently empty.
- URL guard preserves exact original URLs (order, cardinality, encoding, query, fragment and HTML attribute context), rejects added/reordered URLs and keeps HostnameFilter/XSS filtering. Canvas URI-reference bypass limited to valid source-matching HTTP(S) link props with matching stored component version/schema. Version/hash-pinned Core CKEditor and Canvas Translate patches use fuzz=0; review on upstream upgrades.
- Editorial roles: `news_moderator` merged into `news_editor`; authors edit own news, editors edit/delete any news. Basic HTML for editorial roles, Full HTML administrator-only; no editor `administer *` or Webform permissions, no content-editor alias administration. Accepted 29-tool CKEditor toolbar uses minimal Core patch; narrow Gin admin overflow is non-blocking.
- News: image and multiple document media, `news_category`, 25 MB media limit; `/news` lists published news. Pathauto 1.16.0 generates `/news/YYYY-MM-DD/<transliterated-title>` and preserves existing aliases on title/date changes; manual alias changes/deletion remain a P3.10 risk.
- Q11: Webform 6.3.2 only as mandatory Palette dependency; retain closed Contact form, disabled email handlers and all three Webform Canvas components, no optional submodules, non-admin access or submissions. No SMTP, system email or functional email forms in MVP. Emergency access via local `drush uli` for isolated uid=1; treat link as secret.
- OpenCloud: `cloud_document` via media_entity_link 2.0.7, required HTTPS share URL, exact `OPENCLOUD_HOST`, port 443/default, `/s/<token>`, fail closed if host missing. Shared constraint/presave validation. P3.2 stable `/doc/{mid}` redirect pending. Fetching requires redirect validation, timeout/size limits and sanitized output. Structured lists generated server-side as saved HTML; manual editor refresh or developer-configured schedules; preserve last successful result on failure. Public shares are not confidentiality controls.

## Identity and security

- OIDC 2.3.3 project Entra Realm, single tenant; staging PoC accepted (no cross-tenant organizational test). `DRUPAL_OIDC_POC=1` staging only. Formal P4.1/P4.2 still required, including missing refresh-token/session lifecycle defect (prior generic error with existing Entra session); no `offline_access` without approval. Nginx logs omit query strings; Traefik network attachment still needs deployment-config reconciliation.
- Temporary standard local password login on staging: `DEPLOY_ENVIRONMENT=development` and `DRUPAL_STAGING_LOCAL_LOGIN=1` (default off, all local-password accounts eligible). Host `SERVER_ENV=dev` maps to `development`, production to production. Disable for P4.1/P4.2 and after P4.5 before Phase 4 gate; block synthetic users including ui-administrator and revoke sessions.
- Canvas Translate beta and Gemini Provider lack security advisory coverage; owner accepted staging scope only. Recipe Locale coverage unverified. Review URL guard edge cases, Full HTML and role/security policy in P4.5.
- Nginx hardening not complete (P4.4); deny test directories. P3.1 owner conditionally deferred exactly six fake-site Drupal 9.8.0 Trivy records (four CVEs: CVE-2026-132165, CVE-2026-9082, CVE-2024-55637, CVE-2024-55638) to P4.4. Core/core-recommended 11.4.14 outside affected ranges; require real runtime, pending updates and HTTP denial checks. Exact reviewed report/image and tuples in RUNBOOK; no blanket or future exceptions, no scanner exclusions. Earlier five-record scans are historical; new-record identity not proven. One historical synthetic Gitleaks fingerprint exception is documented.
- Capacity/availability, performance, full network parity, production security and full WCAG/SEO remain subject to later roadmap acceptance. Do not infer clearance from prior clean scans.

## Accepted phases and preservation

- Phase 1 closed; Phase 2 gate accepted 6/6 on 2026-12-16, including P2.5.3, P2.5.4 and P2.6 in agreed staging scope. Evidence: ROADMAP gates, active changelog and PoCs. No production approval.
- P2.5.4 representative component acceptance: Section/Container, Columns, Hero, Rich Text, Accordion; other components registration/availability only. Strict fresh-process CKEditor cold-start inconclusive; raw UK fixture hash change unexplained despite decoded inputs preserved; full create-from-scratch UI and full WCAG not established. No final branding or Webform functionality.
- P2.6 config smoke category 1a checks recursive YAML hashes including language overrides, active Drush status and Symfony YAML selected credential keys; nulls and exact root Webform excluded-element ID allowed. Two final successful runs reported. Owner accepted explicit gaps: no historical page 13 autosave baseline; no separate final Hadolint/Yamllint evidence for changed Dockerfile/stack.
- **Owner drafts:** do not open, modify, discard or publish Canvas 12/13. Page 12 saved revision 20 and 11 autosaved entries preserved; page 13 saved revision 21 preserved, historical autosave unknown. Do not infer loss or preservation of an unobserved baseline.
- Retain synthetic fixtures/drafts as evidence (including Canvas 11 EN 19/19, pages/news 14–17); no unauthorized cleanup. Final P2.6 UI verified first-request translation, reload, URL/HTML preservation and published UK/EN isolation, with no provider failures reported. First AI launch as news_editor and standalone URL before HTML link not separately observed in UI; prior server/local tests do not replace those UI checks.

## Accepted task: P3.1 SEO (closed, 2026-12-18)

- Owner accepted P3.1; final implementation `bbb813f`, closure `389ef98`. Metatag 2.2.8, Schema Metatag 3.1.0 and Simple Sitemap 4.2.3 active. Shared defaults only; optional news description from `[node:summary]`, image from the approved media-image token. UK/EN canonical and OG URL match; DC.*, CollegeOrUniversity/NewsArticle, stable `[site:base-url]` organization ID, sitemap hreflang and unpublished exclusion accepted. Do not invent dates or authors; individual overrides deferred.
- Exact production alone removes global `X-Robots-Tag: noindex, nofollow`; staging remains fail-closed. HTTPS cron, SEO/config smoke and ShellCheck passed per final operator report; 32 Canvas component diffs reviewed. Homepage HTML cache HIT unverified and accepted; no cache-policy change. See changelog for release and test evidence. The additional fixture-only CVE-2026-136716 deferral is recorded in the closure commit; verify its exact evidence before relying on it in later security gates.

## Next task: P3.2 DocRedirectController (not started)

- Read ROADMAP P3.2, SPEC F4, BR-08/09, AC-08 and §5.3. Reuse `university_site.share_url` (class `Validator/ShareUrl.php`, existing Unit/Kernel tests); do not duplicate URL validation or add dependencies.
- TDD Functional tests in a separate PHPUnit DB: missing/wrong bundle/unpublished/denied view, invalid URL and missing host, valid 302, GET/HEAD, exact Location, no-store/max-age=0, page-cache bypass and immediate URL change/unpublish. Check errors are plain text without technical details. Use synthetic fixtures only.
- Implement `/doc/{mid}` in the existing custom module with entity publication/access checks, shared allowlist, TrustedRedirectResponse and page_cache_kill_switch. No fetching/proxying OpenCloud content; public share tokens are not revoked by Drupal unpublish. Keep P3.3+ out of scope.
- Validate targeted Functional tests, lint/stan and staging curl against approved synthetic media; do not follow external redirects or disclose share tokens. Preserve accepted SEO and owner drafts. Apply normal DoD and deployment safeguards; no production changes.

### Current staging baseline

- PHP/cron: `ghcr.io/mzhk-repo/drupal-php@sha256:7bfeed8028155809b3eefd3887900c078b93233665a714a4b14e38a281e1c2ff`
- Nginx: `ghcr.io/mzhk-repo/drupal-nginx@sha256:beeda77ff4422e01d12fa09c8ad9b0e181b7dfaa57058a39dce55632a76e76cb`; prior release PHP `sha256:cdd04602ad1f50b483ddb5daaf50c3f1fe73ef4f88bc7362883d8c2cdf8baeff` and Nginx `sha256:5ee7bae99453ef2b84f22fc8694567b0f4595f28b78892d6e4248136e20b5137` are the rollback references.
- MariaDB: `mariadb:11.4@sha256:221c31c85c2243416cd7067326bc803694243bcf1d1edd3e655bee3e3124a476` — mandatory `MARIADB_IMAGE`; preserve digest, no DB image update.
- Verify actual service specs, images, config revision and health before any operation. Nginx config revision `280e1b5e1dce6d57`; PHP/cron retain the byte-identical prior settings revision `3562d354f2bba4c6`. No full network comparison or independent build-source attestation claimed.

## Confirmed questions and pending design

| Question | Decision |
| --- | --- |
| Q1 | Ukrainian primary; English static pages, menus and optional news translations. |
| Q2 | Up to 10,000 news / 20 GB files; temporary `d7_source` in same MariaDB, remove after cut-over/stabilization. |
| Q3 | One isolated dev/stage stack mirroring production. |
| Q4 | Up to 50,000 views/day, 200 concurrent visitors, ~95% anonymous; 99.5% monthly availability, RPO 24 h, RTO 4 h. |
| Q5 | No SMTP/system email in MVP; static contacts. |
| Q6 | Server-generated OpenCloud lists, manual/developer-scheduled refresh. |

OpenCloud source structures, listing integration/schedules and load-test pacing/duration remain open; see ROADMAP appendix B.

## Source map

- `docs/SPEC.md`, `docs/ROADMAP.md`: contracts, decisions, AC, DoD and gates.
- `AGENTS.md`, `.claude/skills/`, `docs/agents/`: implementation and issue workflow.
- `docs/RUNBOOK.md`, `docs/scripts_runbook.md`: runtime procedures and validation.
- `CHANGELOG.md` + active volume: chronological evidence, release history, rollbacks.
- `docs/poc/`: OIDC, Canvas multilingual/AI/component library, CKEditor and acceptance evidence.
- `Dockerfile`, `docker/`, `docker-stack.yml`, `composer.lock`, `config/sync/`, `web/modules/custom/`: actual implementation. `scripts/dev/seed.php` is disposable Compose fixture tooling only, never staging/production; excluded from runtime images.

Last updated: 2026-12-18.
