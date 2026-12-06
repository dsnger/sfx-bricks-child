# Private theme repo with token settings for the updater — Design

**Date:** 2026-12-05 · **Story:** [docs/superpowers/stories/2026-12-05-private-repo-updater-story.md](../stories/2026-12-05-private-repo-updater-story.md)
**Profile:** risk high; security high; evidence battery+check+verification+abuse-path (from the story header)
**Gate A:** runs — risk high, security high · closed 2026-12-05, cycle slva0k78f3 (3 passes, one authorised by Daniel)
**Checkpoints:** merge (no merge to `main` and no release without Daniel's explicit "ja")
**Amendment 2026-12-06 Gate A:** runs — risk high, security high (encrypted storage, story AC-12, AC-13)

**Changed 2026-12-06 — changed requirement.** Decided by Daniel, via AskUserQuestion in the orchestrator session (relayed in its dispatch of 2026-12-06): store the token encrypted, with the mechanism of his plugins. Baseline: `95df82c` (v0.44.0). See the story's change record of the same date.

| Earlier condition | Fate | AC operation |
|---|---|---|
| "Option `sfx_github_updater_token` holds `['token' => string, 'revision' => string]`" | moved → "Token encryption (D14–D18)" below: the record holds an envelope instead of the token | added AC-12 |
| D2 "Option `sfx_github_updater_token` holding token and revision; not in REST." | kept, narrowed by D14 (envelope + revision) | none |
| Every other section and D1, D3 … D13 | kept | none |

- **Added without an earlier condition:** D14–D18 and the encryption section → per the decision: "Same mechanism as his plugins: libsodium secretbox, key = hash_hkdf('sha256', wp_salt('auth'), 32, '<theme-specific info>/v1', ''), random nonce".
- **Unaccounted:** none.
- **Intervening changes:** v0.44.0 released with plain storage → D16.
- **Scope boundary:** as in the story's change record.
- **Open questions:** none.
- **Dependent artifacts:** none beyond the story (updated in this change).
- **Reviews already run:** as in the story's change record.

## Intent

Daniel wants to make `dsnger/sfx-bricks-child` private, as a first step towards monetisation, without any client site losing theme updates. It is an interim solution until a licence model off GitHub replaces it. Decided by Daniel on 2026-12-05 (story, handover `.context/handover-private-repo-updater.md`):

- Exactly like the private SFX plugins: releases stay in the code repository, which becomes private; no separate release repository; `bin/release.sh` unchanged.
- The token is entered on a settings page and stored as an option. The `SFX_GITHUB_TOKEN` constant is dropped completely; its value is not taken over.
- The token is never output readably, not even partially. Stored → replace or delete only.
- Option with the module prefix, purged by `DataPurge`, never exported. Saving checks capability and nonce.
- An admin notice when GitHub rejects the update check.
- The bridge release is published while the repository is still public.

## Goals, non-goals, anti-goals

- **Goals:** story AC-1 … AC-11.
- **Non-goals:** licensing; a release-script change; a separate release repository; a network-admin settings screen (see D9); rewriting the updater's version detection.
- **Anti-goals:** any path where the token reaches a host or repository other than this one (AC-9); any output of the token, including through a reflected error (AC-4); a site that silently stops getting updates (AC-8); a bridge release that breaks sites on today's version (AC-1, AC-2); a rollout step that flips the repository before every site is proven ready.

## Facts this design rests on

1. **Today's download link fails for a private repository, with or without a token.** EXTRACTED (probe 2026-12-05 against Daniel's private `dsnger/sfx-feedback-plugin`, release v0.10.0, read-only, with the local `gh` OAuth token, `gho_…`):
   - `browser_download_url` (`github.com/…/releases/download/…`): 404 without auth, 404 with auth.
   - API asset URL `api.github.com/repos/<repo>/releases/assets/<id>` with `Accept: application/octet-stream`: 404 without auth; with auth and no redirect following: `302`, `Location` on `release-assets.githubusercontent.com`.
   - That location without auth: `200`, a valid ZIP (189 048 bytes).
   Not probed: a fine-grained PAT. The plugin updater records that the signed CDN host 404s requests carrying a fine-grained token (`sfx-feedback/includes/class-sfx-feedback-updater.php:20–26`), so the CDN step goes without the token. The live rehearsal (Verification) uses a fine-grained token and closes this gap.
