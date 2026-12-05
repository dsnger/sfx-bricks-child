# Private-repo updater Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** The theme updater reads a GitHub token from a settings form, downloads releases of the then-private `dsnger/sfx-bricks-child` through the API asset URL without leaking the token, and tells administrators when GitHub rejects the check — on single sites and multisite networks.

**Architecture:** Extend `inc/GitHubThemeUpdater.php` (spec Approach A). Two small new classes next to it carry the parts that need their own tests: `SFX\UpdaterToken` (storage, revision, capability, form handling) and `SFX\UpdaterStatus` (credential-safe error record, rejection vs. transient failure, notice decision). The updater keeps version detection, transient handling and its admin page.

**Tech Stack:** PHP 8.0+, WordPress ≥ 6.1 (HTTP API, network option API, `upgrader_pre_download`), GitHub REST `2022-11-28`. Tests: plain PHP files with stubbed WordPress functions, run by `./quality.sh`.

**Spec:** `docs/superpowers/specs/2026-12-05-private-repo-updater-design.md` (Gate A closed, cycle slva0k78f3). **Story:** `docs/superpowers/stories/2026-12-05-private-repo-updater-story.md` (AC-1 … AC-11).

**Gate A:** runs — risk high (plan review required at risk `high`).

## Global Constraints

- Token option `sfx_github_updater_token` = `['token' => string, 'revision' => string]`, `revision` 16 random hex characters, new on every save. Network option API (`get_site_option` / `update_site_option` / `delete_site_option`) for the token and for `sfx_github_updater_last_error`.
- Token format `^[A-Za-z0-9_]{20,255}$` after trimming.
- Capability: `manage_network_options` on multisite, `manage_options` on a single site; every save/delete also needs a nonce (AGENTS.md invariant 2).
- The token appears in no output, log, error record, transient or `WP_Error` message (AC-4).
- Requests carrying the token: only `GET https://api.github.com/repos/dsnger/sfx-bricks-child/releases/latest` and `GET https://api.github.com/repos/dsnger/sfx-bricks-child/releases/assets/<digits>`, both `redirection => 0`, `Authorization: Bearer <token>`, `X-GitHub-Api-Version: 2022-11-28` (AC-9).
- `SFX_GITHUB_TOKEN` is never read (AC-2).
- Error categories exactly: `auth`, `not_found`, `forbidden`, `rate_limited`, `unexpected`, `invalid_response`, `transport`. Blocking: `auth`, `not_found`, `forbidden`.
- New strings in text domain `sfxtheme` (invariant 4); escape at output (invariant 3); no runtime dependency (invariant 5); `style.css` version untouched (invariant 6).
- No change to `bin/release.sh`, to modules under `inc/<Module>/`, or to the feature registry — except `DataPurge` and `GeneralThemeOptions`' purge wiring only if Task 5 needs it.

## Review Focus

1. **A site whose stored token was saved under an older revision** (spec Stale results + todos row item 1): a rejection record from an old revision must neither show nor survive later transient failures → Task 1 test `stale_rejection_is_ignored`.
2. **The page loaded right after a save** must test the new token, not the old one → Task 3 test `connection_test_uses_saved_token`.
3. **A defined but empty or whitespace `SFX_GITHUB_TOKEN`** must not show a hint claiming a token was found, nor break → Task 4 test `constant_hint_only_when_nonempty`.
4. **A release whose only ZIP asset has an upper-case `.ZIP` name** (GitHub keeps names as uploaded) → package choice accepts it case-insensitively → Task 3 test `zip_asset_name_case_insensitive`.
5. **A multisite subsite running another theme while the main site runs the child theme**: subsite admins never see form or notice; network admin sees the notice → Task 4 multisite tests, rehearsal step 7.

---

### Task 1: `SFX\UpdaterStatus` — credential-safe error record and notice decision

**Files:**
- Create: `inc/UpdaterStatus.php`
- Test: `tests/updater-status-test.php`

