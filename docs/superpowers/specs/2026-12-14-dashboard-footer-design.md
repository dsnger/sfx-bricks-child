# Custom Dashboard footer line and theme preview image — Design

**Date:** 2026-12-14 · **Story:** none — the orchestrator's brief in this session, relaying Daniel
**Profile:** risk standard; security standard; evidence battery+check — derived: an admin-entered URL
and text reach admin HTML output, and (Part 2) an admin upload is validated and stored files are
deleted (trust boundary, escaping, file deletion), so security is not `none`. Risk stays `standard`
after the amendment: the new root service is used by one module and `DataPurge` only, adds no
endpoint, no migration and no contract other modules build on; every write still goes through
`options.php` with nonce and `manage_options`. Amendment (2) adds a shared client script used by the
Custom Dashboard logo fields and the preview field; it changes no server rule, so the levels stay.
Verification boundary: unit tests of the service (saving table, naming, deletion guards, purge) plus
real-browser runs on the local site, including AC-11 for both consumers of the shared script.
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
- **AC-10** Screenshots: the General Theme Options field, Appearance → Themes before/after and the
  theme-details view, real browser; after amendment (2) also the logo row and the preview row side
  by side, a chosen image, and after "Entfernen".
- **AC-11** (amendment 2) Real-browser behaviour: the shared script loads on both pages; the agency
  logo and contact logo still choose, preview, remove and save as before (SVG and the 200 KB limit
  still apply to them); the preview field chooses, previews, removes and saves, refuses an SVG and a
  file over 2 MB in the browser, restores its preview after a refused file, and with JavaScript
  disabled uploads and removes through the native input and checkbox.

## Part 2 — theme preview image (added 2026-12-14 by the orchestrator, relaying Daniel)

The child theme's preview (`screenshot.png`, shown under Appearance → Themes) must be replaceable
per site, because sites are built for clients.

**Changed 2026-12-14 — the preview image moves to General Theme Options.** Decided by Daniel,
relayed by the orchestrator (msg_3b58562d4e9d, "Daniel direkt (14.12. 10:45)"): "Das
Theme-Vorschaubild hat aber nichts mit dem Custom Dashboard zu tun und gehört in die allgemeinen
Theme-Einstellungen: Seite „General Theme Options“ (inc/GeneralThemeOptions), eigene Option dort."
Baseline: bf2bd29 (Gate A cycle dfoot7k2 closed). The footer part above is unchanged.

| Earlier condition | Fate | AC operation |
|---|---|---|
| Field `brand_theme_screenshot` in `sfx_custom_dashboard`, Brand & Styling → Welcome Header, both tab maps | dropped — per the decision: "gehört in die allgemeinen Theme-Einstellungen … eigene Option dort" | none |
| Upload through `Settings::handle_logo_upload()` (parameterised), logo UI and `admin-script.js` | dropped — the CustomDashboard upload code stays as on `main`; replaced by the root service below ("Den Upload-/Lösch-Helper also als gemeinsamen Dienst unter inc/") | none |
| Effect: `wp_prepare_themes_for_js` filter, this theme only, Customizer list | kept — now registered by the root service | none |
| Effect's eligibility "passes D3's http/https helper" | changed → only **our own upload** (uploads base URL + generated name, see Effect); stricter, since the value can only come from the service's upload | none |
| Upload "into uploads, no media-library attachment" | kept — the service uses `wp_handle_upload()` and creates no attachment | none |
| Boundary (active theme only; unfiltered core paths) | kept | none |
| D8 independent of the dashboard switch | changed → General Theme Options has no activation option and is always loaded; the image does not depend on any dashboard setting | none |
| D9 formats, 2 MB, server-side raster check | kept | none |
| D10 deletion after the save, guards | kept — the hook is `update_option_sfx_general_theme_preview_image` | none |
| Deleting the Image Optimizer's converted copies with the file | adopted from the intervening build (ee77663, found in the live run: the theme's Image Optimizer converts uploads and adds size copies); not in the approved Part 2 text | none |
| D11 purge deletes the file, no export | kept — `DataPurge` lists the new option and deletes the files through the root service ("DataPurge (inkl. Datei löschen), Export-Entscheidung wie vorher (nicht exportieren)") | none |
| D12 posted value not trusted, `_was` rule | kept and extended: an upload needs a current `was` too (table below) | none |
| AC-8, AC-9, AC-10 | kept; AC-10's settings screenshot is retaken on the new page | AC-10 reworded (settings page) |

