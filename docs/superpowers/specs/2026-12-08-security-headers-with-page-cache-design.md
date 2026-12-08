# Security headers with page cache — Design

**Date:** 2026-12-08 · **Story:** [docs/superpowers/stories/2026-12-08-security-headers-with-page-cache-story.md](../stories/2026-12-08-security-headers-with-page-cache-story.md)
**Profile:** risk high; security high; evidence battery+check+verification+abuse-path (from the story header)
**Gate A:** runs — risk high, security high
**Checkpoints:** merge (screenshots and the real-run evidence go to the orchestrator before the squash-merge)

## Intent

Daniel: "Wir brauchen eine bulletproof Lösung … wir haben ja im Regelfall immer Seiten-Cache." The
Security Header module must deliver its headers on pages a cache plugin serves as files and on
plain files, and it must show the real state instead of letting a settings page hide unprotected
pages. Writing server configuration is the price, and conrizon.com was taken down today by a copied
`.htaccess`, so the write is opt-in, touches only the theme's own lines, checks itself and undoes
itself. Daniel, 16:21: the `.htaccess` is never overwritten, only extended like cache plugins do;
every other line stays byte-identical, also when switching off.

## What happens today (evidence)

- `inc/SecurityHeader/Controller.php` sends the headers from PHP only (`wp_headers`, `send_headers`,
  `template_redirect`).
- Throwaway DDEV site `sfx-proof-headercache` (Apache 2.4.68, PHP-FPM 8.2, WP Fastest Cache, this
  theme), 2026-12-08, requests without cookies:
  - Directly against Apache over TLS, WP Fastest Cache's rewrite serves
    `wp-content/cache/all/sample-page/index.html` as a file: **no module header**. A core CSS file:
    none either.
  - Through the DDEV router WP Fastest Cache's rewrite does not match (its rules require
    `%{HTTPS} on`, which Apache does not see behind the router), and the plugin serves the cached
    page from its own PHP before the theme loads ("via php"): **no module header**.
- `.htaccess` probes on the same site (PHP-FPM) and in a `php:8.2-apache` container (mod_php),
  counting one header name per response:

  | Block in the root `.htaccess` | cached page as file | static file | PHP page, FPM | PHP page, mod_php |
  |---|---|---|---|---|
  | `Header set` | 1 | 1 | **2** | 1 |
  | `Header always set` | 1 | 1 | 1 | **2** |
  | `Header unset` + `Header always set` | 1 | 1 | 1 | 1 |
  | `Header set` inside `<FilesMatch "\.(?!(php[0-9]?\|phtml\|phar)$)[^./]+$">` | 1 (Apache value) | 1 (Apache value) | 1 (PHP value) | not run |

  With the `FilesMatch` scope, `/wp-login.php`, `/wp-json/`, a 301 and a 404 kept exactly PHP's
  headers (or none), unchanged by the block. A file-served response carried `Last-Modified`; none of
  the PHP responses did.
