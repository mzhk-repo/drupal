# OIDC PoC deployment — review draft

**Status 2026-12-04:** The owner approved and completed the staging migration and PoC deployment; backup and rollback preparation were explicitly waived for test data. The owner accepted the available tenant-isolation evidence. This document's original migration prerequisites below describe the earlier proposal; current evidence is in `oidc.md` and current operations are in `docs/RUNBOOK.md`. Production activation remains subject to separate approval.

This is a proposal for the common `drupal` stack used in each isolated environment. It is not an authorization to publish images, create a secret, change staging or run a deployment. The owner approves those operations separately. The PoC flag defaults to off and must stay off in production until separately approved.

## Prepared changes

- The isolated local test exercised the actual Realm, signed synthetic ID token, OIDC controller, externalauth and MariaDB authmap with the PoC flag enabled. The Entra HTTP response was simulated; this is not an Entra or staging test.
- `docker-stack.yml` is the common manifest for both environments. The PoC is enabled only by setting `DRUPAL_OIDC_POC=1`; the manifest always requires the Entra secret name, even when the flag is off. `config/sync` was exported with Drush from a separate installation and enables the PoC module and its site-wide guards.
- The runtime settings override keeps tenant, client ID and secret values out of exported configuration and disables email synchronization and automatic account linking.
- On 2026-12-04 the existing staging services were still named `drupal-stg_*`, and the ingress overlay was `drupal-stg-ingress`. These are historical live names, not the new target. The repository changes do not rename or migrate running resources.

## Existing staging migration — stop before deployment

The target stack name is `drupal`, but staging currently uses `drupal-stg`. Deploying `drupal` alongside the old stack would start another MariaDB against the same bind-mounted data and could corrupt the database. Do not run the deployment command below until the owner approves and performs a reviewed migration that prevents simultaneous writers, preserves data and secrets, coordinates Traefik and the `drupal-net` ingress overlay, and has a verified rollback. Separate Swarm clusters are required if staging and production use the same stack, network and resource names; names collide within one Swarm.

## Before requesting deployment

1. Review the code and the complete Drush-exported `config/sync` diff, including the contrib authmap view and the site-wide login guards. Review how enabling the module affects existing staging users and other authentication providers.
2. Establish and verify a recoverable staging database/configuration backup and an owner-approved full rollback procedure. The emergency switch below stops PoC callbacks but does not restore the prior site configuration or remove JIT accounts. Do not switch back to an old image that lacks enabled modules.
3. Decide and rehearse a way to confirm the test user's verified `groups` claim without logging or transmitting JWTs, session cookies, group IDs or other personal data. The local synthetic test proves the code path, not Entra's real claims.
4. Confirm the single-tenant test application, approved test users, security group and exact existing HTTPS callback URI. Supply the tenant and client IDs through environment variables and create a versioned staging Docker Secret from an operator-controlled secret source; never put its value in a command line, repository or log. The secret file must contain the exact secret bytes, without an unintended trailing newline; the Realm does not trim a nonempty secret.
5. Build and publish matching PHP and Nginx images from the reviewed source through the agreed registry workflow, then pin their immutable digests. Image publication is an external write and requires the owner's authorization.
6. After migration, set the common stack variables to the intended environment values, including `DRUPAL_INGRESS_NETWORK=drupal-net`, `DRUPAL_CONFIG_REV`, secret names, image digests and replica counts. Set `ENTRA_TENANT_ID`, `ENTRA_CLIENT_ID`, `ENTRA_CLIENT_SECRET_NAME` and `DRUPAL_OIDC_POC` for the intended environment. Recheck actual network CIDRs and Swarm config/secret names without displaying secret contents.

Review the merged stack without applying it:

```sh
docker stack config -c docker-stack.yml >/dev/null
```

## Deployment only after explicit approval

After the preceding prerequisites and the exact image digests, config revision, secret name, rollback procedure and groups verification have been reviewed, the proposed stack operation is:

```sh
docker stack deploy --with-registry-auth -c docker-stack.yml drupal
```

Wait for the expected replicas and healthy tasks; inspect `docker service ps --no-trunc` for failures. Apply the exported Drupal configuration with `drush deploy` in the running staging PHP task, then require a clean `drush config:status`. Confirm `/`, `/user/login`, trusted HTTPS URL generation and emergency uid-1 access before exercising SSO. Test initial and repeat Entra login, tenant isolation, verified ID-token groups, collision behavior and absence of sensitive data in logs; retain the >200-groups fallback from the PoC report. A successful deploy command is not runtime acceptance.

If authentication is unsafe or broken, stop testing. As an emergency containment action, the operator can remove the flag from the PHP service:

```sh
docker service update --env-rm DRUPAL_OIDC_POC drupal_php
```

Verify the replacement task is healthy, callbacks fail closed and `drush uli` for uid 1 still works. This creates temporary Swarm drift and leaves the new code, enabled modules, configuration and any created accounts in place; reconcile the stack and follow the separately approved recovery procedure. Do not silently delete accounts, mappings, volumes or secrets.
