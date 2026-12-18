# AI Engineering Harness — Drupal

Inventory and operating profile, 2026-12-18. This is descriptive, not an authorization policy. Applicable AGENTS.md, SPEC, ROADMAP and RUNBOOK take precedence. Host settings are not tracked in this public repository.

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

Use `scripts/build-images.sh` and ROADMAP §1.2 profiles; prefer cached targeted DEV builds, selective SECURITY refresh and fresh scans of accepted digests. Host Buildx and Trivy versions/cache and timing remain unverified. No automatic scheduled job or deployment is installed by this policy.

## Verification and operational boundaries

Project-approved checks include PHPStan, PHPCS, PHPUnit, Gitleaks, Trivy, Hadolint, ShellCheck, Yamllint, SOPS/age and Composer checks; see AGENTS.md and task DoD. Use smallest sufficient checks, staging-first and synthetic fixtures; no production without separate authorization. Never expose secrets, owner drafts or private runtime artifacts. Browser and web handoffs must include scope, expected evidence and blockers; validate returned evidence.

## Host audit (read-only)

From the intended checkout, check command -v codex qmd codegraph rg rtk; individual --version commands; codex mcp list; qmd collection list and status; rtk gain; git status --short; presence of .codegraph/; applicable skill inventory and active client hooks. Inspect only relevant redacted settings in ~/.codex/config.toml and ~/.config/qmd/index.yml; never dump credentials or authentication files. Verify actual subagent controls, QMD scope, no unexpected update hooks, and fallback behavior. Record versions and deviations only when observed. No installation, indexing, embedding, hook changes or external integrations during audit.

Review this profile when tools or durable configuration change; keep volatile versions and measurements in dated evidence rather than duplicating them throughout project memory. For a new project or major harness redesign, use HARNESS_TEMPLATE.md.
