# Security headers with page cache — Design

**Date:** 2026-12-08 · **Story:** [docs/superpowers/stories/2026-12-08-security-headers-with-page-cache-story.md](../stories/2026-12-08-security-headers-with-page-cache-story.md)
**Profile:** risk high; security high; evidence battery+check+verification+abuse-path (from the story header)
**Gate A:** closed — risk high, security high · cycle shpc7k2m, passes 1–5; up to 2 passes beyond the lean cap of 2 authorised by the orchestrator (msg_b627fdc57b0c, 2026-12-08), plus pass 5 limited to the pass-4 repairs (msg_fc247591b7d6); closed by orchestrator decision msg_693cd647028e with two pass-5 points left to the plan (todos.md)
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
  | `Header unset` + `Header always set` inside `<FilesMatch "(?i)^(?!.*\.(php[0-9]?\|phtml\|phar)(\.\|$)).*\.[^.]+$">`, with a foreign `Header always set X-Frame-Options "FOREIGN"` after it | 1 (theme value) | 1 (theme value) | 1 (FOREIGN, the foreign line's own effect) | not run |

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
  2026-12-08: `insert_with_markers()` (not used, D6: substring marker match, `\n` line joins, keeps
  the wrapper when emptied), `get_home_path()` (needs `wp-admin/includes/file.php`),
  `wp_remote_get()` arguments (`timeout`, `redirection`, `cookies`, `sslverify`),
  `wp_remote_retrieve_header()` (array for a repeated header), `wp_schedule_event()` (fires on a
  later request), `updated_option` (`$option, $old, $new`, after a successful update) and
  `added_option`, `switch_theme` (fires at the end of `switch_theme()`, in the request that still
  runs the old theme's code), `shutdown`.
- Apache 2.4 through Context7 (`/websites/httpd_apache_2_4`), 2026-12-08: in a double-quoted
  argument only `\\` and `\"` are escapes; `${VAR}` is expanded in every config line; a
  `.htaccess` line is at most 8,190 characters; mod_headers reads `%` format specifiers (`%%` is a
  literal percent) and treats a value starting with `expr=` as an expression; `Header` has an
  `onsuccess` (default) and an `always` table.
- nginx through Context7 (`/websites/nginx_en`), 2026-12-08: `add_header name value [always]`
  (`always` since 1.7.5), values interpolate variables, `add_header` is inherited from the outer
  level only when the inner level has none (1.29.3 adds `add_header_inherit`). Baseline: nginx
  1.28 (current stable line); `always` needs ≥ 1.7.5. Quoting rules from the nginx 1.28.0 source,
  `src/core/ngx_conf_file.c` at tag `release-1.28.0` (`\` escapes inside quotes, 4,096-byte token
  buffer). The snippet is text for an administrator, no code path.
- LiteSpeed: not in Context7; LiteSpeed's configuration documentation
  (docs.litespeedtech.com/lsws/configuration, read 2026-12-08, unversioned) says only that it does
  not implement `Header edit`. Support restriction (D19): the supported server is **Apache 2.4**.
  On LiteSpeed the theme writes the same block (the `$is_apache` flag covers both) with the same
  after-check (site not 200 → rollback); headers arriving → green, missing → red with "LiteSpeed:
  not promised for this feature — ask your host" (orchestrator decision, msg_78d290abe1b4).

## Goals, non-goals, anti-goals

- **Goals:** story AC-1 … AC-15 (AC-1 narrowed, AC-4 and AC-6 reworded, AC-5 and AC-6 narrowed by AC-15, AC-14 and AC-15 added per the story's change records).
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
   marked block in the root `.htaccess`: `Header unset` + `Header always set` for each header, inside
   `<IfModule mod_headers.c>` and a `<FilesMatch>` that excludes PHP files. Only responses Apache serves from a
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
the checkbox is shown disabled with the reason, and the snippet is shown instead (D11).

### The block (AC-1, AC-2, AC-10, AC-14)

- File: `get_home_path() . '.htaccess'`. Marker lines, each matched as a whole line (a trailing
  `\r` ignored): `# BEGIN SFX Security Headers` and `# END SFX Security Headers`.
- Content, per header the module sends for a frontend page (the same list and values PHP sends,
  built in one place and used by both):

  ```apache
  # BEGIN SFX Security Headers
  # Written by the SFX Bricks Child theme (Security Header). Delete these lines to undo.
  <IfModule mod_headers.c>
  <FilesMatch "(?i)^(?!.*\.(php[0-9]?|phtml|phar)(\.|$)).*\.[^.]+$">
  Header unset X-Frame-Options
  Header always set X-Frame-Options "SAMEORIGIN"
  …
  </FilesMatch>
  </IfModule>
  # END SFX Security Headers
  ```

- Scope (D1, D2, Daniel's decision A): the `FilesMatch` admits only file names with an extension and
  without a PHP-like extension anywhere in the name, case-insensitive (`index.php`, `index.PHP`,
  `x.php.jpg`, `x.phtml`, `x.phar` are excluded). This relies on the server running PHP only for
  such names, which is how WordPress hosting maps PHP (by extension); a server that runs PHP for
  other names is outside the supported contract (Site Check already reports PHP in uploads).
  Files without an extension get no headers (stated limit).
- Inside that scope the pair `Header unset` + `Header always set` gives exactly one header with the
  theme's value when another plain line in the file sets the same header in either table (measured,
  see evidence). A `<FilesMatch>` or `<Files>` section of another block that matches the same files
  and comes later, or a `.htaccess` in a subfolder, can still add or replace the header; the theme
  does not claim to win against those, it measures (see "The check": "conflict"). PHP responses are
  outside the scope and keep PHP's headers.
- A header the module does not send (its "Disable … header" switch, an empty Permissions-Policy)
  gets no line. Content-Security-Policy is included as PHP sends it to visitors; the builder
  exception is not needed because the builder is a PHP response (AC-10).
- Static files under `wp-admin/` and `wp-includes/` also get the headers; on CSS, JS and images the
  document headers have no effect (D3).
- Header names are fixed constants, never from input.
- Position: a new block is inserted at the very beginning of the file, before every existing byte
  (as WP Fastest Cache does with its own block); an existing block is replaced where it is. So the
  theme never needs to add a line break to foreign content (AC-14).

### Values (AC-7)

Apache: each value is serialised for a double-quoted argument: `\` → `\\`, `"` → `\"`, `%` → `%%`
(so `%{X}e` is sent literally, not expanded). A value is refused when it contains a byte outside
printable ASCII (0x20–0x7E), contains `${`, starts with `expr=` after trimming, or makes its line
longer than 8,000 characters. HSTS max-age must be digits. A refused value stops the whole create or
update; the previous block, if any, stays; the page names the setting to fix. A Permissions-Policy
with quoted origins, e.g. `geolocation=(self "https://maps.example")`, is valid and written with
`\"`.

### Editing the file (AC-4, AC-14)

One splice function, in a new root shared class `SFX\HtaccessBlock` (`inc/HtaccessBlock.php`, beside
`TelNormalizer`): it creates, replaces or removes one marked block by its marker name and knows
nothing about headers. `insert_with_markers()` is not used (D6). Because it is a root shared
service, `DataPurge` and `GeneralThemeOptions` can remove the block by its marker name without
naming a SecurityHeader class (D20).

1. **Serialise theme writes.** A `flock(LOCK_EX | LOCK_NB)` on `inc/HtaccessBlock.php` itself,
   opened read-only (the same path in every request, never replaced by these writes) — held: stop
   with "busy". The lock is held until the after-check has finished.
2. **Read** the `.htaccess` (missing → empty, remember that it was missing). Find the marker lines.
   Valid: no marker at all, or exactly one BEGIN line followed later by exactly one END line.
   Anything else (a lone BEGIN or END, two of either, END before BEGIN) is "markers damaged":
   nothing is written; the page shows the line numbers and the manual fix.
3. **Compute** the new content: without markers, new block + the old bytes unchanged; with markers,
   the bytes before BEGIN + new block + the bytes after the END line's line break. Removal: the
   bytes before BEGIN + the bytes after the END line's line break. The block's lines use the file's
   line ending (`\r\n` if the file's first line break is one, else `\n`) and end with one.
4. **Write in place, as WordPress core does.** Open the `.htaccess` with `c+` (creating it with
   0644 when missing), take `flock(LOCK_EX)` on it, read it again and compare with the bytes of step
   2: different → another writer changed it meanwhile: unlock and start over from step 2 (at most 3
   times, then "busy"). Same → `ftruncate`, `fwrite` the new content, check that every byte was
   written, `fflush`, unlock. Writing in place keeps the file's inode, owner, group, mode, ACLs and
   a symbolic link's target, so Apache's access to the file is never changed (D21). A short or
   failed write is answered at once by writing the bytes of step 2 back the same way and reporting
   it in red with the path; a process killed in the middle of `fwrite` can leave a partial file —
   the same residual risk WordPress core's own `.htaccess` writes carry, stated in the risks table.
   A removal that leaves zero bytes deletes the file only when the state records that the theme
   created it.
5. Writers that do not lock (WP Fastest Cache uses plain `file_put_contents`) can still write
   between the comparison and the write; its change would then be lost. That window is the time of
   one `ftruncate` + `fwrite`. Accepted, stated in the risks table.

Rollback (after a failed check) and every later write go through the same function: they re-read
the current file and splice only the theme's block, so foreign changes made in the meantime
survive. Test AC-14: a file with the WordPress block, the WP Fastest Cache block, hand-written
lines, `\r\n` and no final newline, before and after create, update, remove and rollback: every byte
outside the theme's block identical.

### Writing safely (AC-4)

**Create or update** (strict):

1. Only in an admin request by a user with `manage_options`, in WP-Cron, or in WP-CLI — never in a
   frontend request.
2. Preconditions: not multisite; `$is_apache` (Apache or LiteSpeed); the file is writable, or its
   folder is when it does not exist; markers valid; values valid. Otherwise nothing is written and
   the state gives the reason and the Apache snippet to add by hand (D9).
3. Baseline, proving the origin answers: the theme stores a random 16-character token with a
   10-minute expiry in `sfx_security_header_server_state` (the only place tokens live; each operation
   adds its own token to a list of at most 5 unexpired ones and never replaces another's) and
   requests the canonical frontend URL (below) with `?sfx-hc=<token>`
   and the child theme's `style.css?sfx-hc=<token>` via `wp_remote_get` (no cookies, `redirection`
   0, `timeout` 10, `sslverify` as WordPress' own loopback: `apply_filters('https_local_ssl_verify',
   false)`). On a request whose `sfx-hc` equals one of the stored, unexpired tokens, the
   module's PHP sends the response header `X-SFX-Origin-Check: <token>`; nothing is sent for any other value, so the
   parameter reflects nothing an outsider chooses. Required: the page answers 200 **with** that
   header (it came from this origin's PHP, not from a CDN or proxy cache), and the file answers
   200. Otherwise nothing is written: "cannot check the site safely", with what was seen, plus the
   snippet.
4. Publish (above), then repeat both requests with a new token.
5. Page not 200 with the token header, or file not 200, or a request failed → roll back (splice
   the previous block back, or remove the new one), request again, and report the rollback with
   what was seen. If the rollback cannot be published, the report says so in red with the path
   and the lines to delete by hand.
6. Otherwise record "written" with the time and a hash of the block, and classify the headers of
   the file response with the same delivery table as "The check" (missing / differs / still sent /
   conflict / green). No rollback for a delivery result: the site answers. Only when **none** of the
   expected headers arrived does the text add "the server may not apply the block (mod_headers
   missing, or LiteSpeed)"; partial or differing results are shown as such, never as an inert
   block.

**Remove** (orchestrator decision 2026-12-08, msg_a2f8ca9b85d6): within the write scope (not
multisite, D11), removal always takes place when the markers are valid and the file is writable — no value check, no precondition on the site
answering. Removal's check needs no origin token (the token responder belongs to the module and is
not loaded once the module is disabled, nor after a theme switch): before removing, the canonical
URL and `style.css` are requested with a random query string and their statuses recorded; then the
block is removed and both are requested again. If both were 200 before and one is not after, the
previous block is put back and the report says so. If the before-requests did not both answer 200,
the removal stands and the report says "removed, not checked". A CDN that ignores query strings can
mask the origin here; removal only ever returns to a configuration without the theme's lines.

A PHP process killed between publishing and the after-check leaves an unchecked block; the state
still says "write started", and the page shows "not checked — run Check now" with the manual undo
text (D10). The block's content is fixed directives, fixed names and serialised values, which limits
what an unchecked block can break.

### Canonical frontend URL

`home_url('/')`, requested once without cookies; when it answers with a redirect to the same host
(for example Polylang's `/` → `/de/`), the target is used instead, at most two redirects deep, and
recorded in the state. Each redirect target must be on the same scheme, host and port. Used by the
baseline, the after-check, the module page's check and Site Check (same rule there, through `Fetch`). When no
same-host 200 page is reached, the write is refused ("cannot check the site safely") and the check
says "not checked" with the reason.

### When the theme writes or removes

- **Reconcile**: one function compares the block in the file with the block the current stored
  settings give. Intent = module enabled in General Theme Options **and** switch on; it is read
  freshly inside the lock (cache-bypassing option read), right before publishing, so a request that
  started with older intent cannot publish it: intent on and different → create or update; block
  present and intent off → remove; equal → nothing.
- It runs at `shutdown` of a request in which `updated_option` / `added_option` fired for one of the
  module's options (the settings form's redirect has been sent; the result is shown on the next
  view) — AC-6.
- Drift and retry (AC-5, orchestrator decision 2): reconcile also runs on `admin_init` for users
  with `manage_options` at most every 5 minutes (transient), and in a daily WP-Cron event that stays
  scheduled while the switch is on **or** a block of ours is in the file. So a busy, refused or
  failed write is retried without spam: a failure is stored once in the state and not logged again
  while it stays the same. WP-Cron runs only on a request that reaches WordPress; on a site whose
  every visit is cached and that nobody opens in wp-admin the retry waits (D13). The page shows the
  time of the last reconcile.
- **Paused after a rollback** (orchestrator, msg_9ad801415f33, story AC-15): when a **write** made
  the site fail — the block was taken back, or taking it back failed too — the state gets its own
  `paused` entry (time, and `site_failed` for a server error, `check_failed` for a failed check
  without one — PHP's proof missing, a challenge, a timeout — or `rollback_failed`). While it is set the admin and cron
  reconciles make no attempt, and Check now only measures (it neither writes nor removes). The
  entry is written and read past the object cache (also by the origin token store), under the lock
  of D7; records of other runs (busy, measurements, the theme-switch removal) keep it; when the
  state cannot be read fresh, the automatic triggers count the pause as set and nothing writes the
  state (no record, no check result, no origin token stored — the check then fails closed). A
  trigger that finds the lock held writes "busy" into its own option `sfx_security_header_busy`
  (time, trigger, and the time of the last record it saw), never into the state, so nothing outside
  the lock rewrites the state or its pause (orchestrator, msg_a537bdc8f78f). The note sits beside
  the last record and never replaces it: it counts only while no newer record exists; the safety
  states ("written, not checked", the pause, the undo evidence) are always read from the record,
  and "busy" only replaces the plain reason of the outdated notice and adds a line under Last
  sync. The option is purged with the theme's data and not exported.
  The record's reason and the pause carry the same failure category: `site_failed` (a 5xx after
  the change), `check_failed` (a failed check without one) or `rollback_failed`; Last sync names
  it and what was seen after undoing. Only "Try again" (`admin-post.php`
  action with `manage_options`, `AccessControl::can_access_theme_settings()` and nonce, like Check
  now) or a change to one of the module's options (the settings trigger) clears it, inside the
  lock, right before its own attempt — which pauses again if the site fails again. When the block
  that failed is still in place (undoing failed) and equals what is wanted, that attempt checks the
  site: healthy → "current"; still failing → the theme's block comes out by the checked removal of
  D22 (a removal that breaks a site that answered before is put back), what was seen after it is
  recorded, and the pause stays with the category the check found.
  Turning the switch off or disabling the module is such a settings change; saving General Theme
  Options with only another module's switch changed is not; purge deletes the state with it; a
  theme switch keeps it, so after switching back the red notice is still there. The outdated notice
  is red and offers Try again; its reason says what happened: "paused — the server does not accept
  the lines: after the last change the site stopped answering, so it was undone …" (server error),
  "… the theme's check of the site failed (see the last reconcile) …" (no server error), or, when
  undoing failed, "… and undoing it failed: check the .htaccess now …". A **removal** the site fails after
  pauses nothing: our block is not the cause there; the block is put back and the removal paths
  keep their own retries (`rolled_back`, `site_failed`); when putting it back fails, the removal
  reports `rollback_failed` (never "removed") in the panel and in the purge / disable notices.
  Failures without an outage keep the automatic retry (D23).
- **Outdated notice** (orchestrator decision 2): whenever the block in the file differs from what
  the intent asks for — a different or missing block while intent is on, or a block still present
  while the switch is off (refused value, read-only file, damaged markers, site not checkable, busy,
  rolled back) —
  every admin page shows users with `manage_options` who also pass
  `AccessControl::can_access_theme_settings()` (the module page's own permission) the notice "Server headers outdated: pages from
  the page cache and files still send the previous security headers — <reason>", linking to the
  Security Header page. PHP pages always use the stored settings; AC-6 holds for every successful
  sync, and a failed one is shown, never silent.
- **Removal triggers**: switch off (reconcile), module disabled in General Theme Options, theme
  switched away (`switch_theme`), and data purge.
  - Module disabled: `GeneralThemeOptions\Controller::handle_security_header()` calls
    `HtaccessBlock` removal by marker name, in admin requests only (the Controller of the disabled
    module does not load), and again on every admin request while a block of ours is left in the
    file. Because the disabled module's cron does not run, `GeneralThemeOptions\Controller` (always
    loaded) schedules its own daily event `sfx_general_options_htaccess_cleanup` while the module is
    disabled and a block remains, and registers its callback. Inside the lock of D7 the callback
    re-reads intent (module enabled and switch on, cache-bypassing read): intent on → it removes
    nothing and unschedules itself; otherwise it removes the block by marker name. The event is
    cleared once no block remains. These two are the retry paths while the module is
    off. Whether a block is left is read
    from the file, not from an option, so deleting the module's options cannot hide it: a user with
    the module's permission (`manage_options` and `can_access_theme_settings()`) then sees a notice with the reason and the lines to delete.
  - Theme switch: one attempt in `switch_theme`; afterwards the theme's code no longer runs, so a
    failure there cannot be reported later. Accepted; the help text says so.
  - Purge: `DataPurge::run()` calls `HtaccessBlock` removal by marker name first and reports a
    failure in its result, like the SiteCheck probes; when the removal fails or is busy, it keeps
    `sfx_security_header_server_state` (so the pending removal stays known) and the cron hook. No
    new module edge: `HtaccessBlock` is a root shared service (D20).

### Other header lines in the file (AC-11)

Lines outside the markers whose first word is `Header` (case-insensitive) and that name one of the
module's headers — with an optional condition `always` or `onsuccess`, any action — are listed on
the page with their line numbers: "Your .htaccess also sets these headers outside the theme's
block. They may add to or replace the theme's values on pages from the page cache and on files;
the check below shows what arrives." Lines starting with `Header` that cannot be parsed are listed as "not recognised". The theme
never edits them. Sections of other blocks or `.htaccess` files in subfolders can still change the
result; the check measures what arrives.

### nginx, unknown servers, multisite (AC-8)

No write. The page shows a read-only snippet with the current values:

- nginx: `add_header <Name> "<value>" always;` lines with the text: "Add these lines to the location
  blocks that serve files (images, CSS, JS) and, if your page cache serves HTML files directly
  through nginx, to that location. Not to the PHP location: PHP already sends these headers there.
  nginx does not inherit add_header into a location that has its own add_header lines; repeat them
  there. If such a location already has an add_header line for one of these names, replace it
  instead of adding a second one." nginx serialisation: a value with `$`, `"`, `\` or a byte outside printable ASCII, or
  longer than 4,000 bytes, is left out of the snippet with a note naming the setting.
- Unknown server and multisite: the Apache snippet (Apache serialisation) and the nginx text.

### The check (AC-9)

Delivery results, kept separate from the existing policy grading:

| Observation | Result |
|---|---|
| A header in the expected set is missing on the cached page answer or on the static file | red |
| Present with a different value than expected | red: "differs (outdated, or another rule changes it)" |
| A known module header that is not in the expected set (disabled or emptied) is still present on the cached page answer or the static file | red: "still sent although switched off" |
| Present more than once | red: "conflict (sent twice)" |
| The plain home answer is identical in headers to the PHP answer and shows no sign of a cache | "cache not observed" with the reason, not green |
| A request failed, timed out, or left the host | "not checked" with the reason |
| Every header present once with the PHP answer's value | green |

**What is red** (narrowed 2026-12-09, story's fifth change record, D27): a delivery result is red
only when one of the six protective headers (Strict-Transport-Security, Content-Security-Policy,
X-Frame-Options, X-Content-Type-Options, Referrer-Policy, Permissions-Policy: the ones the browser
part grades) is "missing", "differs" or "conflict (sent twice)" on the cached page or the file. A
protective header sent twice is red even when it is expected absent ("conflict" is decided before
"still sent", as today). X-Frame-Options is exempt when the same answer carries exactly one
Content-Security-Policy field, not cut, in which every policy that has `frame-ancestors` lists
exactly `'none'` or `'self'` and at least one has it — the rule the browser part's framing finding
already uses; a wildcard or any other source list does not exempt it. Every other deviation — any
result of the other module headers, and "still sent" of a single unexpected field of any header —
is a hint: shown with its label and one sentence that says what was compared, not that it is
harmless — "Shown for information: the risk grading covers only the six protective headers
(HSTS, CSP, X-Frame-Options, nosniff, Referrer-Policy, Permissions-Policy); the others and headers
sent in addition are compared for delivery, not judged." The same rule decides red in the Site
Check, in the Security Header page's check table and cause texts, and in its "after the write"
line for style.css. A check that produced no rows ("Not checked: <reason>") is shown plainly, not
red: nothing was measured. Operational alarms (write failed, rollback, pause, Delete by hand) stay
red as they are.

**Without a red result** (story's sixth change record, D28): the Site Check's delivery finding is
Grün — also when the cached page was not checked because no page cache was seen, and when other
module headers differ — and says it in one line: per column whether the six protective headers
arrive or why the column was not checked, then "<n> more headers of the module do not arrive
there or differ; only the six protective headers are graded" (no header names, no claim that the
difference is harmless: it is compared for delivery, not judged, as D27 says), and the
X-Frame-Options sentence when CSP covers framing. A column that could not be measured for another
reason (error, challenge, soft-404) keeps Nicht prüfbar. With a red result the detailed list and
cause stay. On the Security Header page a reason shared by every unmeasured cell of a column is
written once above the table and the cells say "not checked"; a deviation that is not red is
muted and marked "(neutral)".

**Guidance in mixed states** (D28, widened after Gate A gr4look7 pass 2): the check's recommendation
and steps ask to fill or switch on headers; whenever no browser finding is Rot or Gelb (each is Grün
or Hinweis) and the check is not Grün, they are replaced by one sentence: when the delivery part is
red or could not be measured, "The headers are set in Security Header. The delivery finding above
names why they do not arrive on cached pages or files, or why it could not be measured, and what to
do."; otherwise "The protective headers are set. The findings above name what could still be
improved; change it in Security Header if you want to." With a browser finding Rot or Gelb the steps
stay as they are.

**Expected set.** On the Security Header page: the header list and values the module's settings
give (the same function that builds the block), checked over the union of all header names the
module knows, so a disabled header is "expected absent". In Site Check (which does not read
Security Header options and has no origin token): the headers of the cache-busted page answer, with
the narrower claim "consistent with the uncached answer" — a proxy that ignores query strings can
make both stale; whether the values are current is judged on the Security Header page.

**Requests.** All delivery requests are server-side (`wp_remote_get` on the module page, the
existing `Fetch` loopback path in Site Check): no cookies, no `Cache-Control`/`Pragma` request
headers. "The cached page answer": the canonical URL without query string, requested once to warm
the cache and, after that has completed, once more to measure. On the module page "the PHP answer"
is the token-proven request of "Writing safely" step 3. A `Last-Modified` header or a body unequal to
the PHP answer's only feeds the cause text, never the verdict.

**Usable evidence** (module page, after-write classification and Site Check alike): a response
counts only when it answered 2xx without redirect, with a non-empty body for the page, and is not a
challenge (`Observations::challenge()`, as Site Check already uses). Otherwise that row is "not
checked" with what was seen (status, challenge, empty), never "missing" or green. The removal's
status-only check (D22) is separate and unchanged.

Cause text for a red cached-page result (Daniel's decision A asks for cause and remedy):

- the theme's block is effective on the static file, but the cached page still lacks the headers →
  "the page cache answers from PHP before the theme (e.g. WP Fastest Cache 'via php', often behind a
  proxy where its rewrite rules do not match), or a proxy/CDN keeps older answers. The theme cannot
  add headers there. Remedy: make the cache's rewrite rules work (for WP Fastest Cache behind a
  proxy, Apache must see the request as HTTPS), purge proxy/CDN caches, or set the headers in the
  server or proxy configuration."
- the switch is off → the same text, preceded by "Switch on 'Also deliver headers through the
  .htaccess': it covers pages the cache serves as files and all files."
- otherwise both remedies, worded as possibilities, never as a certain diagnosis.

- **Security Header page**: a status panel, no request on page load: server found, `.htaccess`
  path and writable, switch, block state (current / outdated / missing / markers damaged / refused:
  reason), the last check (time, canonical URL, per header its result on the cached page and on the
  static file), the page cache found, the other-lines warning, and a "Check now" button
  (`admin-post.php` action: `manage_options`, `AccessControl::can_access_theme_settings()` and nonce check,
  then redirect back) that runs reconcile and the check inside the one lock of D7 ("busy" when
  it is held).
- **Site Check `security_headers`**: the browser part stays as it is (policy grading of the home
  page as the browser receives it; `site-check.js` unchanged), except that its "missing" for a
  header the delivery part found missing on the cached home page is left out (D24). A new server-side part, like the
  Loopback request `usernames_public` already makes, resolves the canonical frontend URL with the
  same rule as the module (at most two same-host redirects, each URL validated by
  `Fetch::allowed_url()`; unresolved → delivery "not checked: the home page redirects off-site or
  too often"), then requests through `Fetch`: the canonical URL cache-busted, the canonical URL
  plain twice (warm, then measure), and the plain `style.css`. Delivery findings per the table
  against the cache-busted answer (presence, value, duplicates, still-sent). Site Check does not
  read Security Header options; its remedy text names the switch unconditionally. The page cache
  found is named. These requests and their own comparison request (the existing missing-page
  comparison URL, requested through `Fetch` in the same batch) share one `Fetch::BUDGET`. The existing
  evidence rules apply to every response of the batch: a challenge, an empty body, a non-2xx status,
  a redirect, or a page that the comparison shows to be a soft-404 makes that delivery finding "not
  checked" with the reason, never "missing".
- **`Fetch` result extension**: `Fetch::loopback()` gains an optional list of header names to keep;
  for those it returns `headers_all` (name → list of values, each value cut at 8 KB and marked when
  cut) without changing the existing scalar `headers` fields or their consumers (challenge
  detection). Two identical repeated fields stay two list entries.
- **Page cache found**: a new root shared class `SFX\PageCache` (beside `TelNormalizer`, usable by
  every module, no module edge) reads the active plugins and `WP_CACHE`: WP Fastest Cache, WP Rocket,
  W3 Total Cache, WP Super Cache → "can serve pages as files"; LiteSpeed Cache → "server cache";
  another `advanced-cache.php` → "PHP cache". A hint for the text only: red comes from measurements.
- **Boundary (AC-6)**: the theme changes the origin's answers. A CDN, Varnish or LiteSpeed's server
  cache keeps the headers it stored until it is purged; after a change the page says: "Purge your
  page cache and CDN so stored pages pick up the new headers."
- The sitecheck-htaccess branch touches `Template.php`, `Probe.php`, the panel assets and
  `AdminPage.php`, not `HeaderChecks.php`; this work rebases on `main` after that branch merges
  (orchestrator, 2026-12-08). `site-check.js` needs no change: the new requests are server-side.

### Data ownership

- `sfx_security_header_htaccess` (switch): module prefix, in `Settings::delete_all_options()` and
  `DataPurge`. Not exported (D12).
- `sfx_security_header_server_state` (last reconcile and check results, `created_file`, the origin
  token with its expiry, no file backup): an operational record, **not** in
  `Settings::delete_all_options()` (which runs on every request while the module is disabled);
  deleted only by the code that removed the block successfully, and by `DataPurge` after its
  removal succeeded. Not exported.
- The reconcile throttle transient (`sfx_` prefix; losing it to the theme's transient clearing only
  causes an earlier reconcile).
- The daily cron hook: registered by the module's Controller, so it runs only while the module is
  enabled (while disabled, the General Theme Options admin path retries the removal); cleared when
  intent is off and no block of ours is left, and on a purge whose removal succeeded.
- `ThemeSettingsOverview` is not changed: header activation does not change.

## Decisions

- D1 Approach 1, file-served responses only (Daniel, decision A, msg_e0900645ecaa).
- D2 `Header unset` + `Header always set` inside a case-insensitive PHP-excluding `FilesMatch`:
  measured to leave PHP responses untouched and give file responses exactly one header, also next
  to a foreign `Header always set`.
- D3 Document headers on static assets are harmless; no per-type scoping.
- D4 Switch default off, separate option (Daniel).
- D5 Only the theme's own block changes; everything else byte-identical (Daniel, AC-14).
- D6 Own splice, written in place under `flock` with an identity re-check (D21), instead of
  `insert_with_markers()`; new blocks at the top of the file.
- D7 Theme writes serialised by `flock` on `inc/HtaccessBlock.php` (the one lock every caller —
  reconcile, removal, purge, cleanup — takes); no option lock.
- D8 Removal always runs when the markers are valid and the file is writable; checked when possible
  (orchestrator, msg_a2f8ca9b85d6, point 1).
- D9 Every refused or failed write shows the Apache snippet as the manual path.
- D10 No crash-recovery promise; unchecked state shown with manual undo text.
- D11 No writes on multisite — neither create/update nor removal, from any caller (reconcile,
  module disable, purge, cleanup cron, theme switch). On multisite a block of ours that is found
  stays; the page and the outdated notice show the lines to delete by hand.
- D12 Switch and state are not exported.
- D13 Retry every 5 minutes in admin and daily by cron; failures stored once, not logged repeatedly;
  outdated notice for `manage_options` users with reason and link (orchestrator, msg_a2f8ca9b85d6,
  point 2). Narrowed by D23.
- D23 After a write the site failed on (undone, or undoing failed too), no automatic retry: a
  durable pause until Try again or a settings change; a removal the site fails after pauses nothing,
  since our block is not the cause (orchestrator, msg_9ad801415f33; story fourth change record,
  AC-15; scope after Gate A cycle amhc5p8r pass 1). "Busy" is kept in its own option so no write
  outside the lock can drop a pause (orchestrator, msg_a537bdc8f78f: Daniel asks for break-safe;
  one more 500 on a live site is not acceptable).
- D25 (Gate B cycle gbhc8m3q pass 1) Right before publishing, the theme drops its cached copies of
  the settings and reads intent and header values again; changed since the baseline → it starts
  over once with the current settings (switched off → nothing published), a second change → it
  records "settings changed" and the automatic retry follows. A successful Check now completes a
  published but unchecked write of the same block. On multisite a block left from before shows as
  outdated ("multisite", remove by hand). A header the uncached reference sends twice is "not
  checked (repeated)", never "ok". The panel shows partial after-write results on style.css, and
  a file-only shortfall gets its own cause and remedy in the panel and the Site Check. Diagnostic
  text stored with a record is translated when stored.
- D26 (Gate B cycle gbhc8m3q risk pass 5) The pause is stored before the theme changes the file
  ("interrupted") and checked in the stored row; when it cannot be stored, nothing is written. A good
  after-check ends it; a rollback replaces it with its reason; a successful Check now that completes
  an unchecked write ends an "interrupted" pause. So a run that dies, or cannot store its outcome,
  leaves no automatic retry (AC-15). Try again and saved settings keep an existing pause until the
  attempt succeeds (block current, written and checked, or removed with the module's headers off);
  a failed attempt leaves the pause from before. A `.htaccess` that cannot be read counts as "not
  readable", never as "no block": the file counts as absent only when its folder can be listed and
  holds no entry of that name, so a dangling link or an unreachable folder is "not readable".
  Nothing is written then, and the purge and module-disable cleanup keep the state and the retry. The purge and disable cleanup hold the theme's lock from reading the file to deleting
  the state, so a running reconcile's state is never deleted under it. A redirect's Location is
  resolved against the full URL it came from (path-relative included), the same way on the module
  page and in the Site Check. The panel's server diagnosis for files appears only for a measured
  red result, never for an unmeasured one.
- D24 Site Check reports delivery in one finding (per column the headers grouped by result, with
  the cause text), and drops the browser part's "missing" for a header the delivery part found
  missing on the cached home page, since both name one cause (orchestrator, msg_9ad801415f33).
  A column that could not be measured joins the same finding ("cached home page: not checked —
  <reason>"), so there is one delivery finding in every outcome except a delivery part that did not
  run at all. The browser's "missing" is dropped only when the delivery part measured the address
  the browser graded (the home page), and only for single headers: the framing finding (X-Frame-
  Options or CSP frame-ancestors) always stays; when the home page redirects (e.g. to `/de/`), both
  stay. The browser answer may still differ from the server's (a CDN in front); the delivery
  finding then still names each missing header in red, so nothing is hidden. The
  Site Check stores finding texts cut to 300 bytes; this one finding (at most one per run) is
  marked long and keeps up to 4000 bytes — the worst English case (all 15 headers, mixed results in
  both columns) is about 1,800 bytes, so header lists, cause, remedy and cache name stay whole
  (unit test through the storage path).
- D14 Apache serialisation escapes `\`, `"`, `%`; refuses non-printable bytes, `${`, `expr=`,
  over-long lines. nginx snippet leaves out values it cannot write literally.
- D15 Site Check stays decoupled from Security Header; cache detection in a root shared class.
- D16 The builder check of the brainstorming skill is replaced by Gate A.
- D17 The "via php" gap is reported red (Daniel, decision A), found by measurement (plain cached
  answer vs. PHP answer), with cause text that does not claim more certainty than it has.
- D18 Origin proof by a stored random token echoed as a response header only by this site's PHP.
- D19 Supported server: Apache 2.4; LiteSpeed gets the same block and check without a promise, red with "ask your host" when the headers do not arrive (orchestrator, msg_78d290abe1b4).
- D28 (story's sixth change record, orchestrator msg_d9244c205cde after Daniel's "so gut wie möglich aussehen") Without a red result the delivery finding is Grün and short; the Security Header table states a shared reason once and mutes non-red deviations.
- D27 (story's fifth change record, orchestrator after Daniel's complaint 2026-12-09) Delivery red
  only for the six protective headers missing, differing or sent twice; one function in
  `SFX\HeaderDelivery` decides it per cell and both the Site Check and the Security Header page use
  it. A stored check from before the change, which has no such mark, keeps the earlier rule until
  the next check. The X-Frame-Options exemption mirrors the browser part's framing rule
  (`'none'`/`'self'` only) inside `HeaderDelivery`, since the Security Header page may not call
  the Site Check module.
- D20 Block editing lives in a root shared class `SFX\HtaccessBlock`, so purge and module-disable
  cleanup need no new module edge.
- D22 Removal checks by status only (no origin token), so it works with the module disabled and after a theme switch.
- D21 In-place write under `flock` with an identity re-check, like WordPress core's own `.htaccess`
  writes: keeps inode, owner, group, mode, ACLs and symlink targets; a short write is reverted at
  once; a process killed mid-write is a stated residual risk.

## Risks and how they are covered

| Risk | Cover |
|---|---|
| Write breaks the site | origin-proven checks before and after, rollback, fixed directives, `IfModule` |
| CDN or proxy masks the origin | token header required in the page answer (D18) |
| Process killed mid-write | "not checked" state, manual undo text (D10) |
| Partial or failed write | byte count checked, old bytes written back at once; process killed mid-write = residual risk as in WordPress core (D21) |
| Ownership, ACLs or permissions changed | in-place write keeps them (D21) |
| Directive or expression injection | serialisation and refusal rules (D14), fixed names |
| Duplicates | PHP responses excluded; unset + always set in scope (D2) |
| Foreign bytes changed | splice of own block only, identity re-check under `flock`; remaining window = one `ftruncate` + `fwrite` against non-locking writers (accepted) |
| Damaged markers | refused, shown with line numbers |
| Cache plugin drops the block | reconcile in admin and cron (D13) |
| Concurrent theme writes | `flock` (D7); intent re-read inside the lock |
| Failed sync leaves old server values | outdated notice and retry (D13); after a rollback paused with Try again (D23) |
| Later or scoped foreign rules | listed; check measures and shows "conflict" / "differs" |
| LiteSpeed differs | not a supported server (D19); after-check records effective or not |
| PHP mapped to unusual names | outside the supported contract; stated |

## Verification (story AC-13)

Throwaway DDEV project `sfx-proof-headercache` (apache-fpm, WP Fastest Cache), deleted after the
run, plus a `php:8.2-apache` container for mod_php:

- Counterfactual on `main`: cached page (direct to Apache over TLS) and static file lack headers;
  through the router ("via php") the cached page lacks them too.
- New, switch on: cached page as file and static file carry each header once with the module's
  values; PHP page, 301, 404, `/wp-login.php`, `/wp-json/` unchanged against `main`; a CSP change
  reaches the cached page; the "via php" path is reported red with the cause text.
- mod_php container: the generated block gives one header on files and leaves PHP responses alone.
- AC-14: bytes outside the block identical for create, update, remove and rollback on a file with
  WordPress, WP Fastest Cache and hand-written blocks, `\r\n` and no final newline; a write by
  another process between read and publish makes the theme start over (unit test with a hook
  between steps).
- Rollback: a block made to fail (test-only filter adding an invalid directive) is spliced out, the
  file byte-identical to before.
- Origin proof: a response without the token header (simulated in a unit test) refuses the write.
- Removal with the site unreachable (unit test) still removes, reports "not checked".
- Drift: saving WP Fastest Cache settings again and deleting the block by hand → restored at the next
  reconcile.
- Abuse path: values with `"`, `\`, newline, `%{HOME}e`, `${HOME}`, `expr=…`, non-ASCII, an 8,001-
  character value; a quoted-origin Permissions-Policy; `sfx-hc` with a wrong or crafted value
  (no header echoed).
- Builder: a builder user on `?bricks=run` gets no CSP (unchanged; PHP response).
- Markers damaged (lone BEGIN, two ENDs) → no write, lines shown.
- Polylang-like redirect: canonical URL follows `/` → `/de` → `/de/` (two hops) in both checks
  (unit tests with mocked responses).
- Delivery matrix: a disabled CSP still present on the cached page → "still sent"; equal stale
  answers on the module page → red against the settings; a later foreign `<FilesMatch>` setting the
  same header → "conflict" or "differs".
- Metadata: owner, group, mode and inode unchanged after create, update and remove (real run);
  a short write (unit test with a failing writer) → old bytes back, reported.
- Lifecycle: module disabled while a block exists → removal on the next admin request and by the
  General Theme Options cron callback in a cron-only request; purge with a busy lock → state kept,
  retried; switch off with a read-only file → outdated notice.
- Permission: a `manage_options` user excluded by `SFX_THEME_ADMINS` sees no notice and cannot run
  Check now or Try again.
- Pause (AC-15): after a write rollback the admin reconcile and cron make no request and write
  nothing (real run), Check now measures and writes nothing; a busy lock, Check now and a theme-switch removal keep the pause;
  Try again and a settings change write again; saving another module's switch does not; a failed
  undo pauses with its own reason, and Try again then checks the site (healthy → current, failing →
  block out, paused); a failed check without a server error pauses as `check_failed`; a removal
  rollback pauses nothing; a failed put-back after a removal is reported, never "removed" (unit
  tests).
- Screenshots of the Security Header page (switch, status panel, outdated notice, snippet state)
  for the orchestrator.

## Left to the builder

Class split inside `inc/SecurityHeader/`, the state's exact shape, the UI layout within the existing
`sfx-card` style, test structure, and the German strings in `languages/`.