- **Added without an earlier condition:** D14 (root service), D15 (form without JavaScript) → per
  the decision: "als gemeinsamen Dienst unter inc/ (Root-Service, in AGENTS.md § Architecture nachtragen)".
- **Unaccounted:** none.
- **Intervening changes:** the CustomDashboard implementation of the earlier Part 2 (commits
  fc17a2f..ee77663) → reverted for the preview image; footer code kept.
- **Scope boundary:** in: the root service, its field on General Theme Options, `DataPurge`,
  `AGENTS.md` § Architecture; out: footer, logos, ImportExport catalogue (unchanged: not exported).
- **Open questions:** none — the main page "Globale Theme-Einstellungen" has no fields
  (`SFXBricksChildAdmin::render_theme_settings_page()` lists links only), so it is not used.
- **Dependent artifacts:** CHANGELOG, README, evidence → updated in this change.
- **Reviews already run:** Gate A cycle dfoot7k2 reviewed the CustomDashboard placement; the new
  service and option are security-relevant, so a new Gate A cycle reviews this amendment.

**Changed 2026-12-14 (2) — the field looks and works like the agency-logo field.** Decided by
Daniel, relayed by the orchestrator (msg_9b1896e31bb5, "Daniel direkt (14.12. ~11:40)"): "das
Vorschaubild-Feld … optisch und in der Bedienung genau wie das Agentur-Logo-Feld im Custom Dashboard
bauen: Knöpfe „Bild auswählen“ / „Entfernen“, gleiche Vorschau, gleiche Beschriftung/Beschreibung
unter dem Feld, gleiche Tabellen-Anordnung (Label links) … Vorhandenes JS/CSS des Logo-Felds
wiederverwenden … Alle Sicherheitsregeln … bleiben. Ohne JS muss es weiter funktionieren oder sauber
degradieren". Baseline: 23afa0b (Gate A cycle gaprev5m closed).

| Earlier condition | Fate | AC operation |
|---|---|---|
| D15 "no JavaScript: a visible file input and a 'Remove image' checkbox" | changed → D17: logo-field markup and behaviour through a shared script; without JavaScript the file input and the checkbox remain (the degraded form of the same field) | none |
| Field shown as an option card (label and description above the control) | changed → a table row like the logo row: label left, control, description below | AC-10 kept (screenshots retaken, logo and preview field side by side) |
| D12 saving table, D9 server checks, D10 deletion, D11 purge/export | kept unchanged — the server contract does not change | none |

- **Added without an earlier condition:** none beyond D17 and the layout row above.
- **Unaccounted:** none.
- **Intervening changes:** none since the baseline besides Gate B cycle gbdfprv3's repair (stylesheet slug), kept.
- **Scope boundary:** in: the field's markup, `assets/js/backend/logo-upload.js`, the Custom Dashboard's use of it, the preview section's table layout; out: the logo field's behaviour (unchanged), server rules.
- **Dependent artifacts:** evidence, CHANGELOG → updated in this change.
- **Reviews already run:** Gate A gaprev5m reviewed the no-JS field; this changes the client side of a security-relevant form, so Gate A reviews this amendment.

**Option and field:** uploads go into the uploads folder through `wp_handle_upload()`, never as a
media-library attachment. Own option `sfx_general_theme_preview_image` (prefix of General Theme Options,
`sfx_general_`), a string: the uploaded file's URL or `''`. Registered in the group
`sfx_general_options` (same form, `options.php`, its nonce and `manage_options` check) with
`ThemePreviewImage::sanitize()` as sanitize callback. A section "Theme Preview" on the General Theme
Options page (a tab of its own, like the existing sections), rendered as a `form-table` row like the
logo row: label left, control, description below (D17; the label-left layout is superseded by
`2026-12-14-theme-name-design.md` Behaviour 1: label above the field). The form gets
`enctype="multipart/form-data"`.

