# OIDC module PoC — 2026-12-03

## Decision

**Blocked; no module selected.** Static inspection found no nonce in either generic flow. `openid_connect` 1.7 also decodes the ID token without signature or claim validation. The R2 exception applies only to PKCE, not nonce or token validation. A successful login cannot demonstrate the missing negative checks. Do not enable either candidate on staging as a trusted login provider until a reviewed remediation is agreed. The user requested sequential runtime trials; these remain unperformed, and no tokens or user records were collected.

Proposed minimum for review: investigate an upstream fix or a narrowly scoped, security-reviewed patch for `oidc` 2.3.3 that generates a session-bound nonce and validates the ID token nonce before authentication, with negative tests. Add GMP to the immutable PHP image only if this approach is approved. Independently prove expiry, algorithm, issuer, audience and tenant validation, verified ID-token group provenance, account isolation, reset restrictions and emergency uid=1 access; resolve any failures before selection. PKCE S256 remains a separate R2 decision, not a waiver of these checks. Group overage fallback is manual administrator assignment as stated in R1, subject to the later role-sync design.

## Sources and advisory status

- [oidc 2.3.3 release](https://www.drupal.org/project/oidc/releases/2.3.3), [SA-CONTRIB-2026-366](https://www.drupal.org/sa-contrib-2026-366); release fixes password-reset bypass.
- [openid_connect 8.x-1.7 release](https://www.drupal.org/project/openid_connect/releases/8.x-1.7), [SA-CONTRIB-2026-345](https://www.drupal.org/sa-contrib-2026-345), [SA-CONTRIB-2026-346](https://www.drupal.org/sa-contrib-2026-346): fixes include reset restrictions and ambiguous email matching.
- Exact inspected source: [oidc 2.3.3 archive](https://ftp.drupal.org/files/projects/oidc-2.3.3.tar.gz) and [openid_connect 8.x-1.7 archive](https://ftp.drupal.org/files/projects/openid_connect-8.x-1.7.tar.gz). These are stable security-covered release lines; advisory fixes are not proof of overall security. The [3.0.0-alpha10 release notes](https://www.drupal.org/project/openid_connect/releases) separately mention signature and nonce checks; those claims are not applied to 1.7. See also [PKCE issue](https://www.drupal.org/project/openid_connect/issues/3266205).

Statuses: **Verified** = directly observed static or command evidence specified below; **Documented** = source or owner statement; **Partial** = some but not all of the requirement established; **Failed** = inspected implementation does not meet the requirement; **Unverified** = no adequate evidence.

| Requirement | oidc 2.3.3 | openid_connect 1.7 |
| --- | --- | --- |
| Callback | **Verified** `oidc.routing.yml`: `/oidc/login-redirect` | **Verified** `openid_connect.routing.yml`: `/openid-connect/{client_name}`; generic client `/openid-connect/generic` |
| Authorization code and state | **Verified static** `src/OpenidConnectRealm/OpenidConnectRealmBase.php::getLoginUrl`, `src/Access/OpenidConnectRedirectAccessCheck.php::access` | **Verified static** `src/Plugin/OpenIDConnectClientBase.php::getUrlOptions`, `src/Controller/OpenIDConnectRedirectController.php::access` |
| PKCE S256 | **Failed static** generic login and token exchange lack challenge/verifier | **Failed static** generic login and token exchange lack challenge/verifier |
| nonce | **Failed static** generic login does not send nonce and no nonce validation was found in module source | **Failed static** generic login does not send nonce and no nonce validation was found in module source |
| Signature, issuer, audience, tenant, expiration | **Partial** `OpenidConnectRealmBase::getJsonWebTokens` uses `sop/jwx` JWK validation context with issuer and audience. Algorithm and expiry behavior in the dependency and independent tenant check remain unverified. | **Failed** `src/Plugin/OpenIDConnectClientBase.php::decodeIdToken` base64-decodes JSON; no signature, issuer, audience, tenant or expiry validation there. `src/OpenIDConnect.php::buildContext` consumes the decoded claims. |
| groups from verified ID token | **Partial** validated claims are copied into `JsonWebTokens`; `getJsonWebTokens` can subsequently overwrite names with userinfo claims. Provenance, group overage and runtime behavior require tests. | **Failed** `user_data` is based on decoded, unverified ID token claims; not suitable for group authorization. |
| sub and account linking | **Partial** `JsonWebTokens` defaults to `sub`, controller uses externalauth; `config/install/oidc.settings.yml` defaults existing-account linking off. `ExistingAccountValidator` excludes uid 1. Runtime checks pending. | **Partial** `OpenIDConnect::buildContext` uses subject and provider; existing-user connection is configurable. Runtime account collision and uid 1 checks pending. |
| Password reset and uid 1 emergency login | **Partial** `AlterUserRoutesSubscriber::onAlter` denies `user.pass`, `user.pass.http`, `user.reset` and `user.reset.form` when configured; these may also block `drush uli`. Both paths need runtime verification. | **Partial** release includes reset restriction; negative tests and uid 1 `drush uli` remain unverified. |
| Secret via config override and clean export | **Unverified** generic realm form can store client secret in config; override and exported output need proof without disclosing values. | **Unverified** client configuration supports storing a secret; override and exported output need proof without disclosing values. |
| Drupal 11 / PHP 8.5 / Composer | **Failed on current platform** resolution requires `ext-gmp`, absent from PHP image. Diagnostic resolution with `--ignore-platform-req=ext-gmp` succeeded, not a runtime compatibility proof. | **Partial** `composer require drupal/openid_connect:1.7 --no-install` resolved on existing PHP 8.5 development image with one install, no package updates/removals; module not installed or run. |

## Composer evidence

Resolutions used temporary copies of the current `composer.json` and `composer.lock` with the existing PHP development image, without changing project dependencies, runtime services, or `vendor/`. `oidc 2.3.3` failed normally because `sop/crypto-types` requires `ext-gmp`. A diagnostic run ignoring only that platform requirement resolved eight new packages: `drupal/oidc 2.3.3`, `drupal/externalauth 2.0.15`, `sop/aes-kw 3.0.0`, `sop/asn1 4.1.2`, `sop/crypto-encoding 0.3.0`, `sop/crypto-types 0.3.0`, `sop/gcm 3.0.0`, and `sop/jwx 0.11.1`, with no updates or removals. `openid_connect 1.7.0` resolved as the only new package. [External Authentication 2.0.15](https://www.drupal.org/project/externalauth) is covered by Drupal security advisories; the external `sop/*` libraries are not covered by the Drupal advisory policy and require their own advisory sources. Both resolver runs reported no known advisories; the `oidc` run with ignored GMP is diagnostic only. A separate `composer audit --locked` on the current repository lockfile also found no advisories; neither candidate is in that lockfile.

## Runtime and quality gate

**Documented:** the owner prepared a test single-tenant application, security group and users and confirmed that both callback URLs were registered; the requested scopes are `openid profile email`. The exact staging redirect URIs to register are:

- `https://site.pinokew.buzz/oidc/login-redirect`
- `https://site.pinokew.buzz/openid-connect/generic` (only when the client plugin ID is `generic`)

**Unverified:** discovery and callback with the actual tenant, first/repeat logins, group and non-group identities, negative authentication cases, email collision, uid 1 emergency access, reset bypass, HTTPS session continuity, config override and secret-free export. Runtime tests require the owner to register the callbacks and interact with test identities. No JWTs, codes, secrets, identifiers or personal data are recorded here.

Phase 1 Quality Gate remains **not met**: OIDC selection and runtime acceptance are blocked; a fresh clean-database install and local Compose timing were not repeated for this audit. Earlier installation evidence is in the changelog, not a new verification. The existing `drupal-stg-ingress` Swarm overlay also differs from the edited stack default `drupal-net`; migrate shared ingress deliberately before redeployment. Global DoD is incomplete until the applicable module, tests, security checks and clean config export are verified.
