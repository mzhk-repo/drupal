# CHANGELOG 2026 VOL 02

Continuation of VOL 01, rotated at approximately 600 lines.

## 2026-12-10 — Update Nginx security base

- **Context:** The staging image used the former `nginxinc/nginx-unprivileged` Docker Hub namespace, which upstream moved to `nginx/nginx-unprivileged`; the old stable tag stopped receiving current releases. Staging Nginx 1.30.6 image `ghcr.io/mzhk-repo/drupal-nginx:canvas251-20261209@sha256:59c8a4971cc772655563d26d32450cbb306cdf49c4d2c6e745419dcf5d8aee77` had 28 HIGH and 5 CRITICAL OS findings.
- **Change:** Use `nginx/nginx-unprivileged:stable-alpine`, update Alpine packages during the build and return to UID 101. Deny HTTP access to test directories. Base digest `sha256:46616058d7d2fc49ef4c690a474cff668ad5a97e161e1e76b71d66a764c24330` supplied Nginx 1.30.9 on amd64. Local image ID `sha256:2db1ac814366a905cf8112a290fa3ab3f9a55a4ae33791bbf20fa4fa0ffb4ecd`.
- **Verification:** Trivy 0.76.2 with database updated 2026-12-10 reported zero HIGH/CRITICAL OS findings after package upgrade; the five findings in Drupal 9.8.0 test fixture metadata remain. Nginx configuration test and Hadolint passed; UID 101, health endpoint, Drupal JS, fixture 404, and FastCGI to synthetic PHP-FPM were checked in isolation. A repeat cached build produced the same image ID. Config has no active HTTP/2, HTTP/3, TLS, mail, resolver or dynamic module loading. Traefik service labels use web and port 8080.
- **Risks:** Fixture is test metadata rather than the installed Drupal version, but remains in the images. Broad removal of test directories was deferred pending runtime regression evidence. Full application, real trusted client IP chain, clean reproducibility and staging health remain unverified. Mutable tags and Alpine package repositories can change subsequent builds. Strict Composer validation still has an unrelated OIDC warning. Deployment requires a new Swarm config as well as the image; no deployment performed.
- **Rollback:** Restore the previous Nginx image and previous versioned Nginx config together; see the staging security deployment section in `docs/RUNBOOK.md`.
