# AI_CONTEXT

Project bootstrap and source map, not release history or runtime authority. Read AGENTS.md first; load only relevant sources. Source contracts and actual Git/runtime state take precedence.

## Project and architecture

- Replace Drupal 7 with Drupal 11, preserving the news archive, files, aliases and migration redirects. Standard profile with selected Drupal CMS components; no full CMS recipe set.
- Ukrainian primary; English for static pages, menus and optional explicitly requested news translations. D7 migration is Ukrainian-only.
- Swarm staging: Cloudflare Tunnel → Traefik → Nginx → PHP-FPM; separate MariaDB and cron. `tunnel-net` connects cloudflared/Traefik, `drupal-net` connects Traefik/Nginx, and the application overlay permits outbound HTTPS. PHP and MariaDB have no public ports.
- Stack name `drupal` and resource/variable contracts are shared across isolated staging and production clusters; values and data differ. Persistent bind mounts under `/srv/drupal/data/`. Never run two MariaDB services against the same bind source. Swarm manager is labelled `drupal=primary`; verify actual context before operations.
- Staging public origin: `https://site.pinokew.buzz`. Direct ingress origin must be established on the actual host (ROADMAP §1.1); do not assume published ports or route through Cloudflare for direct-ingress checks.
- Production not authorized. Entra, OpenCloud, SOPS/age, Borg and full deployment automation follow ROADMAP; do not treat planned contracts as runtime evidence.

## Rules that remain in force

- Staging-first (2026-12-10) and Swarm-only integration/deployment/acceptance from P2.6 (2026-12-16). Use the existing staging stack; no additional stack, clone or Compose prerequisite without explicit approval. Static checks, builds/probes and php-dev/CI tests with separate PHPUnit databases are permitted. Routine staging tests within approved scope still require deployment/rollback safeguards.
- Owner decision 2026-12-18: reusable Test Harness is the default for TDD, Unit/Kernel/Functional and static checks; existing staging is for integration acceptance, smoke, UI/E2E and final runtime verification. A dedicated test Swarm service on the same cluster is permitted within approved scope, not a full staging clone. Reuse php-dev and targeted mounts; no routine rebuild/deploy for mounted code changes. Never expose ports or staging credentials/data mounts; require proven separate PHPUnit database grants, filesystem and internal HTTP endpoint before Kernel/Functional. Reuse verified test_php; if isolation or source compatibility cannot be established, report the blocker. Existing AC/DoD and production approval remain unchanged.
- Preserve unrelated changes, data, secrets and editorial drafts; never run destructive tests against the active database or repeat site installation. Production operations require separate explicit authorization.
- Export Drupal configuration through Drush; never manually edit `config/sync` or `vendor/`. No unapproved dependencies or patches outside SPEC §§0.3, 3.2. Review complete diffs, run applicable DoD, record evidence and remaining limitations. Do not repeat accepted tests without a regression reason.
- **Temporary local environment contract:** until SOPS + age is implemented, keep reviewed staging environment, deployment and validation inputs in the existing local, Git-ignored `.env` with mode 0600. Reuse these values rather than requiring repeated manual entry; use `STAGING_URL`, the verified `SWARM_BASE_URL`, `NEWS_URL` when applicable and `SERVER_ENV`. Load only required non-secret keys for diagnostics; never source an untrusted file or print its contents. Existing temporary handling of sensitive inputs is not permission to commit secrets, expose them in logs, or replace runtime Swarm secret files. Migrate to the approved SOPS/age contract in Phase 4; keep `.env.example` names-only when adding keys.
- Public repository: no plaintext secrets in Git, exports, artifacts or reports. `settings.php` reads runtime secret files. Preserve trusted-proxy/network boundaries and immutable runtime images.
- Use roadmap validation contracts and approved tools. Runtime reports from operators/owners are documented evidence, not independently reproduced tests.

