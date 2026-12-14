# Disable jQuery vs. Customizer preview — evidence (2026-12-14)

Local DDEV test site `sfx-bricks-child.ddev.site` (WordPress 6.9.x, German admin), theme copy
0.44.1 from `bin/test-instance.sh`, WP Optimizer option `disable_jquery` = 1 (already set on the
site; not changed). Logged in as the site's administrator in Chrome.

## Before (site code unchanged)

Appearance → Customize. The controls frame title stayed `Anpassen: Wird geladen …`, "Veröffentlicht"
stayed grey; in the preview iframe `typeof jQuery` and `typeof wp.customize` were both `undefined`,
so the preview never connected to the controls. Screenshot:
[2026-12-14-jquery-customizer-before.jpg](2026-12-14-jquery-customizer-before.jpg).

`wp-content/debug.log`, one Customizer load (link text trimmed):

```
[14-Dec-2026 15:52:17 UTC] PHP Notice:  Die Funktion WP_Scripts::add wurde fehlerhaft aufgerufen. Das Skript mit dem Handle „customize-base“ wurde mit nicht registrierten Abhängigkeiten eingereiht: jquery.
[14-Dec-2026 15:52:17 UTC] PHP Notice:  … „wp-util“ … jquery.
[14-Dec-2026 15:52:17 UTC] PHP Notice:  … „customize-selective-refresh“ … jquery.
[14-Dec-2026 15:52:17 UTC] PHP Notice:  … „customize-preview-widgets“ … jquery.
[14-Dec-2026 15:52:17 UTC] PHP Notice:  … „customize-preview-nav-menus“ … jquery.
```

## After (only the `disable_jquery()` condition of the site copy patched like this branch)

Same steps. Title `Anpassen: Bricks Blueprint`; in the preview `typeof jQuery` and `typeof wp.customize`
are `function`. Setting the site title to "Vorschau-Test" in the controls reached the preview
(`wp.customize('blogname').get()` in the iframe returned it) and the title bar. Screenshot:
[2026-12-14-jquery-customizer-after.jpg](2026-12-14-jquery-customizer-after.jpg). No new lines in
`debug.log` after the patch. The test value was set back and never published; no
`customize_changeset` post was left.

Front end without the Customizer, same patched code: anonymous `curl` of the home page contains no
`jquery` string (HTTP 200); logged in as administrator in Chrome `typeof jQuery` is `undefined` and
no `script[src*="jquery"]` exists.

`jquery_to_footer()` checked by reading: it deregisters `jquery` and registers it again (footer), so
the handle exists and the preview's dependencies resolve; with `disable_jquery` on it returns early.
Not changed, not run live.

## Restore

The site copy of `inc/WPOptimizer/Controller.php` was saved before and copied back (sha1
`85d4db58…` before and after, also inside the container); the WP Optimizer options JSON compared equal
to the saved copy; site title `Bricks Blueprint`; no changeset posts. The reproduction runs added
their notice lines to `debug.log` (left in place). The DDEV project was stopped before this session
and is stopped again at the end.
