# Staging OIDC PoC — review draft

This is a proposal for the existing `drupal-stg` stack. It is not an authorization to publish images, create a secret, change staging or run a deployment. The owner approves those operations separately. Production must not set the PoC flag.

## Prepared changes

- The isolated local test exercised the actual Realm, signed synthetic ID token, OIDC controller, externalauth and MariaDB authmap with the PoC flag enabled. The Entra HTTP response was simulated; this is not an Entra or staging test.
- `docs/poc/oidc-staging.override.yml` adds only the staging flag, tenant/client configuration and the PHP secret mount. The base stack and existing database secrets remain necessary. `config/sync` was exported with Drush from a separate installation based on the existing site configuration; it enables the PoC module and its site-wide guards.
- The runtime settings override keeps tenant, client ID and secret values out of exported configuration, disables email synchronization and automatic account linking, and restricts PoC activation to explicitly flagged local or staging environments.
- As observed on 2026-12-04, all four `drupal-stg` services were 1/1 and the existing ingress overlay was `drupal-stg-ingress`. Recheck current state before any action; never substitute the stack's `drupal-net` default without coordinating ingress.

## Before requesting deployment

1. Review the code and the complete Drush-exported `config/sync` diff, including the contrib authmap view and the site-wide login guards. Review how enabling the module affects existing staging users and other authentication providers.
2. Establish and verify a recoverable staging database/configuration backup and an owner-approved full rollback procedure. The emergency switch below stops PoC callbacks but does not restore the prior site configuration or remove JIT accounts. Do not switch back to an old image that lacks enabled modules.
3. Decide and rehearse a way to confirm the test user's verified `groups` claim without logging or transmitting JWTs, session cookies, group IDs or other personal data. The local synthetic test proves the code path, not Entra's real claims.
4. Confirm the single-tenant test application, approved test users, security group and exact existing HTTPS callback URI. Supply the tenant and client IDs through environment variables and create a versioned staging Docker Secret from an operator-controlled secret source; never put its value in a command line, repository or log. The secret file must contain the exact secret bytes, without an unintended trailing newline; the Realm does not trim a nonempty secret.
5. Build and publish matching PHP and Nginx images from the reviewed source through the agreed registry workflow, then pin their immutable digests. Image publication is an external write and requires the owner's authorization.
6. Set the base stack variables to the verified current staging values, including `STG_INGRESS_NETWORK=drupal-stg-ingress`, `STG_CONFIG_REV`, existing secret names, image digests and replica counts. Set `ENTRA_TENANT_ID`, `ENTRA_CLIENT_ID` and `STG_ENTRA_CLIENT_SECRET` to the intended staging values. Recheck current network CIDRs and Swarm config/secret names without displaying secret contents.

Review the merged stack without applying it:

```sh
docker stack config -c docker-stack.yml -c docs/poc/oidc-staging.override.yml >/dev/null
```

## Deployment only after explicit approval

After the preceding prerequisites and the exact image digests, config revision, secret name, rollback procedure and groups verification have been reviewed, the proposed stack operation is:

```sh
docker stack deploy --with-registry-auth -c docker-stack.yml -c docs/poc/oidc-staging.override.yml drupal-stg
```

Wait for the expected replicas and healthy tasks; inspect `docker service ps --no-trunc` for failures. Apply the exported Drupal configuration with `drush deploy` in the running staging PHP task, then require a clean `drush config:status`. Confirm `/`, `/user/login`, trusted HTTPS URL generation and emergency uid-1 access before exercising SSO. Test initial and repeat Entra login, tenant isolation, verified ID-token groups, collision behavior and absence of sensitive data in logs; retain the >200-groups fallback from the PoC report. A successful deploy command is not runtime acceptance.

If authentication is unsafe or broken, stop testing. As an emergency containment action, the operator can remove the flag from the PHP service:

```sh
docker service update --env-rm DRUPAL_OIDC_POC drupal-stg_php
```

Verify the replacement task is healthy, callbacks fail closed and `drush uli` for uid 1 still works. This creates temporary Swarm drift and leaves the new code, enabled modules, configuration and any created accounts in place; reconcile the stack and follow the separately approved recovery procedure. Do not silently delete accounts, mappings, volumes or secrets.
