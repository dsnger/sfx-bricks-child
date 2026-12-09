# Security headers with page cache — Plan

> **For agentic workers:** execute in this session, task by task, TDD; tasks use checkbox tracking.

Story: `docs/superpowers/stories/2026-12-08-security-headers-with-page-cache-story.md` (risk high,
security high, `battery+check+verification+abuse-path`, checkpoints `merge`).
Spec: `docs/superpowers/specs/2026-12-08-security-headers-with-page-cache-design.md` (Gate A cycle
shpc7k2m closed). Also settles the two `todos.md` rows of spec pass 5 (Tasks 1 and 5).
Plan Gate A: closed after pass 3 (clean) — cycle plhc4m7q; one pass beyond the lean cap of 2 authorised by the orchestrator
(msg_d0c41111cbb0, 2026-12-08), limited to the pass-2 repairs.

**Goal:** security headers reach pages a rewrite cache serves as files and static files on Apache,
through a verified, self-checking theme block in the root `.htaccess`; elsewhere a snippet; the
module page and Site Check measure delivery and report gaps red.

**Architecture:** four new root shared services (`SFX\Challenge`, `SFX\HtaccessBlock`,
`SFX\PageCache` and the pure classifier `SFX\HeaderDelivery`) carry everything two modules need,
so no module edge is added. Security Header gets a header-set builder shared by PHP and the block,
a serialiser, an origin prober and one `ServerSync` class that owns reconcile, removal and the
state. Site Check gets a server-side delivery part.

## Global constraints

- PHP 8.x as the theme already requires; no runtime dependency (invariant 5); classes under `inc/`
  with PSR-4 path case (invariant 1).
- Option keys: `sfx_security_header_htaccess` (switch, bool, default off), state
  `sfx_security_header_server_state`; throttle transient `sfx_security_header_reconcile_throttle`
  (5 min); cron hooks `sfx_security_header_reconcile_daily` and
  `sfx_general_options_htaccess_cleanup`.
- Marker name `SFX Security Headers`; marker lines `# BEGIN SFX Security Headers` /
  `# END SFX Security Headers`, matched as whole lines (trailing `\r` ignored).
- Every new string in the `sfxtheme` domain (invariant 4), German in `languages/de_DE.po`/`.mo`;
  `sfxtheme.pot` untouched (release regenerates it).
- Escape at output (invariant 3); every new admin action checks `manage_options`,
  `AccessControl::can_access_theme_settings()` and a nonce (invariant 2).
- Never a write or removal on multisite (D11); never a write in a frontend request.
- Nothing against conrizon.com or any live site.

## Review focus

1. A `.htaccess` with `\r\n`, no final newline, a BOM, or WP Fastest Cache's block at the top →
   bytes outside our block identical (Task 2 tests).
2. Two admin tabs saving within a second, or cron and admin at once → one writer, the other
   "busy", no lost foreign change (Task 2 concurrency test, Task 6 lock test).
3. A site behind a maintenance plugin or WAF answering 200 to everything → "not checked", never a
   verdict and never a write (Task 5 tests).
4. A site whose home redirects (`/` → `/de/`) → canonical URL followed within two hops of the same
   scheme, host and port; a scheme change (`http`→`https`), another port or another host →
   refused with the reason (Task 5 and Task 8 tests).
5. Module disabled with the block still present, then re-enabled before cron → block not removed
   by the stale cleanup (Task 7 test).

## Sources and impact boundary

Read: the spec, the story, `AGENTS.md`, `inc/SecurityHeader/*`, `inc/GeneralThemeOptions/Controller.php`,
`inc/DataPurge.php`, `inc/AccessControl.php`, `inc/SFXBricksChildTheme.php` (transient clearing),
`inc/SiteCheck/{Fetch,Observations,Evidence}.php`, `inc/SiteCheck/Checks/{HeaderChecks,OutsideChecks,AccountOutside}.php`,
the existing tests `tests/security-header-*-test.php`, `tests/data-purge-*-test.php`,
`tests/site-check-outside-checks-test.php`.
Library APIs: WordPress core functions (`get_home_path`, `wp_remote_get`, `wp_schedule_event`,
`admin_post_*`, `switch_theme`, `updated_option`/`added_option`, `shutdown`) as looked up in
Context7 `/websites/developer_wordpress_reference_functions` for the spec's Sources note (WordPress
6.9); Apache 2.4 `mod_headers`/`FilesMatch` via Context7 `/websites/httpd_apache_2_4`; nginx 1.28
`add_header` via Context7 `/websites/nginx_en`. PHP built-ins (`flock`, `ftruncate`) from php.net.
Impact: Security Header module, General Theme Options (removal path, purge notice in `AdminPage.php`), DataPurge, Site Check
(`Observations::challenge()` delegates; `Fetch::loopback()` gains an optional argument;
`HeaderChecks` gains a delivery part). Not touched: Bricks, `site-check.js`, ImportExport (switch
and state not exported, D12), `ThemeSettingsOverview`.

