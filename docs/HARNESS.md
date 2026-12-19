# AI Engineering Harness — Drupal

Inventory and operating profile, updated 2026-12-19. This is descriptive, not an authorization policy. Applicable AGENTS.md, SPEC, ROADMAP and RUNBOOK take precedence. Host settings are not tracked in this public repository.

## Status and scope

- Repository checkout: /opt/drupal; remote development through VS Code SSH; Codex CLI/extension is the primary engineering agent. Copilot and Antigravity are optional clients, not required integrations.
- QMD CLI installation and BM25-only configuration are owner-confirmed; exact installed version, YAML and index freshness have not been independently inspected.
- CodeGraph, RTK, Ponytail and Matt Pocock skills are the established harness components; actual installed versions, hooks, MCP registration and global Codex settings require host verification. Do not infer technical enforcement from policy.
- AI_STATE and the runtime snapshot generator are present on the documentation branch; deployment/merge and live snapshot execution are not established by this inventory.

## Components and routing

| Component | Project profile | Use / boundary |
| --- | --- | --- |
| Codex | Single agent by default; global ~/.codex/AGENTS.md and repo AGENTS.md | No subagents, external AI processing or extra sessions without explicit approval; verify technical controls separately |
| CodeGraph | Repository-local .codegraph/ index; MCP explore when configured, CLI fallback | Symbols, callers, dependencies, impact; no automatic index creation/rebuild |
| ripgrep (rg) | Native CLI, current checkout | Exact identifiers, task IDs, text, config and non-indexed files |
| QMD | CLI, drupal-docs collection, BM25 only | Ranked Markdown discovery; 3–5 results; no vector/hybrid or MCP by default |
| RTK | Shell output compression; prefer normal commands when hooks active | Preserve evidence; recover raw output when needed; never rerun mutations solely for output |
| Ponytail | Minimal implementation; preferred full mode if configured | Reuse existing code, preserve security, correctness and intentional debt markers |
| Matt Pocock skills | Selective TDD, diagnosing-bugs, grilling, review and handoff as available | No automatic skill chains; skill invocation grants no restricted permissions |
| Context7 | Approved project MCP per AGENTS.md | Library documentation only under applicable external research approval |
| Dot / operator | Manual UI_READY and WEB_READY handoffs | Browser acceptance and web research; no secrets; no automatic delegation channel |
| GitHub / gh | Issues, triage labels, source history | Follow docs/agents/; writes require applicable approval |

## QMD profile

Owner-reported setup follows the recommended CLI profile. Expected configuration in ~/.config/qmd/index.yml (illustrative, compare with actual file; preserve other collections):

```yaml
collections:
  drupal-docs:
    path: /opt/drupal/docs
    pattern: "**/*.md"
    includeByDefault: false
    ignore:
      - "**/archive/**"
      - "**/.archive/**"
      - "**/node_modules/**"
      - "**/vendor/**"
    context:
      "/": "Drupal 11 university portal documentation"
      "/poc": "Proofs of concept and acceptance evidence"
      "/changelogs": "Implementation history and release evidence"
      "/agents": "Agent workflows and project conventions"
```

No embeddings, semantic/hybrid search, MCP daemon or update commands that mutate Git. Index documentation only; exclude secrets, runtime artifacts and unrelated repositories. Index is derived local state, not a source of truth. The host user timer `qmd-drupal-docs.timer` refreshes hourly while the user systemd session runs. Its wrapper stops if the collection scope changes, an update command or processor appears, or a project-local QMD config is introduced. Inspect configured update hooks before manual `qmd update` (which may affect other collections). Use current CLI help if syntax differs.

```sh
qmd --version
qmd collection list
qmd status
qmd search "OpenCloud redirect validation" -c drupal-docs -n 3
rg -n 'P3\.2' docs/ROADMAP.md
```

Read the relevant source section after retrieval. Use rg if QMD is stale, missing or insufficient. Directly read known files. Do not run equivalent searches across all tools by default.

## CodeGraph and RTK

CodeGraph: use codegraph_explore when registered, or codegraph explore "<symbol or question>" from an indexed checkout. Verify .codegraph/ exists and relevant custom PHP/JS is indexed; avoid vendor, generated assets, dumps and secrets. Use rg/direct reads for exact text, YAML, stale results or unsupported languages. Do not assume Drupal dynamic dispatch is fully represented.

RTK: check rtk --version and rtk gain; inspect active hooks through the client. Avoid double compression. Use rtk bypass for safe commands when exact output is required. Capture raw evidence on initial state-changing execution. Compression is not proof omitted errors are absent.

## Memory and continuity