- Cache kinds (orchestrator, 2026-12-08, not measured here): server and host caches (Varnish, nginx
  FastCGI cache, LiteSpeed's LSCache) store the whole response with its headers; PHP caches
  (`advanced-cache.php`, or a plugin answering early like WP Fastest Cache's "via php") answer
  before the theme; rewrite caches (WP Fastest Cache, WP Rocket, W3 Total Cache "Disk: Enhanced",
  WP Super Cache in mod_rewrite mode) serve a file.
- WP Fastest Cache removes and prepends only its own `WpFastestCache` block and keeps the rest of the
  file (`inc/admin.php`, `modifyHtaccess()` / `insertRewriteRule()`, read 2026-12-08). It writes with
  `file_put_contents`, without a lock.

## Sources and versions

- WordPress 6.9 reference through Context7 (`/websites/developer_wordpress_reference_functions`),
  2026-12-08: `insert_with_markers()` (not used, see D6: it matches marker substrings, joins lines
  with `\n` and keeps the marker wrapper when emptied), `get_home_path()` (admin-only include
  `wp-admin/includes/file.php`), `wp_remote_get()` arguments (`timeout`, `redirection`, `cookies`,
  `sslverify`), `wp_remote_retrieve_header()` (returns an array for a repeated header),
  `wp_schedule_event()` (fires on a later site visit).
- Apache 2.4 documentation through Context7 (`/websites/httpd_apache_2_4`), 2026-12-08: inside a
  double-quoted argument only `\\` and `\"` are escapes; `${VAR}` is expanded in every config line;
  a `.htaccess` line is at most 8,190 characters; mod_headers reads `%` format specifiers (`%%` is a
  literal percent) and treats a value starting with `expr=` as an expression.
- nginx `add_header` / `fastcgi_hide_header`: official module documentation (Context7 not queried;
  nginx is only a snippet here, no code path). nginx `add_header` values interpolate `$variables`.
- LiteSpeed: its documentation says it does not implement `Header edit`; nothing found on
  `FilesMatch` with look-ahead or `Header set`. NOT VERIFIED — the after-write check decides per
  site.

## Goals, non-goals, anti-goals

- **Goals:** story AC-1 … AC-14 (AC-14 and the narrowed AC-1 per the story's change record).
- **Non-goals:** headers on responses PHP generates (they keep PHP's headers, as today); writing
  nginx, IIS or server configuration outside `.htaccess`; purging or configuring any cache plugin,
  CDN or proxy; multisite writes; changing which headers the module sends or their defaults;
  Apache 2.2.
- **Anti-goals:** a changed byte outside the theme's own block; a site left answering 500 after the
  theme touched its `.htaccess`; a write nobody asked for (switch off by default, a theme update
  alone writes nothing); a setting value that becomes a server directive or an expression;
  duplicate headers; wp-admin, login, REST or the Bricks builder answering differently than today;
  a check that shows green while file-served pages lack the headers.

## Approaches

1. **`.htaccess` block for file-served responses, verified (chosen).** The theme keeps its own
   marked block in the root `.htaccess`: `Header set` for each header, inside `<IfModule
   mod_headers.c>` and a `<FilesMatch>` that excludes PHP files. Only responses Apache serves from a
   file get the headers: pages a rewrite cache serves, images, CSS, JS, PDFs. Every PHP response is
   untouched, so no duplicates, no builder or admin exceptions, and PHP keeps the current values.
2. **Block for every response, with exceptions** (`Header unset` + `Header always set`, exceptions
   for wp-admin, login, REST and the builder). Also covers a cache plugin answering from PHP before
   the theme ("via php"), but Apache cannot tell those requests apart reliably after WordPress'
   internal rewrite to `index.php`, and the builder's capability check is PHP-only; the first Gate A
   pass found the builder, admin, REST and duplicate failures this creates. Rejected (decision A,
   orchestrator 2026-12-08, story change record).
3. **Hook into each cache plugin.** Per-plugin code, breaks with their updates, misses plain files
   and unknown plugins. Rejected.
4. **PHP only, plus a warning.** Leaves the gap. Rejected; its warning half survives as the check.

## Design

### The switch

New boolean option `sfx_security_header_htaccess`, default off (story AC-3, Daniel 2026-12-08),
registered in `Settings::register_settings()` and saved through the existing form (`options.php`
checks `manage_options` and the settings nonce — invariant 2). Label "Also deliver headers through
the .htaccess (pages from a page cache and files)". On multisite, on nginx and on unknown servers
the checkbox is shown disabled with the reason, and the snippet is shown instead (D11, D12).

### The block (AC-1, AC-2, AC-10, AC-14)

- File: `get_home_path() . '.htaccess'`. Marker lines, each matched as a whole line (trailing
  `\r` ignored): `# BEGIN SFX Security Headers` and `# END SFX Security Headers`.
- Content, one line per header the module sends for a frontend page (the same list and values PHP
  sends, built in one place and used by both, so PHP and the block cannot drift in code):

  ```apache
  # BEGIN SFX Security Headers
  # Written by the SFX Bricks Child theme (Security Header). Remove these lines to undo.
  <IfModule mod_headers.c>
  <FilesMatch "\.(?!(php[0-9]?|phtml|phar)$)[^./]+$">
  Header set X-Frame-Options "SAMEORIGIN"
  Header set Content-Security-Policy "upgrade-insecure-requests;"
  …
  </FilesMatch>
  </IfModule>
  # END SFX Security Headers
  ```

- A header the module does not send (its "Disable … header" switch, an empty Permissions-Policy)
  gets no line. Content-Security-Policy is included as PHP sends it to visitors; the builder
  exception does not apply because the builder is a PHP response.
- Static files under `wp-admin/` and `wp-includes/` also get the headers. On CSS, JS and images the
  document headers have no effect; Decision D3.
- Header names are fixed constants, never from input.

### Values (AC-7)

Each value is serialised for a double-quoted Apache argument: `\` → `\\`, `"` → `\"`, `%` → `%%`
(a literal percent, so `%{X}e` is sent literally, not expanded). A value is refused when it
contains a byte outside printable ASCII (0x20–0x7E), contains `${` (config-time expansion), starts
with `expr=` after trimming, or makes its directive line longer than 8,000 characters. HSTS max-age
must be digits. A refused value stops the whole write (create or update); the previous block, if
any, stays as it is; the page names the setting to fix. A Permissions-Policy with quoted origins,
e.g. `geolocation=(self "https://maps.example")`, is valid and written with `\"`.

### Editing the file (AC-4, AC-14)

The theme does not use `insert_with_markers()` (D6). One splice function:

1. Read the whole file as bytes (a missing file is the empty string). Find the marker lines. Valid
   states: no marker at all, or exactly one BEGIN line followed later by exactly one END line.
   Anything else — a lone BEGIN or END, two of either, END before BEGIN — is "markers damaged":
   nothing is written, the page shows the line numbers and asks the admin to fix them by hand.
2. New content = the bytes before BEGIN + new block + the bytes after END. Without markers, the
   new block is appended: if the file does not end with a line break, one is added first (the only
   byte the theme adds outside its block, and only when it creates the block). The block's lines
   use the file's line ending (`\r\n` if the first line break in the file is one, else `\n`).
   Removing the block removes exactly the bytes from the start of BEGIN to the end of the END line
   including its line break. If the theme created the file (the state records `created_file`) and
   the file is empty after the removal, it is deleted.
3. The file is opened `c+`, locked with `flock(LOCK_EX | LOCK_NB)` — a held lock means another
   theme write is running: stop with "busy" — then read, spliced, written, truncated and flushed;
   the lock is held until the after-check (below) has finished, so two theme writes never overlap.
   Writers that do not lock (WP Fastest Cache) can still write between our steps; therefore the
   rollback re-reads the file and splices again instead of restoring a snapshot, and foreign
   changes made in the meantime survive.

Test AC-14: a file with the WordPress block, the WP Fastest Cache block, hand-written lines,
`\r\n` and no final newline, before and after create, update and remove: every byte outside the
theme's block identical (`hash` of the bytes before and after the block).

### Writing safely (AC-4)

Create and update run this procedure; removal runs steps 1–2 and the splice only (D8):

1. Only in an admin request by a user with `manage_options`, in WP-Cron, or in WP-CLI — never in a
   frontend request.
2. Preconditions: not multisite; `$is_apache` (Apache or LiteSpeed); the file is writable, or the
   folder is when the file does not exist; markers valid; values valid. Otherwise nothing is
   written and the state says why, with the Apache snippet to add by hand (D9).
3. Baseline: fetch `home_url('/?sfx-hc=<random>')` and the child theme's `style.css?sfx-hc=<random>`
   with `wp_remote_get`: no cookies, `redirection` 0, `timeout` 10, `sslverify` as WordPress' own
   loopback (`apply_filters('https_local_ssl_verify', false)`). The random query string keeps
   page caches and most CDNs out, so the request reaches the origin; a CDN that ignores query
   strings can still mask the origin, which the page states as a limit. Both must answer 200. Any
   other status or a failed request: nothing is written, report "cannot check the site safely"
   with the statuses seen, plus the snippet.
4. Splice and write under the lock, then fetch both URLs again with new random values.
5. If either is not 200 or fails, re-read and splice the previous block back (or remove the new
   one), fetch again, and report the rollback with the statuses. If the restore fails, the report
   says so in red, with the path and the lines to delete by hand.
6. Otherwise release the lock and record "written" with the time and a hash of the block.

A PHP process killed between steps 4 and 5 leaves an unchecked block; the state then still says
"write started" and the page shows "not checked — run Check now", with the manual undo text. The
risk that the block itself breaks the site is limited by its content: fixed directives, fixed
names, serialised values. D10.

### When the theme writes or removes

- After a save of any Security Header setting: `updated_option` / `added_option` for the module's
  option names mark the request, and at `shutdown` the sync runs once from the settings that are
  stored then (the redirect has been sent; the result is stored and shown on the next view). The
  sync compares the block in the file with the block the current settings give: equal → nothing;
  different and switch on → write; block present and switch off → remove.
- Drift (AC-5): with the switch on, the same comparison runs on `admin_init` for `manage_options`
  users at most every 5 minutes (transient), and in a daily WP-Cron event scheduled while the
  switch is on. A missing or changed block is written again and the state records "restored on
  <date> (was missing / was changed)". WP-Cron only runs on a request that reaches WordPress; on a
  site where every visit is cached and nobody opens wp-admin the repair waits for the next admin
  visit or cron run. The page shows the time of the last comparison. D13.
- Settings applied (AC-6): the page compares the block in the file with the block the stored
  settings give and shows "current", "outdated — will be rewritten on the next check" or the
  reason a write is refused. PHP pages always use the stored settings; only file-served responses
  can lag, and only while the page says so.
- Removal: switch off (at the next sync), module disabled in General Theme Options, theme switched
  away (`switch_theme`), and data purge. Removal needs only valid markers and a writable file; no
  value check and no site fetch. It cannot be refused by invalid settings or an unreachable site.
  - Module disabled: `GeneralThemeOptions\Controller::handle_security_header()` (existing edge)
    calls the removal before `Settings::delete_all_options()`, in admin requests only. Whether a
    block is left is read from the file, not from an option, so the deletion of the module's
    options cannot hide it: while the module is off and a block of ours is in the file, every
    admin page of a `manage_options` user shows a notice with the reason and the lines to remove.
  - Theme switch: one attempt in `switch_theme`; after the switch the theme's code no longer runs,
    so a failure there cannot be reported later. Accepted; the help text says so.
  - Purge: `DataPurge::run()` calls the removal and reports a failure in its result, like the
    SiteCheck probes. New documented edge DataPurge → SecurityHeader (AGENTS.md § Architecture),
    for the same reason as SiteCheck's: purge must reach the file while the module is disabled.

### Other header lines in the file (AC-11)

Lines outside our markers whose first word is `Header` (case-insensitive) and that name one of the
module's headers — with an optional condition `always` or `onsuccess`, any action — are listed on
the page with their line numbers: "Your .htaccess also sets these headers outside the theme's
block." Lines starting with `Header` that cannot be parsed are listed as "not recognised". The
theme never edits them. Apache applies `Header` directives in file order within the same section,
and sections like `<FilesMatch>` of other blocks or `.htaccess` files in subfolders can come later;
the theme does not claim its values win — the check (below) measures what arrives.

### nginx, unknown servers, multisite (AC-8)

No write. The page shows a read-only snippet with the current values:

- nginx: `add_header <Name> "<value>" always;` lines with this text: "Add these lines to the
  location blocks that serve files (for example images, CSS, JS) and, if your page cache serves
  HTML files directly through nginx, to that location. Do not add them to the PHP location: PHP
  already sends these headers there. nginx does not inherit add_header into a location that has
  its own add_header." A value containing `$` or `"` cannot be written literally there; it is left
  out with a note naming the setting.
- Unknown server and multisite: the Apache snippet (with the same serialisation) and the nginx
  text.

### The check (AC-9)

Result rules for delivery, separate from the existing policy grading:

| Observation | Result |
|---|---|
| A header the module sends is missing on the file-served page or on the static file | red |
| Present but a different value than the module's settings (module page only) | red: "outdated" |
| Present more than once (module page only; the browser merges repeated headers) | red |
| The plain (cookie-less, no query) home page lacks a header that the cache-busted home page carries, and is not file-served | red: "a page cache answers from PHP before the theme" (e.g. WP Fastest Cache "via php"), with the remedy below |
| No cached answer observed (plain and cache-busted home answers alike, cache cold or excluded) | "not observed" with the reason, not green |
| A request failed, timed out or redirected off-site | "not checked" with the reason |
| Every header present once with the right value | green |

- **Security Header page**: a status panel, no fetch on page load: server found, `.htaccess` path
  and writable, switch, block state (current / outdated / missing / markers damaged / refused:
  reason), the last check (time, per header its result on the file-served page and on the static
  file), the page cache found, the other-lines warning, and a "Check now" button (`admin-post.php`
  action, capability `manage_options` and nonce check, then redirect back). Check now runs the
  drift comparison and fetches: the home page once with a random query string (the PHP answer),
  twice without (the first can fill the cache; one same-host redirect is followed, e.g. to `/de/`),
  and `style.css`. A response counts
  as file-served when it is HTML and carries `Last-Modified` (WordPress' PHP pages do not; a PHP
  cache that adds it is recognised as file-served too, which is the right verdict for headers).
  Red text names the page cache found and, with the switch off, points to it.
- **Site Check `security_headers`**: its browser targets gain the child theme's `style.css` next to
  the home page (the fetcher already fetches each target with and without a cache-buster). The home
  page's policy grading stays as it is. New delivery findings: the plain home fetch, when it is
  file-served (HTML with `Last-Modified`) or lacks headers the cache-busted fetch has, and the plain
  `style.css` fetch are compared with the cache-busted home fetch (the PHP answer): a header present
  there but missing on the plain page or the file is red, with the cause per the table (file-served,
  or answered from PHP before the theme). Site Check does not read Security Header options; its text names the
  switch unconditionally: "…switch on 'Also deliver headers through the .htaccess' on the Security
  Header page, or set the headers in the server configuration". The page cache found is named.
- **Page cache found**: a new root shared class `SFX\PageCache` (beside `TelNormalizer`; usable by
  every module, no module edge) reads the active plugins and `WP_CACHE`: WP Fastest Cache, WP
  Rocket, W3 Total Cache, WP Super Cache → "serves pages as files"; LiteSpeed Cache → "server
  cache"; other `advanced-cache.php` → "PHP cache". A hint only: red comes from measurements.
  The red "answers from PHP before the theme" result (Daniel, decision A) says: "Cached pages are
  served by the cache plugin's PHP before the theme runs (WP Fastest Cache 'via php', often behind a
  proxy or load balancer where its rewrite rules do not match). The theme cannot add headers there.
  Remedy: make the cache's rewrite rules work (for WP Fastest Cache behind a proxy, Apache must see
  the request as HTTPS), or set the headers in the server or proxy configuration."
- **Boundary (AC-6)**: the theme changes the origin's answers. A CDN, Varnish or LiteSpeed's
  server cache keeps the headers it stored until its cache is purged; after a change the page says:
  "Purge your page cache and CDN so stored pages pick up the new headers."
- The sitecheck-htaccess branch touches `Template.php`, `Probe.php`, the panel assets and
  `AdminPage.php`, not `HeaderChecks.php`; this work rebases on `main` after that branch merges and
  builds on its state (orchestrator, 2026-12-08). `site-check.js` needs no change: the new target
  comes from `HeaderChecks::candidates()`.

### Data ownership

- `sfx_security_header_htaccess` (switch) and `sfx_security_header_server_state` (last sync and
  check results; no file backup) and the drift transient: module prefix, added to
  `Settings::delete_all_options()` and `DataPurge`. Not exported: the switch writes this server's
  configuration (D12). The daily cron hook is cleared on switch off, module disable and purge.
- `ThemeSettingsOverview` is not changed: it mirrors header activation, which this work does not
  change.

## Decisions

- D1 Approach 1, file-served responses only (orchestrator decision A, 2026-12-08).
- D2 `Header set` inside `<IfModule mod_headers.c>` and the PHP-excluding `<FilesMatch>`; measured
  to leave PHP responses untouched and add one header to file responses.
- D3 Document headers on static assets are harmless; no extra per-type scoping.
- D4 Switch default off, separate option (Daniel, 2026-12-08).
- D5 Daniel's rule: only the theme's own block changes, everything else byte-identical (AC-14).
- D6 Own splice instead of `insert_with_markers()`: whole-line markers, damaged markers refused,
  line endings kept, real removal.
- D7 `flock` on the `.htaccess` held through the after-check serialises theme writes; no option
  lock (the option deletion while disabled cannot break it).
- D8 Removal needs no value check and no site fetch.
- D9 Every refused or failed write shows the Apache snippet as the manual path.
- D10 No crash recovery promise; unchecked state shown, manual undo text given.
- D11 No writes on multisite.
- D12 Switch and state are not exported.
- D13 Drift repair runs in admin requests and WP-Cron only; documented limit.
- D14 Value serialisation escapes `\`, `"`, `%` and refuses non-printable bytes, `${` and `expr=`.
- D15 Site Check stays decoupled from Security Header; cache detection lives in a root shared class.
- D17 The "via php" gap is reported red (Daniel, decision A), detected by measurement: a plain home
  answer that lacks headers its cache-busted twin carries.
- D16 The builder check of the brainstorming skill is replaced by Gate A.

## Risks and how they are covered

| Risk | Cover |
|---|---|
| Write breaks the site | origin probes with cache-busting before and after, splice-back rollback, fixed directives, `IfModule` |
| Process killed mid-write | "not checked" state, manual undo text (accepted, D10) |
| Directive or expression injection | serialisation and refusal rules (D14), fixed names |
| Duplicates | PHP responses excluded (D2, measured) |
| Foreign lines changed | own splice, byte-identical test (AC-14) |
| Damaged markers | refused, shown with line numbers |
| Cache plugin drops the block | drift comparison in admin and cron (D13) |
| Concurrent theme writes | `flock` (D7) |
| Other writers between our steps | rollback re-reads and splices (no snapshot restore) |
| CDN masks origin | cache-busting query; stated limit |
| Later or scoped foreign `Header` rules | listed; check measures; no precedence claim |
| LiteSpeed differs | after-check per site; not verified here |

## Verification (story AC-13)

Throwaway DDEV project `sfx-proof-headercache` (apache-fpm, WP Fastest Cache), deleted after the
run, plus a `php:8.2-apache` container for mod_php:

- Counterfactual on `main`: cached page (direct to Apache over TLS) and static file lack headers.
- New, switch on: both carry each header once with the module's values; PHP page, 301, 404,
  `/wp-login.php`, `/wp-json/` unchanged against `main`; a CSP change reaches the cached page.
- AC-14: byte comparison outside the block for create, update and remove on a file with WP, WP
  Fastest Cache and hand-written blocks, CRLF and no final newline.
- Rollback: a block made to fail (test-only filter adding an invalid directive) is spliced out
  and the file is byte-identical to before.
- Drift: saving WP Fastest Cache settings again and deleting the block by hand → restored on the
  next check.
- Abuse path: values with `"`, `\`, newline, `%{HOME}e`, `${HOME}`, `expr=…`, non-ASCII, an 8,001-
  character value → refused or sent literally as specified, file unchanged when refused.
- Builder: a builder user on `?bricks=run` gets no CSP (unchanged; PHP response).
- Markers damaged (lone BEGIN, two ENDs) → no write, lines shown.
- Screenshots of the Security Header page (switch, status panel, snippet state) for the
  orchestrator.

## Left to the builder

Class split inside `inc/SecurityHeader/`, the state's exact shape, the UI layout within the
existing `sfx-card` style, test structure, and the German strings in `languages/`.