2. **The plugins solve it this way** (`class-sfx-feedback-updater.php:47–92`): step 1 asks the API asset URL with the token, `Accept: application/octet-stream`, `redirection => 0`; a `200` body is written to a temp file; a `301/302/307` `Location` is downloaded with `download_url()` and no token. This runs in production on Daniel's private plugins.
3. **Token lifetime and access.** GitHub docs ("Managing your personal access tokens", fetched 2026-12-05): "Infinite lifetimes are allowed but may be blocked by a maximum lifetime policy set by your organization or enterprise owner." A personal-account fine-grained token can be created without expiry. Fine-grained tokens keep read access to public repositories regardless of their repository selection (cited by Gate A pass 1 from the same page), so a successful check against the still-public repository does not prove access after the flip. The permission is `Contents: read` for this one repository — INFERRED (source: the plugin's error text `class-sfx-feedback-updater.php:79` and its production use); the rehearsal confirms it.
4. **Today's updater** (`inc/GitHubThemeUpdater.php`): token from `SFX_GITHUB_TOKEN` (:32–36), held in a property for the object's life; release check `releases/latest` via `wp_remote_get` with default redirect following (:167–239); it deletes `sfx_github_updater_last_error` before validating the body (:216) and keeps a decoded object without `tag_name` (:218–235); raw response bodies go to `error_log`, the debug log option and `sfx_github_updater_last_error` (:188–212, :222–233) and are rendered on the debug page (:441–465); package = first `.zip` asset's `browser_download_url`, else `zipball_url` (:538–548, :636–645); token injected into downloads via `http_request_args` (:568–609). It is created in `functions.php:53–54`, initialised only outside dev mode (:131–133), and is not a feature module.
5. **WordPress APIs, minimum version 6.1** (`style.css` "Requires at least: 6.1"). Context7 (`/websites/developer_wordpress_reference_functions`, `/websites/developer_wordpress_reference_hooks`, current docs) for `wp_safe_remote_get`, `download_url`, `update_site_option`; for 6.1 specifically, the WordPress 6.1 source (`WordPress/WordPress@6.1`, fallback per CLAUDE.md, read 2026-12-05): `class-wp-http.php:339–340` sets `follow_redirects = false` when `redirection` is empty, and Requests otherwise re-sends request headers on a followed redirect (Gate A pass 1, `class-requests.php@6.1`); `class-wp-upgrader.php:270` applies `upgrader_pre_download` with `false, $package, $this, $hook_extra`. `download_url()` uses `wp_safe_remote_get`, returns a temp filename or `WP_Error`, and puts at most 1 KB of an error body into the error's data (not its message).
6. **GitHub REST API version** `2022-11-28` (header `X-GitHub-Api-Version`, as the plugins send it). Context7 `/websites/github_en_rest` (docs.github.com, current REST docs, queried 2026-12-05): "Get a release asset" — "set the Accept header of the request to application/octet-stream. The API will either redirect the client to the location, or stream it directly if possible. API clients should handle both a 200 or 302 response."; "Get the latest release" returns "the latest non-prerelease and non-draft release"; "Permissions required for fine-grained personal access tokens" lists the release endpoints with "Requires read permission for Contents" and documents the `X-Accepted-GitHub-Permissions` response header. The same Context7 extract also says "Fine-grained PAT is not supported" for the release-list endpoints, which contradicts the page it comes from; it is treated as unresolved, and rehearsal step 4 decides it: if a fine-grained token cannot read releases of the private test repository, the build stops and Daniel decides (a classic token would read every private repository of his account). Private-repository behaviour: Fact 1 probe.

## Approaches

- **A. Extend the existing updater and its existing admin page (chosen).** The token form goes onto the updater's own page; the updater reads the option, gets the plugins' two-step asset download, and its error handling is made credential-safe. Smallest change to the code every site runs today; keeps version detection, transient handling and the tested token-scope guard.
- **B. Port the plugin updater class wholesale.** Proven code, but replaces the theme's transient, version and debug handling at once — the largest backwards-compatibility surface, for a bridge release whose one job is not to break. Its error path also passes raw transport errors through.
- **C. A new feature module (`inc/ThemeUpdates/`).** Follows the module convention, but a feature module can be switched off in the theme settings, and switching it off would stop updates. The updater is deliberately outside the feature registry today.

Chosen: A, my call (Daniel handed over the how; autonomous run per CLAUDE.md §4).

## Design

### Where updater state lives (D9)

Daniel confirmed on 2026-12-05 that at least one client runs the theme on a multisite network, so multisite is in scope.

- **Storage.** All updater state this change writes or reads — the token record and the error record `sfx_github_updater_last_error` — goes through the network option API (`get_site_option` / `update_site_option` / `delete_site_option`). On a single site these read and write the ordinary options table, so single-site behaviour is unchanged. On a network the theme update check and its transient are network-wide, and so is the credential.
- **Supported network setup.** The updater runs only where the child theme is active, because WordPress loads the active theme's `functions.php` per site. Network admin screens and the main site's cron run in the main site's context. The supported setup is therefore: **the child theme (or a site using it) is the main site's active theme.** This is the same condition today's updater already needs on a network (its `pre_set_site_transient_update_themes` filter only runs where the theme is loaded), so it is no regression; it becomes a stated condition. When the theme runs on a subsite of a network whose main site uses another theme, the updater page shows a note that updates must be checked from a site where the theme is active and that the main site should use it. Checking each network against this condition is a rollout step.
- **Who may change it.** On multisite the form and the blocking notice require `manage_network_options` (super admin); on a single site `manage_options`. The notice is hooked on `admin_notices` and `network_admin_notices` and links to the updater page of the main site.
- **Purge.** `DataPurge` keeps its per-site meaning. On a single site it deletes the token and error record (`delete_site_option` there is the ordinary option). On a multisite network it deletes both network records only when the purge runs on the main site and the user has `manage_network_options` (Daniel, 2026-12-05); on a subsite, or by a user without that capability, it leaves them alone, because a purge there is a local action and deleting the network credential would stop updates for every site. The form's delete action (super admin) also removes the token at any time.

### Token storage and settings form

- Option `sfx_github_updater_token` holds the encrypted envelope plus `revision` (see "Token encryption" below; until 2026-12-06 it held `['token' => string, 'revision' => string]`); `revision` is 16 random hex characters (`random_bytes`) drawn anew on every save, so a value is never reused across delete and recreate or across concurrent saves. Not registered with `register_setting`/REST; added to `DataPurge` next to the other updater options, with the multisite rule above; not added to `ImportExport` (export is an explicit list; a test pins the absence).
- The form sits on the updater's existing admin page (today "Theme Updater Debug"; it may become "Theme-Updates"). It shows: status "Token gespeichert" / "Kein Token gespeichert"; a password input that is always empty (`value=""`, `autocomplete="off"`); a save button; a delete action shown only when a token is stored.
- Save and delete are a POST handled on `admin_init`, before any output and before the page's connection test, requiring the capability above and a nonce for its own action (invariant 2). A failed check changes nothing and shows an error notice.
- Save: trim the input; empty → no change, notice "nichts geändert"; otherwise it must match `^[A-Za-z0-9_]{20,255}$` (classic `ghp_`, fine-grained `github_pat_`, OAuth `gho_` all fit), else rejected with a notice that does not echo the input. Delete removes the option.
- After a save or delete the handler reads the option back and compares it with the intended state. Same token as before → notice "unverändert". Mismatch → error notice "konnte nicht gespeichert / gelöscht werden", no success message, no status change claimed. Only on a confirmed change: clear `update_themes` and the last error, and show success.
- The token never appears in any output or store other than its own option: not in the page, notices, debug log, `error_log`, the last error, the update transient, or a `WP_Error` message.

### Token encryption (amendment 2026-12-06, AC-12, AC-13)

- **Envelope.** The option holds `['v' => 1, 'kid' => string, 'nonce' => base64, 'cipher' => base64, 'revision' => string]` — the storage format of Daniel's plugins (`sfx-search` `GithubToken`, `sfx-sitesitting-connector` `UpdaterSettings`) plus the theme's `revision`, which stays plain (it is no secret; D12 needs it readable).
- **Key.** `hash_hkdf('sha256', wp_salt('auth'), 32, 'sfx_bricks_child_github_token/v1', '')`; `kid` = the first 16 hex characters of `hash_hmac('sha256', 'kid', key)`. Nonce: 24 random bytes per save (`random_bytes`). Cipher: `sodium_crypto_secretbox` (PHP manual: key 32 bytes, nonce 24 bytes, a `SodiumException` on wrong lengths; `sodium_crypto_secretbox_open` returns `false` on failure). WordPress loads its bundled `sodium_compat` when the extension is missing (`wp-includes/compat.php`), so the functions exist on every supported install.
- **Reading.** A record is usable only if it has exactly these five keys, `v` 1, a `kid` equal to the current key's, canonical base64 nonce of 24 bytes and cipher of 17–271 bytes, a non-empty string `revision`, and it decrypts. Every failure is caught (no warning, no exception leaves the reader). An unusable record counts as no token everywhere: `get()` returns empty, the revision is "none", no `Authorization` header is sent.
- **States.** The reader distinguishes absent / readable / unreadable. The form's status line shows for unreadable: "Ein Token ist gespeichert, kann aber nicht gelesen werden (die Sicherheitsschlüssel der Seite haben sich vielleicht geändert). Bitte neu eingeben."; the delete button is shown for readable and unreadable records. The blocking notice, when its revision is "none" and the record is unreadable, gives the same cause instead of "no token saved".
- **Saving.** Seal, then write, then the existing fresh read-back (which now also decrypts, so a stored value that does not open is reported as `failed`). Any exception while sealing (no usable sodium, `random_bytes` failure) → nothing written, result `encrypt_failed` with an error notice "Das Token konnte auf diesem Server nicht verschlüsselt werden. Es wurde nichts gespeichert." Never a plain fallback (AC-13).
- **Deleting.** The delete is confirmed by the row's physical absence, read past every cache (`revision_fresh`'s query, checking only whether a row exists), independent of whether it decrypts: an unreadable record that is still there after the delete, or a failed query, reports `failed` and clears neither the status nor `update_themes`. This holds for a v0.44.0 plain record, a wrong-key envelope and a damaged value alike, on a single site and on a network.
- **Legacy plain record.** Under D16 a plain record from v0.44.0 keeps its bytes until a confirmed save replaces it or a confirmed delete removes it; until then it is never read or sent, and the page and the notice ask for re-entry. The exposure it carries is the one v0.44.0 already had; the verification pins both its retained bytes before recovery and their removal after it.
- **Guarantees kept.** Never shown, never logged, not in REST or export, autoload no, network option on multisite, purge rules (AC-4, AC-6).