| Source | Role |
| --- | --- |
| AGENTS.md | Mandatory policies and routing |
| docs/hello-world.md | Read-only session entry |
| docs/AI_CONTEXT.md | Stable bootstrap and source map |
| docs/AI_STATE.md | Current task, checkpoints, evidence, blockers, next action |
| SPEC / ROADMAP / ADR / RUNBOOK | Authoritative contracts and procedures |
| CHANGELOG / PoC / Git | Historical evidence |
| .local/ai-runtime-staging.json | Generated local Swarm observation, never commit |

Update AI_CONTEXT only for durable changes; AI_STATE at meaningful checkpoints and before handoffs. No automatic background LLM summarization. Runtime snapshot: on verified staging manager, SERVER_ENV=dev bash scripts/ai-runtime-snapshot.sh; see scripts_runbook.md. Refresh after verified release/rollback or when needed. Checkout HEAD is not image provenance; replica counts are not health. No live execution verified here.

## Build harness

Use `scripts/build-images.sh` as the single build-only entry point and ROADMAP §1.2 profiles. `docker-bake.hcl` defines runtime (php, nginx), validation (php-dev), and security (all three) groups with a shared Dockerfile/context. DEV builds one target with cache; SECURITY pulls bases and selectively invalidates php-build, php-base, composer-bin and nginx (Nginx only); RELEASE pulls and disables cache for both runtime targets. ACCEPTANCE reuses an exact verified runtime pair when eligible; build only if required. Check clean source, unique tags, builder/context, `--print` when configuration changes, stage logs and matching assets. No automatic scheduled job or deployment is installed by this policy.

P3.2 SECURITY remediation (2026-12-19, agent-reported; source `aec2ec3a80e4d3fb2daa242d0079f654efebb674`): Buildx Bake produced three local images in 193.85 s versus 233.62 s for the prior two-image sequential build (39.77 s / 17.0% less elapsed time). One PHP extension compilation (71.1 s) versus two previously; dependency changes and extra target make this an observational comparison, not a controlled benchmark. Source/assets matched; 180 runtime Composer packages matched the lock. Runtime/full audits returned zero advisories; Trivy 0.76.2 reported only seven previously approved fixture records per image, no OS HIGH/CRITICAL, and debug logs confirmed Alpine advisory repository 3.24. Scan times 8.16/7.53 s exclude DB preparation. Keep Composer audit independent of Trivy; verify advisory coverage, DB freshness and exact artifact IDs, not exit status alone. No new scanner exceptions.