## Handover boundaries and long runs

- Unit 1 = Tasks 1–5 (root services and sync logic, unit-tested). Unit 2 = Tasks 6–9 (wiring, UI,
  Site Check, docs). Unit 3 = Task 10 (real run), Gate B, PR. Handover
  `.context/handover-header-cache.md`, written at each boundary with verified state, open
  obligations and the Deviations list; then this session stops and the orchestrator starts the next
  unit in a fresh session (CLAUDE.md §4).
- Long runs: none over 45 minutes. `./quality.sh` takes about 2 minutes. The real run (Task 10) is
  estimated at 40 minutes, once; each `curl` uses `--max-time 10`, each script a `trap` teardown.

## Actions outside the repository

Throwaway DDEV project `sfx-proof-headercache` (already approved) and a `php:8.2-apache` container
for mod_php, both deleted after Task 10 with the deletion confirmed in the report; screenshots
under the scratchpad, sent to the orchestrator before the merge. No human action needed.

## Tasks

### Task 1: Shared challenge detector

Files: create `inc/Challenge.php`; modify `inc/SiteCheck/Observations.php` (`challenge()` and
`CHALLENGE_BODY` move); test `tests/challenge-test.php`.
Produces: `SFX\Challenge::detected(array $headers, string $body): bool` — headers keyed in lower
case, scalar values; same rules as today's `Observations::challenge()`.
- [ ] Test: the five body patterns and both header signals → true; a plain 200 page, an empty body
  → false; `Observations::challenge()` returns the same for each case.
- [ ] Move the patterns; `Observations::challenge()` becomes a one-line delegate. Site Check test
  harnesses that `require` classes by path (e.g. `tests/site-check-outside-checks-test.php`) gain a
  `require` of `inc/Challenge.php`; their assertions stay unchanged and green.
- [ ] `./quality.sh` green; commit.

### Task 2: `SFX\HtaccessBlock` (AC-4, AC-14)

Files: create `inc/HtaccessBlock.php`; test `tests/htaccess-block-test.php` (temporary dirs only).
Produces:
- `HtaccessBlock::locked(callable $fn): mixed` — `flock(LOCK_EX|LOCK_NB)` on `inc/HtaccessBlock.php`
  opened read-only; returns `['ok' => false, 'reason' => 'busy']` when another process holds it,
  else `$fn()`. Re-entrant within one request (a static depth counter: a nested call runs `$fn()`
  directly and only the outermost call releases), so Check now can hold the lock across reconcile
  and check.
- `HtaccessBlock::fresh_option(string $name): mixed` — the stored value read straight from
  `$wpdb->options` (`SELECT option_value … WHERE option_name = %s`, then `maybe_unserialize`),
  `null` when the row is absent; throws `\RuntimeException` when the query fails (`$wpdb->last_error`
  non-empty after the read), so a failed read is never taken as "absent". Why: `get_option()` in WordPress 6.9 answers from `alloptions` /
  `notoptions` before the per-option cache (`wp-includes/option.php`, tag 6.9), so deleting one
  cache entry is not a fresh read. Used for every intent read inside the lock.
- `HtaccessBlock::read(string $path, string $marker): array` → `exists`, `bytes`, `markers`
  (`none|valid|damaged`), `damaged_lines` (list of int), `block` (the lines between the markers,
  or null), `eol` (`"\r\n"|"\n"`).
- `HtaccessBlock::put(string $path, string $marker, list<string> $lines): array` and
  `HtaccessBlock::remove(string $path, string $marker, bool $delete_if_empty): array` → `ok`,
  `reason` (`''|busy|markers_damaged|not_writable|short_write|multisite`), `before` (bytes),
  `created` (bool).
