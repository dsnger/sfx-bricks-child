# Security headers with page cache — Design

**Date:** 2026-12-08 · **Story:** [docs/superpowers/stories/2026-12-08-security-headers-with-page-cache-story.md](../stories/2026-12-08-security-headers-with-page-cache-story.md)
**Profile:** risk high; security high; evidence battery+check+verification+abuse-path (from the story header)
**Gate A:** runs — risk high, security high
**Checkpoints:** merge (screenshots and the real-run evidence go to the orchestrator before the squash-merge)

## Intent

Daniel: "Wir brauchen eine bulletproof Lösung … wir haben ja im Regelfall immer Seiten-Cache." The
Security Header module must deliver its headers on every response of an Apache or LiteSpeed site,
including pages a cache plugin serves without PHP and plain files, and it must show the real state
instead of letting a green-looking settings page hide unprotected pages. Writing server
configuration is the price, and conrizon.com was taken down today by a copied `.htaccess`, so the
write must be opt-in, bounded, self-checking and reversible.

## What happens today (evidence)

- `inc/SecurityHeader/Controller.php` sends the headers from PHP only (`wp_headers`, `send_headers`,
  `template_redirect`).
- Throwaway DDEV site `sfx-proof-headercache` (Apache 2.4.68, PHP-FPM 8.2, WP Fastest Cache 1.x,
  this theme), 2026-12-08, fetched with no cookies:
  - Through the DDEV router WP Fastest Cache's rewrite never matches (`%{HTTPS}` is off behind the
    router), so it serves the cache from PHP ("via php", in its plugin code, before the theme
    loads): **no module header at all**.
  - Directly against Apache over TLS the rewrite serves `wp-content/cache/all/sample-page/index.html`
    as a static file: **no module header at all**. A core CSS file: none either.
  So both cache paths of a rewrite cache, and every plain file, lose the headers. INFERRED (source:
  the two observations above): any cache that answers before the theme's PHP runs loses them.
- Header directive probe in the root `.htaccess` (same site, PHP-FPM) and in a `php:8.2-apache`
  container (mod_php), counting one header name per response:

  | Directive | static/cached file | PHP response, PHP-FPM | PHP response, mod_php |
  |---|---|---|---|
  | `Header set` | 1 | **2** | 1 |
  | `Header always set` | 1 | 1 | **2** |
  | `Header setifempty` | 1 | **2** | not run |
  | `Header unset` + `Header always set` | 1 | 1 | 1 |

  Only the pair `unset` + `always set` yields exactly one header on both PHP handlers.
