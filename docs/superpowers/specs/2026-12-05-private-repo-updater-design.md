# Private theme repo with token settings for the updater — Design

**Date:** 2026-12-05 · **Story:** [docs/superpowers/stories/2026-12-05-private-repo-updater-story.md](../stories/2026-12-05-private-repo-updater-story.md)
**Profile:** risk high; security high; evidence battery+check+verification+abuse-path (from the story header)
**Gate A:** runs — risk high, security high
**Checkpoints:** merge (no merge to `main` and no release without Daniel's explicit "ja")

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
- **Non-goals:** licensing; a release-script change; a separate release repository; multisite-specific handling (see Decisions D9); rewriting the updater's debug logging or version detection.
- **Anti-goals:** any path where the token reaches a host other than `api.github.com` for this repository (AC-9); any output of the token (AC-4); a site that silently stops getting updates (AC-8); a bridge release that breaks sites on today's version (AC-1, AC-2).

## Facts this design rests on

1. **Today's download link fails for a private repository, with or without a token.** EXTRACTED (probe 2026-12-05 against Daniel's private `dsnger/sfx-feedback-plugin`, release v0.10.0, read-only, with the local `gh` OAuth token, `gho_…`):
   - `browser_download_url` (`github.com/…/releases/download/…`): 404 without auth, 404 with auth.
   - API asset URL `api.github.com/repos/<repo>/releases/assets/<id>` with `Accept: application/octet-stream`: 404 without auth; with auth and no redirect following: `302`, `Location` on `release-assets.githubusercontent.com`.
   - That location without auth: `200`, a valid ZIP (189 048 bytes).
   Not probed: a fine-grained PAT. The plugin updater records that the signed CDN host 404s requests carrying a fine-grained token (`sfx-feedback/includes/class-sfx-feedback-updater.php:20–26`), so the CDN step must go without the token.