**Interfaces:**
- Produces:
  - `UpdaterStatus::OPTION = 'sfx_github_updater_last_error'`
  - `UpdaterStatus::classify(int $code, array $headers, string $body): string` — category; `rate_limited` when code is 403 or 429 and header `x-ratelimit-remaining` is `'0'` or the decoded body `message` contains `rate limit` (case-insensitive); 401 `auth`; 404 `not_found`; other 403 `forbidden`; 3xx and other codes `unexpected`. Used for HTTP responses; `transport` and `invalid_response` are passed in directly by the caller.
  - `UpdaterStatus::record(string $category, int $code, string $revision): void` — writes `last_failure`; for blocking categories also `rejection`; each entry `{code, category, revision, time}`; ignores an old-format value.
  - `UpdaterStatus::clear(): void`
  - `UpdaterStatus::blocking_rejection(string $current_revision): ?array` — the rejection only if its `revision` equals `$current_revision` (todos row item 1), else `null`.
  - `UpdaterStatus::last_failure(): ?array`
  - `UpdaterStatus::message(string $category): string` — translated local text per category.
  - `UpdaterStatus::log(string $category, int $code): void` — one `error_log` line `SFX theme updater: HTTP <code>, <category>`; nothing else.

- [ ] **Step 1: Write the failing test** `tests/updater-status-test.php`:
  - `classify_cases`: (401,…)→auth; (404)→not_found; (403, remaining 0)→rate_limited; (403, body `{"message":"API rate limit exceeded"}`)→rate_limited; (429)→rate_limited; (403, other message)→forbidden; (302)→unexpected; (500)→unexpected.
  - `rejection_survives_transient_failure`: record auth (rev A), then transport (rev A), then rate_limited (rev A) → `blocking_rejection('A')` still auth; `last_failure()` rate_limited.
  - `stale_rejection_is_ignored`: record auth with rev A; `blocking_rejection('B')` → null; then record transport with rev B three times → `blocking_rejection('B')` null.
  - `clear_removes_both`.
  - `old_format_ignored`: option preset to `['code'=>401,'message'=>'x','time'=>'…']` → `blocking_rejection(any)` null, no warning; next `record()` overwrites it.
  - `no_secret_in_record_or_log`: a body containing the test token, URL-encoded token and token inside JSON passes through `classify()`; the option array and captured `error_log` lines contain no 8-character substring of the token's secret part.
- [ ] **Step 2: Run** `php tests/updater-status-test.php` → FAIL.
- [ ] **Step 3: Implement** `inc/UpdaterStatus.php` per the interfaces.
- [ ] **Step 4: Run** → no `FAIL`, exit 0.
- [ ] **Step 5: Commit** `feat(updater): credential-safe status record`.

### Task 2: `SFX\UpdaterToken` — storage, revision, form handling

**Files:**
- Create: `inc/UpdaterToken.php`
- Test: `tests/updater-token-test.php`

**Interfaces:**
- Produces:
  - `UpdaterToken::OPTION = 'sfx_github_updater_token'`
  - `UpdaterToken::get(): string` — the token or `''`, normal (cached) read.
  - `UpdaterToken::revision(): string` — current revision or `'none'`.
  - `UpdaterToken::revision_fresh(): string` — same, after dropping the request-local cache entry (`wp_cache_delete` of the option in the group the network option API uses on this install: `site-options` with the network-id key on multisite, `options` on a single site — confirm the key in the 6.1 source of `get_network_option`).
  - `UpdaterToken::capability(): string` — `manage_network_options` on multisite, else `manage_options`.
  - `UpdaterToken::is_valid_format(string $token): bool`
  - `UpdaterToken::handle_post(): ?array` — on `admin_init`; returns `null` when the request is not ours, else `['result' => 'saved'|'deleted'|'unchanged'|'empty'|'invalid'|'denied'|'failed']`; stores that result for the next page render in a short-lived per-user transient `sfx_github_updater_notice_<user id>` (no token in it).
  - `UpdaterToken::nonce_action(): string = 'sfx_github_updater_token'`, form field name `sfx_github_updater_token_input`, delete field `sfx_github_updater_token_delete`.
- Consumes: `UpdaterStatus::clear()` from Task 1.

- [ ] **Step 1: Write the failing test** `tests/updater-token-test.php`, stubbed WordPress (options array, `is_multisite` switch, `current_user_can` map, `wp_verify_nonce`, `random_bytes` real). Assertions:
  - `save_valid_token`: valid `github_pat_` + 40 chars, cap and nonce ok → result `saved`, option holds the token and a 16-hex revision.
  - `replace_changes_revision`: second save with another token → new revision ≠ old.
  - `save_same_token_unchanged`: same token again → `unchanged`, revision kept.
  - `delete_then_save_new_revision`: delete → option gone, `revision()` `'none'`; new save → revision differs from both earlier ones.
  - `empty_input_no_change`, `invalid_input_rejected` (`abc`, `ghp_` + 10 chars, 256 chars, a space inside) → `empty` / `invalid`, option untouched, and the input string appears nowhere in the stored notice transient.
  - `denied_without_capability`, `denied_without_nonce`, `denied_with_foreign_nonce` → `denied`, option untouched.
  - `multisite_needs_network_cap`: multisite, user with `manage_options` only → `denied`; with `manage_network_options` → `saved`, written through the network option stub.
  - `failed_write_reported`: `update_site_option` stub returns false and read-back differs → `failed`, `UpdaterStatus::clear()` not called.
  - `failed_delete_reported`: delete stub leaves the value → `failed`.
  - `clear_called_on_confirmed_change`: after `saved` and `deleted`, `delete_site_transient('update_themes')` and `UpdaterStatus::clear()` were called.