- `HtaccessBlock::remove_checked(string $path, string $marker, list<string> $urls, bool $delete_if_empty): array`
  — status-only check of D22 around `remove()`: before/after `wp_remote_get` with a random query,
  re-insert the previous block when every URL was 200 before and one is not after; result adds
  `checked` (bool) and `rolled_back` (bool).
- Test seam: `HtaccessBlock::$between_read_and_write` and `HtaccessBlock::$writer` (static
  `?callable`, null in production) — used only by tests.
Rules from the spec "Editing the file": new block prepended (after a leading BOM); replace in place; removal joins the
bytes before BEGIN and after the END line's break; block lines use the file's line ending; in-place
write with `c+`, file `flock`, identity re-check, at most 3 restarts; short write → old bytes
written back; `is_multisite()` → `multisite`, nothing touched.
- [ ] Tests: fixture with WordPress block, WP Fastest Cache block, hand lines, `\r\n`, no final
  newline, and a UTF-8 BOM: create, update, remove → bytes outside the block identical
  (byte compare of the outside parts); a new block lands at offset 0, or right after a leading
  UTF-8 BOM, which stays the file's first bytes (a BOM mid-file would make Apache read a broken
  directive); lone BEGIN, two ENDs, END before BEGIN →
  `markers_damaged` with the line numbers, file unchanged; `$between_read_and_write` appending a
  line → restart, the appended line survives; appending on every attempt → `busy` after 3;
  `$writer` writing half → `short_write`, file equals the old bytes; removal to zero bytes deletes
  the file only with `delete_if_empty`; inode, mode and owner unchanged after put (`stat`);
  `locked()` from a second process (`proc_open` of a tiny PHP script holding the lock) → `busy`;
  a nested `locked()` in the same process runs and the lock stays held until the outer call ends;
  `fresh_option()` (stubbed `$wpdb`) returns the row's value while a stubbed `get_option()` would
  answer an older cached one, `null` for a deleted row, and throws when the stubbed query fails;
  `remove_checked` with a stubbed `wp_remote_get`: 200/200 before, 500 after → block back,
  `rolled_back`; non-200 before → removed, `checked` false.
- [ ] Implement; `./quality.sh` green; commit.

### Task 3: `SFX\PageCache` and `SFX\HeaderDelivery`

Files: create `inc/PageCache.php`, `inc/HeaderDelivery.php`; tests `tests/page-cache-test.php`,
`tests/header-delivery-test.php`.
Produces:
- `PageCache::detect(): array{name: string, kind: 'files'|'server'|'php'|'none'}` from active plugins
  and `WP_CACHE` per the spec list.
