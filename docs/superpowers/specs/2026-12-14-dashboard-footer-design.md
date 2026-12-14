# Custom Dashboard footer line and theme preview image — Design

**Date:** 2026-12-14 · **Story:** none — the orchestrator's brief in this session, relaying Daniel
**Profile:** risk standard; security standard; evidence battery+check — derived: an admin-entered URL
and text reach admin HTML output (trust boundary, escaping), so security is not `none`; no shared
contract, migration or new endpoint, so risk is `standard`.
**Gate A:** runs — risk standard; security standard; evidence battery+check (lean mode: security is not `none`)
**Checkpoints:** none

## Problem

The Custom Dashboard footer (`inc/CustomDashboard/DashboardRenderer.php`, the `<footer
class="sfx-dashboard-footer">` block) always prints a heart icon and "Made by smilefx.io" (German
"Erstellt von smilefx.io") linked to `https://smilefx.io`, `target="_blank" rel="noopener
noreferrer"`. Sites are built for clients, so the line must be switchable off and its text and link
changeable. It must stay backwards compatible.

## Behaviour

Three new fields in the existing option `sfx_custom_dashboard`, on the existing settings page, tab
**General** (section `sfx_custom_dashboard_main`), after the sidebar fields, rendered by the
existing `Settings::render_field()` types — no new admin UI:

| Field id | Type | Default | Saved as |
|---|---|---|---|
| `footer_enabled` | `checkbox` | `1` | `1` / `0` |
| `footer_text` | `text` | `''` | `sanitize_text_field()` |
| `footer_url` | `url` | `''` | `Settings::footer_url($v)` — see D3; anything else saves as `''` |

Output, decided in one private renderer method:

1. `footer_enabled` empty → no `<footer>` element at all.
2. Text: `footer_text` when not empty, else the translated default `Made by smilefx.io`.
3. Link: `Settings::footer_url(footer_url)`, printed with `esc_url()`, when that is not empty; else, when `footer_text`
   is empty, `https://smilefx.io`; else **no link** — the text and heart print inside a `<span>`
   in the same footer (D2).
4. A link always carries `target="_blank" rel="noopener noreferrer"`; the heart icon stays in
   every visible case. Text is printed with `esc_html()`.

Backwards compatibility: a site with no saved footer keys — the option missing, or saved before
this change — gets the defaults through the renderer's existing default-filling (constructor) and
the settings page's existing hidden-field defaults (`AdminPage::render_hidden_fields_generic()`),
so its footer markup is byte-for-byte today's: same text, heart, URL, `target` and `rel`. For the
hidden fields to carry them, the three ids are added to `Settings::get_tab_fields_map()['general']`
(the hidden-field writer reads that map, not the section routing).

**An absent `footer_enabled` means "on" (D6).** `sanitize_options()` turns every other absent
checkbox into `0`; for `footer_enabled` an absent key keeps its default `1`, because the paths that
omit it are an older export being imported, a dashboard subgroup import over an option saved before
this change, and the hidden field — none of which means "switched off". So the General tab's
checkbox is preceded by a hidden input `footer_enabled=0`: unticking it posts `0`, ticking it posts
`1`, and only a write that never mentions the key gets the default. An existing stored `0` is kept by
every path that does not post the key anew.

## Decisions

- **D1 — fields live in the existing option and tab.** No new option key, so `DataPurge`'s
  `sfx_custom_dashboard` entry already purges them. Export: the three ids join
  `ImportExport\Controller::DASHBOARD_FIELD_GROUPS['dashboard_general']` — none is a secret or
  site-local, and a group that omits them would drop them from export.
- **D2 — custom text with an empty link prints without a link.** The brief allows it "falls das
  sauber geht": it does — the `<a>` becomes a `<span>`, and the footer's existing `a` rule in
  `dashboard-style.css` (inline-flex, gap, muted colour, 13px) is extended to that span, so it looks
  the same; only the `a:hover` colour change does not apply, which a non-link should not have.
- **D3 — only absolute http/https URLs.** One helper, `Settings::footer_url($value): string`, used
  at save and again in the renderer: a non-string gives `''`; otherwise `esc_url_raw($value,
  ['http', 'https'])`, and the result is kept only when `wp_parse_url()` gives scheme `http` or
  `https` and a non-empty host — so relative paths (`/contact`), fragments, query-only and
  protocol-relative (`//x.example`) values give `''`. A bare host (`client.example`) gets WordPress'
  `http://` prefix and is kept. The renderer prints the helper's result with `esc_url()`. So a value
  that reached the option by another path (import, direct `update_option`) still cannot print a
  `javascript:` or other link; it falls back by rule 3.
