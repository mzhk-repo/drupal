# Canvas and multilingual pages PoC

## Task 2.5.1: operator acceptance plan

Status: pending configuration, authorized staging deployment and manual acceptance. Record the environment, build, date and test role, then mark each check pass, fail or blocked with observed results and accessible evidence. Do not include credentials or session cookies.

1. As the designated non-administrator editor, create and publish a Ukrainian Canvas page with a component; use Canvas Translate to create, edit and publish its English translation. Reopen both and confirm the original content was preserved.
2. Create, translate, edit and publish an ordinary page in Ukrainian and English as the same editor. Confirm neither workflow requires `administer *` permissions.
3. Translate a menu link and use the visible language switcher on both page types. Check the target URLs and language-specific content.
4. Inspect both language responses for the correct canonical URL and both `hreflang` links.
5. Attempt aliases `/canvas` and a `/canvas` subpath, including language-prefixed variants; confirm they are rejected and the Canvas editor and translation routes remain reachable.
6. Record failures and reproduction steps, then obtain the owner's explicit decision on the editorial workflow. Retest corrections on the actual deployed build.

The installed Canvas Translate README requires translatable Canvas base fields; omitting this can overwrite source content when saving a translation. Verify this prerequisite before acceptance. Do not treat API-injected translations or browser automation as operator acceptance.

Date: 2026-12-08. Scope: roadmap task 2.5 (R6).

## Decision

Use ordinary Drupal content pages as the current fallback for multilingual pages. Canvas may be considered for multilingual editorial work after an approved, security-covered translation workflow is available and tested with real component editing. This decision follows the observed absence of an in-editor component translation workflow in the selected configuration; it does not mean that Canvas cannot store or render translations.

The ordinary-page content type, editor permissions and visible language switcher used below were created **only in the disposable PoC site**. They are not present in the repository export or deployed by this report. Configure and export them with Drush, test the editor workflow and obtain deployment authorization before relying on this fallback. This report does not approve enabling `canvas_translate` or another module.

## Environment and limits

The PoC used an isolated MariaDB database and local PHP web server, installed from the project's Drupal configuration. It used Drupal 11.4.14, Canvas 1.13.0, Ukrainian as the default language and English under `/en`. `content_translation` was enabled for `canvas_page`; `canvas_translate` was disabled. No staging or production data was changed.

The temporary language switcher block and ordinary `poc_page` content type were set up only in this database. The existing exported `content_editor` role did not have `create canvas_page` or `edit canvas_page`; it was not modified. For the editorial test a temporary role had `create canvas_page`, `edit canvas_page`, `publish auto-saves`, and ordinary access permissions, with no `administer *` permissions. To permit a synthetic non-uid-1 local login for the test, the local-password guard was modified **only in the disposable copy**. Consequently this does not verify Entra authentication or the deployed editorial role mapping.

## Results

| Check | Observed result |
| --- | --- |
| Canvas page creation | The administrator created a Ukrainian Canvas page through the Canvas interface and published a changed title. |
| English Canvas translation | The standard Drupal translation overview created and published an English title. Both translated titles rendered correctly. Selecting English in Canvas opened the English preview; no component translation editor was observed with `canvas_translate` disabled. |
| Component storage and render | A `sdc.navigation.message` component was assigned different Ukrainian and English text **through Drupal entity API**, not through the editorial UI. Each published URL returned HTTP 200 and rendered its corresponding text. This verifies storage/render of this example, not the editor's ability to translate components. |
| Canvas alternate and canonical links | The Ukrainian and English responses each contained both `hreflang="uk"` and `hreflang="en"`; their canonical URLs pointed to their respective language URLs. |
| Language switcher | With a temporary Drupal language-switcher block, both public Canvas responses linked to the correct Ukrainian and English paths. The repository did not contain a placed `language_block:language_interface` block at the time of the PoC. |
| Editor without `administer *` | The temporary role opened the Canvas editor, edited and published the existing Ukrainian page title, and created and published another Canvas page through the Pages panel. The test does not prove that the project's current roles grant these permissions, or that editing translated components works. |
| Ordinary-page fallback | A temporary translatable `poc_page` node and English translation returned HTTP 200 at `/node/1` and `/en/node/1`. Each response contained both language alternates, the correct language-specific canonical URL and the corresponding body text. The temporary language switcher provided links to both languages. |

For the fallback, the observed alternate/canonical links were:

```html
<!-- Ukrainian response -->
<link rel="alternate" hreflang="en" href="http://127.0.0.1:18092/en/node/1" />
<link rel="alternate" hreflang="uk" href="http://127.0.0.1:18092/node/1" />
<link rel="canonical" href="http://127.0.0.1:18092/node/1" />
<!-- English response: the alternate links are the same. -->
<link rel="canonical" href="http://127.0.0.1:18092/en/node/1" />
```

## Risks and follow-up

- A temporary Canvas page received the alias `/canvas`. While this alias existed, navigating to `/canvas/editor/canvas_page/1` showed the page rather than the Canvas editor. Removing only that isolated alias and rebuilding caches restored the editor; recreating and removing it reproduced the behavior. The exact root cause was not determined. A read-only staging query found no alias exactly `/canvas` at the time of the PoC. Reserve and test Canvas route paths before deployment; do not remove real aliases without reviewing existing links.
- The standard translation form exposed title and metadata, not a complete Canvas component translation workflow. The Drupal entity API result must not be presented as interactive editor acceptance.
- The isolated ordinary-page fallback was configured and translated through Drupal APIs. Its ordinary editor create/edit/translate workflow and any repository export, permission assignment, deployment and staging acceptance remain future work.
- `canvas_translate` 1.0.0-beta1 is locked transitively but disabled. The [project page](https://www.drupal.org/project/canvas_translate) lists no supported stable release; enabling it needs a separate approved decision and security review. The [Drupal CMS 2.2 announcement](https://www.drupal.org/about/initiatives/cms/blog/drupal-cms-22-multilingual-out-of-the-box) describes Canvas Translate as its in-editor translation workflow, which this selective standard-profile installation does not enable.
- The installed Canvas 1.13.0 source (`src/Hook/ModuleHooks.php`, `afterBuildCanvasPageLanguageSettings`) describes component-input translation through Canvas Translate or TMGMT. `src/Controller/ApiAutoSaveController.php` excludes non-default translation autosaves from its publishable list pending asymmetric-translation support. These source observations do not prove all symmetric workflows fail.
- The disposable installation's initial login request returned HTTP 500 in an OIDC language-negotiation hook. A config reimport and cache rebuild were followed by HTTP 200; causation was not established. Staging home and `/en/` returned HTTP 200 during read-only checks.
