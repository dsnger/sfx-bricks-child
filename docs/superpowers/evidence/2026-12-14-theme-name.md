# Evidence — per-site theme name (AC-7)

Spec: [2026-12-14-theme-name-design.md](../specs/2026-12-14-theme-name-design.md). Run 2026-12-14 in
Chrome (Claude in Chrome) on the local DDEV site, WordPress 7.2, German admin, logged in as an
administrator. The branch's `SHIPPED` files were copied into the site's theme folder for the run.

## Prior state (recorded before the first write)

- `sfx_general_theme_name`: absent (`ddev wp option get` failed).
- `sfx_custom_dashboard`: saved as JSON to the scratchpad; `enable_custom_dashboard` = 1.
- Theme folder `wp-content/themes/sfx-bricks-child`: copied whole to the scratchpad.

## Steps and results

| Step | Result | Screenshot |
|---|---|---|
| Themes screen before | card reads "Aktiv: Smilefx Bricks Child Theme" | [themes-before](2026-12-14-theme-name-themes-before.png) |
| Theme Preview tab | "Theme-Name" above its field, then "Theme-Vorschaubild" above its button; placeholder shows the style.css name | — |
| Typed `Müller & Söhne's 100% Web <b>Theme</b>`, saved through the form | "Die Einstellungen wurden gespeichert."; `ddev wp option get` → `Müller & Söhne's 100% Web Theme` (tags stripped) | [settings-field](2026-12-14-theme-name-settings-field.png) |
| Themes screen after | card reads "Aktiv: Müller & Söhne's 100% Web The…"; Bricks and Ipsum unchanged (DOM read) | [themes-after](2026-12-14-theme-name-themes-after.png) |
| Theme Details | heading "Müller & Söhne's 100% Web Theme" | [details](2026-12-14-theme-name-details.jpg) |
| Card aria-label (DOM) | `Theme-Details für Müller &amp; Söhne's 100% Web Theme anzeigen` — apostrophe raw; `&` as `&amp;`, the inherited core behaviour for a header name with `&` (spec D3) | — |
| Customizer | "Aktives Theme — Müller & Söhne's 100% Web Theme" | [customizer](2026-12-14-theme-name-customizer.png) |
| At a Glance (Custom Dashboard switched off for this step; the widget is hidden by the user's screen options, so it was unhidden in the page only, not saved) | "WordPress 7.2 verwendet das Theme Müller & Söhne's 100% Web Theme." with the name linked to `themes.php`; the German core sentence was recognised and `%` survived | [at-a-glance](2026-12-14-theme-name-at-a-glance.png) |

## Restore (done after the run)

- `enable_custom_dashboard` set back to 1; the whole option compared byte-for-byte with the saved
  JSON: identical.
- `sfx_general_theme_name` deleted; `ddev wp option get` fails again (absent, as before).
- Theme folder restored from the copy; `diff -rq` against the copy: no differences.

## Not covered by this run

The theme data purge in the browser (covered by `tests/data-purge-test.php` Case 13); the
Customizer's installed-theme list (built from the same filter as the Themes screen).