- **D4 — field ids start `footer_`.** `register_settings()` routes ids starting `show_` to the
  Sections tab; `footer_*` falls through to the main section, where the General tab shows it.
- **D5 — capability and nonce:** unchanged save path — `options.php` with
  `settings_fields(Settings::$option_group)` (nonce `<group>-options`) and WordPress' option-page
  capability check (`manage_options` unless filtered). Invariant 2 holds through that path; this
  change adds no write path.

## Acceptance criteria

- **AC-1** No saved footer keys → footer markup equal to today's (text, heart, `href`, `target`,
  `rel`); saving another tab, or importing an export without footer keys, leaves the footer on, and
  keeps an explicit `0`, text and link.
- **AC-2** `footer_enabled` = 0 → no `sfx-dashboard-footer` element.
- **AC-3** Custom text and link → both printed, text HTML-escaped, URL escaped.
- **AC-4** A `javascript:` link is neither saved (sanitize) nor printed (renderer); nor are a
  relative, protocol-relative or non-string value.
- **AC-5** Custom text with empty link → text without a link.
- **AC-6** New strings use text domain `sfxtheme` and have German translations in
  `languages/de_DE.po` / `.mo`.
- **AC-7** Screenshots in a real browser on the local test site: settings, dashboard before, with
  custom text/link, switched off — in `docs/superpowers/evidence/`.
- **AC-8** No preview image saved → `wp_prepare_themes_for_js` output unchanged; one saved → only
  this theme's entry's `screenshot` is replaced, every other theme's is untouched.
- **AC-9** Replacing or removing the preview image deletes the earlier uploaded file after the save;
  a file outside uploads (incl. `../` and sibling-prefix paths) or without the `theme-screenshot-`
  prefix is never deleted; a failed upload, a stale form or an import keeps the stored image and its
  file; a non-raster file (e.g. SVG) is refused even for a user with `unfiltered_upload`; purge
  deletes the file after the option, with the same guards.
- **AC-10** Screenshots: Appearance → Themes before/after and the theme-details view, real browser.

## Part 2 — theme preview image (added 2026-12-14 by the orchestrator, relaying Daniel)

The child theme's preview (`screenshot.png`, shown under Appearance → Themes) must be replaceable
per site, because sites are built for clients.

**Field:** `brand_theme_screenshot`, in the Brand & Styling tab, sub-tab **Welcome Header**, right
after the existing `brand_logo` field (the logo fields' home; the Contact tab's logo is hidden while
the contact section is off). The id is added to **both** `Settings::get_brand_subtab_fields()['header']`
(sub-tab rendering and preservation) and `Settings::get_tab_fields_map()['brand']` (preservation when
another top-level tab saves); it is **not** added to `get_default_header_settings()` (the sub-tab's
reset leaves it alone). Same UI as the logos: the existing `logo_upload` field type — hidden URL input,
file input, choose/remove buttons, preview. Upload through `Settings::handle_logo_upload()`
(`wp_handle_upload()` into uploads, no media-library attachment), parameterised (D9).