### Reading the token, no snapshot

- A single accessor reads the option at the moment each request is built; the updater holds no token copy in a property. A connection test after a save therefore uses the saved state.
- `SFX_GITHUB_TOKEN` is no longer read (AC-2). If it is still defined, the updater page shows a one-line hint that the line in `wp-config.php` is no longer used and the token belongs in the form; it never shows the constant's value.
- Authorization header: `Bearer <token>` for every token type (GitHub accepts `Bearer` for classic tokens too).

### Release check

- `GET releases/latest` with `X-GitHub-Api-Version: 2022-11-28`, `Accept: application/vnd.github+json`, the token when one is stored (also while the repository is public), and `redirection => 0` whenever a token is sent. A 3xx is a failure (category `unexpected`), never followed with credentials.
- Success means a validated release: HTTP 200, a JSON object, a non-empty string `tag_name` that is a version after stripping `v`, and a usable package per the package choice below (a `.zip` asset whose `name`, `url` and `browser_download_url` are strings, or a string `zipball_url`). Fields read only for display (`published_at`, `body`) default to empty strings when missing or not strings. Only on success is the error record cleared and the release used; an update is offered only with a usable package. Anything else (invalid JSON, non-object, missing tag) is a failure with category `invalid_response`; no PHP warning, and the debug page does not report a successful connection.
- **Stale results:** the check records the token revision (or "none") when it starts. Before it writes the error record or returns a package, it re-reads the option bypassing the request-local cache (`wp_cache_delete` of the option, then a fresh read). Changed revision → it writes nothing and returns as if no release were known; the next check runs with the current state. Residual window: a save that lands between this re-read and the write can still be followed by one stale record, which the save's own clearing does not see; its effect is bounded to one wrong notice or one unusable package until the next check, and every later check corrects it. Recorded as accepted (D12).