- [ ] **Step 2: Run** `php tests/updater-token-test.php` → FAIL (class missing).
- [ ] **Step 3: Implement** `inc/UpdaterToken.php` with the interfaces above. Read-back after write decides the result (spec "After a save or delete the handler reads the option back").
- [ ] **Step 4: Run** `php tests/updater-token-test.php` → no `FAIL` lines, exit 0.
- [ ] **Step 5: Commit** `feat(updater): token storage and form handling`.

### Task 3: Updater — token source, release check, package choice, download

**Files:**
- Modify: `inc/GitHubThemeUpdater.php` (constructor :25–59, `get_repository_info` :167–239, `modify_transient` :509–563, `download_package` + `is_own_package` :565–609, `theme_popup` :611–664)
- Modify: `tests/github-updater-token-scope-test.php` (it sets the removed `authorize_token` property; rewrite its cases onto the new asset-URL guard)
- Test: `tests/github-updater-private-download-test.php`

**Interfaces:**
- Consumes: `UpdaterToken::get()`, `UpdaterToken::revision()`, `UpdaterToken::revision_fresh()`; `UpdaterStatus::classify()`, `record()`, `clear()`, `log()`.
- Produces (private methods the page in Task 4 calls):
  - `fetch_release(): ?object` — validated release or `null`; replaces `get_repository_info()` (callers updated).
  - `package_for(object $release): string` — `''` when no usable package.
  - `is_own_asset_url(string $url): bool` — exact host `api.github.com`, path `^/repos/dsnger/sfx-bricks-child/releases/assets/\d+$` (case-insensitive owner/repo), dot-segment guard from `is_own_package` kept.
  - `download_package($reply, $package, $upgrader, $hook_extra = [])` — `upgrader_pre_download`, accepted args 4.
- Removed: property `authorize_token`, the `SFX_GITHUB_TOKEN` read, the `http_request_args` closure, `is_own_package` (folded into `is_own_asset_url`), the `ghp_` → `token` switch.

- [ ] **Step 1: Write the failing test** `tests/github-updater-private-download-test.php`, stubbing `wp_remote_get`, `wp_safe_remote_get` and `download_url` with recorders and canned responses, `UpdaterToken`/`UpdaterStatus` real with the option stub:
  - `latest_sends_bearer_no_redirect`: token stored → request to `…/releases/latest` has `Authorization: Bearer …`, `X-GitHub-Api-Version: 2022-11-28`, `redirection` 0. No token → no `Authorization`.
  - `latest_redirect_is_failure`: 302 with `Location` to another repo / foreign host → `fetch_release()` null, category `unexpected`, no second request.
  - `release_validation`: 200 with `{}`, `[]`, `not json`, `{"tag_name":"latest"}`, valid tag with no assets and no `zipball_url`, asset with `name` as array → null and status recorded as `invalid_response`, no PHP warning (run with `error_reporting(E_ALL)` and a handler that counts warnings); valid tag without `published_at`/`body` → release object with `''` defaults.
  - `success_clears_status`: preset rejection, then valid 200 → `UpdaterStatus` empty.
  - `stale_revision_discards`: the `wp_remote_get` stub changes the stored token (new revision) during the call → `fetch_release()` null, status not written; repeat with a failing response → status not written.
  - `package_choice`: token + asset → asset API `url`; no token + asset → `browser_download_url`; no asset → `zipball_url`; asset named `SFX.ZIP` accepted (`zip_asset_name_case_insensitive`).
  - `download_two_step`: own asset URL + token → step 1 via `wp_safe_remote_get` with Bearer, `Accept: application/octet-stream`, `redirection` 0; 302 → `download_url(<location>)` called; the recorded step-2 call carries no `Authorization` (download_url stub receives only the URL); returns the temp path. 200 body → temp file written with that body. 302 without Location, empty 200 body, 404 → `WP_Error`, messages contain no token substring.
  - `download_untouched_cases`: `$reply` = `'/tmp/x.zip'` passed through; other repo, `api.github.com.evil.example`, `http://`, encoded dot segment, `/releases/assets/12a`, `zipball_url` → `$reply` (false) returned, no request made.
  - `own_asset_without_token`: → `WP_Error` (missing token), no request.
  - `constant_ignored`: `SFX_GITHUB_TOKEN` defined, option empty → no `Authorization` header on `releases/latest`.
  - `connection_test_uses_saved_token`: construct updater, then save a token through `UpdaterToken`, then `fetch_release()` → header carries the new token.
