## Agent skills

### Issue tracker

Issues are tracked in GitHub Issues for `mzhk-repo/drupal`. See `docs/agents/issue-tracker.md`.

### Triage labels

Use the default triage labels. See `docs/agents/triage-labels.md`.

### Domain docs

This is a single-context project. See `docs/agents/domain.md`.

## Project workflow

Read `docs/AI_CONTEXT.md` for orientation and `docs/AI_STATE.md` when current work matters. Read only relevant SPEC, ROADMAP, ADR and active changelog sections. Source contracts, Git and verified runtime take precedence over summaries. Update AI_STATE at meaningful checkpoints and AI_CONTEXT only for durable changes. Runtime snapshots are generated locally with `bash scripts/ai-runtime-snapshot.sh` on the verified staging manager; never commit them. Follow the applicable project skill in `.claude/skills/`.

### Testing environment

Staging-first testing (owner decision, 2026-12-10): the existing staging `drupal` stack is ephemeral and dedicated to testing. Test all changes directly on staging by default; do not deploy an additional isolated stack, clone the site, or bring up a separate Compose test environment unless the owner explicitly instructs it. Routine staging test deployments within the approved task do not require a separate environment-selection approval. Keep normal automated checks, PHPUnit-managed test databases, synthetic fixtures, deployment verification and rollback safeguards; never point destructive test routines at the active site database or delete existing data/secrets without explicit authorization. Production remains separately authorized. If a test cannot safely run on staging, report the blocker and request an explicit decision rather than silently creating another stack.

Owner decision 2026-12-18: reusable Test Harness is the default for TDD, Unit/Kernel/Functional and static checks; existing staging is for integration acceptance, smoke, UI/E2E and final runtime verification. A dedicated test Swarm service on the same cluster is permitted within approved scope, not a full staging clone. Reuse php-dev and targeted mounts; no routine rebuild/deploy for mounted code changes. Never expose ports or staging credentials/data mounts; require proven separate PHPUnit database grants, filesystem and internal HTTP endpoint before Kernel/Functional. Reuse verified test_php; until validated, report the blocker. Existing AC/DoD and production approval remain unchanged.

### Structure

`web/modules/custom/` contains project modules; `config/sync/` contains exported Drupal configuration; `docker/` holds image configuration; `scripts/` holds operational scripts; `docs/` contains project documentation. See roadmap §1.3 for the target tree.

### Constraints

- Export configuration with `drush config:export`; never edit `config/sync` manually. Do not modify `vendor/`.
- This repository is public. Never commit plaintext secrets or other sensitive data; review all changes, including `config/sync/`, before committing. Use the specified SOPS/age workflow for encrypted secrets. Keep production code immutable.
- Do not add modules or packages outside the approved lists in `docs/SPEC.md` §§0.3 and 3.2 without an explicit decision.
- Preserve unrelated work and obtain explicit authorization for production changes.

### Build and validation

Use the DEV, ACCEPTANCE, SECURITY and RELEASE profiles defined in ROADMAP §1.2. Default to DEV for iterations; do not run full clean builds or Trivy without a profile trigger. Use `scripts/build-images.sh` and the script runbook; record skipped checks explicitly. Long-running operations remain subject to operator approval and existing staging safeguards.

### Approved tools and checks

The approved tools are Context7 MCP, PHPStan, PHPCS, PHPUnit, Gitleaks, Trivy, Hadolint, ShellCheck, Yamllint, SOPS and age; see `docs/SPEC.md` §0.3. Roadmap D6 identifies proposed test-only tools requiring approval.

Once the corresponding files and dependencies exist, use `composer validate` and `composer audit`, `vendor/bin/phpcs`, `vendor/bin/phpstan analyse`, `vendor/bin/phpunit`, `shellcheck scripts/*.sh`, `yamllint`, `hadolint` and `trivy` as applicable; build with `docker compose build` when the Compose configuration exists. Check the relevant roadmap task for exact commands and acceptance criteria. These commands are not yet verified against an implemented project.

### Script categories

- **1a:** checks and diagnostics without reading secret values or using SOPS; `verify-env.sh` is the specified specialized exception.
- **1b:** environment preparation without SOPS; follow the secret-handling restrictions of the relevant roadmap task.
- **2:** operational scripts such as backup and restore that may require secrets; follow the environment contract and use safe temporary storage. `dev-init.sh` is a dev-only exception without SOPS.

See `docs/ROADMAP.md` and `docs/scripts_runbook.md` when available for exact contracts.