- Cache kinds (orchestrator, 2026-12-08, not measured here): server and host caches (Varnish, nginx
  FastCGI cache, LiteSpeed's LSCache) store the whole response with its headers; PHP caches
  (`advanced-cache.php`) run before the theme; rewrite caches (WP Fastest Cache, WP Rocket,
  W3 Total Cache "Disk: Enhanced", WP Super Cache in mod_rewrite mode) serve a file.
- WordPress core: `insert_with_markers()` replaces the lines between `# BEGIN <marker>` and
  `# END <marker>` under `flock`, appends the block at the end of the file when the markers are
  missing, and returns false when the file is not writable; `extract_from_markers()` returns those
  lines without comment lines (Context7, `/websites/developer_wordpress_reference_functions`,
  WordPress 6.9 reference). WP Fastest Cache removes and prepends only its own `WpFastestCache`
  block and keeps the rest of the file (its `inc/admin.php`, `modifyHtaccess()` /
  `insertRewriteRule()`, read 2026-12-08).
- LiteSpeed: LiteSpeed documents that it does not implement `Header edit`; no LiteSpeed document
  found states that `Header always set` / `Header unset` work. NOT VERIFIED — the self-check below
  decides on each site, and LiteSpeed stays a "should work, verified per site" case.

## Goals, non-goals, anti-goals

- **Goals:** story AC-1 … AC-13.
- **Non-goals:** writing nginx, IIS or LiteSpeed server configuration outside `.htaccess`; purging
  or configuring any cache plugin; changing which headers the module sends or their defaults;
  Apache 2.2.
- **Anti-goals:** a site left answering 500 after the theme touched its `.htaccess`; a write nobody
  asked for (the switch is off by default and a theme update alone writes nothing); a setting value
  that becomes a server directive; duplicate headers; a check that shows green while cached pages
  lack the headers.

## Approaches

1. **`.htaccess` block, verified (chosen).** The theme maintains its own marked block in the root
   `.htaccess` with `Header unset` + `Header always set` per header, checks the site from outside
   before and after every write and restores the previous file on any regression. Works for every
   rewrite cache and every plain file, and does not depend on the cache plugin.
2. **Hook into each cache plugin** (store headers with the cached file, e.g. WP Rocket's
   `rocket_htaccess_*` filters, WPFC's options). Per-plugin code, breaks with their updates, misses
   plain files and unknown plugins — rejected.
3. **PHP-only, plus a warning.** Keeps the risk at zero but leaves exactly the gap the story is
   about — rejected; its warning half survives as the check (AC-9).

Really Simple Security's `advanced-headers.php` approach (headers from a PHP file loaded early)
helps PHP caches only, not files served by rewrite rules, so it is no alternative to 1.

## Design

### The switch

A new boolean setting `sfx_security_header_htaccess` on the Security Header page, default off
(AC-3, Daniel 2026-12-08), saved through the existing settings form (`options.php`, which checks
`manage_options` and the settings nonce — invariant 2). Label: "Deliver headers through the
.htaccess as well (Apache/LiteSpeed)" with a description that says what it does and that the theme
checks the site after every change.

### The block

- File: `get_home_path() . '.htaccess'` (the root `.htaccess` of the WordPress install, the one
  WordPress' permalinks use). Marker: `SFX Security Headers`. Written only through
  `insert_with_markers()`; the lines between the markers are generated, never taken from the file.
- One source of values: the header list PHP sends today is built in one place and used by both
  PHP and the block (AC-6). The block holds, per header the module sends:

  ```apache
  # BEGIN SFX Security Headers
  # (WordPress' inline instructions)
  <IfModule mod_headers.c>
  Header unset X-Frame-Options
  Header always set X-Frame-Options "SAMEORIGIN"
  …
  <IfModule mod_setenvif.c>
  SetEnvIf Query_String "(^|&)bricks=run(&|$)" SFX_BRICKS_BUILDER
  Header unset Content-Security-Policy env=!SFX_BRICKS_BUILDER
  Header always set Content-Security-Policy "…" env=!SFX_BRICKS_BUILDER
  </IfModule>
  </IfModule>
  # END SFX Security Headers
  ```

  The CSP and CSP-Report-Only lines sit inside `mod_setenvif`, so without that module Apache sends
  no CSP rather than one that breaks the builder; PHP's own CSP logic is unchanged (AC-10). An
  anonymous visitor who adds `?bricks=run` gets PHP's CSP (Apache leaves the header alone for that
  request). No `<If>` / `expr=` (Apache ≥ 2.4.10 and LiteSpeed support unclear).
- Values (AC-7): each value is checked before any write: only printable ASCII (0x20–0x7E), no `"`
  and no `\`, at most 4,000 bytes, and `%` is written as `%%` (mod_headers reads `%` as a format
  specifier). HSTS max-age digits only. A header whose value fails is not written at all: the whole
  write is refused, the previous block stays, and the page names the setting to fix. Header names
  are fixed constants, never from input.
- A disabled header (the module's "Disable … header" switches, an empty Permissions-Policy) gets no
  line, exactly like PHP.
- The block sits wherever `insert_with_markers()` puts it (at the end when new), so it comes after
  other blocks and its `always set` wins for these names. Decision: no repositioning of an existing
  block.

### Writing safely (AC-4)

Every change of the file — create, update, restore after drift, remove — goes through one
procedure:

1. Only in an admin request of a user with `manage_options`, in WP-Cron, or in WP-CLI; never in a
   frontend request. A lock (option row added with `add_option`, holding an expiry; a stale lock is
   taken over) lets only one write run at a time; a second one stops and reports "busy".
2. Preconditions: `$is_apache` true (Apache or LiteSpeed); the file exists and is writable, or the
   folder is writable when it does not exist; values valid. Otherwise nothing is written and the
   state says why.
3. Baseline: fetch the home page and a static file (the child theme's `style.css`) with
   `wp_remote_get`, no cookies, redirects not followed, 10 s timeout, TLS verification as WordPress'
   loopback requests do it (`sslverify` filtered like core's `https_local_ssl_verify`). Record the
   two status codes. If either request errors or the home page is 5xx, write nothing and report
   "cannot verify — the site cannot reach itself".
4. Keep the exact previous bytes (or "no file") in memory, write with `insert_with_markers()`, and
   fetch both URLs again.
5. If a status changed from what the baseline had, or a request now errors, restore the previous
   bytes at once (or delete the file it created), fetch again, and report the rollback with the
   statuses seen. If even the restore fails, the report says so in red with the path, so the admin
   can repair the file by hand.
6. Otherwise keep the file and record whether the headers now arrive on the static file
   ("effective") or not ("written, but the server does not apply it — mod_headers missing?").
   Not applying is reported yellow and does not roll back: the block is then inert.

A PHP process killed between step 4 and 5 leaves the new file in place unchecked; the next admin
request sees the stored "write in progress" state and runs the check of steps 4–5 against the
stored previous bytes. Decision: accepted residual risk, stated on the page in the help text.

### When the theme writes

- After a save of any Security Header setting or the switch: options changed in the request are
  collected and the sync runs once at `shutdown` of that request (the settings redirect has been
  sent; the result is stored and shown on the next page view) — AC-6.
- Drift (AC-5): with the switch on, the theme compares the block in the file with the block it
  would write (a cheap file read) on `admin_init` of `manage_options` users at most every
  5 minutes, and in a daily WP-Cron event. A missing or different block is rewritten through the
  procedure above and the state records "restored on <date> (was missing / was changed)". With the
  switch off and a block of ours in the file, the same comparison removes it.
- Switch off, module disabled in General Theme Options, theme switched away (`switch_theme`), or
  data purge: the block is removed through the same procedure (AC-3, AC-12). The removal on
  "module disabled" runs from `GeneralThemeOptions\Controller::handle_security_header()`, which
  already reaches into SecurityHeader (an existing coupling edge); the purge runs from
  `DataPurge`, a new documented edge like `SiteCheck\Purge::run()` (purge must reach the file while
  the module is disabled) — AGENTS.md § Architecture gets that sentence.
- A theme update alone writes nothing: the drift comparison needs the switch on.

### Hand-written header lines (AC-11)

Lines outside our markers that set one of the module's header names (`Header` with `set`, `append`,
`add`, `merge`, `setifempty`, with or without `always`, case-insensitive) are listed on the page as
a warning: "Your .htaccess also sets these headers outside the theme's block (line n). With the
switch on, the theme's values win; remove the other lines to keep one source." The theme never
edits lines outside its markers.

### nginx and unknown servers (AC-8)

`$is_nginx`, or neither `$is_apache` nor `$is_nginx`: no write, the switch is shown disabled with
the reason. The page shows a read-only snippet with the current values as `add_header <Name>
"<value>" always;` lines and says: "Add this to the server block of the site's nginx
configuration, or ask your host. nginx does not inherit add_header into a location that sets its
own add_header — repeat the lines there." Unknown servers get the Apache block as a snippet and the
nginx text.

### The check (AC-9)

- **Security Header page**: a status panel — server found, `.htaccess` path and writable, switch,
  block state (current / missing / outdated / not written: reason), the last check (time, per
  header whether it arrived on the home page and on the static file), the cache found, the
  hand-written lines warning, and a button "Check now" (`admin-post.php` action with capability
  and nonce check) that runs steps 3 and, with the switch on, the drift comparison. The page does
  not fetch on every load; it shows the stored result.
  - Cache found (read from active plugins and `WP_CACHE`): WP Fastest Cache, WP Rocket, W3 Total
    Cache, WP Super Cache → "serves pages as files: needs the switch"; LiteSpeed Cache → "server
    cache: keeps the headers it saw"; any other `advanced-cache.php` → "PHP cache: may skip the
    theme". The list is a hint, never what decides red: red comes from the measured headers.
  - Red when a header the module sends is missing on the static file; the text names the cache
    found and, with the switch off, points to it.
- **Site Check `security_headers`**: its browser targets gain the child theme's `style.css` next to
  the home page. The home page is judged as today; the file is judged for presence of the same
  headers; a header present on the home page but missing on the file is red with the text "only
  sent by PHP — pages from a page cache and plain files lack it; switch on 'Deliver headers through
  the .htaccess' on the Security Header page, or set it in the server configuration". Site Check
  does not read Security Header options (no new coupling); the hint text names the switch
  unconditionally. The sitecheck-htaccess branch touches `Template.php`, `Probe.php`, the panel
  assets and `AdminPage.php` but not `HeaderChecks.php`; this work builds on `main` after that
  branch merges (orchestrator, 2026-12-08).

### Data ownership

- `sfx_security_header_htaccess` (switch) and `sfx_security_header_server_state` (state and last
  check, including the stored previous bytes during a write) and the lock row: prefixed, added to
  `Settings::delete_all_options()` and to `DataPurge`. Not exported: the switch writes server
  configuration and belongs to this server; the state is site-local.
- The overview (`ThemeSettingsOverview`) is not changed: it mirrors header activation, which this
  work does not change.

## Decisions

- D1 Approach 1 (`.htaccess` block) — reasons above.
- D2 `Header unset` + `Header always set` per header — the only pair measured to give one header
  under PHP-FPM and mod_php.
- D3 Switch default off, separate setting (Daniel, 2026-12-08).
- D4 Builder exception through `SetEnvIf` inside `mod_setenvif`, not `expr` — wider server
  support, fails closed to "no Apache CSP".
- D5 Rollback trigger is a changed status or a failed request, not "headers ineffective".
- D6 No write when the site cannot reach itself; the snippet remains the manual path.
- D7 Writes only in admin, cron and CLI requests; drift checked at most every 5 minutes in admin
  and daily in cron.
- D8 Site Check judges a static file instead of fetching the home page twice: a static file goes
  through the same server rules as a rewrite-cached page and does not depend on whether the cache
  is warm.
- D9 Hand-written lines are warned about, never edited.
- D10 Removal on module disable via GeneralThemeOptions (existing edge) and on purge via DataPurge
  (new edge, documented like SiteCheck's).
- D11 Values outside printable ASCII, or with `"` / `\`, refuse the write instead of being escaped:
  CSP and Permissions-Policy never need them.
- D12 The switch and state are not exported.
- D13 Builder check of the brainstorming skill skipped; Gate A reviews the spec instead.

## Risks and how they are covered

| Risk | Cover |
|---|---|
| Write breaks the site (syntax, unsupported directive) | baseline + after-check + byte-exact restore; only known directives; `IfModule` wrappers |
| Process killed mid-write | stored "write in progress" state re-checked on the next admin request (accepted residual risk) |
| Directive injection from settings | value allow-list, fixed header names, refuse instead of escape |
| Duplicate headers | `unset` + `always set` (measured) |
| Cache plugin drops the block | drift comparison in admin and cron |
| Stale values on cached pages | sync on every relevant option change; drift comparison catches a missed one |
| Concurrent writes | lock row; `insert_with_markers` holds `flock` |
| LiteSpeed differs from Apache | after-write check decides per site; documented as not verified |

## Verification (story AC-13)

Throwaway DDEV project `sfx-proof-headercache` (apache-fpm) with WP Fastest Cache, deleted after
the run:

- Counterfactual: theme from `main` — cached page (direct to Apache over TLS, and through the
  router's "via php" path) and a static file lack the headers.
- New: switch on → both carry each enabled header exactly once; PHP pages, a 301 and a 404 carry
  each once; a CSP setting change appears on the cached page.
- Rollback: a deliberately broken directive injected through a test-only path (or a hand-added
  broken line that the after-check sees) is rolled back with the file byte-identical.
- Drift: WP Fastest Cache settings saved again (it rewrites the file) and a hand-deleted block →
  restored by the next check.
- Abuse path: settings values with `"`, newline, `\`, `%{…}` and non-ASCII → no write, file
  unchanged, the page names the setting.
- Builder: a builder user on `?bricks=run` gets no CSP.
- mod_php: duplicate count in a `php:8.2-apache` container with the generated block.
- Screenshots of the Security Header page (switch, status panel, nginx snippet state) for the
  orchestrator.

## Left to the builder

Class split inside `inc/SecurityHeader/`, the state's exact shape, UI layout within the existing
`sfx-card` style, test structure, and the exact German strings (translated in `languages/`).
