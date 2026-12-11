# Basic HTML / CKEditor 5 expansion (P2.5.3, step 2) — implementation research

Date: 2026-12-10. Baseline: `d1f81fa3c8cd0c38b44cf0e15201947ca6d632d6`. Owner requested the broadest safe native CKEditor 5 text-editing toolbar for editors and administrators, without new contrib modules. This document is static research and a proposed implementation contract, not an exported configuration or completed runtime test.

## Verified inputs

- [Exact Drupal Core 11.4.14 plugin definitions](https://github.com/drupal/drupal/blob/11.4.14/core/modules/ckeditor5/ckeditor5.ckeditor5.yml), blob `ce3a56dc08ca9ce7c4ef3f94e31395e123882fc7`.
- [Plugin manager](https://github.com/drupal/drupal/blob/11.4.14/core/modules/ckeditor5/src/Plugin/CKEditor5PluginManager.php), [Source Editing](https://github.com/drupal/drupal/blob/11.4.14/core/modules/ckeditor5/src/Plugin/CKEditor5Plugin/SourceEditing.php), [Style](https://github.com/drupal/drupal/blob/11.4.14/core/modules/ckeditor5/src/Plugin/CKEditor5Plugin/Style.php), [configuration schema](https://github.com/drupal/drupal/blob/11.4.14/core/modules/ckeditor5/config/schema/ckeditor5.schema.yml).
- [FilterHtml](https://github.com/drupal/drupal/blob/11.4.14/core/modules/filter/src/Plugin/Filter/FilterHtml.php), [Xss](https://github.com/drupal/drupal/blob/11.4.14/core/lib/Drupal/Component/Utility/Xss.php), [UrlHelper](https://github.com/drupal/drupal/blob/11.4.14/core/lib/Drupal/Component/Utility/UrlHelper.php), [core service parameters](https://github.com/drupal/drupal/blob/11.4.14/core/core.services.yml).
- [Media Library editor integration](https://github.com/drupal/drupal/blob/11.4.14/core/modules/ckeditor5/src/Plugin/CKEditor5Plugin/MediaLibrary.php), [MediaEmbed](https://github.com/drupal/drupal/blob/11.4.14/core/modules/media/src/Plugin/Filter/MediaEmbed.php).
- Project export: `editor.editor.basic_html`, `filter.format.basic_html`, `editor.editor.full_html`, `filter.format.full_html`, role exports, `system.theme`, existing `BasicHtmlEditorTest.php`.

## Native toolbar matrix

Both formats should target these 29 main toolbar IDs (Basic HTML currently has 11; Full HTML 16). The table groups IDs by plugin; all IDs are present in the exact upstream definitions. The markup column describes plugin-provided elements, not a complete generated filter allowlist.

| Plugin ID | Toolbar IDs | Elements / notes |
|---|---|---|
| ckeditor5_essentials | undo, redo | br; always enabled |
| ckeditor5_heading | heading | paragraph via paragraph plugin; h2–h6; preserve existing no-h1 policy |
| ckeditor5_style | style | configured element/class pairs; requires actual frontend/editor CSS |
| ckeditor5_bold | bold | strong |
| ckeditor5_emphasis | italic | em |
| ckeditor5_underline | underline | u |
| ckeditor5_strikethrough | strikethrough | s |
| ckeditor5_subscript | subscript | sub |
| ckeditor5_superscript | superscript | sup |
| ckeditor5_removeFormat | removeFormat | no new tags |
| ckeditor5_alignment | alignment | text-container classes text-align-left/center/right/justify; no inline styles |
| ckeditor5_list | bulletedList, numberedList | ul/ol/li, type, start, optional reversed; multiBlock |
| ckeditor5_indent | indent, outdent | list indentation; core definition does not include IndentBlock; no arbitrary paragraph indentation promise |
| ckeditor5_link | link | a href; unlink is contextual |
| ckeditor5_blockquote | blockQuote | blockquote |
| ckeditor5_horizontalLine | horizontalLine | hr |
| ckeditor5_specialCharacters | specialCharacters | no new tags |
| ckeditor5_language | textPartLanguage | span lang dir; site_configured (uk/en) |
| ckeditor5_table | insertTable | table, tr, td/th rowspan colspan, thead/tbody/tfoot/caption; contextual row, column, merge, caption |
| ckeditor5_image | drupalInsertImage | img src alt height width; upload, resize, caption, align and link contextual plugins |
| media_library_mediaLibrary | drupalMedia | requires media_embed; media_media provides drupal-media data-entity-type data-entity-uuid alt; caption and alignment conditional |
| ckeditor5_code | code | code |
| ckeditor5_codeBlock | codeBlock | pre, code class=language-*; code content is literal |
| ckeditor5_sourceEditing | sourceEditing | extra tags/attributes not covered by enabled plugins |
| ckeditor5_showBlocks | showBlocks | no new tags |
| ckeditor5_fullscreen | fullscreen | no new tags |

Proposed grouping:
```text
undo redo | heading style | bold italic underline strikethrough subscript superscript removeFormat | alignment | bulletedList numberedList outdent indent | link blockQuote horizontalLine specialCharacters textPartLanguage | insertTable drupalInsertImage drupalMedia | code codeBlock | showBlocks fullscreen sourceEditing
```

Paste From Office, autoformat, paragraph, HTML support and applicable contextual tools are not additional main buttons. Image URL insertion is conditional on image upload being disabled; keep existing upload workflow. Table/cell visual properties depend on arbitrary HTML support and produce inline style; enable only where Full HTML already permits it. No native standalone font family/size/color/background toolbar IDs in this definition. Do not add commercial or contrib plugins, globally enable arbitrary HTML support for Basic HTML, or bypass filter validation.

## Configuration and security design

- Use the Drupal editor administration form or supported APIs, then Drush export. Do not hand-edit `config/sync`. Let CKEditor derive `filter_html.allowed_html` from plugin elements and Source Editing; use `CKEditor5::validatePair()` and actual save/reopen checks. Add only missing HTML capabilities to Source Editing, not redundant declarations already provided by active plugins. Basic HTML must retain its current filters, image handling and media configuration. Full HTML currently lacks media_embed: configure it before activating drupalMedia, maintain explicit cloud_document selection and disabled view-mode override.
- Enable all four alignment options, list properties (startIndex/styles/reversed) and multiBlock; keep heading2–heading6; language list site_configured; choose appropriate code block languages. Preserve existing image upload/resize and media caption/alignment. Test contextual controls; do not assume source round-trip of every permitted construct.
- Candidate manual additions: cite, dl/dt/dd, a hreflang/title, blockquote cite, section/article/aside/div/span/figure/figcaption, table headers scope/headers, and scoped class/id/title/ARIA attributes on appropriate elements. Preserve existing h2–h6 IDs and legacy valid HTML. Prefer explicit ARIA attributes such as aria-label, aria-labelledby, aria-describedby, aria-hidden and appropriate role values over unrestricted aria-* or global attribute wildcards. Test each through General HTML Support and server filter. Any unsupported required markup must be reported, not silently dropped.
- Prefer a bounded editorial class namespace (e.g. editorial-*) or individually approved CSS classes, plus native alignment and language-* classes. For newly introduced IDs, prefer editorial-*; inventory existing IDs before tightening existing policy. Avoid unrestricted global class/id or data-* attributes that could interact with site CSS/JS or DOM IDs. Source Editing and Style definitions must not widen these restrictions unintentionally. Current frontend is Olivero and admin theme Gin; do not invent theme styles or manually edit installed Core; the explicitly approved build-time validator patch is documented below. Choose real available styles or implement a minimal reviewed editorial stylesheet using project-owned assets if necessary; verify both frontend and editor appearance.
- FilterHtml runs Xss::filter then attribute filtering. Core always strips style, event attributes, srcdoc and htmx attributes; excluded elements and dangerous URL protocols must be tested in rendered output. Core's default filter_protocols permits more than HTTP/HTTPS/mailto/tel (e.g. ftp, ssh); javascript and data are not permitted by default. Verify actual runtime protocols and do not claim all non-HTTPS schemes are blocked. Protocol stripping can leave harmless text/relative URL rather than remove the whole attribute. Do not globally change protocols without impact review. Use server-side rendered-output assertions independently of the JS editor; do not confuse Drupal's stored raw value with filtered output.
- Existing Basic HTML Media Library allows cloud_document only; allowed_media_types limits selection in the dialog, not a bundle check in MediaEmbed::process(). Core rendering explicitly checks view access; an accessible nonselected media UUID may still render when inserted via Source Editing/direct request. Test this distinction. Preserve current selection and permissions; if strict server-side bundle restriction is required and fails, report and obtain approval for a minimal project-owned enforcement mechanism rather than claiming the UI setting is a security boundary. Keep OpenCloud URL validation unchanged, and do not add new media bundles without approval.
- content_editor can create/edit page, inherits authenticated Basic HTML and view media, has no explicit create cloud_document permission; news_editor/news_author have media-create permissions and news-only scopes. Do not broaden role permissions merely to show all toolbar buttons. Test selection of existing permitted media as content_editor; if creation of cloud_document by that role is needed, request a separate least-privilege decision. Full HTML is administrator-only; authenticated role itself has Basic HTML, but content editing still requires entity access. News remains Ukrainian-only.

## Implementation validation and synthetic fixture

Run existing `BasicHtmlEditorTest.php` (uses CKEditor5::validatePair) and extend it for both formats, exact toolbar membership, plugin conditions, media and format access. Add targeted tests for HTML filtering, rendered media access, and existing OpenCloud validation. Follow staging-first testing (owner decision 2026-12-10): use the existing staging stack, PHPUnit-managed test databases for destructive automated tests, and no additional isolated stack unless explicitly instructed. Export and verify reproducibility without overwriting the active site database; if a separate clean installation is required and cannot safely be performed within this environment, report the blocker and request explicit instructions. Review all export changes; run global DoD including composer validate --strict/audit, PHPCS, PHPStan and PHPUnit.

Suggested synthetic source fixture, after approving corresponding classes/attributes. Insert real synthetic media via editor, not a made-up UUID. Do not publish actual university data or send sensitive text to AI.
```html
<section class="editorial-section" id="editorial-study">
  <h2 id="editorial-heading">Навчальна інформація</h2>
  <p class="editorial-note">Важлива <strong>інформація</strong>, <em>примітка</em>, <u>термін</u>, <s>старий запис</s>, H<sub>2</sub>O, x<sup>2</sup>, <span lang="en" dir="ltr">Study guide</span>.</p>
  <p class="text-align-center"><a href="/news">Новини</a> · <a href="https://example.invalid/guide" hreflang="en">Посібник</a></p>
  <ol start="3"><li>Перший розділ<ul><li>Підпункт</li></ul></li><li>Другий розділ</li></ol>
  <dl><dt>Термін</dt><dd>Визначення</dd></dl>
  <table aria-label="Розклад"><caption>Навчальні заняття</caption><thead><tr><th scope="col">День</th><th colspan="2" scope="colgroup">Заняття</th></tr></thead><tbody><tr><th rowspan="2" scope="rowgroup">Понеділок</th><td>Лекція</td><td>10:00</td></tr><tr><td>Семінар</td><td>12:00</td></tr></tbody></table>
  <blockquote cite="https://example.invalid/guide"><p>Цитата</p></blockquote>
  <hr>
  <pre><code class="language-plaintext">literal &lt;sample&gt;</code></pre>
</section>
```

UI matrix (separate actual browser evidence): administrator/full_html, content_editor/page/basic_html, news_editor/news/basic_html, news_author/own news/basic_html, unauthorized user/other author's news/full_html. Check main and contextual tools, desktop/narrow display, Word paste, table spans/caption, upload/alt/caption/resize, existing OpenCloud media, visual/source/visual and save/reopen, frontend output. Test unsafe tags, event/style/srcdoc attributes, disallowed protocol variants and nonselected media UUID in controlled server-side tests on staging (use the test harness and synthetic data; do not expose executable payloads to other users); check no execution and no unauthorized access. Check no actual credentials or user identifiers in evidence.

AI round-trip remains a later integration gate: compare normalized DOM, attributes, IDs, URLs, media references, code and source state; permit translation of text and deliberately approved linguistic attributes, not technical attributes. Use synthetic public text and explicitly permitted synthetic links with the existing provider policy. Test failed/partial outputs and manual translation fallback. Do not claim this until the AI stack and real translation have been tested.

## Core validator patch and patch-free fallback (owner decision, 2026-12-10)

The owner explicitly selected all 29 native toolbar items in both formats and approved integrating the existing three-line local fix `patches/drupal/ckeditor5-empty-disabled-plugins.patch` into the project build. Patch SHA256 reported by the isolated UI run: `890bfab03071367cdd81a0333e3c3e0b0aa55dba7238f057eec17fd576d9d878`. This is a narrowly scoped local exception to the no-manual-Core-edit rule, not authorization to edit installed Core interactively or add a Composer plugin. The patch has passed independent static review; runtime/build integration and regression tests are pending.

Root cause: Drupal 11.4.14 [getProvidedElements()](https://github.com/drupal/drupal/blob/11.4.14/core/modules/ckeditor5/src/Plugin/CKEditor5PluginManager.php) treats an empty plugin-ID array as all definitions. Both Style and Source Editing validators pass the enableable-disabled plugin IDs, which may be empty. The patch supplies an empty HTML restriction set in that case only, leaving nonempty calls and the remaining validators unchanged. See [upstream issue #3309036](https://www.drupal.org/project/drupal/issues/3309036); do not assume upstream has accepted the local fix.

Build contract: keep the reviewed patch in Git; apply it after the locked Core installation in the shared dependency build stage, with exact Core version, checksum and strict application verification. Fail the build on mismatch or application failure. Check the dev Composer install preserves the patched files, and verify identical patched Core files in PHP, PHP-dev, cron and Nginx. Do not fetch a mutable remote patch at build time. Retain no new runtime dependencies. Any new build tool outside the approved list requires approval. Test the original failure and patched success, genuine enabled/disabled plugin conflicts and server filtering. Reassess on every Core update; remove the patch when an upstream fix passes the same tests.

**Alternative without patch (documented fallback, not selected):** keep Style and Source Editing and remove the `showBlocks` toolbar item from both formats (28/29); alternatively remove `fullscreen`. The exact [validator trait](https://github.com/drupal/drupal/blob/11.4.14/core/modules/ckeditor5/src/Plugin/Validation/Constraint/PluginManagerDependentValidatorTrait.php) selects disabled plugins with toolbar items and no conditions. Both candidates meet these definition-level criteria in 11.4.14, and neither provides additional HTML elements. A nonempty disabled-plugin list should prevent the empty-list defect. Confirm the actual runtime definitions and both format pairs with unpatched Core, save the editor settings, export/import via Drush, and run round-trip and negative regression tests before adopting this alternative. This is a statically supported hypothesis, not an executed test or a current implementation requirement. The preferred configuration remains 29 buttons with the approved patch; do not spend this iteration implementing the fallback. A Core release with a verified upstream fix is the preferred long-term patch-free solution.

## Isolated UI evidence and remaining acceptance (2026-12-10)

Staging follow-up: the approved patch is applied in the shared dependency stage with explicit version and hash gates. PHP and Nginx assets matched, the CSS file was served over staging HTTPS, and Drupal discovered the editorial library and editor dependency. This establishes delivery, not computed browser styles. The four editor/format changes were exported through Drush; the preliminary image still contains the earlier export. A synthetic PNG is available at `tests/fixtures/ckeditor-synthetic.png`, and staging drafts 3 and 4 contain the HTML fixture in Basic HTML and Full HTML respectively. The existing published cloud-document media item is visible to editorial roles. The owner approved temporary local staging users for role testing; the final staging release is deployed and manual UI checks remain pending. Draft 3 is owned by the synthetic content editor; draft 4 remains administrator-owned. Guzzle 7.17.4 and PSR-7 2.13.7 passed the recorded Composer audit. Narrow-screen Gin admin overflow remains accepted by the owner.

Dot's UI_RESULT on the existing loopback-only experimental site reported 29/29 buttons in both formats, successful tested Basic HTML structural round-trip and role access (including denial of another author's news). Table tools and Media picker opening were observed; full image upload/alt/caption/resize, actual OpenCloud embed, link dialog, Full HTML inline CSS save/reopen and Word paste remain unverified. Editorial note class persisted but computed border and padding were 0px in editor and frontend; diagnose library delivery and PHP/Nginx asset parity. The report does not establish the final Git export or staging behavior. AI was not invoked.

The owner accepts the narrow-screen Gin administrative sticky-header overflow as a non-blocking limitation, provided it is limited to the admin UI. Do not patch Gin, add responsive CSS for this defect, or repeat its investigation. Public frontend responsiveness requirements remain unchanged.

Codex owns reproducible build integration, CSS diagnosis/fix, configuration export, automated tests, staging deployment and preparation of synthetic PNG, approved OpenCloud test media and authorized role access. Operator or Dot owns manual browser acceptance; Codex should provide a UI_READY handoff with the tested SHA/image IDs, staging URL, fixture locations and role-access instructions, not duplicate the browser work. Do not transfer the isolated reset-login exception to staging. Keep AI translation disabled for these tests. Task 2.5.3 stays open.

## Final staging UI acceptance (2026-12-11)

Dot's final staging UI_RESULT reports seven passes and one partial; on 2026-12-11 the owner confirmed real Microsoft Word clipboard works. Step 2 accepted in tested scope. Basic HTML structure, PNG alt/caption/resize, Editorial note (3.33px border, 16px padding), Media embed, Full HTML table width and URL persistence, role access and interactive Entra login passed. External OpenCloud access, author save of own draft and format-specific Word evidence were not established. Formal P4.1/P4.2 remains separate.

Build `facc4568b6cf9371d94a2ab5c8c0c14eaf299536`; PHP/cron digest `sha256:2ef23cd292ce5c4108a7e43623468965ca1416b0ee62dd4d4dbf17794a80463f`; Nginx digest `sha256:28655a4b1d563588b3c2fa745f7ef85abf600e62251320039182e58002ed560a`. Dot observed missing PHP OCI revision and differing Nginx revision; improve provenance in P5.1. News creation defaults to published; editorial roles lack status selector. No original publication workflow change authorized. No AI requests. Earlier isolated failures are historical; exact CSS failure cause unestablished. Gin limitation remains accepted.

## Handoff and boundaries

Research completed in ChatGPT; Codex owns configuration and runtime validation directly on the existing ephemeral staging stack, Drush export and implementation commit; an additional isolated stack requires explicit owner instruction. Browser checks require authorized Dot/owner or the project's permitted fallback. No new dependencies, runtime changes, YAML export changes, or tests executed by this research. Task 2.5.3 remains open. Do not start 2.6 or alter production.