**Effect:** `ThemePreviewImage::register()`, called by the GeneralThemeOptions controller, adds the
`wp_prepare_themes_for_js` filter: this theme's entry only (keyed by this theme's directory name) gets
`['screenshot'] = [$url]` when the stored value is **our own upload**: a string that starts with this
site's uploads base URL plus `/` and whose file name matches `theme-screenshot-<digits>-<8 letters or
digits>.<ext>` — the name the service generates for every upload (`time()` plus
`wp_generate_password(8, false)`), so two uploads never share a stem.
Anything else leaves the entry unchanged. `screenshot.png` is never touched.

**Boundary (accepted):** unchanged from before — only while this theme is active; `update-core.php`,
the multisite network themes list and the REST themes endpoint keep `screenshot.png`.

**Saving (D12):** the form posts `sfx_general_theme_preview_image[was]` (the stored value it was
rendered with), `[remove]` (a checkbox "Remove image") and the file `sfx_general_theme_preview_image_file`.

| Posted | Result |
|---|---|
| a file that uploads and validates, `was` equal to the stored value | its URL |
| a file, `was` different from the stored value (the image changed in another tab meanwhile) | **stored value kept**, nothing uploaded, settings error "changed meanwhile, reload the page" |
| a file that fails (upload error, size, type) | **stored value kept**, settings error shown |
| no file, `remove` = 1 and `was` equal to the stored value | `''` |
| no file, anything else (`remove` with a stale `was`, unticked, a non-array value from an import or `update_option()`) | **stored value kept** |

WordPress sanitizes twice when the option does not exist yet (`update_option()` → `add_option()`);
the second call receives the first call's result, which is therefore accepted once more in the
same request (no second upload).

**Messages:** the General Theme Options page calls `settings_errors()` above its form (it shows none
today; WordPress adds that call by itself only under Settings), so the service's errors and the
"Settings saved" notice appear there.

**Deleting (D10):** on `update_option_sfx_general_theme_preview_image` (after the write), when the
old value is our own upload (rule above), differs from the new one and has a different stem, its file family —
`<stem>.<ext>` and the Image Optimizer's `<stem>-<w>[x<h>].<ext>` copies in the same folder — is
deleted, each file through `wp_delete_file_from_directory($file, $uploads_basedir)` (realpath
containment).

**Decisions:**

- **D8 — always on while the theme is active.** General Theme Options has no activation option
  (its feature config sets none; `load_dependencies()` always loads it), so the filter is registered
  whenever this theme is active. The field description says so.
- **D9 — formats and size:** PNG, JPG, WebP; **no SVG** — WordPress' own screenshot lookup accepts
  no SVG, and an uploaded SVG is a script-capable file. Limit **2 MB**. Because `wp_handle_upload()`
  skips its type check for users with `unfiltered_upload`, the service checks on the server, before
  moving the file, that the extension is png/jpg/jpeg/webp and `wp_getimagesize()` of the temporary
  file reports the matching `image/png`, `image/jpeg` or `image/webp`. File name prefix
  `theme-screenshot-`.
- **D10 — removal and replacement delete the file family**, after the save, with the guards above.
- **D11 — purge deletes the file; no export.** `DataPurge` lists `sfx_general_theme_preview_image`;
  it reads the value before the options loop and, once that option's `delete_option()` succeeded,
  calls `ThemePreviewImage::delete_files()` (root service to root service — no module edge). Not in
  the ImportExport catalogue: an upload URL is site-local data (AGENTS.md Don'ts).
- **D12 — the posted value is not trusted** (table above): a stale form, a hidden copy or an import
  cannot set or clear the image.
- **D13 — API sources.** Context7 `/websites/developer_wordpress_reference_functions` (current
  reference): `wp_delete_file_from_directory()` since 4.9.7 (realpath containment),
  `wp_prepare_themes_for_js` filter since 3.8, `wp_getimagesize()` since 5.7 — all within the
  theme's minimum WordPress 6.1 (`style.css`). Core source read on the local test site (WordPress 7.2):
  `wp-admin/includes/theme.php`, `wp-includes/class-wp-customize-manager.php`,
  `wp-includes/class-wp-theme.php` (`get_screenshot()`), `wp-admin/includes/file.php`
  (`unfiltered_upload` bypass), `wp-includes/option.php` (`update_option()` → `add_option()` on a
  missing option, both sanitizing), `wp-admin/options.php` (every option of the group is updated from
  `$_POST`, `null` when absent). Context7 for the settings API (same library): `register_setting()`
  adds `sanitize_option_{$option}`; `update_option()` sanitizes, returns early when the value is
  unchanged (no `update_option_{$option}` action then) and calls `add_option()` when the option is
  missing; `settings_errors()` displays `add_settings_error()` messages — all present before 6.1.
  The footer's `esc_url()`/`esc_url_raw()` protocols parameter (D3) is unchanged and long-standing.
- **D14 — root service `inc/ThemePreviewImage.php`** (`SFX\ThemePreviewImage`): option name,
  sanitize, field rendering, upload, deletion, themes filter. Used by GeneralThemeOptions
  (registration, settings field) and `DataPurge` (purge). `AGENTS.md` § Architecture lists it with
  the other root services.
- **D16 — accepted limits** (single-admin settings page; each would need locking or a cleanup
  queue out of proportion to the risk): two saves of this form, or a save and a purge, in the same
  instant can each act on the value they read (last write wins; at worst one image's files stay
  behind); a request larger than PHP's `post_max_size` arrives empty and WordPress' `options.php`
  shows its own page instead of our message (the 2 MB limit is far below the usual 8 MB+); a failed
  database write after a successful upload leaves the new files unreferenced; a file that cannot be
  deleted (permissions) stays, with no report. None loses the stored setting or touches files outside
  this upload's family.
- **D17 — the logo field's markup and behaviour, shared (supersedes D15).** The logo's upload
  handlers are extracted from `inc/CustomDashboard/assets/admin-script.js` into
  `assets/js/backend/logo-upload.js` (the shared admin-script home, like `post-picker.js`) and
  minimally extended; the Custom Dashboard settings page and the preview field enqueue it. The
  extensions: per-field allowed types (`accept`), size limit and messages from data attributes, with
  the logo's current values (PNG/JPG/SVG/WebP, 200 KB, English) as the defaults, so a logo field
  behaves as today; progressive enhancement (below); and a consistent preview: the field remembers
  its state (the preview at page load, or empty after "Entfernen"), a rejected or cancelled
  selection restores that state, and a file read that finishes after a newer selection or after
  "Entfernen" is ignored. That last part fixes the same glitch for the logos (a rejected file could
  leave the previous pending preview visible); their normal choose/remove behaviour is unchanged. The
  preview's `was` is a separate hidden input the script never changes (unlike the logo's
  `.sfx-logo-url`, which "Entfernen" clears). The preview field uses the logo's
  classes and markup (`.sfx-logo-upload`, hidden-until-JS buttons "Bild auswählen" / "Entfernen",
  `.sfx-logo-preview` with the same inline image style, `<p class="description">` below) and adds
  only what its server contract needs: the hidden `was`, a remove checkbox `[remove]` that
  "Entfernen" ticks (choosing a new file unticks it), and data attributes for its limit (2 MB) and
  its translated client messages; a logo field without them keeps today's values and English
  messages; its type list is PNG/JPG/WebP (D9), so an SVG is refused in the browser too. The server
  still decides everything (D9, D12). Without JavaScript the native file input
  and the "Bild entfernen" checkbox stay visible and the buttons stay hidden, so the field still
  works. The section renders as a `form-table` row (label left) instead of an option card.
- **D15 — superseded by D17.** (was: no JavaScript: a visible file input and a "Remove image" checkbox; every check runs on
  the server and reports a translated settings error, so no untranslated browser message exists.)

## Non-goals

Rich text or HTML in the footer; hiding the heart separately; per-role footers; a filter hook;
changing the logos' removal or purge behaviour; replacing the screenshot where core reads it unfiltered.
