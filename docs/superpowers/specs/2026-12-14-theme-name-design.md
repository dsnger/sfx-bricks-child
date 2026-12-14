# Per-site theme name — Design

**Date:** 2026-12-14 · **Story:** none — the orchestrator's brief in this session, relaying Daniel
**Profile:** risk standard; security standard; evidence battery+check+verification — derived: an
admin-entered text is stored and printed in admin HTML, including a JavaScript template that prints
it unescaped (`{{{ data.name }}}`), so security is not `none`; risk stays `standard`: one new option
and one small root service used by General Theme Options and `DataPurge` only, no endpoint, no
migration, every write through `options.php` (nonce + `manage_options`). Verification: unit tests
plus real-browser runs on the local site (settings field, Themes screen, Theme Details).
**Gate A:** runs — risk standard; security standard; evidence battery+check+verification (lean mode: security is not `none`)
**Checkpoints:** none

## Problem

WordPress shows this theme as "Smilefx Bricks Child Theme" (the `Theme Name:` header of
`style.css`). Sites are built for clients, so the displayed name must be changeable per site.
Only the name — not description, author or anything else. Without a value everything must look as
today.

## Behaviour

1. A text field **Theme name** (de: "Theme-Name") in General Theme Options, tab **Theme Preview**
   ("Theme-Vorschau"), above the existing preview image field, in the same form and saved with it.
   The tab's fields get their label above the field (the brief: "Beschriftung über dem Feld"); the
   preview image field moves to the same layout so the tab is consistent. The field's own markup is
   unchanged. This supersedes the row-layout clause of `2026-12-14-dashboard-footer-design.md` D17
   (label left in a table row) by the orchestrator's brief of 2026-12-14 relaying Daniel; D17's field
   markup and behaviour stay.
