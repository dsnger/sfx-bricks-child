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
   unchanged.
2. Empty (or only whitespace) → the name from `style.css` everywhere, exactly as today.
3. A value → shown instead of the header name, while this theme is active (or previewed), in:
   - **Appearance → Themes**: the theme card and the Theme Details overlay, through the filter
     `wp_prepare_themes_for_js` (as the preview image), this theme's entry only, key `name`.
   - **Customizer**: the "Active theme" panel title, through `customize_register` (priority 20, after
     core's `register_controls` at 10), `$wp_customize->get_panel('themes')->title`, only when the
     Customizer's theme is this theme. The Customizer's own theme list is built from
     `wp_prepare_themes_for_js()` and so follows point 1.
4. It does not depend on the Custom Dashboard module; it is registered with the preview image by
   General Theme Options.

## Decisions

- **D1 Option.** A new option `sfx_general_theme_name` (string), registered in the General Theme
  Options group like `sfx_general_theme_preview_image`. Not inside `sfx_general_options`: that array
  holds only checkbox integers and its sanitizing is built for that.
- **D2 Saving.** Sanitize callback: a non-string saves `''`; else `sanitize_text_field()`, then cut
  to 100 characters (`mb_substr`). WordPress already unslashes in `options.php`. 100 is ample for a
  name and keeps the card layout intact. The input also carries `maxlength="100"`.
- **D3 Escaping.** Core prints `data.name` unescaped in `themes.php` (`{{{ data.name }}}`), because
  its own value is `WP_Theme::display('Name')`, already sanitized. The filter therefore sets
  `name` to `esc_html($value)`. The Customizer panel title is decoded by `WP_Customize_Panel::json()`
  and printed escaped by its template (`{{ data.title }}`); it is also set to `esc_html($value)`, the
  same form core passes (`display('Name')`), so `&` shows as `&`. The admin field prints the value with
  `esc_attr`.
- **D4 Scope of the filter.** Only the entry keyed `get_stylesheet()` (as the preview image), only
  when it is an array and the stored value is a non-empty string after `trim`. Other themes untouched.
- **D5 Purge.** The key joins `DataPurge::OPTION_NAMES`.
- **D6 Export.** Not exported: the name is per site by purpose (client branding); importing a
  settings bundle from another site must not carry that site's client name. Same as the preview image.
- **D7 Updater.** `inc/GitHubThemeUpdater.php` reads `wp_get_theme()->get('Name')` (the header) for
  its debug log, its status table and its notice text only; it compares versions and slugs, never the
  name. `WP_Theme::get()` is not affected by the filters used here, so the updater is unaffected.
- **D8 New class.** `SFX\ThemeName` in `inc/ThemeName.php`, a root service beside
  `ThemePreviewImage` (AGENTS.md § Dependency direction gets it added). Strings in `sfxtheme`,
  German in `languages/de_DE.po` / `.mo`.

## Limits (documented, not changed)

These read the header through `WP_Theme` with no filter for the name, and stay as they are —
overriding them would mean replacing WordPress internals:

- Dashboard → Updates (`update-core.php`) and update/upgrade screens and e-mails.
- Theme File Editor (`theme-editor.php`).
- Dashboard "At a Glance" ("WordPress x running … theme"): only the sentence's format string is
  filterable (`update_right_now_text`), not the name; rewriting the sentence is not a clean hook.
- Site Health → Info: left showing the real header name on purpose; it is diagnostic data.
- Multisite network Themes list (`class-wp-ms-themes-list-table.php`).

## Acceptance criteria

- **AC-1** Empty or whitespace-only option → the themes filter returns the list unchanged.
- **AC-2** A name → this theme's `name` is replaced, HTML-escaped (`<b>A & B</b>` →
  `&lt;b&gt;A &amp; B&lt;/b&gt;`).
- **AC-3** Another theme's entry, and a list without this theme, stay unchanged.
- **AC-4** Saving: tags stripped, whitespace trimmed, longer than 100 characters cut to 100, a
  non-string saves `''`.
- **AC-5** `DataPurge::run()` deletes `sfx_general_theme_name`.
- **AC-6** Customizer panel title replaced only for this theme and only with a non-empty name.
- **AC-7** Real browser on the local site: the field in the Theme Preview tab (label above), the
  Themes screen before/after, Theme Details after; evidence under `docs/superpowers/evidence/`.
  After the run the local site's value is emptied again.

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
class, tests, languages, AGENTS.md, CHANGELOG.

## Non-goals

Description, author, version, screenshot path in `style.css`; any change to the release or updater.