- [ ] **Step 2: Run** `php tests/github-updater-private-download-test.php` → FAIL.
- [ ] **Step 3: Implement** in `inc/GitHubThemeUpdater.php`. Download two-step follows `sfx-feedback/includes/class-sfx-feedback-updater.php:47–108` (temp file via `wp_tempnam`, write failure → `WP_Error`). Debug-log lines: drop every line printing a response body or `print_r` of a response (:202, :224, :232–233); keep URL lines. Replace raw-body `error_log` calls with `UpdaterStatus::log()`.
- [ ] **Step 4: Rewrite** `tests/github-updater-token-scope-test.php` onto `is_own_asset_url()` (same hostile-URL table, expectations adjusted to asset paths) and run it and the new test → no `FAIL`.
- [ ] **Step 5: Run** `./quality.sh` → exit 0.
- [ ] **Step 6: Commit** `feat(updater): private asset download without token leakage`.

### Task 4: Admin page, notice, multisite routing, strings

**Files:**
- Modify: `inc/GitHubThemeUpdater.php` (`initialize` :241–261, `add_debug_menu` :304–317, `debug_page` :322–482, `update_admin_notice` :487–507)
- Modify: `tests/github-updater-admin-checks-test.php`
- Modify: `languages/de_DE.po`, `languages/de_DE.mo`, `languages/sfxtheme.pot` (regenerate the way the repo does — check `bin/release.sh` / existing commits for the `.pot` and `.mo` commands; do not hand-edit `.mo`)
- Test: `tests/github-updater-page-test.php`

**Interfaces:**
- Consumes: Task 2 `handle_post()` (hooked on `admin_init`), `capability()`, `get()`, `revision()`; Task 1 `blocking_rejection()`, `last_failure()`, `message()`; Task 3 `fetch_release()`.
- Produces: page slug stays `theme-updater-debug` (existing links and `functions.php:96` screen check keep working); new method `rejection_notice(): void` hooked on `admin_notices` and `network_admin_notices`.

- [ ] **Step 1: Write the failing test** `tests/github-updater-page-test.php` (capture page HTML via output buffering):
  - `page_never_contains_token`: token stored, `SFX_GITHUB_TOKEN` defined with another token → HTML contains neither token nor any 8-char secret substring; input `value=""`, `autocomplete="off"`, `type="password"`; status text "Token gespeichert" (via translation stub returning msgid is fine — assert the msgid).
  - `delete_shown_only_when_stored`.
  - `constant_hint_only_when_nonempty`: constant `''` or `'  '` → no hint; non-empty → hint without its value.
  - `no_wpconfig_instructions`: HTML contains no `define('SFX_GITHUB_TOKEN'`.
  - `notice_cases`: rejection auth/not_found/forbidden for current revision → notice with link to the updater page; rate_limited/transport/unexpected/invalid_response only → no notice; rejection of another revision → none; user without `capability()` → none; multisite → also emitted on `network_admin_notices`, link points to the main site's admin URL.
  - `subsite_note`: multisite, current blog ≠ main site, main site's stylesheet ≠ this theme's → page shows the "theme not active on the main site" note.
  - `page_reports_category_message`: last failure `invalid_response` → page shows `UpdaterStatus::message('invalid_response')`, not "Successfully connected".
- [ ] **Step 2: Run** → FAIL.
- [ ] **Step 3: Implement** page and notice. The connection test on page load calls `fetch_release()` after `handle_post()` ran on `admin_init`. Page and menu labels within `DESIGN.md` (read it first). On multisite the menu item is added only for users with `capability()`.
- [ ] **Step 4: Update** `tests/github-updater-admin-checks-test.php` for the renamed/removed methods; run all updater tests → no `FAIL`.
- [ ] **Step 5: Strings** — wrap new strings in `__()`/`esc_html__()` with `sfxtheme`; regenerate `.pot`, add German translations to `de_DE.po`, compile `.mo`.
- [ ] **Step 6: Run** `./quality.sh` → exit 0.
- [ ] **Step 7: Commit** `feat(updater): token form, rejection notice, multisite routing`.

