# Private-repo updater Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** The theme updater reads a GitHub token from a settings form, downloads releases of the then-private `dsnger/sfx-bricks-child` through the API asset URL without leaking the token, and tells administrators when GitHub rejects the check — on single sites and multisite networks.

**Architecture:** Extend `inc/GitHubThemeUpdater.php` (spec Approach A). Two small new classes next to it carry the parts that need their own tests: `SFX\UpdaterStatus` (credential-safe failure and rejection records, notice decision) and `SFX\UpdaterToken` (storage, revision, capability, form handling). The updater keeps version detection, transient handling and its admin page.

**Tech Stack:** PHP 8.0+, WordPress ≥ 6.1 (HTTP API, network option API, `upgrader_pre_download`), GitHub REST `2022-11-28`. Tests: plain PHP files with stubbed WordPress functions, run by `./quality.sh`.

**Spec:** `docs/superpowers/specs/2026-12-05-private-repo-updater-design.md` (Gate A closed, cycle slva0k78f3). **Story:** `docs/superpowers/stories/2026-12-05-private-repo-updater-story.md` (AC-1 … AC-11). Base: `main` at f5d9a5f (v0.42.1).

**Gate A:** runs — risk high · closed 2026-12-05, cycle pl4n7q2rk9 (3 passes, one authorised by Daniel; pass-3 fixes closed by his decision)

## Global Constraints