**Effect:** `Controller` adds a `wp_prepare_themes_for_js` filter that sets `['screenshot'] = [$url]`
on this theme's entry only — keyed by this theme's directory name — when the stored value passes the
URL helper (D3's absolute http/https check, renamed to a neutral name since it serves both). That
filter feeds Appearance → Themes (grid, details overlay, the no-JS active theme) and the
Customizer's installed-themes list (`WP_Customize_Manager::handle_load_themes_request()`).
`screenshot.png` is never touched, so a theme update keeps the setting.

**Boundary (accepted):** the filter exists only while this theme's PHP runs, i.e. while it is the
active theme (WordPress loads `functions.php` only for the active theme and its parent). With
another theme active, this theme's card shows `screenshot.png` again. Core paths that call
`WP_Theme::get_screenshot()` directly have no filter and also keep `screenshot.png`:
`update-core.php`'s updates table, the multisite network themes list (`WP_Themes_List_Table`) and the
REST themes endpoint.

**Saving (D10, D12):** for `brand_theme_screenshot` the sanitizer does not trust the posted URL:

| Posted | Result |
|---|---|
| a file that uploads and validates | its URL |
| a file that fails (upload error, size, type) | **stored value kept**, settings error shown |
| no file, value `''` and `brand_theme_screenshot_was` equal to the stored value (Remove clicked in the field as rendered for the current image) | `''` |
| no file, value `''` with `_was` missing, malformed or different (hidden copy on another tab, stale Remove) | **stored value kept** |
| no file, value equal to the stored value | stored value |
| no file, any other value (stale form, import, non-string) | **stored value kept** |

So a stale form or another tab can never put back a deleted URL, and an import cannot set the field.

**Deleting the old file (D10):** on the `update_option_sfx_custom_dashboard` action — that is, only
after WordPress has written the new option — when the old stored `brand_theme_screenshot` is a
non-empty string that differs from the new one, the old file is deleted when, and only when: its URL
starts with this site's uploads base URL followed by `/`, its file name starts with
`theme-screenshot-`, and `wp_delete_file_from_directory($path, $uploads_basedir)` confirms by
`realpath` that it lies inside uploads. Anything else is left alone. The logos' own deletion
(`delete_logo()`, on replacement only) is unchanged.

**Decisions:**

- **D8 — independent of the dashboard switch.** The CustomDashboard module has no activation
  option (its feature config has none; `load_dependencies()` always loads it), so the filter is
  registered whenever this theme is active; it does not depend on `enable_custom_dashboard`. The
  field description says the image is used even when the custom dashboard is switched off, and only
  while this theme is active.
- **D9 — formats and size:** PNG, JPG, WebP; **no SVG** — WordPress' own screenshot lookup accepts
  no SVG, and an uploaded SVG is a script-capable file; not tried in the grid. Limit **2 MB**: a
  1200×900 PNG easily exceeds the logos' 200 KB. `handle_logo_upload()` takes the size limit, the
  allowed types and the file-name prefix as parameters (logo calls keep 200 KB, their types,
  `dashboard-logo-`); the screenshot uses `theme-screenshot-`. Because `wp_handle_upload()` skips its
  type check for users with `unfiltered_upload`, the screenshot path additionally checks on the server,
  before moving the file, that the extension is png/jpg/jpeg/webp and `wp_getimagesize()` of the
  temporary file reports `image/png`, `image/jpeg` or `image/webp`. An upload that returns early
  (PHP upload error) now adds a settings error too. The file input carries its accepted types and
  limit as data attributes, which `admin-script.js` reads instead of its hard-coded logo values (logo
  inputs keep today's values).
- **D10 — removal and replacement delete the file**, after the save, with the guards above. Read in
  the code: the logos delete the old file only on replacement, inside the sanitizer, with a string
  prefix check; that is left as is (out of scope; noted in `todos.md`).
- **D11 — purge deletes the file; no export.** Owner ruling, relayed by the orchestrator
  2026-12-14 (Daniel asked directly): "Purge löscht die Vorschaubild-Datei mit (gleiche abgesicherte
  Löschroutine, nur innerhalb uploads)". `DataPurge` deletes the option `sfx_custom_dashboard`; the
  module hooks `delete_option` (reads the value just before) and `delete_option_sfx_custom_dashboard`
  (runs only after the delete succeeded) and deletes the preview file with D10's guards. No new
  module edge: `DataPurge` does not name the module, and the CustomDashboard module has no
  activation option, so its hooks are loaded whenever purge runs (from General Theme Options, this
  theme active). Read in the code: purge does not delete the logo files — pre-existing, stays a
  `todos.md` row (owner: may stay). Export: **not exported** — an upload URL is site-local data
  (AGENTS.md Don'ts: "secrets and site-local data stay out"); the importer cannot set it anyway (D12
  table).
- **D12 — the posted URL is not trusted** (table above). Only the visible field posts
  `sfx_custom_dashboard[brand_theme_screenshot_was]`, the stored value it was rendered with; the
  hidden copies other tabs and sub-tabs post do not, and the importer never does. Removal needs that
  string to equal the current stored value. This rule closes the stale-form deletion path
  and the non-string input for this field without changing the accepted D7 behaviour of the other
  fields.
- **D13 — API sources.** Context7 `/websites/developer_wordpress_reference_functions` (current
  reference): `wp_delete_file_from_directory()` since 4.9.7 (realpath containment),
  `wp_prepare_themes_for_js` filter since 3.8, `wp_getimagesize()` since 5.7 — all within the
  theme's minimum WordPress 6.1 (`style.css`). Core source read on the local test site (WordPress 7.2):
  `wp-admin/includes/theme.php` (`wp_prepare_themes_for_js`), `wp-includes/class-wp-customize-manager.php`,
  `wp-includes/class-wp-theme.php` (`get_screenshot()`), `wp-admin/includes/file.php`
  (`unfiltered_upload` bypass). `esc_url`/`esc_url_raw` protocols parameter: long-standing, unchanged
  since well before 6.1 (INFERRED from the reference's changelog).

## Non-goals

Rich text or HTML in the footer; hiding the heart separately; per-role footers; a filter hook;
changing the logos' removal or purge behaviour; replacing the screenshot where core reads it unfiltered.
