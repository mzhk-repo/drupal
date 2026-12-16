# University Theme

Generated from Drupal Mercury StarterKit 1.0.6, licensed GPL-2.0-or-later.
Mercury distribution SHA-1: `941bf33af292de5ac6a9674e7e25d76cee3ae9b9`.

From the Drupal web root with Mercury 1.0.6 installed:

```sh
../vendor/bin/dr generate-theme university_theme --name='University Theme' --description='University portal theme' --starterkit=mercury --path=themes/custom
```

The generated CVA uninstall post-update was removed; its dependency is retained
because the generated theme Composer manifest requires CVA 1.0.2. Mercury was removed from the final project lock after generation. The upstream agent instructions were
omitted. See `CUSTOMIZING.md` for component and theme customization.

P2.5.4 accepted on 2026-12-16 on staging. See the [dependency and acceptance register](../../../../docs/poc/canvas-component-library.md) for the final pinned build, representative UI results and limitations. Final branding and production rollout are not part of this task.
