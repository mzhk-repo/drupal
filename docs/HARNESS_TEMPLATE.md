# AI Engineering Harness — reusable design and adoption guide

Portable template for any repository, not a mandatory tool list or installation script. Copy into new projects and use it before selecting or changing the harness. Produce a project-specific HARNESS.md. Existing security, approval and repository policies take precedence.

## 1. Mandatory pre-implementation assessment

Before proposing installation or configuration:

1. Establish the project stack, languages, repository size, documentation volume/languages, team and agent clients, OS/remote topology, available CPU/RAM/disk, security/data classification, network restrictions, budget and approval boundaries.
2. Audit existing tools, versions, hooks, MCP servers, instructions, memory, indexes and pain points using bounded read-only diagnostics. Identify duplicated functionality and existing native alternatives.
3. Research the current market as of the actual assessment date. Check official repositories, releases, docs, supported clients, licenses, maintenance, known security issues and credible independent evaluations. Compare current candidates with newer alternatives and with doing nothing. Record dated source URLs and versions; distinguish vendor claims from measured results. If external research requires approval, issue a WEB_READY handoff or request approval; do not silently skip or invent current findings.
4. For each candidate assess task fit, language coverage, retrieval quality, token/latency cost including setup and maintenance, local resource use, portability, data egress, permissions, index freshness, failure modes and rollback. Reject unnecessary complexity.
5. Propose a minimal project-specific profile and alternatives, including exact configuration paths, scopes, exclusions, update triggers, verification commands, fallback and estimated costs. Mark unknowns. Obtain explicit approval before installation, indexing, embeddings, hooks, MCP registration, external processing or background jobs.

Do not treat the examples below as current verified installation syntax. Check the installed version and official documentation before implementation.

## 2. Candidate catalog and configuration profiles

| Need | Candidates / alternatives | Minimal profile |
| --- | --- | --- |
| Agent runtime | Codex, Copilot, other supported clients | One primary agent, scoped permissions, explicit approval for parallel agents |
| Instructions | AGENTS.md, client-native instruction files | Shared policy plus thin client-specific adapters if needed |
| Exact retrieval | rg, git grep, direct reads | Current checkout, bounded output; no index |
| Structural code retrieval | CodeGraph, language server, native symbol tools, alternative code indexes | Project-local index of relevant source only; CLI or approved MCP |
| Documentation retrieval | QMD, rg, SQLite FTS, native search | Scoped Markdown BM25; add vectors only after measured need |
| Output efficiency | RTK, native quiet/JSON/filter options | One compression layer; preserve raw evidence |
| Engineering workflows | Matt Pocock skills, native TDD/review, other maintained skills | Small relevant set, no automatic chains |
| Minimality | Ponytail or native minimal-diff rules | Reuse existing code; never weaken correctness/security |
| Continuity | Markdown bootstrap/checkpoint, native handoff, task tracker | Portable, versioned sources; no duplicate memory store |
| Runtime evidence | Deterministic shell/Python/CI manifest | Local machine-generated allowlisted metadata; no secrets |
| External documentation | Context7, official docs, operator | Approved scoped access; no automatic external processing |
| UI/web verification | Operator, browser tools, Playwright | Manual handoff by default where required; narrow approved exceptions |
| Task graph / memory | Existing tracker, Beads, local memory frameworks | Add only for demonstrated coordination/retrieval gaps |

### QMD — optional documentation index

Use when documentation discovery is costly and exact text search is insufficient. Skip for small docs or known paths. Start with lexical BM25; compare multilingual retrieval before considering vectors.

Illustrative per-repository configuration (verify schema):

```yaml
collections:
  example-docs:
    path: /absolute/path/to/repository/docs
    pattern: "**/*.md"
    includeByDefault: false
    ignore:
      - "**/archive/**"
      - "**/.archive/**"
      - "**/generated/**"
      - "**/private/**"
    context:
      "/": "Project-specific documentation scope"
```

Use qmd search "<topic>" -c example-docs -n 3 (up to five normally); read relevant source sections. Keep collection names unique, especially across worktrees. No automatic Git pull or executable update hooks. Refresh derived indexes after relevant changes; check scope and freshness. Exclude sensitive docs explicitly, not just by extension. Keep index outside Git. If BM25 fails, benchmark vsearch/query with approved local models and resource limits; do not enable by default. CLI first; MCP only when it measurably improves workflow. Fallback: rg/direct reads.

### CodeGraph — optional structural index

Use for nontrivial codebases where symbol relationships, callers and impact analysis are expensive. Check actual language/framework support and dynamic dispatch limitations. Choose index scope for owned source and necessary interfaces/tests; exclude dependencies, generated assets, binaries, secrets, dumps and irrelevant trees using supported settings. Verify index is local/ignored and tied to correct checkout/worktree. Prefer existing MCP explore if approved, otherwise CLI; no duplicate indexing across clients. Refresh/rebuild only when needed and authorized. Compare with LSP, native symbol search and rg. Fallback: targeted source inspection. Record exact version-specific setup commands in project HARNESS.md after research.

### RTK and skills

Prefer native bounded output for simple commands; add RTK only if representative outputs shrink without losing diagnostics. Inspect hooks, avoid double compression, preserve raw evidence and never rerun mutations just to recover output. Skills should be versioned or traceable to upstream, selected by task and compatible with guardrails. Ponytail/minimality is not permission to skip validation. No automatic subagents or hidden LLM pipelines.

### Project memory and runtime

Recommended optional layout:

```text
AGENTS.md
docs/AI_CONTEXT.md
docs/AI_STATE.md
docs/HARNESS.md
docs/HARNESS_TEMPLATE.md
docs/hello-world.md
.local/                  # ignored derived state
```