### Task 5: Purge and export

**Files:**
- Modify: `inc/DataPurge.php` (option list :110–130; `run()` :368–398)
- Test: extend the existing purge test (find it with `grep -l DataPurge tests/*-test.php`) or add `tests/updater-purge-test.php`

**Interfaces:**
- Consumes: `UpdaterToken::OPTION`, `UpdaterStatus::OPTION`.
- Produces: `DataPurge::run()` behaviour — single site: both options deleted (`delete_site_option` = ordinary option there); multisite: deleted only when `is_main_site()` and `current_user_can('manage_network_options')`.

- [ ] **Step 1: Write the failing test**: `purge_single_site_deletes_token`; `purge_subsite_keeps_network_token`; `purge_main_site_without_network_cap_keeps_it`; `purge_main_site_super_admin_deletes_it`; `token_not_exported` — the ImportExport option catalogue (read its source list) contains neither option name; the `sfx_` prefix test that guards `DataPurge` still passes.
- [ ] **Step 2: Run** → FAIL.
- [ ] **Step 3: Implement** — `sfx_github_updater_last_error` moves out of the per-site `delete_option` list into the same network-aware deletion as the token (it is a network option now).
- [ ] **Step 4: Run** `./quality.sh` → exit 0.
- [ ] **Step 5: Commit** `feat(updater): purge rules for the network token`.

### Task 6: Counterfactual check, docs, build record

**Files:**
- Modify: `README.md` (:94 token instructions → form instructions, fine-grained token, `Contents: read`)
- Modify: `CHANGELOG.md` (`## [Unreleased]`: the change, "SFX_GITHUB_TOKEN wird nicht mehr gelesen", the rollout checklist from the spec, AC-11)
- Modify: `todos.md` (tick nothing yet; add the story row under `## Now`)
- Create: `docs/superpowers/evidence/2026-12-05-private-repo-updater-counterfactual.md`
- Per `.claude/living-docs.md`: the build record it requires (read its "In every change" section).

- [ ] **Step 1: Counterfactual** — for each break, apply it in the working tree, run the named test, record the FAIL line, revert (`git checkout -- <file>`; confirm `git status` clean afterwards): token echoed in the page (Task 4 `page_never_contains_token`); nonce check skipped (Task 2 `denied_without_nonce`); `Authorization` added on step 2 (Task 3 `download_two_step`); host check loosened to `str_contains('api.github.com')` (Task 3 `download_untouched_cases`); `redirection` 0 removed on `releases/latest` (Task 3 `latest_sends_bearer_no_redirect`); body stored in the record (Task 1 `no_secret_in_record_or_log`); multisite purge deletes on subsite (Task 5).
- [ ] **Step 2: Docs** — README, CHANGELOG, living-docs build record.
- [ ] **Step 3: Run** `./quality.sh` → exit 0; `sh scripts/check-doc-links.sh` passes inside it.
- [ ] **Step 4: Commit** `docs(updater): README, changelog, counterfactual evidence`.

**Handover boundary (unit 1 ends here).** Write `.context/handover-private-repo-updater.md` (replace the intake handover), add open follow-ups to `todos.md`, stop. Unit 2 starts in a fresh session.

### Task 7 (unit 2): Live rehearsal on DDEV, private test repository

**Files:**
- Create: `docs/superpowers/evidence/2026-12-05-private-repo-updater-rehearsal.md`
- Rehearsal ZIP builder: a script in the session scratchpad (not committed). If it is committed under `tests/support/`, it follows AGENTS.md's harness rule (one `trap` teardown declared before the first fixture; fatal guards on every directory change).

**Prerequisites (human actions, below):** H1–H3 done.

