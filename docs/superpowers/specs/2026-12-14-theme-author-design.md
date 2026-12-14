# Per-site theme author — Design

**Date:** 2026-12-14 · **Story:** none — the orchestrator's brief in this session, relaying Daniel
**Profile:** risk standard; security standard; evidence battery+check+verification — derived: two
admin-entered values are stored and printed in admin HTML, one of them a URL printed as an `href`
inside a JavaScript template that prints the value unescaped (`{{{ data.authorAndUri }}}`), so
security is not `none`; risk stays `standard`: two new options and one small root service used by
General Theme Options and `DataPurge` only, no endpoint, no migration, every write through
`options.php` (nonce + `manage_options`). Verification: unit tests plus real-browser runs on the
local site (settings fields, Themes screen, Theme Details).
**Gate A:** runs — risk standard; security standard; evidence battery+check+verification (lean mode: security is not `none`)
**Checkpoints:** none

Model: the per-site theme name, [2026-12-14-theme-name-design.md](2026-12-14-theme-name-design.md)
(`inc/ThemeName.php`). Everything not decided here follows it.

## Problem

WordPress shows this theme's author as "Daniel Sänger (smilefx.io)", linked to `https://smilefx.io/`
(the `Author:` and `Author URI:` headers of `style.css`). Sites are built for clients, so author name
and link must be changeable per site. Without values everything must look as today.

## Behaviour

1. Two text fields in General Theme Options, tab **Theme Preview** ("Theme-Vorschau"), below
   **Theme name** and above the preview image, in the same form and saved with it, label above the
   field like the tab's other fields:
   - **Theme author** (de: "Theme-Autor"), placeholder the `style.css` author name.
   - **Author link** (de: "Autor-Link"), `type="text"` with `inputmode="url"`, placeholder the
     `style.css` author URI. Not `type="url"`: the tab shares one form with the other tabs, and the
     browser's own URL check on a field in a hidden tab would block saving any tab without showing
     why; the server rule (D3) decides alone.
2. Display, while this theme is active, on **Appearance → Themes** through the filter
   `wp_prepare_themes_for_js` (the same filter as name and preview image), this theme's entry only,
   keys `author` (plain name: theme card "By …", no-JS card, Customizer theme list) and `authorAndUri`
   (Theme Details overlay "By …", linked when there is a link). Per combination:

   | Theme author | Author link | `author` | `authorAndUri` |
   |---|---|---|---|
   | empty | empty | unchanged | unchanged (as today) |
   | set | empty | the name | the name, **no link** |
   | set | set | the name | the name linked to the link |
   | empty | set | unchanged | the header name linked to the new link (D4) |

3. The Customizer's installed-theme list is built from `wp_prepare_themes_for_js()` and so follows
   point 2 (it prints `author`, escaped). Nothing else shows the author with a hook (Limits).
4. It does not depend on the Custom Dashboard module; it is registered with the name and preview
   image by General Theme Options.

## Decisions

- **D1 Options.** Two new string options, `sfx_general_theme_author` and
  `sfx_general_theme_author_uri`, registered in the General Theme Options group like
  `sfx_general_theme_name`. Separate options, not one array, as the name: each field saves and
  empties on its own and both sanitize callbacks stay one-liners.
- **D2 Saving the name.** Exactly the theme name's rule (`ThemeName::sanitize()`: non-string → `''`,
  `sanitize_text_field()`, cut to 100 code points, Unicode-whitespace trim, idempotent). The input
  carries `maxlength="100"`. Display reads through the same normalization.
- **D3 Saving the link.** Non-string → `''`; else trim; a non-empty value without `:` that does not
  start with `/`, `#` or `?` gets `https://` prepended by the theme itself (`smilefx.io` →
  `https://smilefx.io`) — core's `esc_url()` prepends `https://` only since WordPress 6.9, `http://`
  before, and the theme supports 6.1+; then `esc_url_raw($value, ['https', 'http'])` — only
  `https`/`http` survive (`javascript:`, `data:`, `mailto:` and every other scheme save `''`). A result that does not then start with `http://` or `https://`
  (case-insensitive) — a relative path such as `/about` or `?x` — saves `''`. Idempotent: a saved
  link sanitizes to itself. No length limit (not asked for; an over-long URL harms nothing but its
  own display). The server rule is the only check (Behaviour 1). Display reads through the same rule, so a
  stored value that fails it counts as empty.
- **D4 Link without a name.** Each field stands for its own header; empty means "as in
  `style.css`". So a link alone links the **header author name** (the entry's own `author` value,
  core's form) to the new link, and `author` stays unchanged. Chosen over "ignore the link"
  (surprising: a saved value with no effect) and over "show the URL as name" (no one asked). The one
  exception is the brief's own: a name without a link shows **no** link, not the header link,
  because a client's name must not point to smilefx.io.
