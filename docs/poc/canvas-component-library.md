# P2.5.4 — dependency review and monitoring register

## Decision (2026-12-15)

Stage A accepted in agreed scope; owner authorized Stage B. Research baseline d502854baa2057d7d0c36a47a4295c09308d2f61; initial resolution used planning SHA a6f200875dc3e583db7c3403f08bbde1b43fd357. P2.5.4 remains open; P2.5.3 closed; P2.6 waits. No production or Stage C acceptance authorized.

Approved initial additions: drupal/mercury 1.0.6 (temporary StarterKit), drupal/canvas_palette 1.0.6, drupal/cva 1.0.2, drupal/webform 6.3.2 (Q11), and the ten libraries below. Agent-reported Composer 2.11.4 / PHP 8.5.13 dry-run on temporary copies: exit 0, +14/0/0, input hashes unchanged; initial run --no-plugins --no-scripts, audit skipped. Later fresh-cache run under project plugin policy reportedly resolved the same diff; individual plugin loading not independently verified. Verify actual lock diff and refs; stop on unapproved changes. Removal of temporary Mercury/CVA is a distinct planned operation only after generated-theme dependency inspection.

Mercury requires Core ^11.4 || ^12, Canvas ^1 and CVA ^1; Palette requires Core ^10.3 || ^11, Canvas ^1.8 and Webform ^6.3 plus the libraries below, per agent. Mercury/Palette 1.0.6 and CVA 1.0.2 reported SA-covered, GPL-2.0-or-later. Webform mandatory at Composer and Drupal levels. Q11, amended by owner on 2026-12-15: retain the automatically created Contact form closed, disable its email handlers and deny non-administrative access and submissions; no additional forms, SMTP setup, editorial Webform management rights or optional submodules. Hide both Webform components using supported disable, verify access and persistence.