### Credential-safe error handling

- The error record `sfx_github_updater_last_error` becomes `['rejection' => null|{code, category, revision, time}, 'last_failure' => null|{code, category, revision, time}]`, categories auth|not_found|forbidden|rate_limited|unexpected|invalid_response|transport. A blocking category (auth, not_found, forbidden) is written to `rejection` and stays there until a validated success or a confirmed save/delete; every failure is also written to `last_failure`. A later transient failure therefore never hides a rejection. No response body, no transport message, no header is stored. An old-format value from today's code (`code`/`message`/`time`) is ignored and overwritten.
- The category is decided at receipt (`rate_limited` from GitHub's 403/429 with a zero `X-RateLimit-Remaining` header or its rate-limit message), then the body is discarded.
- `error_log` and the debug log get one line per failure: `code` and `category` only. The debug log no longer prints response bodies or full responses. Existing debug lines that print URLs stay (URLs carry no token).
- The debug page renders each category as a local, translated message; it never renders a stored body.
- Download errors are returned as `WP_Error`s with a local message per case (asset request rejected with HTTP code, no location, empty file, write failed, CDN download failed with HTTP code). The CDN step carries no token, so its 1 KB error data (Fact 5) cannot hold it.
- "Clean log" in the live run means: no PHP warning, notice or fatal from the theme, and no line containing any 8-character substring of the token's secret part (the token minus its public type prefix `ghp_`, `gho_` or `github_pat_`); the updater's one-line failure entries and its URL lines are expected.

### Package choice

One helper, used by `modify_transient` and the details popup:

- token stored and a `.zip` asset exists → the asset's API `url` (`https://api.github.com/repos/dsnger/sfx-bricks-child/releases/assets/<id>`);
- no token and a `.zip` asset exists → its `browser_download_url` (today's behaviour, AC-3);
- no `.zip` asset → `zipball_url`, without a token (works only while the repository is public; every release from `bin/release.sh publish` carries a ZIP asset).

### Download

- `upgrader_pre_download`: `$reply !== false` → return it. Package is this repository's API asset URL (exact host `api.github.com`, path `/repos/dsnger/sfx-bricks-child/releases/assets/<digits>`, the existing dot-segment guard kept): with a token, run the two-step download (Fact 2) and return the temp file or a `WP_Error`; without a token (a package from before a delete), return a `WP_Error` "Token fehlt" instead of letting WordPress fetch the JSON. Every other package: return `$reply` untouched.
- The `http_request_args` token injection is removed. The token is sent in exactly two kinds of request, both to `api.github.com` for this repository and both with redirects off: `releases/latest` and the asset URL (AC-9).

### Admin notice on a rejected check

- When the last error's category is `auth` (401), `not_found` (404) or `forbidden` (403, not rate-limited), users with the capability above see a warning on every admin screen: theme updates are blocked, the likely cause (no token, wrong or expired token, or missing read access), and a link to the updater page. `rate_limited`, `transport`, `unexpected` and `invalid_response` show only on the updater page (today's public-repository sites without a token hit rate limits now and then).
- It disappears after a validated successful check or a confirmed save/delete.
- A failed download surfaces through WordPress's own update error, with the message from the `WP_Error`.

### Strings and page text

- New and changed user-facing strings use the `sfxtheme` text domain (invariant 4); German wording as the theme already handles it (the builder checks `languages/`).
- The `wp-config.php` instructions (:369–384, :457) are replaced by short instructions for the form: a fine-grained token, resource owner `dsnger`, only `dsnger/sfx-bricks-child`, `Contents: read`, no expiry or a noted renewal date.

## Verification (story AC → evidence)

- **Battery (`./quality.sh`)**, tests in the style of `tests/github-updater-token-scope-test.php` (stubbed WordPress):
  - token read only from the option, constant ignored, no token property kept (AC-2);
  - save/delete refused without capability, without nonce, with a foreign nonce; multisite capability (AC-5);
  - invalid input rejected and not echoed; empty input no change; failed write / failed delete / unchanged value reported without success (AC-4);
  - page HTML and notices never contain the stored token, with a token and with a defined constant (AC-4);
  - a reflected credential (token, URL-encoded token, token inside JSON) in an error body and in a `WP_Error` transport message never reaches `error_log`, the debug log, the last error or the page (AC-4);
  - release validation: 200 with `{}`, a JSON array, invalid JSON, a non-version tag, a valid tag with no package, assets with non-string fields, missing `published_at`/`body` → failure or safe defaults as specified, error record kept on failure, no PHP warning or type error (AC-8);
  - a rejection followed by a timeout or a rate limit keeps the blocking notice; a later validated success clears it (AC-8);
  - package choice per case (AC-3, AC-7);
  - two-step download: token on step 1 only, `redirection` 0 on step 1, no `Authorization` on step 2, `200` body path, missing location, empty body; non-own repo, other host, `api.github.com.evil.example`, encoded dot segment and an asset path with non-digits left untouched; `$reply !== false` passed through; own asset URL without a token → `WP_Error` (AC-9);
  - `releases/latest` sent with `redirection` 0 when a token is stored; a 3xx (to another repository, to a foreign host) is a failure and nothing is followed (AC-9);
  - stale revision: with a primed option cache, a check started before a save, a replacement, a delete, or a delete followed by a new save writes no error record and returns no package, for both a success and a failure result (AC-4, AC-8);
  - notice shown for auth / not_found / forbidden, not for rate_limited or success; capability check (AC-8);
  - option in the purge list, absent from export; on a stubbed multisite a purge on a subsite, or on the main site without `manage_network_options`, leaves the network token and error record in place, and a purge on the main site by a super admin deletes both (AC-6);
  - multisite stubs: token and error record read and written through the network option API from a subsite and from the main site; form and notice require `manage_network_options`; notice also on `network_admin_notices`; the "theme not active on the main site" note (AC-5, AC-8).
- **Counterfactual check:** each security test fails against a deliberately broken variant (token echoed, nonce skipped, token sent on step 2, foreign host accepted, redirect followed on the release check, body stored in the last error) — run once, recorded.
- **Encryption (amendment, AC-12, AC-13):** round trip; after a save by the amended version the stored option holds no plain token and no 8-character slice of it; a v0.44.0 plain record keeps its bytes until a confirmed save or delete, then is gone; a delete whose row survives (any record kind, single site and multisite) or whose read fails reports `failed` without clearing status or `update_themes`; wrong salt → no token, unreadable state, no header sent, no warning; v0.44.0 plain record → unreadable; damaged envelopes (missing key, extra key, wrong kid, non-canonical base64, short nonce, cipher outside bounds, flipped byte) → unreadable without warning; sealing throws → `encrypt_failed`, nothing written; counterfactual: storing plain or skipping the kid check makes a test fail.
- **Live rehearsal on the DDEV test site** (`bin/test-instance.sh`), against a private test repository, before merge (AC-10). Rehearsal artifacts: three ZIPs built from `SHIPPED` with `$github_url` set to the test repository in the built copy only (never committed): R0 = today's `main` code at a test version, R1 = this branch as the bridge, R2 = this branch at a higher version. Each step records the repository actually contacted (debug log URL) and the installed version.
  1. Test repository public, releases R0 and R1. Site on R0 with a valid `SFX_GITHUB_TOKEN` → updates to R1; site on R0 without the constant → updates to R1 (AC-1). Site on R0 with a revoked token in the constant → the update check fails; removing the line lets it update to R1 (the rollout's recovery path, AC-1).
  2. After R1: settings and modules unchanged, constant ignored, hint shown (AC-2).
  3. Release R2 while public, option empty → R1 finds and installs R2 without a token (AC-3). Then reinstall R1.
  4. Enter a fine-grained token scoped to the test repository with `Contents: read`. Make the test repository private. Check → R2 found; update installs from the private repository via the asset URL; site works (AC-7, AC-10).
  5. Wrong token, then deleted token → blocking notice, site works, log clean per the definition above (AC-8).
  6. A fine-grained token scoped to a different repository, before and after the flip: passes while public, rejected (`not_found`) once private — confirms Fact 3 and the rollout's step 2 check.
  7. On a local DDEV multisite (main site and one subsite on the child theme at R1, a second subsite on another theme), repository private: the super admin enters the token on the main site; the network-admin theme update screen shows R2 and installs it; the blocking notice appears on network admin and site admin for a wrong token; a site admin without `manage_network_options` sees neither form nor notice; a purge on a subsite leaves the token in place, a purge on the main site by the super admin removes it. If no multisite test site exists, creating one locally is part of the plan.
  Evidence goes to `docs/superpowers/evidence/2026-12-05-private-repo-updater-rehearsal.md` and the PR body.
- **AC-11:** the rollout checklist below goes into the PR body and the CHANGELOG entry.

## Rollout checklist (Daniel's manual steps, AC-11)

1. After merge (his "ja") and release (his "ja"): publish the bridge release while the repository is still public.
2. Create one fine-grained token: resource owner `dsnger`, repository access "Only select repositories" → `dsnger/sfx-bricks-child`, `Contents: read`, no expiry (or a calendar reminder). In GitHub's token settings, confirm the repository selection and the permission once — a check on the sites cannot see this while the repository is public (Fact 3); the same token is on every site, so one check covers all.
3. On every site: open the updater page. If it shows a failed connection while the repository is public, remove the `SFX_GITHUB_TOKEN` line (an expired or revoked old token blocks today's updater) and check again. Update to the bridge release.
4. On every site: enter the token, confirm "Token gespeichert" and a successful connection (a wrong or mistyped token already fails here), remove the `SFX_GITHUB_TOKEN` line.
5. For each multisite network: confirm the child theme is the main site's active theme (the updater page says so if not); enter the token once, as super admin, on the main site's updater page.
6. Only when every site and network has steps 3–5 done: flip `dsnger/sfx-bricks-child` to private.
7. On every site, open the updater page (it runs a fresh check) and confirm it shows a successful connection with the latest version number; note it per site. Anything else — a warning, a timeout, "unexpected" or "invalid response" — counts as not done: retry once, and if it stays, flip the repository back to public (reversible), fix that site, repeat from step 6.
8. The old token from `wp-config.php`: before revoking it, check whether it is also used elsewhere (SFX plugins read their own constant `SFX_FEEDBACK_GITHUB_TOKEN` and settings; other automation). Revoke it only once nothing else uses it.

## Decisions (my calls, open to Daniel's correction)

- **D1** Approach A: extend the existing updater and its page; no feature module, because a module can be switched off and updates must not be.
- **D2** Option `sfx_github_updater_token` holding token and revision; not in REST.
- **D3** Token format check `^[A-Za-z0-9_]{20,255}$`; no separate live check on save — the updater page's connection test runs after the save, with the saved token.
- **D4** Always `Bearer`; `X-GitHub-Api-Version: 2022-11-28`.
- **D5** Without a token, keep today's `browser_download_url` package; with a token, the API asset URL. Save/delete clears `update_themes`; a package from before the change that no longer fits fails with a clear message and the next check fixes it.
- **D6** Remove the `http_request_args` injection; redirects off on every request that carries the token.
- **D7** Blocking notice for auth / not_found / forbidden only.
- **D8** A defined `SFX_GITHUB_TOKEN` gets a hint on the updater page, never its value.
- **D9** Multisite in scope (Daniel, 2026-12-05): network option API for all updater state; `manage_network_options` on multisite; supported setup = theme active on the main site (today's implicit condition, now stated and shown); no network-admin settings screen — the form sits on the main site's updater page; the notice also on network admin screens; `DataPurge` deletes the network records on multisite only on the main site by a super admin (Daniel, 2026-12-05).
- **D10** Live rehearsal against a private test repository with rehearsal ZIPs, because the real repository can only be flipped once and AC-10 asks for proof before the flip. Creating that test repository, its fine-grained tokens and its visibility switch are actions on Daniel's GitHub account and go into the plan's list of human actions.
- **D11** Errors are stored and logged as code + category only (Gate A pass 1); the raw-body debugging this removes is replaced by the category messages.
- **D12** A random token revision plus a cache-bypassing re-read guards against stale results instead of a lock — a lock would add a second state to purge and could block the update check. The remaining window (between re-read and write) is accepted: at most one wrong notice or unusable package until the next check.
- **D13** The builder check of `superpowers:brainstorming` is covered by Gate A (Codex), which reviews the same text for buildability.

- **D14** (2026-12-06) Envelope and key derivation as in Daniel's plugins (fleet format `v/kid/nonce/cipher`), info string `sfx_bricks_child_github_token/v1`, plus the plain `revision` kept from D12.
- **D15** (2026-12-06) Changing the WordPress security keys makes the stored token unreadable by design; it then counts as no token and the page asks for re-entry. No attempt to keep old keys.
- **D16** (2026-12-06) A plain record saved by v0.44.0 is not migrated on read: it counts as unreadable and is replaced at the next save or removed by delete. Reason: no write on a read path (cron, front end), and v0.44.0 was out only hours before this change; the hint tells the administrator what to do.
- **D17** (2026-12-06) No plain fallback when encryption fails: saving is refused (AC-13).
- **D18** (2026-12-06) The fresh read-back after a save decrypts, so a write that stored something unreadable is reported as failed, not saved.
- **D19** (2026-12-06, orchestrator for Daniel, answering Gate A cycle encr6t4kq2 pass 2 finding 1) When `AUTH_KEY` or `AUTH_SALT` is missing from `wp-config.php` or is WordPress' placeholder, `wp_salt` keeps the keys in the database, so a database dump alone opens the envelope. Known limit, same as the plugins: saving stays allowed; the updater page shows a hint that the token is then only as safe as the database and the keys belong in `wp-config.php`. Recorded in the CHANGELOG.

## Left to the builder

- Exact page and menu labels, notice wording and layout, within `DESIGN.md`.
- Whether the form handler and the error normaliser live in the updater class or small helpers next to it in `inc/`.
- How the rehearsal ZIPs are built (a script in the scratchpad or `tests/support/`, following AGENTS.md's harness rules if it lands in the repository).

## Open

- Rights of the token currently on the sites — Daniel does not know yet; affects rollout step 8 only.
- Number of sites and networks, and whether the child theme is the main site's theme on each network — affects the rollout, not the build.

## Sources and impact boundary

- Read: story; handover; `inc/GitHubThemeUpdater.php`; `functions.php:40–133`; `inc/DataPurge.php:55–130, 360–420`; `inc/ImportExport/AdminPage.php` (export is an explicit list); `sfx-feedback/includes/class-sfx-feedback-updater.php` and its settings field; `AGENTS.md`; `.claude/review-gates.md`; `.claude/living-docs.md` (head); `style.css` header.
- Library APIs: PHP sodium (`sodium_crypto_secretbox`, `sodium_crypto_secretbox_open`) and `hash_hkdf` via Context7 (`/websites/php_net_manual_en`, current manual; PHP ≥ 8.0 per `style.css`). WordPress `wp_salt('auth')` via Context7 (`/websites/developer_wordpress_reference_functions`, current reference: returns AUTH_KEY . AUTH_SALT, or values generated and stored as network options when the constants are missing or duplicated). The `sodium_compat` loader: Context7 has no WordPress 6.1 version indexed (versions offered: 5.2, 6.0, 6.4, 6.9, 7.0, 7.1), so the fallback is the WordPress source — `wp-includes/compat.php` requires `sodium_compat/autoload.php` (seen in the local 7.1 install, line 451); WordPress bundles `sodium_compat` since 5.2, before the theme's minimum 6.1. Not relied on for safety: AC-13's refusal covers an install where sealing still fails. WordPress 6.1 source read 2026-12-06 (`WordPress/WordPress` at ref `6.1`): `wp-includes/pluggable.php:2389` `wp_salt()` rejects the placeholder, its translation and duplicated security constants, prefers `SECRET_KEY`/`SECRET_SALT` over a rejected `AUTH_*` value and otherwise reads or creates the network options — the rule `UpdaterToken::salts_in_config()` mirrors; `wp-includes/compat.php:341–343` requires `sodium_compat/autoload.php` when `sodium_crypto_box` is missing, and `sodium_compat/lib/php72compat.php:934, 958` defines `sodium_crypto_secretbox` and `sodium_crypto_secretbox_open`. WordPress HTTP, option and upgrader APIs via Context7 (current docs) and the WordPress 6.1 source as the version-pinned fallback (Fact 5); GitHub REST `2022-11-28` releases endpoints, behaviour from the live probe (Facts 1, 6).
- Impact: `inc/GitHubThemeUpdater.php`, `inc/DataPurge.php`, `functions.php` only if the page wiring needs it, tests, `README.md` (:94 token instructions), `CHANGELOG.md`, the language files. No change to `bin/release.sh`, modules or the feature registry.