- [ ] **Step 1: Build** R0 (`main` at 1827190, `Version: 0.42.90`), R1 (branch head, `0.42.91`), R2 (branch head, `0.42.92`) from `SHIPPED` in `bin/plugin.conf`, with `$github_url` set to the test repository in the built copy only. Verify each ZIP's `style.css` version and URL line.
- [ ] **Step 2: Run** spec Verification steps 1–6 on the DDEV single site (`SFX_TEST_SITE=… bash bin/test-instance.sh install` for R0, then updates through wp-admin). Per step record: installed version, repository URL in the debug log, notice state, `debug.log` grep for the token's secret substrings (count must be 0; do not print matches).
- [ ] **Step 3: Multisite** — create a local DDEV multisite if none exists (own action, local only), run spec Verification step 7.
- [ ] **Step 4: Decide** the Context7 contradiction (spec Fact 6): if a fine-grained token cannot read the private test repository's releases, stop and ask Daniel.
- [ ] **Step 5: Cleanup** — delete rehearsal releases' local ZIPs, reset the DDEV sites (`bin/test-instance.sh remove` or refresh to `main`), ask Daniel to delete the test repository and revoke the test tokens (H4).
- [ ] **Step 6: Commit** the evidence file.

### Task 8 (unit 2): Gate B, pull request

- [ ] Gate B per `.claude/review-gates.md` (lean; risk pass due: security code). Ponytail pre-review if installed (CLAUDE.md).
- [ ] PR to `main` with: story/spec/plan links, rollout checklist, evidence links, `Deviations` list, Gate B cycle lines. `/dev-workflow:process-pr-review`.
- [ ] **Stop before merge** — Daniel's explicit "ja" (checkpoint `merge`). No release without his separate "ja".

## Human actions (asked together once this plan's Gate A closes)

- **H1** A private test repository on Daniel's account, e.g. `dsnger/sfx-updater-rehearsal` — Daniel creates it, or allows me to create it with `gh`; it holds only rehearsal releases. Making it private mid-rehearsal (step 4) — Daniel's permission for me to flip it with `gh`, or he flips it.
- **H2** Two fine-grained tokens (GitHub cannot create these from the CLI): T-ok — only the test repository, `Contents: read`; T-other — only some other repository, `Contents: read`. Stored in 1Password vault "Agenten" so I can pass them as `op://Agenten/<item>/password` without seeing them.
- **H3** OK to use the local DDEV test site and to create a local DDEV multisite for the rehearsal.
- **H4** After the rehearsal: delete the test repository and revoke T-ok and T-other.

## Long runs

- **Live rehearsal (Task 7)** — proves AC-1, AC-2, AC-3, AC-7, AC-8, AC-10 and the multisite path against a real private repository. Estimate 2–3 h including multisite setup; runs once (a failed step reruns that step only). Time limit per step 30 min; the DDEV sites are reset and the scratchpad ZIPs removed on any exit; every failing step is recorded and the run continues with independent steps (single-site steps 1–6 and multisite step 7 are independent). It is its own unit (unit 2) per CLAUDE.md §4's 2-hour rule, together with Gate B and the PR, which need no long runs.

## Deviations

(Filled during the build: each decision this plan left open, with the choice.)

## Sources and impact boundary

- Read: spec, story, `inc/GitHubThemeUpdater.php`, `functions.php:40–133`, `inc/DataPurge.php`, `tests/github-updater-token-scope-test.php`, `languages/`, `sfx-feedback/includes/class-sfx-feedback-updater.php`, `.claude/review-gates.md`, `todos.md` row "Private-repo updater: Gate A open Minors" (item 1 → Task 1 `blocking_rejection($current_revision)`; item 2 → below).
- Library APIs: WordPress 6.1 — Context7 `/websites/developer_wordpress_reference_functions` and `/websites/developer_wordpress_reference_hooks` (current docs) plus the `WordPress/WordPress@6.1` source as the pinned fallback (spec Fact 5). GitHub REST — Context7 `/websites/github_en_rest` serves the current docs; it does not let me select API version `2022-11-28`, which is the CLAUDE.md fallback case: GitHub's own versioned material is the `X-GitHub-Api-Version: 2022-11-28` request header plus the live behaviour recorded in the probe (spec Fact 1) and the rehearsal (Task 7). Whether the `2022-11-28` reference documents these two endpoints identically is not verified (not recorded); Task 7 confirms their behaviour with the header set, and a difference stops the build.
- Impact: `inc/GitHubThemeUpdater.php`, new `inc/UpdaterToken.php`, `inc/UpdaterStatus.php`, `inc/DataPurge.php`, `languages/*`, `README.md`, `CHANGELOG.md`, `todos.md`, tests. PSR-4: `SFX\UpdaterToken` → `inc/UpdaterToken.php`, `SFX\UpdaterStatus` → `inc/UpdaterStatus.php` (invariant 1; `functions.php` autoloader resolves them — verify it is registered before `functions.php:53`, else `require_once` them next to the updater). Not touched: `bin/release.sh`, modules, feature registry, `style.css`.