- **D5 Escaping.** Core passes `author` and `authorAndUri` as `WP_Theme::display()` output, kses-
  filtered: `<`, `>`, `&` encoded, quotes raw. `themes.php` prints both unescaped
  (`{{{ data.author }}}`, `{{{ data.authorAndUri }}}`, and `$theme['author']` in the no-JS card), all
  as element text; the Customizer theme control prints `{{ data.theme.author }}` escaped. The name
  gets the same form as the theme name: `htmlspecialchars($name, ENT_NOQUOTES, 'UTF-8', false)`. The
  link is `'<a href="' . esc_url($uri, ['https', 'http']) . '">' . $text . '</a>'`, core's own markup
  for a linked author (`markup_header()`), `esc_url` making the URL attribute-safe (quotes, `&`).
  The admin fields print their values with `esc_attr`. An `&` in the name behaves as for a header
  author with `&` (core's own limitation in the escaped Customizer list, inherited, as for the name).
- **D6 Scope of the filter.** Only the entry keyed `get_stylesheet()`, only when it is an array; a
  missing `author` key in the link-only case (another filter removed it) leaves the entry unchanged.
  Other themes untouched.
- **D7 Purge.** Both keys join `DataPurge::OPTION_NAMES`.
- **D8 Export.** Not exported, as the name: per site by purpose (client branding).
- **D9 Updater.** `GitHubThemeUpdater::theme_popup()` passes the header `Author`/`AuthorURI`
  (`WP_Theme::get()`, unfiltered) to its information popup. It keeps the header author, as it keeps
  the header name (theme-name spec D7): it describes the release that is installed.
- **D10 Concurrent saves.** Last write wins, as for the name.
- **D11 New class.** `SFX\ThemeAuthor` in `inc/ThemeAuthor.php`, a root service beside `ThemeName`
  (AGENTS.md § Dependency direction gets it added). Strings in `sfxtheme`, German in
  `languages/de_DE.po` / `.mo`.

## Limits (documented, not changed)

**No hook for the author** — these read the header through `WP_Theme` and stay:

- Dashboard → Updates and the update/upgrade progress screens.
- Theme File Editor; multisite network Themes list (`class-wp-ms-themes-list-table.php`).

**Hook exists, deliberately left out** (as the name, theme-name spec D4a):

- Site Health → Info (`debug_information`), automatic-update e-mails, REST `/wp/v2/themes`
  (`rest_prepare_theme`): they report what is installed.
- The updater's information popup (D9).

## Acceptance criteria

- **AC-1** Both options empty, whitespace-only, non-string, or a link that fails D3 with an empty
  name → the themes filter returns the list unchanged.
- **AC-2** Name only (`A & B <x>` saved, stored `A & B`) → `author` and `authorAndUri` are
  `A &amp; B`; `authorAndUri` contains no `<a`; `O'Reilly` stays `O'Reilly`.
- **AC-3** Name and link → `author` is the encoded name, `authorAndUri` is
  `<a href="https://client.example/">Name</a>`; a link with `'` or `&` is printed through
  `esc_url` (`&#039;`, `&#038;`).
- **AC-4** Link only → `author` unchanged, `authorAndUri` is `<a href="LINK">` + the entry's own
  `author` + `</a>`.
- **AC-5** Another theme's entry, and a list without this theme, stay unchanged.
- **AC-6** Saving the link: `javascript:alert(1)`, `data:text/html,x`, `mailto:a@b.c`, `/about`,
  `ftp://x` → `''`; `smilefx.io` → `https://smilefx.io`; ` https://a.example/x?y=1&z=2 ` → stored
  without the spaces, `&` kept raw; a non-string → `''`; sanitizing a sanitized value returns it
  unchanged. Saving the name: as the theme name's AC-4 (one case suffices: tags stripped, cut to 100).
- **AC-7** `DataPurge::run()` deletes both options.
- **AC-8** Real browser on the local site: the Theme Preview tab with the two fields under the
  theme name (labels above), the Themes screen card and Theme Details before/after for name+link,
  and Theme Details for name without link (no link); evidence under `docs/superpowers/evidence/`.
  Before the first write both options' prior state is recorded; afterwards — also when a step
  fails — exactly that state is restored and checked with `ddev wp option get`, and the site's theme
  folder is restored from its copy and compared with `diff -rq`. Manual run, restore recorded in the
  evidence file regardless of outcome.

## Sources and impact boundary

WordPress 7.2 (local site): Context7 `/websites/developer_wordpress_reference_hooks` (indexed at 7.1)
for `wp_prepare_themes_for_js`; the 7.2 source itself: `wp-admin/includes/theme.php:759-760`
(`'author' => $theme->display('Author', false, true)`, `'authorAndUri' => $theme->display('Author')`),
`wp-admin/themes.php:602,994,1105`, `wp-includes/class-wp-theme.php` (`sanitize_header()`,
`markup_header()` case `Author`), `wp-includes/customize/class-wp-customize-theme-control.php:88`,
`wp-includes/formatting.php` (`esc_url()`: scheme prepending, protocol list; 6.1's version read on
GitHub `WordPress/WordPress@6.1` prepends `http://` unconditionally, hence D3's own prepending). Theme code:
`inc/ThemeName.php`, `inc/GeneralThemeOptions/{Controller,Settings,AdminPage}.php` (AdminPage
unchanged: its Theme Preview loop renders every field of the section), `inc/DataPurge.php`,
`inc/ImportExport/Controller.php` (unchanged: not exported), `inc/GitHubThemeUpdater.php`
(unchanged, D9). Impact: those theme files, the new class, tests, languages, AGENTS.md, CHANGELOG,
README.md (General Theme Options entry).

## Non-goals

Theme URI, description, version; any change to the release or updater; the author shown by the
Bricks parent theme.