2. **The plugins solve it this way** (`class-sfx-feedback-updater.php:47–92`): step 1 asks the API asset URL with the token, `Accept: application/octet-stream`, `redirection => 0`; a `200` body is written to a temp file; a `301/302/307` `Location` is downloaded with `download_url()` and no token. This runs in production on Daniel's private plugins.
3. **Token lifetime.** GitHub docs ("Managing your personal access tokens", fetched 2026-12-05): "Infinite lifetimes are allowed but may be blocked by a maximum lifetime policy set by your organization or enterprise owner." A personal-account fine-grained token can therefore be created without expiry. The permission is `Contents: read` for this one repository — INFERRED (source: the plugin's error text `class-sfx-feedback-updater.php:79` and its production use; the GitHub page itself does not map releases to a permission).
4. **Today's updater** (`inc/GitHubThemeUpdater.php`): token from `SFX_GITHUB_TOKEN` (:32–36); release check `releases/latest` with the token (:167–239); package = first `.zip` asset's `browser_download_url`, else `zipball_url` (:538–548, again :636–645 for the details popup); token injected into the download via `http_request_args` for own-repo URLs (:568–609); failures stored in `sfx_github_updater_last_error` (:206–210) and shown only on the debug page; the debug page (`add_theme_page`, `manage_options`, :304–482) shows `wp-config.php` instructions (:369–384, :457). The updater is created in `functions.php:53–54` and initialised only outside dev mode (:131–133). It is not a feature module and has no feature toggle.

## Approaches

- **A. Extend the existing updater and its existing admin page (chosen).** The token form goes onto the updater's own page; the updater reads the option and gets the plugins' two-step asset download. Smallest change to the code every site runs today; keeps version detection, transient handling and the tested token-scope guard.
- **B. Port the plugin updater class wholesale.** Proven code, but replaces the theme's transient, version and debug handling at once — the largest backwards-compatibility surface, for a bridge release whose one job is not to break.
- **C. A new feature module (`inc/ThemeUpdates/` with Controller, Settings, AdminPage).** Follows the module convention, but a feature module can be switched off in the theme settings, and switching it off would stop updates. The updater is deliberately outside the feature registry today.

Chosen: A, my call (Daniel handed over the how; autonomous run per CLAUDE.md §4).

## Design

### Token storage and settings form

- Option `sfx_github_updater_token`, a plain string, stored with `autoload = false`; not registered with `register_setting(… show_in_rest …)`; added to `DataPurge`'s purge list next to the other updater options; not added to `ImportExport` (export is an explicit list, so absence is the decision; a test pins it).
- The form sits on the updater's existing admin page (today "Theme Updater Debug"; the page title may become "Theme-Updates"). The page shows: token status "gespeichert" / "nicht gespeichert"; a password input that is always empty (`value=""`, `autocomplete="off"`); a save button; a delete action shown only when a token is stored.
- Save and delete are a POST handled before output, requiring `manage_options` and a nonce for its own action (invariant 2). A failed check changes nothing and shows an error notice.
- Save: trim the input; empty input → no change; otherwise it must match `^[A-Za-z0-9_]{20,255}$` (classic `ghp_`, fine-grained `github_pat_`, OAuth `gho_` all fit), else rejected with a notice that does not echo the input. Delete removes the option. Both clear `update_themes` and `sfx_github_updater_last_error`, so the next check runs with the new state.
- The token never appears in any output: not in the page, notices, debug log, `error_log`, the stored last error, or the update transient. The page and the notice show only whether a token is stored.

### Reading the token

- The updater reads only `sfx_github_updater_token`. `SFX_GITHUB_TOKEN` is no longer read (AC-2).
- If `SFX_GITHUB_TOKEN` is still defined, the updater page shows a one-line hint that the line in `wp-config.php` is no longer used and the token belongs in the form; it never shows the constant's value.
- Authorization header: `Bearer <token>` for every token type (GitHub accepts `Bearer` for classic tokens too; the `ghp_` → `token` switch goes).

### Release check and package choice

- The release check is unchanged except for the token source and the header (a token is sent when one is stored, also while the repository is public — harmless and raises the rate limit).
- Package choice (in `modify_transient` and the details popup alike, one helper):
  - token stored and a `.zip` asset exists → the asset's API `url` (`https://api.github.com/repos/dsnger/sfx-bricks-child/releases/assets/<id>`);
  - no token and a `.zip` asset exists → its `browser_download_url` (today's behaviour, AC-3);
  - no `.zip` asset → `zipball_url` (today's behaviour; works only while the repository is public — every release from `bin/release.sh publish` carries a ZIP asset).

### Download

- `upgrader_pre_download`: when `$reply` is not `false`, return it; when the package is this repository's API asset URL (exact host `api.github.com`, path prefix `/repos/dsnger/sfx-bricks-child/releases/assets/`, the existing dot-segment guard kept) and a token is stored, run the plugins' two-step download (Fact 2) and return the temp file or a `WP_Error` with a translatable message. Every other package: return `$reply` untouched.
- The `http_request_args` token injection is removed. The token is then sent only in two requests: `releases/latest` and the API asset URL of this repository, both with redirects off for the asset step (AC-9). The zipball fallback runs without a token.

### Admin notice on a rejected check

- When `sfx_github_updater_last_error` holds HTTP 401, 404, or a 403 whose GitHub message is not a rate-limit message, users with `manage_options` see a warning notice on every admin screen: updates for the theme are blocked, the likely cause (no token, wrong or expired token, or missing read access), and a link to the updater page. Rate-limit 403s keep today's behaviour (no notice), since public-repository sites without a token hit them now and then.
- The notice disappears once a check succeeds (the option is already deleted on success, :216) or after a save/delete.
- A failed download (two-step step 1 or 2) surfaces through WordPress's own update error, with the translatable message from the `WP_Error`.

### Strings and page text

- New and changed user-facing strings use the `sfxtheme` text domain (invariant 4), German translation in the `.po`/`.mo` the theme ships if one exists for other strings — the builder checks how the theme handles German today.
- The `wp-config.php` instructions (:369–384, :457) are replaced by short instructions for the form: a fine-grained token for this one repository, `Contents: read`, no expiry or a noted renewal date.

## Verification (story AC → evidence)

- **Battery (`./quality.sh`)** with new or extended tests in the style of `tests/github-updater-token-scope-test.php` (stubbed WordPress): token read only from the option, constant ignored (AC-2); save/delete refused without capability or without nonce (AC-5); invalid input rejected and not echoed; page HTML never contains the stored token, with a token and a defined constant (AC-4); package choice per case (AC-3, AC-7); the two-step download sends the token on step 1 only, `redirection` 0, step 2 without `Authorization`, non-own and dot-segment URLs untouched, `$reply !== false` passed through (AC-9); notice shown for 401/404/non-rate-limit 403, not for rate-limit 403 or success (AC-8); option in the purge list, absent from export (AC-6).
- **Counterfactual check:** each security test fails against a deliberately broken variant (token echoed, nonce skipped, token sent on step 2, foreign host accepted) — run once, recorded.
- **Abuse paths:** a package URL on another repository, another host, `api.github.com.evil.example`, an encoded dot segment, and a redirect target on a foreign host; a non-admin POST and a cross-site POST to the save handler; the token's absence in the debug log, `error_log` lines and the stored last error after a failed check.
- **Live verification on the DDEV test site** (`bin/test-instance.sh`), rehearsing the real rollout against a private test repository (AC-10, before merge): (1) the installed copy points at a test repository, public, holding a release of today's code and a bridge release of this branch → the test site on today's version updates to the bridge (AC-1, with and without `SFX_GITHUB_TOKEN`), settings unchanged (AC-2), no token needed (AC-3); (2) the test repository is made private → the notice appears (AC-8); (3) a fine-grained read-only token is entered → a further release installs from the private repository and the site works (AC-7, AC-10); (4) wrong and deleted token → notice, site works, `debug.log` clean (AC-8). Only the test site's installed copy has its repository URL edited for this run; the shipped code keeps `dsnger/sfx-bricks-child`. Evidence goes to `docs/superpowers/evidence/` or the PR body.
- **AC-11:** the rollout checklist below goes into the PR body and the CHANGELOG entry's notes.

## Rollout checklist (Daniel's manual steps, AC-11)

1. After merge (his "ja") and release (his "ja"): publish the bridge release while the repository is still public.
2. Create one fine-grained token: resource owner `dsnger`, only repository `dsnger/sfx-bricks-child`, `Contents: read`, no expiry (or a calendar reminder before it expires).
3. On every site: update to the bridge release, enter the token on the updater page, confirm the page shows a successful connection.
4. Revoke the old token that sat in `wp-config.php` on the sites, and remove the line.
5. Flip `dsnger/sfx-bricks-child` to private.
6. On one or two sites, force an update check and confirm no warning appears.

## Decisions (my calls, open to Daniel's correction)

- **D1** Approach A (above): extend the existing updater and its page; no feature module, because a module can be switched off and updates must not be.
- **D2** Option name `sfx_github_updater_token` (matches `sfx_github_updater_last_error`), `autoload = false`, not in REST.
- **D3** Token format check `^[A-Za-z0-9_]{20,255}$`; no live check on save — the updater page already runs a live connection test on every load, which serves as the feedback after saving.
- **D4** Always `Bearer`.
- **D5** Without a token, keep today's `browser_download_url` package; with a token, the API asset URL. A token entered later takes effect because save clears `update_themes`.
- **D6** Remove the `http_request_args` injection; the zipball fallback runs without a token.
- **D7** Notice for 401, 404 and non-rate-limit 403 only.
- **D8** A defined `SFX_GITHUB_TOKEN` gets a hint on the updater page, never its value.
- **D9** Multisite: the option is per site; on a network the update check runs with the main site's option. No network settings page. Known limit, recorded.
- **D10** Live rehearsal against a private test repository instead of the real one, because the real repository can only be flipped once and AC-10 asks for proof before the flip. Creating that test repository and switching its visibility are actions on Daniel's GitHub account and go into the plan's list of human actions.
- **D11** The builder check of `superpowers:brainstorming` is covered by Gate A (Codex), which reviews the same text for buildability.

## Left to the builder

- Exact page and menu labels, notice wording and layout, within `DESIGN.md`.
- Whether the form handler lives in the updater class or a small helper next to it in `inc/`.
- How the test site's copy is pointed at the test repository for the live run (a one-off edit of the installed copy, never committed).

## Open

- Rights of the token currently on the sites — asked of Daniel, unanswered. Affects rollout step 4 only (revoke it), not the build.
- Number of sites and whether Daniel can reach each settings page — affects the rollout, not the build.

## Sources and impact boundary

- Read: story; handover; `inc/GitHubThemeUpdater.php`; `functions.php:40–133`; `inc/DataPurge.php:55–130`; `inc/ImportExport/AdminPage.php` (export is an explicit list); `sfx-feedback/includes/class-sfx-feedback-updater.php` and its settings field; `AGENTS.md`; `.claude/review-gates.md`; `.claude/living-docs.md` (head).
- Library APIs: WordPress core HTTP and upgrader APIs (`wp_safe_remote_get`, `download_url`, `upgrader_pre_download`, `wp_tempnam`) — Context7 lookup owed in the plan for the theme's minimum WordPress version; GitHub REST "Releases / release assets" — behaviour taken from the live probe above, not from memory.
- Impact: `inc/GitHubThemeUpdater.php`, `inc/DataPurge.php`, `functions.php` only if the page wiring needs it, tests, `README.md` (:94 token instructions), `CHANGELOG.md`, the language files. No change to `bin/release.sh`, modules or the feature registry.