2. Empty (or only whitespace) → the name from `style.css` everywhere, exactly as today.
3. A value → shown instead of the header name, while this theme is active, in:
   - **Appearance → Themes**: the theme card and the Theme Details overlay, through the filter
     `wp_prepare_themes_for_js` (as the preview image), this theme's entry only, key `name`.
   - **Customizer**: the "Active theme" panel title, through `customize_register` (priority 20, after
     core's `register_controls` at 10), `$wp_customize->get_panel('themes')->title`, only when
     `$wp_customize->is_theme_active()` and the Customizer's theme is this theme; when the panel is
     absent (a plugin removed it) nothing happens. The Customizer's own installed-theme list is built
     from `wp_prepare_themes_for_js()` and so follows point 1. Previewing this theme in the Customizer
     while another theme is active is not covered (the list's AJAX request loads the active theme).
   - **Dashboard "At a Glance"** ("WordPress x running … theme"), through `update_right_now_text`
     (priority 99): only when the incoming format string is exactly core's own
     `__( 'WordPress %1$s running %2$s theme.' )` (translated, default domain) — anything else, e.g.
     another filter's change, is returned unchanged. Then its single `%2$s` is replaced by the
     encoded name (D3), wrapped in `<a href="themes.php">…</a>` when `current_user_can('switch_themes')`,
     as core does; `%` in the name is doubled, because core runs `sprintf` on the result afterwards.
4. It does not depend on the Custom Dashboard module; it is registered with the preview image by
   General Theme Options.

## Decisions

- **D1 Option.** A new option `sfx_general_theme_name` (string), registered in the General Theme
  Options group like `sfx_general_theme_preview_image`. Not inside `sfx_general_options`: that array
  holds only checkbox integers and its sanitizing is built for that.
- **D2 Saving.** Sanitize callback: a non-string saves `''`; else `sanitize_text_field()`, then cut
  to 100 characters (`mb_substr`, Unicode code points), then trim Unicode whitespace (`\s` and
  `\p{Z}`, so a lone U+00A0 counts as empty) — trimming after the cut keeps the result idempotent,
  so the double sanitize WordPress runs when the option is new gives the same value. WordPress
  already unslashes in `options.php`. 100 is ample for a name and keeps the card layout intact. The
  input also carries `maxlength="100"`; the browser counts UTF-16 units, so a name with emoji may stop
  a character earlier there — accepted, the server limit is the contract. Display uses the same
  normalization, so a stored value that is empty after it shows the header name.
- **D2a Concurrent saves.** Last write wins, as for every other field of this form: a stale open form
  saved later posts its older name. Accepted; no original-value check (the preview image's `was`
  check protects files, which a lost name does not need).
- **D3 Escaping.** Core prints `data.name` unescaped in `themes.php` (`{{{ data.name }}}`, every
  such place is element text, lines 868–1224 in 7.2), because its own value is
  `WP_Theme::display('Name')`, already kses-filtered: `<`, `>`, `&` encoded, quotes left raw. The
  filter sets `name` to the same form: `htmlspecialchars($value, ENT_NOQUOTES, 'UTF-8', false)`
  (esc_html's no-double-encode, quotes raw). Safe in element text; and an apostrophe stays an
  apostrophe for core's search, `wp.a11y.speak()` and the `{{ data.name }}` aria-labels, exactly as a
  header name would. `&` behaves as for a header name with `&` (core's own limitation, inherited).
  The Customizer panel title gets the same encoded form, which `WP_Customize_Panel::json()` decodes
  and its template (`{{ data.title }}`) escapes. The admin field prints the value with `esc_attr`.
- **D4 Scope of the filter.** Only the entry keyed `get_stylesheet()` (as the preview image), only
  when it is an array and the normalized stored value (D2's reader, `ThemeName::get()`) is not
  empty. Other themes untouched. Every display path reads through `get()` before encoding.
- **D4a Hook scope (orchestrator decision, 2026-12-14, relaying the brief).** Of the places that
  have an official hook, "At a Glance" is done (clients see it when the Custom Dashboard is off);
  Site Health, update e-mails and REST are left out and documented: diagnostics, mail and API show
  what is installed.
- **D5 Purge.** The key joins `DataPurge::OPTION_NAMES`.
- **D6 Export.** Not exported: the name is per site by purpose (client branding); importing a
  settings bundle from another site must not carry that site's client name. Same as the preview image.
- **D7 Updater.** `inc/GitHubThemeUpdater.php` reads `wp_get_theme()->get('Name')` (the header) for
  its debug log, its status table, its notice text and the `name` of its theme-information popup
  (`theme_popup()`) only; it compares versions and slugs, never the name. Those keep the header name. `WP_Theme::get()` is not affected by the filters used here, so the updater is unaffected.
- **D8 New class.** `SFX\ThemeName` in `inc/ThemeName.php`, a root service beside
  `ThemePreviewImage` (AGENTS.md § Dependency direction gets it added). Strings in `sfxtheme`,
  German in `languages/de_DE.po` / `.mo`.

## Limits (documented, not changed)

**No hook for the name** — these read the header through `WP_Theme` (`display()`/`get()` have no
filter), and stay; changing them would mean replacing WordPress internals:

- Dashboard → Updates (`update-core.php`) and the update/upgrade progress screens.
- Theme File Editor (`theme-editor.php`).
- Multisite network Themes list (`class-wp-ms-themes-list-table.php`).

**Hook exists, deliberately left out** (D4a, orchestrator decision):

- "At a Glance" when its sentence was changed by a translation mismatch or another filter (Behaviour 3).
- Site Health → Info (`debug_information`): diagnostic data; it should show what is installed.
- Automatic-update e-mails (`auto_plugin_theme_update_email`, `automatic_updates_debug_email`): the
  name sits inside composed mail bodies; rewriting them is fragile, and they report what was updated.
- REST `/wp/v2/themes` (`rest_prepare_theme`): API data stays the header's.
- The updater's own surfaces (D7).

## Acceptance criteria

- **AC-1** Empty, whitespace-only (including U+00A0) or non-string option → the themes filter
  returns the list unchanged.
- **AC-2** A name → this theme's `name` is replaced by the normalized value encoded for element
  text: stored `A & B > C` → `A &amp; B &gt; C`; stored `<b>X</b>` → `X` (normalization strips the
  tags); `O'Reilly` stays `O'Reilly`; saved `a < b` (stored by `sanitize_text_field` as `a &lt; b`)
  → `a &lt; b`, not double-encoded.
- **AC-3** Another theme's entry, and a list without this theme, stay unchanged.
- **AC-4** Saving: tags stripped, whitespace trimmed (also when character 100 is a space, and
  U+00A0), longer than 100 characters cut to 100 (a supplementary-plane character counts as one),
  a non-string saves `''`; sanitizing a sanitized value returns it unchanged.
- **AC-5** `DataPurge::run()` deletes `sfx_general_theme_name`.
- **AC-6** Customizer panel title replaced only for this active theme and only with a non-empty
  name; an absent `themes` panel is a no-op, no error.
- **AC-6a** At a Glance: core's format string with a name → `%2$s` replaced by the encoded name,
  linked only with `switch_themes`, `%` doubled (`100% Pure` → result passes through `sprintf`
  as `100% Pure`); a different format string, or an empty name → returned unchanged.
- **AC-7** Real browser on the local site: the field in the Theme Preview tab (label above, both
  fields), the Themes screen before/after, Theme Details after, the Customizer panel after, At a Glance after (Custom Dashboard off or default dashboard);
  evidence under `docs/superpowers/evidence/`. Before the first write the option's prior state
  (absent or its value) is recorded; afterwards — also when a step fails — exactly that state is
  restored and checked with `ddev wp option get`. The run is manual (no harness script), so the
  restore is a written step that is done and recorded in the evidence file regardless of outcome.

## Sources and impact boundary

WordPress 7.2 (local site): Context7 `/websites/developer_wordpress_reference_hooks` (hook reference,
indexed at 7.1) confirmed `wp_prepare_themes_for_js`; `/wordpress/wordpress/7.2` had no match, so the
7.2 source itself was read: `wp-admin/includes/theme.php` (`'name' => $theme->display('Name')`, filter
after the list is built), `wp-admin/themes.php` (`{{{ data.name }}}`), `wp-includes/class-wp-customize-manager.php`
(`register_controls` on `customize_register` priority 10, panel `themes` titled `display('Name')`,
theme list from `wp_prepare_themes_for_js()`), `wp-includes/class-wp-customize-panel.php` (`json()`
decodes the title), `wp-includes/customize/class-wp-customize-themes-panel.php` (`{{ data.title }}`),
`wp-admin/includes/update.php` (`update_right_now_message`). Theme code: `inc/ThemePreviewImage.php`,
`inc/GeneralThemeOptions/{Controller,Settings,AdminPage}.php`, `inc/DataPurge.php`,
`inc/ImportExport/Controller.php`, `inc/GitHubThemeUpdater.php`. Impact: those theme files, the new
class, tests, languages, AGENTS.md, CHANGELOG, README.md (General Theme Options entry), and the
superseded layout clause of `2026-12-14-dashboard-footer-design.md` D17 (noted there).

## Non-goals

Description, author, version, screenshot path in `style.css`; any change to the release or updater.