Sources: [Mercury manifest](https://git.drupalcode.org/project/mercury/-/raw/1.0.6/composer.json), [Palette manifest](https://git.drupalcode.org/project/canvas_palette/-/raw/1.0.6/composer.json), [Palette info](https://git.drupalcode.org/project/canvas_palette/-/raw/1.0.6/canvas_palette.info.yml), [CVA registry](https://packages.drupal.org/files/packages/8/p2/drupal/cva.json).

## JavaScript monitoring register

Monitor both Composer identity and upstream project/revision (npm identity where established). Source/dist references reportedly match; verify actual lock. Upstream refs are comparison bases, not assertions of full identity. MIT reported from exact fork package.json metadata; not a legal review of every bundled file. OSV returned no advisories for queried npm names/versions; identity mapping limitations (especially Coloris and Parallax) and fork modifications preclude blanket security clearance. GitHub history/diffs for five changed forks inspected by ChatGPT; other matches, hashes, and local commands are agent-reported.

| Composer package | Version | Fork commit | Upstream | Comparison base | Evidence |
| --- | --- | --- | --- | --- | --- |
| levmyshkin/accordion | 3.4.1 | 6b315b81f2bd74c3400c8bcb9a59d635825b3286 | michu2k/Accordion | v3.4.1 / 1b2b9521 | JS/CSS match reported |
| levmyshkin/coloris | 1.0.0 | 886dac4616f13706d1b5e93c217d8bccef579b49 | mdbassit/Coloris | v0.25.0 / a00946eb | JS/CSS match reported; version mismatch |
| levmyshkin/count-up.js | 2.8.0 | 880f524af8cf7206a1984fc69f56fa42fd613883 | inorganik/countUp.js | v2.8.0 / 9f9b0b4d | JS/CSS match reported |
| levmyshkin/glightbox | 3.3.1 | 46fc2b518538f8f7a10e42ccc0dc4b1eb8096a46 | biati-digital/glightbox | v3.3.1 / e52876cf | Inspected CSS opacity fix b25fb1d70b4ccda131830513a43e106927f8e49b, Drupal #3515925 |
| levmyshkin/jquery-mb-ytplayer | 3.3.10 | 037f9d56dc2efb986e4ea89609d7edf2aa0ff438 | pupunzi/jquery.mb.YTPlayer | 3.3.9 / 08f5f17f | Inspected later upstream commits; parent b99b721e; final fork commit adds composer.json |
| levmyshkin/parallaxjs | v1.5.1 | bed64e1ad39cabe1130505010f5aaaeb50d4cf86 | pixelcog/parallax.js | v1.5.0 / 1d15496a | Inspected upstream URL fix 57790edab5f384f5ab53ce4dd3bbf0a11bc859f1 |
| levmyshkin/splide | 4.1.3 | ec37afb431c299f53e3be244b70b5c2f0ecc40dc | Splidejs/splide | v4.1.3 / efa458db | Inspected later upstream commits; parent d7e1f08e; headers 4.1.4; final fork commit adds composer.json |
| levmyshkin/sticky-js | 1.3.0 | cf12b0b3a99d692413db701e068cd21369746d7b | rgalus/sticky-js | 1.3.0 / ebde97ed | JS/CSS match reported |
| levmyshkin/tiny-slider | 2.9.5 | b98d3f95ff42f6c10d78135ee6c0008415231e1d | ganlanyuan/tiny-slider | v2.9.4 / 0fcb2e64 | Inspected later upstream commits; parent 4d709735; final fork commit adds composer.json |
| levmyshkin/vidbg | 2.1.0 | 29ba2e3bc55f2b238e9a74b6997bbd67630c653e | blakewilson/vidbg | v2.1.0 / 64c0b216; npm vidbg.js 2.1.0 | Inspected fork adds dist; both npm dist assets match byte-for-byte per agent |

vidbg SHA-256, npm and fork (agent-reported):
- dist/vidbg.js: `1fc0e01ba896ef1f984f43a9c71e2965d9e52f5f05a95f724ed41ffb75488e2c`
- dist/vidbg.css: `f3bbd749b9b3f96c141426da87280e29f640d20597c7be1fb094343ef31e5a85`

Sources: [npm tarball](https://registry.npmjs.org/vidbg.js/-/vidbg.js-2.1.0.tgz), [npm metadata](https://registry.npmjs.org/vidbg.js/2.1.0), [GLightbox CSS fix](https://github.com/levmyshkin/glightbox/commit/b25fb1d70b4ccda131830513a43e106927f8e49b), [YTPlayer fork](https://github.com/levmyshkin/jquery.mb.YTPlayer/commit/037f9d56dc2efb986e4ea89609d7edf2aa0ff438), [Parallax upstream fix](https://github.com/pixelcog/parallax.js/commit/57790edab5f384f5ab53ce4dd3bbf0a11bc859f1), [Splide fork](https://github.com/levmyshkin/splide/commit/ec37afb431c299f53e3be244b70b5c2f0ecc40dc), [Tiny Slider fork](https://github.com/levmyshkin/tiny-slider/commit/b98d3f95ff42f6c10d78135ee6c0008415231e1d), [vidbg fork](https://github.com/levmyshkin/vidbg/commit/29ba2e3bc55f2b238e9a74b6997bbd67630c653e). Keep standard Palette dependencies; no replacement patch. GLightbox integration XSS advisories not established as vulnerabilities of the JS library itself.

## Frontend and validation

Mercury lock reportedly has 111 entries, 62 optional; highest declared engine floor node >=20.19 (prettier-plugin-tailwindcss 0.7.2); all declared ranges permit Node 26. Candidate Node 26.15.0 LTS, pin digest, verify npm ci/build and native platform-specific binaries. [Mercury lock](https://git.drupalcode.org/project/mercury/-/raw/1.0.6/package-lock.json), [Node release](https://nodejs.org/en/blog/release/v26.15.0/). Inspect generated theme before removing Mercury/CVA; use native html_cva only if compatible.

Agent inspected Canvas 1.13.0 ComponentStatusController.php and ComponentSourceManager.php: manual disable records reason and discovery has preservation logic. Use disable, not delete; validate exact Webform IDs, editor library absence, existing instance preservation and rebuild/export/import persistence without publishing forms.

Stage B completed technically on 2026-12-15 from clean commit `a5d923880df342544e8aeff59c5a1d38d243c731`, release `p254-a5d92388-20261215153358`. Composer/npm audits, the pinned Node 26.15.0 frontend build, PHP-dev/PHP/Nginx image parity, GHCR publication and final Trivy scans passed. PHP/cron digest `sha256:768d44b3b701a640f4140aee38bc2ef1e75b0a9c6375158e5523fe15f99d422e` and Nginx digest `sha256:bf68797fef5a0bfe8533587a6b42a899b883753d16579316a0db8aae5fb6f579` are deployed; `config:status` is clean. Mercury is absent, CVA 1.0.2 remains, Gin is admin and runtime has no Node/npm/node_modules. Q11, disabled component persistence, editorial permissions and warmed-cache Views isolation passed without creating persistent fixtures. Only the five classified Drupal 9.8.0 fake-site fixture findings remain in each Trivy report. Stage C representative five-component UI/accessibility acceptance, owner closure and production remain pending.
