---
name: swarm-ops
description: Work on the Drupal Swarm stack, deployment, health checks, or secret rotation.
---

# Drupal Swarm operations

Read `docs/SPEC.md` §6.3 and the relevant roadmap tasks and runbooks. Identify the target environment; inspect the stack, health checks, secret references, release state and rollback path before changes. Preserve immutable images and the project's versioned-secret contract. Require explicit authorization for production changes; verify task state and application health after an authorized deployment.
