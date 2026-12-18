# AI_STATE

Last updated: 2026-12-18 (initial checkpoint migrated from `docs/AI_CONTEXT.md`)
Source checkpoint: `dc60730ca71dbf25a7e6a79ecb0068da7c363c68` (not a claim about the current checkout)
Task: P3.2 — DocRedirectController
Status: in_progress (preflight accepted; DEV builds complete; implementation not started; Test Harness blocked)

## Previous milestone

P3.1 SEO accepted; implementation `bbb813f`, closure `389ef98`. Phase 1 and Phase 2 accepted within documented staging scope. No production authorization. See ROADMAP and active changelog for acceptance evidence and limitations.

## Build workflow checkpoint

Owner approved profile-based build/security policy before P3.2. Repository helper and documentation added; host Buildx/Trivy execution, timing and security scan remain unverified. First authorized use must verify tool support and capture results; no staging deployment or production approval.

## P3.2 preflight and DEV checkpoint

P3.2 preflight (2026-12-18, agent/operator-reported): clean source `0c44d71c1420201ba88b328de4e6cd0e9250816c`; Buildx 0.39.1 supports selective invalidation; Bash syntax, ShellCheck, five invalid-argument cases and modeled dirty-checkout rejection passed. Staging four services 1/1; HTTPS `/` and `/healthz` 200. DEV 2/2: initial 45.90 s, warm 1.07 s, same image ID `sha256:3e124179cddb85ba247016085ee623d01c035d7ef831ce14746a4069407d8751` (42.9x for this unchanged-input repeat; not a cold-build baseline). Stage-level logs incomplete. SECURITY 0/1; no additional ACCEPTANCE/RELEASE builds. Test Harness PARTIAL: non-attachable overlay requires Swarm service; local-image launch, DB grants, isolated settings, writable test directories, HTTP and test_php not verified; no DB/service mutations or Kernel/Functional smoke reported.

Next: complete approved Test Harness validation before TDD; do not repeat DEV builds without justification. Documentation-only commits do not invalidate the tested image inputs.

## Next task: P3.2 DocRedirectController (implementation not started)

- Read ROADMAP P3.2, SPEC F4, BR-08/09, AC-08 and §5.3. Reuse `university_site.share_url` (class `Validator/ShareUrl.php`, existing Unit/Kernel tests); do not duplicate URL validation or add dependencies.
- TDD Functional tests in a separate PHPUnit DB: missing/wrong bundle/unpublished/denied view, invalid URL and missing host, valid 302, GET/HEAD, exact Location, no-store/max-age=0, page-cache bypass and immediate URL change/unpublish. Check errors are plain text without technical details. Use synthetic fixtures only.
- Implement `/doc/{mid}` in the existing custom module with entity publication/access checks, shared allowlist, TrustedRedirectResponse and page_cache_kill_switch. No fetching/proxying OpenCloud content; public share tokens are not revoked by Drupal unpublish. Keep P3.3+ out of scope.
- Validate targeted Functional tests, lint/stan and staging curl against approved synthetic media; do not follow external redirects or disclose share tokens. Preserve accepted SEO and owner drafts. Apply normal DoD and deployment safeguards; no production changes.

## Runtime

Read `.local/ai-runtime-staging.json` if available; refresh with `bash scripts/ai-runtime-snapshot.sh` on the verified staging manager when runtime evidence is needed. No snapshot was captured during this documentation migration. Previous accepted image/config references and rollback digests remain in the [pre-migration checkpoint](https://github.com/mzhk-repo/drupal/blob/dc60730ca71dbf25a7e6a79ecb0068da7c363c68/docs/AI_CONTEXT.md#current-staging-baseline) and release evidence; do not infer current runtime from them.

## Blockers / handoffs

No pending handoff recorded in the source checkpoint. Verify current task state and approvals before proceeding.

## Maintenance

Update at meaningful checkpoints, before handoffs or pausing unfinished work. Record task ID, status, relevant commit/dirty state, verified results, remaining checks, blockers, pending approvals and next action. Do not duplicate release history, secrets or runtime digests. ROADMAP remains authoritative for task status; reconcile discrepancies rather than silently overwriting them.
