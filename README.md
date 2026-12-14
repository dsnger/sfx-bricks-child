# SFX Bricks Child Theme

WordPress child theme for [Bricks Builder](https://bricksbuilder.io/) with agency-focused content tools, performance toggles, and security helpers.

Most features are managed under **Global Theme Settings** in wp-admin. WP Optimizer, Image Optimizer, Security Header, Smooth Scroll, Password Protection, Redirects, Sicherheits-Check, Editor Prose, Markdown for AI agents, and the Menu Items query type can be enabled or disabled in **General Theme Options**.

## Features

### Core

- **GitHub Theme Updater** — update checks and installs from the theme’s GitHub repository
- **Access control** — lock Global Theme Settings and Custom Dashboard behind `wp-config.php` constants
- **Import / Export** — back up and restore settings and CPT data (selective, merge/replace)

### Content (custom post types)

- **Contact Infos** (`sfx_contact_info`) — `[contact_info]` shortcode and `{contact_info:field}` Bricks tags; phone links use a clean `tel:` number (`+49…`), and `format="tel"` / `{contact_info:phone @format:tel}` outputs just that number for your own `tel:` links (country code for numbers starting with 0: filter `sfx_contact_info_default_country_code`, default 49; the same attribute works on simple Bricks tags, e.g. `tel:{acf_phone @format:tel}`). Optional structured data: publishes the company, locations, contact points and social profiles as schema.org JSON-LD, or adds them to the organization entry of Yoast SEO or Rank Math (switch and type under Contact Infos → Structured data; off by default; The SEO Framework needs its organization output switched off)
- **Social Media Accounts** (`sfx_social_account`) — shortcodes, `{social_account:…}` Bricks tags, and a sortable Bricks query loop
- **Custom Scripts** (`sfx_custom_script`) — enqueue JS/CSS with location, priority, and category rules

### Optimization

- **Image Optimizer** — WebP/AVIF conversion on upload, quality/resize controls, batch tools
- **Smooth Scroll** — optional Lenis-based scrolling
- **WP Optimizer** — grouped performance, security, and cleanup toggles: revision limiting, hide-login URL, content ordering, media replacement, frontend cleanup, and hardening

### Security

- **Security Header** — HSTS, CSP, Permissions-Policy, X-Frame-Options, and related HTTP headers; optionally also on pages a page cache serves as files and on static files, through the theme's own marked lines in the root `.htaccess` (Apache; off by default, checked before and after each change), with a delivery check on the module page
- **Password Protection** — gate the frontend behind one shared password (wp-login-style prompt), with a shareable `?access=` bypass link for clients, IP allowlist, role/feed/REST exemptions, and per-link session revocation
- **REST API access for guests** — WP Optimizer setting with three modes: Open (WordPress default), Allowlist (guests may call only the ticked REST namespaces, optionally GET only) and Closed. Logged-in users and application passwords are never affected. Includes a "Test as guest" check and a notice when new namespaces appear.

### SEO

- **Redirects** — Tools → Redirects (editors included): exact and regex rules with 301/302/307/308 and 410, hit counter, a privacy-minded 404 log with "create redirect", automatic redirects when a published slug changes, and CSV import/export
- **Sicherheits-Check** — Tools → Sicherheits-Check (administrators only): checks the site for exposed files, risky settings and launch mistakes, graded Rot / Gelb / Grün with what to fix first; the page opens with one verdict for the site and the checks grouped by what to do (Zu erledigen, Selbst prüfen, In Ordnung), filterable by area, with tabs for the .htaccess template and the settings; every check says why it matters and how to fix it. Server checks plus checks from your browser and a loopback request; an optional active test briefly writes a test file in the uploads folder. Shows a box on the WordPress dashboard and can be added to the Custom Dashboard. Enable it in General Theme Options.

### Admin

- **Custom Dashboard** — configurable wp-admin home (stats, system info, tips, notes; optional Bricks form submissions); its footer line can be switched off or given your own text and link
- **General Theme Options** — master switches for the toggleable modules; a per-site theme name, author (name and link) and preview image that replace this theme's `style.css` name, author and `screenshot.png` under Appearance → Themes; delete data on uninstall
- **Editor Prose** — the block editor shows Gutenberg content like the Bricks frontend: set the prose class(es) and wrapper element (Rich Text or Post Content) under Global Theme Settings → Editor Prose. Everything in the class is mirrored; spacing between blocks comes from the Bricks theme style. Optional token-based baseline (`sfx-prose` class) built on your Core Framework / Bricks variables. Requires Bricks 2.4+.
- **Markdown for AI agents** — serves a clean Markdown version of every published page and post of the selected post types (pages and posts by default), except password-protected posts, which only visitors who entered the password get, and the posts page (without header, footer or scripts), three ways: add `?markdown=1` to the address, send `Accept: text/markdown`, or follow the `<link rel="alternate" type="text/markdown">` in the page head. Also serves a site-wide `/llms.txt` that lists your pages; you can add an intro text on the settings page and leave single pages out, either on the settings page (pick it from the list of its post type, with a search box for long lists, as the Redirects target picker; "Include again" in the table of left-out pages) or with the "Leave out of llms.txt" checkbox on their edit screen, and on a Polylang site it lists each language in its own section. Definition lists come out as `- term: value` lines. Choose the post types under Global Theme Settings → Markdown, where two checks, run on request with the "Run checks" button, show whether `/llms.txt` and your page cache work with it. If Yoast SEO or AIOSEO already wrote an `llms.txt` file to the site root, that file wins; the settings page says how to switch it off. A page cache that answers before WordPress may serve HTML to an `Accept: text/markdown` request; the settings page checks for that, and `?markdown=1` is not affected. Markdown is generated on request and never stored. Off by default: enable it in General Theme Options. Needs WordPress 6.7 or later on the front end; works with Bricks.

## Editor Prose: authoring notes

- **One source:** the Bricks global class is the only place prose styling lives; the module adds none of its own in the editor, it only makes the editor's structure meet the frontend's (root classes, wide/full alignment classes, width-neutral editor-only wrappers around wide/full blocks and unaligned component blocks; an aligned component keeps the width Bricks gives its live `div.alignwide`; WordPress' classic 840px column and auto side margins removed from blocks at every level and from the title). The optional *Content width* sets one centred column for the title and all blocks in the editor only; a `ch` value there counts in the editor's body font size, so use the unit or token your frontend column uses.
- Put prose styling in the **Bricks global class**, not on the element: settings on the wrapper element itself (compiled to its ID) are not mirrored.
- Write the class CSS nested under the class (or `%root%`). Avoid braces inside `content:` strings — Bricks' editor scoper can break on them.
- **Not mirrored:** rules depending on elements outside the content (`body.single-post …`, variables set on a surrounding section); selectors on wrapper attributes other than class; relative `url()`s (they resolve against the admin URL); editor-only structure (`:last-child` next to the block appender, zoom-mode separators, child-combinator rules onto wide/full blocks or components such as `.prose > figure.alignwide` — the editor keeps a wrapper in between; use descendant selectors); class settings driven by dynamic data.
- **Breakpoints** follow the editor canvas width, not the content width. Use the editor's device preview to check tablet/mobile rules — in a narrow browser window WordPress may only scale the Tablet preview visually (the canvas keeps its desktop width, so tablet rules do not apply); the Mobile preview or a wider window changes the real canvas width. Percentage spacing and container queries also need the same content width.
- **Cascade differences you can meet:** the editor prefix makes prose rules one class stronger than on the frontend, so a prose rule that loses to a WordPress block style live (e.g. the large quote) can win in the editor; in Bricks' Post Content mode, theme-style link colours in the editor are more specific than live; against component classes Bricks also loads into the editor, the prose CSS always comes later. Where it matters, give the prose rule one more class of specificity.
- **Several prose classes:** list them in the order they have on the frontend element. With Bricks' Class Manager load order off, the frontend order is page-wide (first encounter anywhere on the page), so a class used earlier elsewhere can reorder them.
- A class reused on other element types while Bricks' class chaining is off gets element-specific rules there that the editor does not mirror.
- **Starting from scratch:** either tick *Baseline* and add `sfx-prose` to the wrapper, or copy the *Starter* from the settings page into a new Bricks global class and adjust it there.
- Import in **merge** mode keeps existing values where the import is empty; use **replace** for an exact copy of another site's settings.
- Requires Bricks theme styles in the block editor (Bricks setting). Options that remove Bricks or block CSS on the frontend only (WP Optimizer) make frontend and editor differ by design.
- **Trust:** whoever can edit Bricks global classes can put CSS into the editor of every covered post — give that permission only to people trusted with all drafts.
- **Baseline (`sfx-prose`):** layered and token-based (`--text-*`, `--space-*`, `--link`, `--caption-*`, `--table-*`, `--quote-*` …, each with a Core Framework token and a literal as fallback). Anything unlayered wins: the theme style, Core Framework, your prose class, WordPress block styles. Spacing between blocks and list items is the theme style's contextual spacing; with "remove default padding" on, list indent and quote padding are the theme style's job.

## Requirements

- WordPress with **Bricks** parent theme
- **PHP 8.0+** and **WordPress 6.1+** (`Requires PHP` and `Requires at least` in `style.css`)
- No Composer step: the theme loads its classes with its own autoloader. `composer install` is only for the test tooling.

## Development mode

Disable GitHub update checks during local development, in either of two ways:

- In the site's `wp-config.php` (survives a refreshed copy of the theme folder):

  ```php
  define('SFX_THEME_DEV_MODE', true);
  ```

- Or a `.env.local` in the theme root (gitignored via `.env.*`):

  ```bash
  SFX_THEME_DEV_MODE=true
  ```

For production, switch off both sources: remove the constant (or define it `false`) and
remove `.env.local` (or set it to `SFX_THEME_DEV_MODE=false`). Either one left on keeps
development mode on.

When enabled, `SFX\Environment::is_dev_mode()` is true and the GitHub updater is not initialized.

## GitHub updater authentication

The updater reads releases with a GitHub access token, so it also works when the repository is private. Create a [fine-grained personal access token](https://github.com/settings/personal-access-tokens/new) with repository access to this repository only and Repository permissions → Contents: Read-only. Enter it under **Appearance → Theme Updates** (`/wp-admin/themes.php?page=theme-updater-debug`). On a multisite network, enter it once on the main site's page, as super admin; the child theme must be the main site's active theme.

The page never shows the saved token; it can be replaced or deleted there. The token is stored encrypted with a key derived from `AUTH_KEY`/`AUTH_SALT` in `wp-config.php`; if those keys change, enter the token again. The `SFX_GITHUB_TOKEN` constant in `wp-config.php` is no longer read — remove it after entering the token.

## Release

Two phases with the canonical SFX release script, its values in `bin/plugin.conf`:

```bash
bash bin/release.sh patch      # or minor|major: release branch, version, changelog, .pot, battery
# review, commit, pull request, merge
bash bin/release.sh publish    # on main: ZIP, tag v<version>, GitHub release
```

The ZIP is `sfx-bricks-child-<version>.zip` and holds only the `SHIPPED` entries of
`bin/plugin.conf` under `sfx-bricks-child/`. `bash bin/release.sh publish --no-upload` stops
after the ZIP. Details: `AGENTS.md` invariant 6.

Before `publish`, run the schema release check against the local test site (it activates each installed SEO plugin in turn, fetches the page with the theme's schema switch off and on, and restores the plugins, their options and the switch afterwards): `SFX_TEST_SITE=<site dir> SFX_TEST_URL=<site url> bash tests/support/contact-schema-release-check.sh`. It reads only the company script of each setup's producer, never the per-page field; its analyzer's regression cases run inside the site, as the header of `tests/support/contact-schema-jsonld-cases.php` shows.

## Local test site

`bin/test-instance.sh` copies the `SHIPPED` entries into a local test site, never a symlink:

```bash
SFX_TEST_SITE=<site path> bash bin/test-instance.sh install --activate   # or refresh, remove
```

With `SFX_TEST_URL=<https://origin>` (and `SFX_TEST_ADMIN=<login>`) it also checks that the
front end, the login page (and the admin) answer 200. For a DDEV site add
`SFX_TEST_WP="ddev exec -p <project> --raw -- wp" SFX_TEST_WP_PATH=/var/www/html`. Keep
site paths, URLs and logins out of the repository. A refreshed copy drops `.env.local`, so
use the `wp-config.php` constant for development mode there.

## Restricting settings access

Define in `wp-config.php`. **If constants are missing, access is locked.**

```php
// Global Theme Settings — role or capability
define('SFX_THEME_ADMINS', 'administrator');  // or 'manage_options'

// Custom Dashboard settings — comma-separated usernames
define('SFX_THEME_DASHBOARD', 'agency_user,agency_dev');
```

| `SFX_THEME_ADMINS` | `SFX_THEME_DASHBOARD` | Theme settings | Dashboard settings |
|--------------------|-----------------------|----------------|--------------------|
| Not defined        | Not defined           | Locked         | Locked             |
| Defined            | Not defined           | By role/cap    | Locked             |
| Not defined        | Defined               | Locked         | By username        |
| Defined            | Defined               | By role/cap    | By username        |

## REST API access for guests: notes

- Import in **merge** mode: an empty imported allowlist or seen list does not clear the existing one; a non-empty one replaces it whole (rows are not combined); an existing mode wins over an imported legacy "REST for logged-in users only" flag. Use **replace** for an exact copy.
- REST response caches that answer before WordPress dispatches the request must exclude REST — varying the cache by login is not enough, or guests can be served cached answers meant for others.
- Guests can still tell 401 (blocked) from 404 (missing), and can read `OPTIONS` metadata of a route they know.
- "Remove REST discovery links and oEmbed" never blocked REST requests; use the guest access setting for that.
- Filters: `sfx/rest_guest_allowed_namespaces` (allow extra namespaces) and `sfx/rest_guest_is_allowed` (final per-request decision).