- Build/validation profiles: DEV cached targeted checks; ACCEPTANCE reuse eligible exact verified images and task AC; SECURITY weekly/triggered fresh scans and selective package-layer refresh; RELEASE clean build and blocking scan. Use `scripts/build-images.sh` with shared Buildx Bake targets (SECURITY includes php-dev). Keep Composer audit independent of Trivy; verify advisory coverage and artifact integrity. See ROADMAP §1.2, HARNESS and scripts runbook. No routine full rebuild or scan for unchanged dependency inventory; explicit task/CI checks remain mandatory.

- Test Harness validated in P3.2 per agent report; see HARNESS and scripts runbook for existing-host usage. Derive test UID/GID and secret ownership from the selected php-dev image; recheck isolation on refresh. Keep transient test services stopped between sessions; provisioning/recovery documentation pending. Route-specific cache policy must survive Drupal response subscribers; see P3.2 source and tests.

## Stable content and security boundaries

- Drupal 11, PHP 8.5, MariaDB 11.4, Canvas, Canvas Translate, university_theme and Gin; exact package versions in composer.lock and build definitions. Immutable PHP/cron and Nginx images with matching compiled assets.
- AI translation preserves exact URLs, HTML and existing translations; partial drafts require review. Preserve valid NULL inputs and existing URL guard, filtering and patch contracts. See SPEC and Canvas PoCs.
- Editorial Basic HTML only; Full HTML administrator-only. Preserve role and alias restrictions, news archive, media and accepted editorial behavior.
- No SMTP or functional email forms in MVP. Webform is a mandatory Palette dependency only; preserve closed Contact form, disabled handlers and restricted access.
- OpenCloud uses the shared HTTPS allowlist validator, fails closed on missing host, and public shares are not confidentiality controls. See SPEC F4 and ROADMAP P3.2 onward.
- OIDC staging PoC is not production acceptance. Temporary staging local password login must be disabled for P4.1/P4.2 and after P4.5 before Phase 4 gate; block synthetic users and revoke sessions. No offline_access without approval.
- Staging and unknown environment values must remain noindex, nofollow; only exact production removes the restriction. No cache-policy change merely to obtain homepage HTML HIT.
- Preserve owner Canvas drafts 12/13: do not open, modify, discard or publish. Preserve synthetic fixtures/drafts including Canvas 11 EN and pages/news 14–17; no unauthorized cleanup.
- Security deferrals are fixture/report-specific, not blanket exceptions or scanner exclusions. P4.4/P4.5, production security, full network parity, performance, WCAG and full acceptance remain subject to ROADMAP gates.

## Working state and evidence

Read `docs/AI_STATE.md` when continuing work. Read `.local/ai-runtime-staging.json` only when relevant; it is a local generated observation, not a release manifest or proof of health. Refresh on the verified staging manager when needed; see scripts runbook.

Phase 1/2 and P3.1 acceptance are scoped, not production clearance. Detailed prior contracts, accepted gaps, deferred findings and rollback references are preserved in the [pre-migration context](https://github.com/mzhk-repo/drupal/blob/dc60730ca71dbf25a7e6a79ecb0068da7c363c68/docs/AI_CONTEXT.md). Consult it alongside authoritative sources when those topics matter; do not load it routinely.

## Source map

- `docs/SPEC.md`, `docs/ROADMAP.md`: contracts, decisions, AC, DoD and gates.
- `AGENTS.md`, `.claude/skills/`, `docs/agents/`: implementation and issue workflow.
- `docs/RUNBOOK.md`, `docs/scripts_runbook.md`: runtime procedures and validation.
- `CHANGELOG.md` + active volume: chronological evidence, release history, rollbacks.
- `docs/poc/`: OIDC, Canvas multilingual/AI/component library, CKEditor and acceptance evidence.
- `Dockerfile`, `docker/`, `docker-stack.yml`, `composer.lock`, `config/sync/`, `web/modules/custom/`: actual implementation. `scripts/dev/seed.php` is disposable Compose fixture tooling only, never staging/production; excluded from runtime images.

Use task IDs and targeted searches; CodeGraph for indexed code structure, rg for exact text, and approved local document search if available. Read source sections rather than whole documentation trees. Update this file only for material durable changes.