Use existing SPEC, ROADMAP, ADR, RUNBOOK and CHANGELOG rather than creating parallel sources. Bootstrap target 500–1200 tokens, checkpoint 300–800 as soft guidance. Read only relevant sections. Checkpoint records task ID, branch/base, dirty-state implications, verified evidence, blockers, approvals and next actions. Update stable context only for durable changes. If concurrent work is authorized, use per-task checkpoints or existing tracker rather than overwriting another agent's state.

For deployed systems, prefer a deterministic snapshot with schema version, environment identity, UTC observation time, relevant artifact/config revisions and provenance where verifiable. Allowlist fields, exclude secrets, validate target, write atomically, preserve last good snapshot on failure, and keep derived data out of Git. Refresh after verified runtime changes or on demand. Distinguish observed service specs, actual running artifacts and application health. No timer or pipeline hook without approval.

### Build, test and security harness — optional, stack-specific

Assess native build cache and multi-target graph tools (e.g. BuildKit/Buildx Bake for Docker), CI runners, reusable isolated test services and package-native audits before adopting them. Compare with sequential builds and disposable test environments; do not require Docker, Swarm or any Drupal-specific component in other projects.

- Define profiles: DEV targeted cached builds/tests; ACCEPTANCE task gates and exact verified artifact reuse where eligible; SECURITY periodic/advisory/dependency-triggered scans and selective refresh; RELEASE clean reproducible build, blocking checks and immutable artifact promotion. Set cadence, freshness and triggers per project; never skip mandatory gates or call skipped checks PASS.
- For shared build graphs, use one approved entry point, identical common inputs, explicit target groups and selective cache invalidation where supported. Verify resolved config, actual stage execution, artifact provenance and equivalent shared assets; fail closed on unsupported refresh. Measure cold/warm and multi-target wall time, stage counts and outputs; label comparisons with changed inputs or target counts as observational. Avoid extra benchmark builds without a justified budget.
- Reuse a test environment only with proven isolation: separate least-privilege test DB/schema and credentials, no active data mounts or public ports, test-only writable filesystem, internal endpoint, resource limits and stop/restart/cleanup. Derive runtime UID/GID and secret ownership from the selected image, not hard-coded host assumptions. Refresh dependencies/image when inputs change; use targeted mounts for compatible code-only iterations. Document provisioning/recovery and verify on a fresh host before claiming portability.
- Use package-native audits alongside image scanners; verify advisory source coverage, DB freshness, exact artifact IDs and finding-specific approvals. No blanket exclusions or automatic security waivers. Verify tool artifacts against trusted version-specific checksums/signatures even if an updater reports no-op; version and internal archive digest alone are insufficient. Keep private raw evidence and record PASS/FAIL/BLOCKED/SKIPPED/UNVERIFIED separately.
- Set build/test budgets and checkpoints. Reuse successful evidence only for unchanged relevant inputs; rerun failed tests and affected regressions after fixes. Promote exact verified artifacts by immutable registry digest; distinguish local image ID, source commit and registry digest. Never rebuild after acceptance merely to publish. Record rollback and separate deployment authorization.
- Do not duplicate a scenario across test levels unless explicitly required or justified by a regression risk; retain evidence for each applicable acceptance criterion.

**Acceptance defect triage:**
- A new regression blocks acceptance.
- A pre-existing non-critical defect may be tracked separately and does not block unrelated acceptance after explicit owner approval; document evidence, impact, residual risk and follow-up.
- A defect with unknown impact requires time-boxed diagnosis; if impact remains unknown, report a blocker rather than assume it is harmless.
- A critical defect blocks acceptance regardless of when it originated.

These rules do not waive mandatory security gates or AC/DoD. Record any owner-approved exception explicitly; never label an unverified check PASS.

## 3. Selection record (complete before implementation)

Assessment date: YYYY-MM-DD
Project / stack / clients:
Constraints / available resources:
Existing baseline:
Sources (dated URLs, versions, evidence):

| Candidate | Alternative / no-tool baseline | Benefit and cost | Security / compatibility | Decision and rationale |
| --- | --- | --- | --- | --- |
| TBD | TBD | TBD | TBD | adopt / pilot / defer / reject |

For each adopted tool record version, install scope, configuration path and exact settings, included/excluded data, permissions, update policy, verification, fallback, rollback and owner approval. Record rejected tools briefly to avoid repeating the same research.

## 4. Pilot and acceptance

Use representative real or synthetic tasks: exact identifier lookup, cross-file code flow, historical documentation discovery, regression diagnosis and session resume. Compare baseline against proposed harness with the same task/model/effort where practical. Measure task success, evidence accuracy, input/output tokens when available, tool calls, wall time, index maintenance and local resource use. Bytes are only a proxy for tokens; subscription quota savings cannot be inferred directly. Include cold/warm index cases and stale/missing-index fallback. Define acceptance thresholds with the owner; do not claim savings without measurements. Reject or simplify tools that add cost without sufficient benefit.

After approval implement in small reversible steps; validate each component, document actual versions/configuration and deviations in HARNESS.md, add only necessary routing rules to AGENTS.md and keep bootstrap concise. Never overwrite user settings or install globally without approval. Reassess on major stack/client changes, upstream deprecation, security advisories or demonstrated retrieval failures; no recurring background research by default.

## 5. Required deliverables

A dated assessment with sources and alternatives; a proposed project-specific configuration and approval list; after implementation, a verified HARNESS.md, relevant minimal AGENTS.md changes, test evidence, known limitations and rollback instructions. If blocked, state what is missing and do not present a proposed configuration as installed.
