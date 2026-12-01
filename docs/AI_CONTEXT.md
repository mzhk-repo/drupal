# AI_CONTEXT.md

Compact orientation for AI agents. `docs/SPEC.md`, `docs/ROADMAP.md`, and applicable ADRs take precedence over this summary. Read the relevant source sections before making decisions; verify the actual repository and runtime state.

## Project Summary

A university portal is planned to replace Drupal 7 with Drupal 11, preserving the news archive and redirects. The repository contains a skeleton and agent configuration; application and infrastructure implementation are not yet present. See the roadmap for current task status.

## Key Decisions

- Ukrainian is primary; English covers new static pages and menus. The D7 news archive is Ukrainian.
- A temporary `d7_source` schema in the same MariaDB instance supplies migration data; remove it after cut-over and stabilization. Retain the agreed news and file migration and redirect checks.
- Dev/stage is one separate Swarm stack, mirroring production topology, images and deployment, with separate domains, secrets and data. Local Compose is a development tool.
- SMTP, Drupal system email and email forms are outside MVP; `drush uli` provides emergency `uid=1` access.
- OpenCloud structured lists are generated server-side and saved as HTML. Editors select a configured type and source and trigger manual refresh; developers configure mappings and optional schedules. On failure retain the last successful result and report the error to editors. Files open directly in OpenCloud.

## Architecture Snapshot

Planned single-node Swarm: Cloudflare Tunnel → Traefik → Nginx → PHP-FPM, with MariaDB and a separate cron service. Drupal uses MariaDB for data, cache and sessions. `proxy-net` connects ingress to Nginx; `internal-drupal` connects application services and permits outbound HTTPS. Planned bind mounts under `/srv/drupal/data/` hold MariaDB, public and private data; migration source is read-only. See `docs/SPEC.md` §§3–4 and `docs/ROADMAP.md` decisions D5 and D10 for details.

## Tech Stack

Planned: Drupal CMS 2.2 / Drupal core 11.4, Composer 2, PHP-FPM 8.4, Nginx unprivileged, MariaDB 11.4 LTS, Docker Compose and Swarm, Traefik v3, Microsoft Entra ID via OIDC, OpenCloud, SOPS/age and BorgBackup. Versions and OIDC module compatibility must be validated during roadmap tasks 1.2 and 1.8; no lockfile or deployed stack has been verified here.

## Security Constraints

- Never expose or commit secrets; use the project secret-management contract. Do not change production without explicit authorization.
- Entra SSO is single-tenant; isolate the local `uid=1` account. Validate identity and role changes against the specification.
- OpenCloud fetching requires HTTPS, an exact allowed host, redirect checks, timeouts, response-size limits and sanitized output. Public share links do not protect confidential documents.
- Keep MariaDB and PHP off public ports; preserve trusted-proxy and network boundaries. See `docs/SPEC.md` §§2.2, 4 and 6.

## Repository Structure

Skeleton directories for `web/`, `config/sync/`, `docker/`, `scripts/` and `.github/workflows/` are present; their implementations are planned. See roadmap §1.3 for the target tree.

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

Targets in the specification are not runtime evidence. Capacity, TTFB, infrastructure and implementation details still need the roadmap's PoCs and acceptance checks; the OIDC module choice remains open. The proposed test-only tools in roadmap D6 require approval.

## Open Questions

Q1–Q6 were confirmed on 2026-12-01. OpenCloud source structures, listing integration and scheduling details, and the exact load-test pacing and duration remain to be designed and verified. For other unresolved decisions see roadmap appendix B.

| Question | Status | Decision |
| --- | --- | --- |
| Q1 | Confirmed | Ukrainian primary; English for new static pages and menus. |
| Q2 | Confirmed | Up to 10,000 news items and 20 GB of files; temporary `d7_source` schema. |
| Q3 | Confirmed | One isolated dev/stage stack mirroring production. |
| Q4 | Confirmed | Up to 50,000 views/day, 200 concurrent visitors, ~95% anonymous; 99.5% monthly availability, RPO 24 h, RTO 4 h. |
| Q5 | Confirmed | No SMTP or system email in MVP; contacts are static. |
| Q6 | Confirmed | Server-generated OpenCloud lists with manual or developer-scheduled refresh. |

## Last Updated

2026-12-01