- `HeaderDelivery::KNOWN` — the lower-case names of every header the Security Header module can
  send (fixed list, from `Controller::build_headers_array()`'s keys).
- **Response contract** (one shape for every producer): `status` int, `redirect` bool, `error`
  string, `body` string, `content_type` string, `challenge` bool, `headers_all` (lower-case name →
  list of values, each cut at 8 KB), `cut` (list of names whose value was cut). Producers:
  `Origin::fetch()` (Task 5) and `HeaderChecks::delivery_response()`, an adapter over the
  `Fetch::loopback()` result (Task 8). Both set `challenge` with `SFX\Challenge::detected()` over
  the scalar headers they hold.
- `HeaderDelivery::usable(array $resp, string $kind): string` — `''` when usable, else the reason
  (`error`, `status`, `redirect`, `empty`, `challenge`, `not_css`). 2xx without redirect, no error,
  not `challenge`; page: non-empty body; file: non-empty body and `content_type` containing `css`.
- `HeaderDelivery::catch_all(array $comparison): ?bool` — `null` when the comparison itself is
  unusable (error or challenge: no answer, as `OutsideChecks::loopback_comparison()` treats it),
  `false` when it was refused (3xx, or 4xx other than 401/429 — the rule of
  `Evidence::comparison_refused()`, restated because root services do not call modules), `true`
  only for a 2xx served page (the site answers anything: a page answer proves nothing), `null`
  for 401, 429, 5xx and anything else (inconclusive; the reason names the status).
- `HeaderDelivery::expected_from(array $reference): ?array` — for Site Check: `null` when the
  reference is not usable as a page; else name → value of the `KNOWN` headers it carries, with a
  cut value kept and listed in the reference's `cut`, so `classify()` marks only that header
  `not_checked: cut`.
- `HeaderDelivery::classify(array $expected, array $reference, array $page, array $file, array $comparison): array`
  → `cache` (`observed|not_observed|unknown`) and per `KNOWN` name and per resource (`page`,
  `file`) one of `ok|missing|differs|still_sent|conflict|not_checked`, with `reason` for
  `not_checked`. Order: comparison `null` or `true` → every page row `not_checked` (`no_comparison`
  / `soft_404`); a resource not usable → its rows `not_checked` with that reason; a value cut on
  either side → `not_checked: cut`; then the spec table. `cache`: `observed` only on positive
  evidence of a cache hit in the measured page answer — `CF-Cache-Status: HIT`, an `X-Cache`
  value starting with `HIT`, an `Age` greater than 0, or a known page-cache plugin's closing
  comment in the body (WP Fastest Cache's `<!-- WP Fastest Cache file was created`); `MISS`,
  `BYPASS`, `DYNAMIC`, `EXPIRED` and `Last-Modified` are not evidence (`Last-Modified` and a
  differing body only feed the cause text, spec "Requests"). Without positive evidence:
  `not_observed`, and page rows that would be green are reported `not_checked: cache_not_observed`
  (spec: "not green"); red rows stay red, because a header missing on the plain answer is missing
  for visitors whatever served it.
- [ ] Tests: the spec's delivery table row by row; a disabled CSP present → `still_sent`; two
  identical values → `conflict`; a maintenance page answering 200 to the comparison →
  `not_checked: soft_404` for page rows; a challenged 403 comparison, or a comparison answering 401, 429 or 500 → `not_checked:
  no_comparison` with the status;
  `style.css` answered 200 with an empty body or `text/html` → `not_checked` for file rows (todos
  row pass 5 #1); WAF challenge (body or header only) → `not_checked: challenge`; redirect →
  `not_checked`; reference timed out or challenged → `expected_from()` null; two CSP values of
  9 KB with equal first 8 KB → `not_checked: cut`, never `ok`; a 9 KB reference CSP with a
  complete reference X-Frame-Options missing on the static file → CSP `not_checked: cut`,
  X-Frame-Options `missing`; plain page identical to the
  reference with `CF-Cache-Status` `DYNAMIC`, `BYPASS` or `MISS` → `cache: not_observed`, no green
  page row; `CF-Cache-Status: HIT` and the WP Fastest Cache comment → `observed`.
- [ ] Implement; `./quality.sh` green; commit.

### Task 4: Header set and serialisation (AC-2, AC-7, AC-8, AC-10, AC-11)

Files: create `inc/SecurityHeader/HeaderSet.php`, `inc/SecurityHeader/ServerRules.php`; modify
`inc/SecurityHeader/Controller.php` (`build_headers_array()` takes its list from `HeaderSet`);
tests `tests/security-header-server-rules-test.php`; existing `tests/security-header-*-test.php`
gain a `require` of `inc/SecurityHeader/HeaderSet.php`, assertions unchanged and green.
Produces:
- `HeaderSet::visitor(): array<string,string>` — the headers PHP sends a visitor (no builder
  exception), original-case names → values. `Controller` applies the builder exception on top.
- `ServerRules::apache(array $headers): array{lines: list<string>, refused: array<string,string>}`
  — block lines without markers (comment line, `IfModule`, the `FilesMatch` of the spec verbatim,
  `Header unset` + `Header always set` per header); `refused` maps a header to the setting name;
  non-empty `refused` means "do not write".
- `ServerRules::nginx(array $headers): array{lines: list<string>, left_out: array<string,string>}`.
- `ServerRules::other_header_lines(string $outside_bytes): list<array{line: int, name: string, recognised: bool}>`.
- `ServerRules::hash(list<string> $lines): string` (sha256 of the joined lines).
- [ ] Tests (abuse path): `"`, `\`, `%{HOME}e` → escaped and literal; newline, non-ASCII, `${HOME}`,
  leading `expr=`, an 8,001-character line → refused with the setting name; non-digit HSTS max-age
  → refused; quoted-origin Permissions-Policy → written with `\"`; nginx leaves out `$`, `"`, `\`,
  non-ASCII, >4,000 bytes; `Header always set X-Frame-Options DENY` and
  `header unset content-security-policy` outside the block listed, `Header bogus` "not recognised";
  `HeaderSet::visitor()` equals today's `build_headers_array()` output for a non-builder request
  (golden comparison across the existing test option sets); builder test unchanged.
- [ ] Implement; `./quality.sh` green; commit.

### Task 5: Origin proof, canonical URL and `ServerSync` (AC-4, AC-5, AC-6, AC-9)

Files: create `inc/SecurityHeader/Origin.php`, `inc/SecurityHeader/ServerSync.php`; modify
`inc/SecurityHeader/Controller.php` (echo hook); tests `tests/security-header-origin-test.php`,
`tests/security-header-server-sync-test.php` (stubbed `wp_remote_get`, options, temp `.htaccess`).
Produces:
- `Origin::issue(): string` (16 chars, stored in the state's token list, at most 5 unexpired, 10 min),
  `Origin::echo_header(): void` (on `send_headers`: `X-SFX-Origin-Check` only when `$_GET['sfx-hc']`
  equals an unexpired token, compared with `hash_equals`), `Origin::canonical_url(): array{url: ?string, reason: string}`,
  `Origin::fetch(string $url): array` (the `HeaderDelivery` response contract; no cookies,
  `redirection` 0, `timeout` 10, `sslverify` per `https_local_ssl_verify`; header values from
  `wp_remote_retrieve_headers()` as lists, cut at 8 KB).
- `ServerSync::reconcile(string $trigger): array` — the state after the run; inside
  `HtaccessBlock::locked()`; intent = `enable_security_header` and switch, both read with
  `HtaccessBlock::fresh_option()`; create/update strictly per "Writing safely" 1–6, removal via
  `HtaccessBlock::remove_checked()`; refuses on multisite, non-Apache, unwritable, damaged markers,
  refused values, failed baseline; records a failure once (same reason → no new log/notice entry).
- `ServerSync::check(): array` — delivery check for the module page: canonical URL, token-proven PHP
  answer, plain page twice (warm, measure), plain `style.css`, a comparison URL
  `home_url('/sfx-security-header-missing-<random>')`, then `HeaderDelivery::classify()` with the
  expected set from `HeaderSet::visitor()` and the token-proven answer as reference. The write
  baseline uses the same usable and catch-all rules (a catch-all site refuses the write).
  `check()` and `reconcile()` both run inside `locked()`; the Check now action wraps them in one
  outer `locked()` (re-entrant).
- Before publishing, `reconcile()` stores the state `write_started` (time, block hash); the
  after-check's result replaces it. A state still `write_started` when read later (no lock held)
  is shown as "not checked — run Check now" with the manual undo text (D10).
- `ServerSync::state(): array`, `ServerSync::outdated(): ?string` (reason or null),
  `ServerSync::MARKER`, `ServerSync::STATE`.
- [ ] Tests: wrong, crafted (`<script>`, array) or expired `sfx-hc` → no header; baseline without
  the token header → nothing written, "cannot check the site safely"; after-write page 500 → block
  spliced back, file byte-identical to before; a foreign line appended to the file
  between publish and the failing after-check survives the rollback; after-write file headers partly missing →
  written, classified `missing`, no rollback; none arrived → text adds the mod_headers/LiteSpeed
  line; canonical URL `/`→`/de`→`/de/` followed, three hops or another host → refused; intent
  flipped off between start and lock → removal, not write; same failure twice → stored once;
  a test stopping the run after the write (stubbed after-check throws) → state stays
  `write_started`; maintenance page answering 200 everywhere → baseline refused (`soft_404`), nothing written;
  intent changed by another request whose `alloptions` was already loaded (stubbed `$wpdb` row
  differs from the cached `get_option()` value) → the row wins; a failed intent read →
  nothing written or removed, state records "intent unreadable", retry kept; a canonical-URL hop to
  `https` from `http`, or to another port → refused;
  `outdated()` non-null for: switch on and block missing, switch off and block present.
- [ ] Implement; `./quality.sh` green; commit. **Handover boundary (Unit 1).**

### Task 6: Settings, hooks and module page (AC-3, AC-6, AC-8, AC-9, AC-11)

Files: modify `inc/SecurityHeader/{Settings,Controller,AdminPage}.php`, `assets` CSS if needed;
tests `tests/security-header-hooks-test.php`, `tests/security-header-admin-page-test.php`.
Outcome: the switch registered and on the form (disabled with reason on multisite, nginx, unknown
server); reconcile on `shutdown` after `updated_option`/`added_option` of a module option; on
`admin_init` for `manage_options` users at most every 5 minutes; daily cron scheduled while the
switch is on or a block exists, cleared otherwise; `Origin::echo_header` on `send_headers`;
`switch_theme` one removal attempt; global admin notice from `ServerSync::outdated()` for
`manage_options` + `can_access_theme_settings()`; `admin-post.php` action
`sfx_security_header_check` (capability, access, nonce; runs reconcile and check under the lock;
redirect back); status panel per the spec (no request on load), snippet for nginx/unknown/multisite,
other-lines warning, "Purge your page cache and CDN" line; `Settings::delete_all_options()` gains
the switch only, not the state.
- [ ] Tests: notice hidden for a `manage_options` user excluded by `SFX_THEME_ADMINS`; check action
  refuses without nonce, without capability, without theme access; an authorised Check now on a
  drifted block rewrites it and checks it within one lock hold (not `busy`), while a second
  process holding the lock gets `busy`; a `write_started` state renders "not checked — run Check
  now" with the manual undo text; no reconcile in a frontend
  request; throttle honoured; panel output escaped (a value with `<script>` in the state shows
  escaped); disabled switch with reason on nginx.
- [ ] Implement; `./quality.sh` green; commit.

### Task 7: Removal from General Theme Options and purge (AC-12)

Files: modify `inc/GeneralThemeOptions/{Controller,AdminPage}.php`, `inc/DataPurge.php`; tests
`tests/general-theme-options-htaccess-cleanup-test.php`, extend `tests/data-purge-test.php`.
Outcome: while `enable_security_header` is off, in admin requests (not multisite) and while a block
with marker `SFX Security Headers` is in the file: `HtaccessBlock::remove_checked()`; daily
`sfx_general_options_htaccess_cleanup` scheduled while disabled and a block remains, callback
re-reads intent inside `HtaccessBlock::locked()` and unschedules itself when headers are wanted;
`DataPurge::run()` removes first, keeps state and cron when it fails or is busy, reports the
failure in new result fields `htaccess_busy` and `htaccess_failed` (with the reason); option lists
gain the switch (and the state, deleted only after a successful removal); the throttle transient
`sfx_security_header_reconcile_throttle` is deleted with `delete_transient()` on a successful purge.
`GeneralThemeOptions\AdminPage::handle_purge()` carries both fields in the redirect and the notice
names them ("the theme's .htaccess block could not be removed: <reason>; delete these lines by
hand: …", "the .htaccess was being changed at that moment; run the purge again") instead of the
Site Check busy text. While the module is disabled and a block remains, the General Theme Options
Controller (always loaded) shows the removal notice with the reason and the lines to delete, to
users with `manage_options` and `can_access_theme_settings()` — the Security Header Controller does
not load then. Uses the marker string and option names, not SecurityHeader classes (no new edge).
- [ ] Tests: disabled with block → removed on the admin request; cron-only request with module
  disabled → removed; re-enabled before cron → nothing removed, event unscheduled; failed intent
  read in the cleanup callback → nothing removed, event kept; purge with a
  held lock → `htaccess_busy` reported in the redirect and the notice text, state and cron kept;
  removal failing on a read-only file during disable → General Theme Options notice with reason and
  lines, only for permitted users; purge with read-only file → `htaccess_failed` notice, not the
  Site Check text; throttle transient deleted, a foreign `sfx_other` transient kept; multisite →
  nothing touched, notice lines.
- [ ] Implement; `./quality.sh` green; commit.

### Task 8: Site Check delivery part (AC-9)

Files: modify `inc/SiteCheck/Fetch.php` (`loopback(..., array $keep_headers = [])` adds
`headers_all`, each value cut at 8 KB, and `headers_cut`), `inc/SiteCheck/Checks/HeaderChecks.php`; tests extend
`tests/site-check-outside-checks-test.php` or new `tests/site-check-header-delivery-test.php`.
Outcome: a server-side delivery part for `security_headers` beside the unchanged browser part:
canonical URL by the same two-hop rule, each hop through `Fetch::allowed_url()`; cache-busted page,
plain page twice, plain `style.css`, and the run's comparison URL (`OutsideChecks::comparison_url()`),
all inside one `Fetch::BUDGET`; each answer turned into the response contract by
`HeaderChecks::delivery_response()`; `HeaderDelivery::expected_from()` on the cache-busted answer
(null → every delivery row unknown with the reason) and `HeaderDelivery::classify()`; the test
harness gains `require`s of the new root classes; findings red per row with the cause text and the remedy naming
the switch unconditionally; page cache from `PageCache::detect()` named.
- [ ] Tests: `headers_all` keeps two identical values as two entries and existing scalar headers
  unchanged; a 9 KB value is cut and listed in `headers_cut`; a valid `text/css` answer through
  `delivery_response()` is usable and a header-only challenge is detected; cache-busted answer
  timed out → delivery unknown, no `still_sent`; scheme or port change in the home redirect →
  "not checked" reason; challenge and soft-404 → unknown; missing on cached page → red with the cause text;
  budget exhausted → unknown; off-host redirect → "not checked" reason.
- [ ] Implement; `./quality.sh` green; commit.

### Task 9: Docs

Files: `AGENTS.md` § Architecture (root shared services list gains `inc/Challenge.php`,
`inc/HtaccessBlock.php`, `inc/PageCache.php`, `inc/HeaderDelivery.php`; one sentence that
General Theme Options and DataPurge remove the block through `HtaccessBlock` by marker name);
`README.md` module line; `CHANGELOG.md` `[Unreleased]`; `languages/de_DE.po`/`.mo`; living-docs build
record (in the PR body and handover); `todos.md` pass-5 rows ticked.
- [ ] `sh scripts/check-doc-links.sh` and `./quality.sh` green; commit. **Handover boundary (Unit 2).**

### Task 10: Real run (AC-13 and the UI criteria)

On `sfx-proof-headercache` (theme refreshed from the branch), from a scratchpad script with `set -eu`
and a `trap` teardown, requests inside the container straight to Apache over TLS (`--resolve`):
- Counterfactual on `main`'s theme: cached page and static file lack the headers; via the router
  the cached page lacks them too.
- Branch, switch on: cached page and `style.css` and an image carry each header once with the
  module's values; PHP page, 301, 404, `/wp-login.php`, `/wp-json/` unchanged against `main`; a CSP
  change reaches the cached page; "via php" reported red with the cause text on the module page
  and in Site Check; AC-14 byte compare of `.htaccess` around create, update, remove; inode, owner,
  mode unchanged; deleting the block by hand and saving WP Fastest Cache settings → restored at the
  next reconcile; switch off → block gone, other bytes identical; module disabled → block gone.
- Rollback live: a test-only mu-plugin filter adds an invalid directive to the block; switch on →
  Apache answers 500 after the write, the theme splices its block out, the site answers 200 again,
  bytes outside the block identical (before / failure / recovery responses recorded).
- mod_php container: the generated block gives one header on files and leaves PHP responses alone.
- Browser (Chrome) on the throwaway site: screenshots of the switch, the status panel after Check
  now, the outdated notice (read-only `.htaccess`), the nginx/unknown snippet state (forced by a
  test-only filter in a mu-plugin on the throwaway site), the Site Check delivery rows.
Evidence: `docs/superpowers/evidence/2026-12-08-security-headers-with-page-cache-real-run.md`;
screenshots under the scratchpad, sent to the orchestrator. Then delete the DDEV project and the
container, and record the deletion.

## Plan decisions (not settled by the spec)

- P1 The delivery classifier is a root service (`SFX\HeaderDelivery`) instead of one per module, so
  the module page and Site Check grade by one table without a module edge (D15).
- P2 Usable-evidence rules for every surface (spec pass 5 #1): page needs a refused comparison
  (soft-404 rule restated from `Evidence::comparison_refused()`), `style.css` needs a non-empty body
  with a CSS content type; the baseline before a write uses the same rules.
- P3 Challenge detection moves to `SFX\Challenge`; Site Check delegates, behaviour unchanged (spec
  pass 5 #2, orchestrator msg_693cd647028e).
- P4 A leading UTF-8 BOM stays first; a new block goes right after it.
- P5 Intent inside the lock is read from the database row (`fresh_option()`), not `get_option()`.
- P6 The lock is re-entrant within one request so Check now holds it across reconcile and check.
- P7 "Cache not observed" is decided by `HeaderDelivery::classify()` from cache signs in the plain
  page answer against the reference.
- P8 Disabled-module and purge failures are shown by General Theme Options, which is always loaded.

## Decision space left to the implementer

Internal helpers and private method split inside each class; the exact state array shape; panel
markup within `sfx-card`; German wording within the spec's sentences; test file split.