Composer CLI 2.11.4: operator-reported PHAR SHA-256 `564e8ef1c09f08d3e3244b652e61379ee5153a8ea014debce0490ac9f81ec8de` matched the official [Composer release history](https://getcomposer.org/download/) per ChatGPT review. `self-update` was a no-op; embedded PHAR digest and version alone do not prove official artifact identity. Future improvement: explicit build-time verification against a trusted version-specific checksum, even on no-op; not implemented. Retain exact verified artifacts for acceptance, record source SHA separately from documentation HEAD and registry digest separately from local image ID. P3.2 zero-build ACCEPTANCE was completed (agent/operator-reported; closure 55f8dda).

## Verification and operational boundaries

Project-approved checks include PHPStan, PHPCS, PHPUnit, Gitleaks, Trivy, Hadolint, ShellCheck, Yamllint, SOPS/age and Composer checks; see AGENTS.md and task DoD. Use smallest sufficient checks, staging-first and synthetic fixtures; no production without separate authorization. Never expose secrets, owner drafts or private runtime artifacts. Browser and web handoffs must include scope, expected evidence and blockers; validate returned evidence.

## Host audit (read-only)

From the intended checkout, check command -v codex qmd codegraph rg rtk; individual --version commands; codex mcp list; qmd collection list and status; rtk gain; git status --short; presence of .codegraph/; applicable skill inventory and active client hooks. Inspect only relevant redacted settings in ~/.codex/config.toml and ~/.config/qmd/index.yml; never dump credentials or authentication files. Verify actual subagent controls, QMD scope, no unexpected update hooks, and fallback behavior. Record versions and deviations only when observed. No installation, indexing, embedding, hook changes or external integrations during audit.

Review this profile when tools or durable configuration change; keep volatile versions and measurements in dated evidence rather than duplicating them throughout project memory. For a new project or major harness redesign, use HARNESS_TEMPLATE.md.

## Reusable Test Harness — approved policy, existing-host validation reported

Owner decision 2026-12-18: reusable Test Harness is the default for TDD, Unit/Kernel/Functional and static checks; existing staging is for integration acceptance, smoke, UI/E2E and final runtime verification. A dedicated test Swarm service on the same cluster is permitted within approved scope, not a full staging clone. Reuse php-dev and targeted mounts; no routine rebuild/deploy for mounted code changes. Never expose ports or staging credentials/data mounts; require proven separate PHPUnit database grants, filesystem and internal HTTP endpoint before Kernel/Functional. Reuse verified test_php; if isolation or source compatibility cannot be established, report the blocker. Existing AC/DoD and production approval remain unchanged.

Do not duplicate a scenario across test levels unless explicitly required or justified by a regression risk; retain evidence for each applicable acceptance criterion.

**Acceptance defect triage:**
- A new regression blocks acceptance.
- A pre-existing non-critical defect may be tracked separately and does not block unrelated acceptance after explicit owner approval; document evidence, impact, residual risk and follow-up.
- A defect with unknown impact requires time-boxed diagnosis; if impact remains unknown, report a blocker rather than assume it is harmless.
- A critical defect blocks acceptance regardless of when it originated.

These rules do not waive mandatory security gates or AC/DoD. Record any owner-approved exception explicitly; never label an unverified check PASS.

Architecture selected: dedicated resource-limited Swarm service using existing php-dev, placement on the image/checkout node, no registry resolution or published ports; separate test DB/user on existing MariaDB, isolated settings and writable test sites; loopback PHP server with Drupal router (smoke compatibility reported). No staging secrets or data mounts. Verify local image, grants and denied staging DB access, mounts, endpoint identity, current source, minimal Kernel/Functional smoke and stop/restart before documenting commands as verified.

P3.2 preflight (2026-12-18, agent/operator-reported): clean source `0c44d71c1420201ba88b328de4e6cd0e9250816c`; Buildx 0.39.1 supports selective invalidation; Bash syntax, ShellCheck, five invalid-argument cases and modeled dirty-checkout rejection passed. Staging four services 1/1; HTTPS `/` and `/healthz` 200. DEV 2/2: initial 45.90 s, warm 1.07 s, same image ID `sha256:3e124179cddb85ba247016085ee623d01c035d7ef831ce14746a4069407d8751` (42.9x for this unchanged-input repeat; not a cold-build baseline). Stage-level logs incomplete. SECURITY 0/1; no additional ACCEPTANCE/RELEASE builds. Initial Test Harness blockers resolved in checkpoint 2 (see below).


Checkpoint 2 (agent-reported): `drupal_test` uses the local php-dev image, dedicated `drupal_harness_test` DB/user with schema-only grants (synthetic create/drop and denied active DB read verified), test-only secret/settings, no published ports or staging data mounts, read-only custom module mount with matching file SHA-256. PHP router listens on loopback `127.0.0.1:8888`; HTTP marker verified shared filesystem. Writable public path fixed; Kernel 1 test/11 assertions/3.34 s, Functional 1/21/10.93 s, Unit/PHPCS/PHPStan smoke passed. Scale to zero and restart verified. Full staging data invariance and setup duration not measured. Host wrapper provisioning/recovery remains a follow-up in ROADMAP 3.2.4.

Checkpoint 3 (2026-12-19, agent-reported): candidate `e7ef57ee8023aac8a207677f926af036830a225d` (GitHub HEAD independently confirmed at checkpoint); clean checkout reported, `drupal_test` scaled to zero. RED 1 Functional test/2 assertions/15.99 s (missing route 404 instead of 302). GREEN 1 Functional test/35 assertions/15.91 s, including 403/404 and unrelated route; Unit+Kernel 2 tests/25 assertions; composer lint, composer stan, changed YAML Yamllint and targeted Gitleaks passed. No external redirects in final run. Five earlier Functional reruns and two further reruns after subscriber introduction were reported; do not infer total elapsed time. Route-specific main-request subscriber `DocRedirectResponseSubscriber` priority -1 follows core FinishResponseSubscriber priority 0, adds no-store/max-age=0 preserving other directives; kill switch and TrustedRedirectResponse retained. DEV 2/2, SECURITY 0/1; no additional builds/deploys. Full PHPUnit suite, full security scan and staging acceptance not performed.

Checkpoint 4 (2026-12-19, agent-reported): after dependency refresh, derive test service UID/GID from the actual php-dev image (82:82 in this candidate, not a universal constant) and align only test-secret ownership and test filesystem permissions. Five BasicHtmlEditorTest failures in the initial 37-test run were attributed to UID mismatch; all five plus DocRedirectControllerTest passed on rerun (6 tests/100 assertions), with no other reported failures/errors. DB isolation, mounts and loopback endpoint rechecked; service stopped at 0/0. Do not rerun successful checks without changed inputs or a justified regression risk. At checkpoint 4, fresh-host provisioning/recovery and staging acceptance were pending. P3.2 staging acceptance subsequently closed; fresh-host provisioning remains open (ROADMAP 3.2.4).