- Token option `sfx_github_updater_token` = `['token' => string, 'revision' => string]`, `revision` 16 random hex characters, new on every save. Network option API (`get_site_option` / `update_site_option` / `delete_site_option`) for every updater record below.
- Records (deviation from the spec's single error record, see Deviations): `sfx_github_updater_last_error` = last failure `{code, category, revision, time}`; `sfx_github_updater_rejection` = blocking rejection `{code, category, revision, time}`. Only blocking failures write the rejection option; transient failures never write or delete it. A rejection of another revision is hidden, not deleted; it is replaced by the next blocking failure and removed by `clear()` (success or confirmed save/delete).
- Token format `^[A-Za-z0-9_]{20,255}$` after trimming.
- Capability: `manage_network_options` on multisite, `manage_options` on a single site; every save/delete also needs a nonce (invariant 2).
- The token appears in no output, log, record, transient, query argument or `WP_Error` message (AC-4).
- Requests carrying the token: only `GET https://api.github.com/repos/<owner>/<repo>/releases/latest` and `GET https://api.github.com/repos/<owner>/<repo>/releases/assets/<digits>`, where `<owner>/<repo>` comes from `$github_url` (production `dsnger/sfx-bricks-child`); both `redirection => 0`, `Authorization: Bearer <token>`, `X-GitHub-Api-Version: 2022-11-28` (AC-9).
- `SFX_GITHUB_TOKEN`'s value is never read; only `defined('SFX_GITHUB_TOKEN')` decides the migration hint (spec D8, AC-2).
- Error categories exactly: `auth`, `not_found`, `forbidden`, `rate_limited`, `unexpected`, `invalid_response`, `transport`. Blocking: `auth`, `not_found`, `forbidden`.
- New strings in text domain `sfxtheme` (invariant 4); escape at output (invariant 3); no runtime dependency (invariant 5); `style.css` version untouched (invariant 6); work ends as a PR (invariant 7).
- No change to `bin/release.sh`, `bin/test-instance.sh`, modules under `inc/<Module>/` except the purge confirmation text in `inc/GeneralThemeOptions/AdminPage.php` (Task 5), or the feature registry.

## Review Focus

1. **A stored rejection from an older token revision** (todos row item 1): never shown for the current revision, replaced by the next blocking failure, removed by the next success or confirmed save/delete → Task 1 `stale_rejection_hidden`.
2. **The page loaded right after a save** tests the new token → Task 3 `connection_test_uses_saved_token`.
3. **A defined but empty `SFX_GITHUB_TOKEN`** still gets the migration hint and never breaks → Task 4 `constant_hint_on_defined`.
4. **A ZIP asset named `.ZIP`** → accepted case-insensitively → Task 3 `zip_asset_name_case_insensitive`.
5. **A multisite subsite on another theme while the main site runs the child theme**: subsite admins see neither form nor notice; network admin sees the notice → Task 4 multisite tests, rehearsal step 5.

---

### Task 1: `SFX\UpdaterStatus` — failure and rejection records

**Files:**
- Create: `inc/UpdaterStatus.php`
- Test: `tests/updater-status-test.php`

**Interfaces:**
- Produces:
  - `UpdaterStatus::FAILURE_OPTION = 'sfx_github_updater_last_error'`, `UpdaterStatus::REJECTION_OPTION = 'sfx_github_updater_rejection'`.
  - `UpdaterStatus::classify(int $code, array $headers, string $body): string` — 401 `auth`; 404 `not_found`; 429 `rate_limited` unconditionally; 403 `rate_limited` when header `x-ratelimit-remaining` is `'0'` or the decoded body's `message` contains `rate limit` (case-insensitive), else `forbidden`; every other code `unexpected`. `transport` and `invalid_response` are passed in by callers.
  - `UpdaterStatus::record(string $category, int $code, string $revision): void` — writes the failure option; a blocking category also writes (overwrites) the rejection option; a non-blocking category never writes or deletes the rejection option. An old-format failure value (`code`/`message`/`time`) is overwritten.
  - `UpdaterStatus::clear(): void` — deletes both options.
  - `UpdaterStatus::blocking_rejection(string $current_revision): ?array` — the rejection only if its revision equals `$current_revision`.
  - `UpdaterStatus::last_failure(): ?array` — `null` for an old-format value.
  - `UpdaterStatus::message(string $category): string` — translated text per category.
  - `UpdaterStatus::log(string $category, int $code): void` — one `error_log` line `SFX theme updater: HTTP <code>, <category>`.

- [ ] **Step 1: Write the failing test** `tests/updater-status-test.php`:
  - `classify_cases`: (401)→auth; (404)→not_found; (429, no headers, empty body)→rate_limited; (403, `x-ratelimit-remaining: 0`)→rate_limited; (403, body `{"message":"API rate limit exceeded"}`)→rate_limited; (403, `{"message":"Resource not accessible"}`)→forbidden; (302)→unexpected; (500)→unexpected.
  - `rejection_survives_transient_failure`: record auth (rev A), transport (A), rate_limited (A) → rejection option still auth/A; failure option rate_limited.
  - `concurrent_transient_writer_cannot_erase_rejection`: writer 1 records auth (A); writer 2, holding the snapshot from before writer 1, records transport (A) → rejection option still auth (transient writers never write it).
  - `stale_rejection_hidden`: rejection auth (A) stored; record transport (B) three times → `blocking_rejection('B')` null each time; then record not_found (B) → rejection option holds not_found/B; then `clear()` → gone.
  - `transient_writer_never_deletes_rejection`: writer 1 holds a snapshot with rejection auth (A); writer 2 stores rejection auth (B); writer 1 then records transport (B) → rejection option still auth/B.
  - `clear_removes_both`; `old_format_ignored` (no warning; `last_failure()` null; next `record()` overwrites).
  - `no_secret_in_record_or_log`: `classify()` and `record()` with bodies holding the test token, its URL-encoded form and the token inside JSON → neither option nor captured `error_log` lines contain any 8-character substring of the token's secret part.
- [ ] **Step 2: Run** `php tests/updater-status-test.php` → FAIL (class missing).
- [ ] **Step 3: Implement** `inc/UpdaterStatus.php`.
- [ ] **Step 4: Run** → no `FAIL` line, exit 0.
- [ ] **Step 5: Commit** `feat(updater): credential-safe status records`.

### Task 2: `SFX\UpdaterToken` — storage, revision, form handling

**Files:**
- Create: `inc/UpdaterToken.php`
- Test: `tests/updater-token-test.php`

**Interfaces:**
- Consumes: `UpdaterStatus::clear()`.
- Produces:
  - `UpdaterToken::OPTION = 'sfx_github_updater_token'`
  - `UpdaterToken::get(): string` — token or `''`, normal read.
  - `UpdaterToken::revision(): string` — current revision or `'none'`, normal read.
  - `UpdaterToken::revision_fresh(): ?string` — authoritative read straight from the database with `$wpdb` (single site: `$wpdb->options` by `option_name`; multisite: `$wpdb->sitemeta` by `meta_key` and `site_id = get_current_network_id()`), `maybe_unserialize`, no cache — this sidesteps the value cache and both `notoptions` caches (WordPress 6.1 `option.php`: `get_network_option` checks `"$network_id:notoptions"` in group `site-options`; `get_option` checks `notoptions` in `options`). Returns the revision, `'none'` for an authoritatively absent row, or `null` when the query failed (`$wpdb->last_error` non-empty after the query — WordPress 6.1 `class-wpdb.php`: `get_var` returns null for both cases). Callers treat `null` as "state unknown": no success, no status change, no release published.
  - `UpdaterToken::capability(): string`
  - `UpdaterToken::is_valid_format(string $token): bool`
  - `UpdaterToken::handle_post(): void` — on `admin_init`; ignores requests without its action field; otherwise checks capability and nonce, applies save or delete, wraps every token-bearing write (`update_site_option`, `add_site_option`) in `$prev = $wpdb->suppress_errors(true)` … `finally { $wpdb->suppress_errors($prev); }` (WordPress 6.1 `class-wpdb.php:1590` returns from `print_error()` before its `error_log()` at :1602 when errors are suppressed, so a failing query with the serialized token is neither logged nor shown), reads back the same direct way as `revision_fresh()`, then `wp_safe_redirect()` to the updater page with `sfx_token_result=<saved|deleted|unchanged|empty|invalid|denied|failed>` and exits. Nothing else is stored for the message.
  - `UpdaterToken::nonce_action(): string = 'sfx_github_updater_token'`; fields `sfx_github_updater_token_input`, `sfx_github_updater_token_delete`, action field `sfx_github_updater_token_action`.

- [ ] **Step 1: Write the failing test** `tests/updater-token-test.php`, with **separate** stubbed stores: a "database" array the `$wpdb` stub reads, and a cache that `get_site_option` reads first (including a `notoptions` entry); `update_site_option`/`delete_site_option` stubs write the database and update the cache like core. `wp_safe_redirect` stub records the URL and throws to stop. Assertions:
  - `save_valid_token`: `github_pat_` + 40 chars, cap and nonce ok → redirect with `saved`; database holds the token and a 16-hex revision.
  - `replace_changes_revision`; `save_same_token_unchanged` (revision kept).
  - `delete_then_save_new_revision`: delete → `revision_fresh()` `'none'`; save → revision differs from both earlier ones.
  - `failed_write_does_not_leak`: the `$wpdb` stub behaves like core's `print_error()` (logs the failing query unless `suppress_errors` is on, echoes it when `show_errors` is on); a failed first save and a failed replacement, on both storage layouts, with `show_errors` on → result `failed`, captured `error_log` and output hold no secret substring, and `suppress_errors` is back to its previous value afterwards (also when the write throws).
  - `failed_read_back_is_failure`: the `$wpdb` stub sets `last_error` on the read-back after a delete (row actually still present) → result `failed`, no clear; `revision_fresh()` returns `null` on both storage layouts.
  - `fresh_read_ignores_primed_caches`: cache primed with "not set" (`notoptions`) and, separately, with an old value; database changed by "another request" (save, replace, delete, delete+recreate) → `revision_fresh()` returns the database state each time.
  - `empty_input_no_change`, `invalid_input_rejected` (`abc`, `ghp_` + 10 chars, 256 chars, an inner space) → `empty` / `invalid`; database untouched; the redirect URL does not contain the input.
  - `denied_without_capability`, `denied_without_nonce`, `denied_with_foreign_nonce` → `denied`.
  - `multisite_needs_network_cap`: multisite, `manage_options` only → `denied`; `manage_network_options` → `saved`.
  - `failed_write_reported`, `failed_delete_reported` → `failed`; `UpdaterStatus::clear()` not called.
  - `clear_on_confirmed_change`: after `saved` and `deleted`, the `update_themes` site transient is deleted and both status options are gone.
- [ ] **Step 2: Run** `php tests/updater-token-test.php` → FAIL.
- [ ] **Step 3: Implement** `inc/UpdaterToken.php`.
- [ ] **Step 4: Run** → no `FAIL`, exit 0.
- [ ] **Step 5: Commit** `feat(updater): token storage and form handling`.

### Task 3: Updater — token source, release check, package choice, download

**Files:**
- Modify: `inc/GitHubThemeUpdater.php` (constructor :25–59, `debug_log` :120–148, `get_repository_info` :167–239, `check_version_change` :289–299, `modify_transient` :509–563, `download_package` + `is_own_package` :565–609, `theme_popup` :611–664)
- Modify: `tests/github-updater-token-scope-test.php` (sets the removed `authorize_token` property; move its hostile-URL table onto `is_own_asset_url()`)
- Create: `tests/support/updater-http-stub.php` — a faithful HTTP adapter for the tests: `wp_remote_get`, `wp_safe_remote_get` and `download_url` stubs that build the argument array, run every registered `http_request_args` filter on it (as `WP_Http::request` does), record the **effective** URL and arguments of every request, and return canned responses.
- Test: `tests/github-updater-private-download-test.php`

**Interfaces:**
- Consumes: Task 1 and Task 2 APIs.
- Produces (called by Task 4):
  - `fetch_release(): ?object` — validated release or `null`; replaces `get_repository_info()` everywhere.
  - `package_for(object $release): string` — `''` when no usable package.
  - `is_own_asset_url(string $url): bool` — scheme `https`, exact host `api.github.com`, path `/repos/<owner>/<repo>/releases/assets/<digits>` with `<owner>/<repo>` from `$github_url` (case-insensitive); today's dot-segment guard kept.
  - `download_package($reply, $package, $upgrader, $hook_extra = [])` on `upgrader_pre_download`, accepted args 4.
- Removed: property `authorize_token`, the `SFX_GITHUB_TOKEN` read, the `http_request_args` closure, `is_own_package`, the `ghp_` → `token` switch.

- [ ] **Step 1: Write the failing test** `tests/github-updater-private-download-test.php` on the HTTP adapter:
  - `latest_sends_bearer_no_redirect`: token stored → effective request to `…/releases/latest` has `Authorization: Bearer …`, `X-GitHub-Api-Version: 2022-11-28`, `redirection` 0. No token → no `Authorization`.
  - `latest_redirect_is_failure`: 302 with `Location` to another repository / a foreign host → `fetch_release()` null, failure `unexpected`, exactly one request.
  - `release_validation`: 200 with `{}`, `[]`, `not json`, `{"tag_name":"latest"}`, valid tag without assets and without `zipball_url`, an asset whose `name` is an array → null, failure `invalid_response`, zero PHP warnings (custom error handler counts them); valid tag without `published_at`/`body` → object with `''` defaults.
  - `success_clears_status`: stored rejection and failure, then a valid 200 → both gone.
  - `stale_revision_discards`: the adapter's response callback saves a different token into the "database" during the request → `fetch_release()` null, no record written; same with a 401 response; and with the final `revision_fresh()` returning `null` (query error) → null, no record, no package.
  - `package_choice`: token + asset → asset API `url`; no token + asset → `browser_download_url`; no asset → `zipball_url`; `zip_asset_name_case_insensitive` (`SFX.ZIP`).
  - `download_two_step`: own asset URL + token → step 1 effective args: Bearer, `Accept: application/octet-stream`, `redirection` 0; 302 → step 2 `download_url(<location>)` whose effective request (after filters) carries **no** `Authorization`; returns the temp path. 200 body → temp file with that body. Missing Location, empty body, 404, a `WP_Error` from step 1 or step 2 → `WP_Error` with the updater's own message.
  - `download_untouched_cases`: `$reply` = `'/tmp/x.zip'` passed through; other repository, `api.github.com.evil.example`, `http://api.github.com/…`, encoded dot segment, `/releases/assets/12a`, a `zipball_url` → `$reply` returned, no request.
  - `rehearsal_repo_override`: `$github_url` set to `https://github.com/dsnger/sfx-updater-rehearsal` → its asset URLs are own, `dsnger/sfx-bricks-child` asset URLs are not.
  - `own_asset_without_token` → `WP_Error`, no request.
  - `constant_ignored`: `SFX_GITHUB_TOKEN` defined, option empty → no `Authorization`.
  - `connection_test_uses_saved_token`: construct the updater, then save a token, then `fetch_release()` → header carries the new token.
  - `reflected_secret_paths`: debug on; a 401 body and a transport `WP_Error` message holding the token, through `fetch_release()` and through both download steps → captured `error_log`, the debug-log option, both status options and every returned `WP_Error` message hold no 8-char secret substring.
  - `legacy_debug_log_cleared`: `github_theme_updater_debug` entries stored before the update are deleted on the first version-change check, so old raw bodies are never rendered.
- [ ] **Step 2: Run** `php tests/github-updater-private-download-test.php` → FAIL.
- [ ] **Step 3: Implement** in `inc/GitHubThemeUpdater.php`. The two-step download follows `sfx-feedback/includes/class-sfx-feedback-updater.php:47–108`, except that every error is re-wrapped in the updater's own `WP_Error` (code + local message, never the inner message). Debug log: drop lines that print a response body or `print_r` of a response (:202, :224, :232–233); keep URL lines. Raw `error_log` calls become `UpdaterStatus::log()`. `check_version_change` also deletes `github_theme_updater_debug` on a version change.
- [ ] **Step 4: Rewrite** `tests/github-updater-token-scope-test.php` onto `is_own_asset_url()` (same hostile table, asset paths); run it and the new test → no `FAIL`.
- [ ] **Step 5: Run** `./quality.sh` → exit 0.
- [ ] **Step 6: Commit** `feat(updater): private asset download without token leakage`.

### Task 4: Admin page, notice, multisite routing, strings

**Files:**
- Modify: `inc/GitHubThemeUpdater.php` (`initialize` :241–261, `add_debug_menu` :304–317, `debug_page` :322–482, `update_admin_notice` :487–507)
- Modify: `tests/github-updater-admin-checks-test.php`
- Modify: `languages/sfxtheme.pot`, `languages/de_DE.po`, `languages/de_DE.mo` (regenerate with the commands this repo already uses — `bin/release.sh`'s `.pot` step and the commit that last changed `de_DE.mo`; never hand-edit `.mo`)
- Test: `tests/github-updater-page-test.php`

**Interfaces:**
- Consumes: Task 2 `handle_post()` (hooked on `admin_init`), `capability()`, `get()`, `revision()`; Task 1 `blocking_rejection()`, `last_failure()`, `message()`; Task 3 `fetch_release()`.
- Produces: page slug stays `theme-updater-debug` (`functions.php:96` keeps working); `rejection_notice(): void` on `admin_notices` and `network_admin_notices`.

- [ ] **Step 1: Write the failing test** `tests/github-updater-page-test.php` (page HTML via output buffering; read `DESIGN.md` before choosing labels):
  - `page_never_contains_token`: token stored, `SFX_GITHUB_TOKEN` defined with a different token → no secret substring of either in the HTML; input `type="password"`, `value=""`, `autocomplete="off"`; status msgid "Token gespeichert" (translation stub returns msgid).
  - `delete_shown_only_when_stored`.
  - `constant_hint_on_defined`: constant `''` → hint shown; non-empty → hint shown, value absent; not defined → no hint.
  - `no_wpconfig_instructions`: no `define('SFX_GITHUB_TOKEN'` in the HTML.
  - `result_message_from_query_arg`: each `sfx_token_result` value renders its message; an unknown value renders nothing.
  - `notice_cases`: rejection auth/not_found/forbidden of the current revision → notice linking to the updater page; only a failure (rate_limited/transport/unexpected/invalid_response) → none; rejection of another revision → none; user without `capability()` → none; multisite → also on `network_admin_notices`, link to the main site's admin URL.
  - `subsite_note`: multisite, current blog ≠ main site, main site's stylesheet ≠ this theme's → the "theme not active on the main site" note.
  - `page_reports_category_message`: failure `invalid_response` → its message, not "Successfully connected".
- [ ] **Step 2: Run** → FAIL.
- [ ] **Step 3: Implement** page and notice. The connection test on page load calls `fetch_release()` (after `handle_post()` ran on `admin_init`). On multisite the menu item is added only for users with `capability()`.
- [ ] **Step 4: Update** `tests/github-updater-admin-checks-test.php`; run all updater tests → no `FAIL`.
- [ ] **Step 5: Strings** — `sfxtheme` domain; regenerate `.pot`; German in `de_DE.po`; compile `.mo`.
- [ ] **Step 6: Run** `./quality.sh` → exit 0.
- [ ] **Step 7: Commit** `feat(updater): token form, rejection notice, multisite routing`.

### Task 5: Purge rules and confirmation text

**Files:**
- Modify: `inc/DataPurge.php` (option list :110–130, `run()` :368–398, the class doc on scope)
- Modify: `inc/GeneralThemeOptions/AdminPage.php` (:474–480 confirmation text)
- Modify: `languages/*` as in Task 4
- Test: the existing purge test (`grep -l DataPurge tests/*-test.php`) or `tests/updater-purge-test.php`

**Interfaces:**
- Consumes: `UpdaterToken::OPTION`, `UpdaterStatus::FAILURE_OPTION`, `UpdaterStatus::REJECTION_OPTION`.
- Produces: `DataPurge::run()` — the per-site list keeps `sfx_github_updater_last_error` (removes legacy per-site rows on multisite; the same row on a single site); deletion of the three updater records through `delete_site_option` runs on a single site always, on multisite only when `is_main_site()` and `current_user_can('manage_network_options')`. `DataPurge::deletes_network_updater_token(): bool` exposes that condition for the confirmation text.

- [ ] **Step 1: Write the failing test**: `purge_single_site_deletes_all_records`; `purge_subsite_keeps_network_records_and_removes_local_legacy_row`; `purge_main_site_without_network_cap_keeps_them`; `purge_main_site_super_admin_deletes_them`; `token_not_exported` (the ImportExport catalogue holds none of the three names); `confirmation_warns_network_wide` — the confirmation rendered on the main site for a super admin on multisite contains the msgid saying the update token for all sites of the network is deleted; on a subsite and on a single site it does not; the existing `sfx_` prefix test still passes.
- [ ] **Step 2: Run** → FAIL.
- [ ] **Step 3: Implement**; German translation of the new confirmation string.
- [ ] **Step 4: Run** `./quality.sh` → exit 0.
- [ ] **Step 5: Commit** `feat(updater): purge rules for the network token`.

### Task 6: Counterfactual check, docs, build record

**Files:**
- Modify: `README.md` (:94 token instructions → form, fine-grained token, `Contents: read`)
- Modify: `CHANGELOG.md` (`## [Unreleased]`: the change, "SFX_GITHUB_TOKEN wird nicht mehr gelesen", the spec's rollout checklist — AC-11)
- Modify: `todos.md` (story row under `## Now`; tick the "Gate A open Minors" row with where each item landed)
- Create: `docs/superpowers/evidence/2026-12-05-private-repo-updater-counterfactual.md`
- The build record `.claude/living-docs.md` requires (read its "In every change" section).

- [ ] **Step 1: Counterfactual in an isolated copy** — a scratch script (scratchpad, not committed) that first declares one `trap` teardown, then creates `git worktree add --detach <scratch>/cf HEAD`, with a fatal guard on every `cd` and on the copy's path. For each break it edits the copy, runs the named test there with `php`, records whether it FAILs, and resets the copy (`git -C <copy> checkout -- .`). The real working tree is never edited. Breaks: token echoed in the page (`page_never_contains_token`); nonce check skipped (`denied_without_nonce`); an `http_request_args` filter adding `Authorization` for the CDN host (`download_two_step`); host check loosened to `str_contains('api.github.com')` (`download_untouched_cases`); `redirection` 0 removed on `releases/latest` (`latest_sends_bearer_no_redirect`); inner `WP_Error` message passed through (`reflected_secret_paths`); a transient failure writing the rejection (`concurrent_transient_writer_cannot_erase_rejection`); a transient failure deleting a rejection of another revision (`transient_writer_never_deletes_rejection`); a query error read as "absent" (`failed_read_back_is_failure`); the `suppress_errors` wrapper removed (`failed_write_does_not_leak`); a subsite purge deleting the network token (Task 5). Every break must FAIL; a break that passes is a test gap fixed before continuing. Teardown runs `git worktree remove --force` and `git worktree prune`; a teardown failure is reported.
- [ ] **Step 2: Docs** — README, CHANGELOG, living-docs build record, todos.
- [ ] **Step 3: Run** `./quality.sh` → exit 0.
- [ ] **Step 4: Commit** `docs(updater): README, changelog, counterfactual evidence`.

**Handover boundary (unit 1 ends here).** Rewrite `.context/handover-private-repo-updater.md` as the unit-1 handover, add open follow-ups to `todos.md`, stop. Unit 2 starts in a fresh session.

### Task 7 (unit 2): Live rehearsal on disposable DDEV sites

**Files:**
- Create: `docs/superpowers/evidence/2026-12-05-private-repo-updater-rehearsal.md`
- Rehearsal scripts live in the session scratchpad and are not committed. They still follow AGENTS.md's harness rule: one `trap` teardown declared before the first fixture, fatal guards on every directory change and site-path check.

**Prerequisites:** H1–H3.

- [ ] **Step 1: Disposable sites.** Create two new DDEV projects in the scratchpad: a single site and a subdirectory multisite (main site + two subsites), WordPress at the version the existing local test site runs, the Bricks parent theme copied from that site (`SFX_TEST_SITE`; local only). The teardown declared first runs `ddev delete -Oy` for both and removes the scratch folders on any exit. The existing test site and `bin/test-instance.sh` are not used.
- [ ] **Step 2: Artifacts.** Build R0 (`main` f5d9a5f, `Version: 0.42.90`), R1 (branch head, `0.42.91`), R2 (branch head, `0.42.92`) from the `SHIPPED` list in `bin/plugin.conf`, each with `$github_url` set to the test repository in the built copy only. Record per ZIP: source SHA, sha256, version line, URL line. Install R0 by unzipping into each site's `wp-content/themes/sfx-bricks-child` and activating it with `ddev wp`; verify the installed `style.css` version and URL line before the first update.
- [ ] **Step 3: Public phase, both sites** — spec Verification steps 1–3 on the single site; on the multisite, as super admin from network admin, update R0 → R1 while the repository is public and verify the installed version and URL line on the main site and on the subsite using the child theme; set the second subsite to another theme. Record per step: installed version, repository URL in the debug log, notice state, and `grep -c` of each 8-char secret substring in `debug.log` (counts only, never matches).
- [ ] **Step 3b: Private phase, single site** — spec Verification steps 4–6 (repository made private at step 4).
- [ ] **Step 4: Real-app security checks (AC-4, AC-5)** on the single site and the multisite main site (both on R1), by browser or `curl` with the site's cookies: after save, replace and delete, the page source holds no secret substring and the field is empty; a POST without nonce, with a foreign nonce, and as an editor (single site) / as a subsite admin without `manage_network_options` (multisite) is refused and changes nothing. Purge confirmation (browser): on the multisite main site as super admin the Danger Zone text names the network-wide token deletion (German UI) and does not say "this site only" for the token; on a subsite and on the single site it does not mention it. Record sanitized results.
- [ ] **Step 5: Multisite run** — spec Verification step 7.
- [ ] **Step 6: Decide** the Context7 contradiction (spec Fact 6) and the API version: requests carry `X-GitHub-Api-Version: 2022-11-28`; if a fine-grained token cannot read releases or assets of the private test repository, stop and ask Daniel.
- [ ] **Step 7: Teardown** runs; confirm both DDEV projects are gone (`ddev list`). The test repository and tokens stay until Task 8 is done (H4 deferred); the site-setup script stays in the scratchpad path named in the handover so a rerun can rebuild the sites.
- [ ] **Step 8: Commit** the evidence file.

### Task 8 (unit 2): Gate B, pull request

- [ ] Gate B per `.claude/review-gates.md` (lean; risk pass due: security code). Ponytail pre-review if installed.
- [ ] **Re-run rule:** if a Gate B or PR-review repair changes credential handling, package choice, download, page or purge code: rebuild the disposable sites with the Task 7 setup script, delete the test repository's rehearsal releases and republish R0 rebuilt from `main` f5d9a5f exactly as in Task 7 step 2, and R1/R2 rebuilt from the new head (repository public again for the public phase, then private as in Task 7); per-artifact source SHA and sha256 recorded again, and rerun the Task 7 steps that exercise the changed code before the merge stop; the evidence names the final head SHA. The secret references (`op://Agenten/…`) carry over in the handover.
- [ ] After the merge decision: ask Daniel for H4.
- [ ] PR to `main`: story/spec/plan links, rollout checklist, evidence links with the tested SHA, `Deviations`, Gate B cycle lines. `/dev-workflow:process-pr-review`.
- [ ] **Stop before merge** — Daniel's explicit "ja". No release without his separate "ja".

## Human actions (asked together once this plan's Gate A closes)

- **H1** A test repository on Daniel's account, e.g. `dsnger/sfx-updater-rehearsal`, **public at first**, holding only rehearsal releases — created by Daniel, or by me with `gh` with his OK. Visibility changes during the rehearsal (public → private at spec step 4; back to public and private again for step 6 if needed) — by me with `gh`, with his OK.
- **H2** Two fine-grained tokens (GitHub offers no CLI for these): T-ok — only the test repository, `Contents: read`; T-other — only some other repository, `Contents: read`. Stored in 1Password vault "Agenten", used as `op://Agenten/<item>/password` through `op-agent run`, never displayed.
- **H3** OK to create two disposable local DDEV projects and copy the Bricks parent theme into them for the rehearsal (deleted afterwards).
- **H4** After the merge decision (not before, so a rerun stays possible): delete the test repository and revoke T-ok and T-other.

## Long runs

- **Live rehearsal (Task 7)** — proves AC-1, AC-2, AC-3, AC-4, AC-5, AC-7, AC-8, AC-10 and the multisite path against a real private repository. Estimate 2.5–3 h including site setup; runs once, plus at most one partial rerun after review repairs (≈ 1.5 h including site rebuild and republishing). Time limit 30 min per step; teardown on any exit deletes the disposable sites and scratch artifacts; the single-site and multisite runs are independent, and every failing step is recorded while the other run continues. Unit 2 holds the rehearsal with Gate B and the PR; a partial rerun, if review requires one, starts unit 3 after a handover, so no unit carries more than one rehearsal run.

## Deviations

- **Records split** (spec "Credential-safe error handling" describes one record with `rejection` and `last_failure`): two options instead, so a transient-failure writer can never overwrite a rejection in a concurrent write (Gate A plan pass 1). Same behaviour, one more prefixed option, purged.
- **Form result via redirect query argument** instead of a stored notice: no extra stored data to purge.
- **Stale rejection hidden, not deleted** (todos row item 1 asked to keep it only while its revision matches): deleting it from a transient writer races with a concurrent blocking writer (Gate A plan pass 2); it is filtered on read, replaced by the next blocking failure and removed by `clear()`.
- (More filled during the build.)

## Sources and impact boundary

- Read: spec, story, `inc/GitHubThemeUpdater.php`, `functions.php:40–133`, `inc/DataPurge.php`, `inc/GeneralThemeOptions/AdminPage.php:474–480`, `tests/github-updater-token-scope-test.php`, `languages/`, `bin/test-instance.sh` (header), `sfx-feedback/includes/class-sfx-feedback-updater.php`, `.claude/review-gates.md`, `todos.md` row "Private-repo updater: Gate A open Minors" (item 1 → Task 1 `record()`/`blocking_rejection()`; item 2 → below).
- WordPress 6.1: Context7 `/websites/developer_wordpress_reference_functions` and `/websites/developer_wordpress_reference_hooks` (current docs) plus the pinned source `WordPress/WordPress@6.1` as the fallback: `wp-includes/class-wp-http.php:339–340` (`redirection` empty → `follow_redirects` false), `wp-admin/includes/class-wp-upgrader.php:270` (`upgrader_pre_download` arguments), `wp-includes/option.php` `get_network_option` (`"$network_id:notoptions"` in `site-options`, read 2026-12-05) — the reason `revision_fresh()` reads the database directly.
- GitHub REST, pinned `2022-11-28`: Context7 `/websites/github_en_rest` serves current docs only (no version selector), so per CLAUDE.md's fallback GitHub's own versioned material: the official OpenAPI description `github/rest-api-description`, `descriptions/api.github.com/api.github.com.2022-11-28.json` at revision `b92256ce46b5b43d8b43e016c9a8158167a23b0a` (read 2026-12-05): `GET /repos/{owner}/{repo}/releases/latest` "Get the latest release", responses 200/404, "the most recent non-prerelease, non-draft release"; `GET /repos/{owner}/{repo}/releases/assets/{asset_id}` "Get a release asset", responses 200/302/404, "set the `Accept` header of the request to `application/octet-stream`. The API will either redirect the client to the location, or stream it directly". Permission (`Contents: read`) from Context7's current-docs "Permissions required for fine-grained personal access tokens" — source evidence; the contradictory "Fine-grained PAT is not supported" extract stays open. Observed behaviour: spec Fact 1 probe. Live verification still owed: Task 7 with the `2022-11-28` header and a fine-grained token; a difference stops the build.
- Impact: `inc/GitHubThemeUpdater.php`, new `inc/UpdaterToken.php`, `inc/UpdaterStatus.php`, `inc/DataPurge.php`, `inc/GeneralThemeOptions/AdminPage.php` (confirmation text only), `languages/*`, `README.md`, `CHANGELOG.md`, `todos.md`, tests, `tests/support/updater-http-stub.php`. PSR-4: `SFX\UpdaterToken` → `inc/UpdaterToken.php`, `SFX\UpdaterStatus` → `inc/UpdaterStatus.php` (invariant 1); `functions.php` loads the updater with `require_once` at :53 — check that the theme's autoloader is registered before that line, else `require_once` the two classes next to it. Not touched: `bin/release.sh`, `bin/test-instance.sh`, other modules, feature registry, `style.css`.
