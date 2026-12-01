---
name: security-baseline
description: Apply the Drupal portal security requirements to identity, OpenCloud, and ingress changes.
---

# Drupal security baseline

Read `docs/SPEC.md` §§2.2 and 6 and the relevant roadmap task. Preserve single-tenant OIDC and local `uid=1` isolation; enforce the OpenCloud HTTPS host allowlist, redirect validation and output sanitization; retain CSP and Nginx denied paths. Never expose secrets or weaken network boundaries. Verify applicable negative tests and report any unverified integration.
