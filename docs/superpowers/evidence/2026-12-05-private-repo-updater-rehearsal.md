# Live rehearsal — private-repo updater (plan Task 7)

Status: **in progress** — public phase, security checks and purge done on head `5e59151` (after the Gate B repairs); private phase (needs T-ok / T-other) open.

Run 1 (16:30–16:45) rehearsed `669bfb5`. Gate B cycle updr7k2m9q then changed credential, page and popup code (`5e59151`), so per plan Task 8's re-run rule both sites were rebuilt with `setup.sh`, the three rehearsal releases deleted and republished from rebuilt ZIPs, and every step below run again (run 2, 17:44–17:50). The results below are run 2's; run 1 matched them line for line.

## Setup

- Date 2026-12-05. Two disposable DDEV projects (DDEV v1.25.4, Docker Desktop), WordPress 7.1.5 (the version the local test site runs), Bricks 2.4.6 copied from the local test site:
  - `sfx-upd-single` — single site, nginx-fpm; users `admin` (administrator), `editor` (editor).
  - `sfx-upd-multi` — subdirectory multisite, apache-fpm; main site and `/child/` on the child theme, `/other/` on Twenty Twenty-Five; users `admin` (super admin), `subadmin` (administrator of the main site and `/child/`, no `manage_network_options`).
  - `WP_DEBUG_LOG` on; a rehearsal-only mu-plugin logs each outgoing request's URL (query dropped, signed CDN path replaced by `<signed>`), its `redirection` value, whether an `Authorization` header was sent (yes/no, never the value) and the result code.
- Test repository `dsnger/sfx-updater-rehearsal` (public at this stage), releases `v0.42.90` (R0), `v0.42.91` (R1), `v0.42.92` (R2), each with one asset `sfx-bricks-child-<version>.zip`.
- Scripts (scratchpad, not committed): `build.sh`, `setup.sh` (tears both sites down on any failure), `teardown.sh`, `sec.sh`, `lib.sh`.

## Artifacts

Built from `SHIPPED` in `bin/plugin.conf`; `style.css` version and `$github_url` changed in the built copy only.

| ZIP | source SHA | version | URL line | sha256 |
|---|---|---|---|---|
| R0 | `f5d9a5fda780cf354adde1552cc05969e8e45bab` (main, v0.42.1) | 0.42.90 | `dsnger/sfx-updater-rehearsal` | `df947897ff9368ca08af53ac65354480288ec8566fb18f62548d329c565b9f2c` |
| R1 | `5e591512f89e81922a885c33e6d32d42753b8a17` (branch head) | 0.42.91 | `dsnger/sfx-updater-rehearsal` | `7a9acb2623d4f6f48b259352182d1cfef9b617a7400f30b2f8640f4daa9eb47c` |
| R2 | `5e591512f89e81922a885c33e6d32d42753b8a17` (branch head) | 0.42.92 | `dsnger/sfx-updater-rehearsal` | `efa47af837098be5aa94d5302c096002a399e8af816e38521bcb0dbbbb4d973d` |

Run 1's ZIPs (R1/R2 from `669bfb5`) are superseded; ZIP hashes differ between builds of the same SHA (file timestamps).

R0 stands for today's version: `inc/GitHubThemeUpdater.php`, `functions.php` and `inc/DataPurge.php` are byte-identical between `f5d9a5f` and `origin/main` v0.43.0 (`git diff --quiet f5d9a5f origin/main -- …`, exit 0, checked 2026-12-05).

## Results

Secret checks: each fake or real token is checked as four 8-character slices with `grep -c`; only counts are recorded. "leak=0" means no slice was found.

### Public phase — single site (spec steps 1–3)

| Step | Result |
|---|---|
| 1 R0 with an invalid token in `SFX_GITHUB_TOKEN` (stand-in for a revoked one; GitHub answers both with 401) | `releases/latest` sent with `auth=yes` → 401; no update offered. **Pass** (today's updater is blocked by a bad old token). |
| 1 the constant removed | R0 finds R1 (`auth=no` → 200), downloads `browser_download_url` (200), installs; `style.css` 0.42.91, URL line the test repo. **Pass (AC-1, recovery path).** |
| 1 R0 with a **valid** token in the constant | open — needs T-ok. |
| 2 R1 with the constant defined | Page shows the migration hint; the check is sent with `auth=no` (constant ignored); page holds no slice of the constant's value. **Pass (AC-2).** Note: the first page load right after `wp config set` did not see the constant yet (PHP-FPM opcache revalidation); the reload 2 s later did. |
| 3 R2 published, no token stored | R1 finds R2 (`redirection=0 auth=no` → 200), downloads the public asset, installs 0.42.92. **Pass (AC-3).** In both runs the first check after publishing still got v0.42.91 from GitHub's `releases/latest` (GitHub-side caching, also after an unauthenticated `curl` already saw v0.42.92); the retry 20–40 s later saw v0.42.92. Then R1 reinstalled by unzip. |

### Public phase — multisite (plan step 3)

| Step | Result |
|---|---|
| R0 → R1 as super admin from network admin (`network/update-core.php?force-check=1`, then the nonce'd `network/update.php?action=upgrade-theme` link from `network/themes.php`, by `curl` with the super admin's cookies) | "Theme updated successfully."; `style.css` 0.42.91 and the test-repo URL line in the shared theme folder (main site and `/child/`). Requests: `releases/latest` `auth=no` → 200, asset → 200. **Pass.** |
| Settings unchanged (AC-2) | MD5 of every `sfx*` option on the main site and `/child/` before and after: identical; the only addition is `sfx_theme_version_stored` (written by the version-change hook). All three sites and the single site answer 200. **Pass.** |

### Real-app security checks (plan step 4, AC-4 / AC-5) — single site and multisite main site, both on R1

By `curl` with the users' cookies against the running sites (`sec.sh`). Fake tokens in the valid format; identical results on both sites (`sfx-upd-single` with `editor`, `sfx-upd-multi` with `subadmin`):

| Action | Result |
|---|---|
| Save token A (padded with spaces) | `sfx_token_result=saved`, stored value = A (trimmed), "Token saved.", password field `value=""`, leak=0 |
| Admin dashboard after the save | rejection notice shown (the fake token gets 401), leak=0 |
| Replace with B | saved, stored = B, field empty, leak=0 |
| Invalid input `bad token!` | `invalid`, B kept, input not echoed |
| POST without nonce | `denied`, stored value unchanged |
| POST with a foreign nonce (the admin bar's logout nonce) | `denied`, unchanged |
| editor / subadmin, without nonce and with the admin's nonce | HTTP 403, unchanged |
| editor / subadmin open the updater page | no form, leak=0; their dashboard shows no rejection notice |
| Delete | `deleted`, option absent, field empty, leak=0 |
| `debug.log`, request log, full DB dump after the delete | leak=0 each |

On the multisite the token was read and written through `get_site_option` (network); after the delete neither the network nor the main site's option table holds it.

### Purge confirmation (German UI) and purge (AC-6)

Admin users set to `de_DE`; `SFX_THEME_ADMINS` set to `manage_options` so the theme settings page opens.

| Context | Network sentence | Single-site sentence | Any token mention |
|---|---|---|---|
| single site, admin | 0 | 1 ("Außerdem wird das GitHub-Zugangstoken für Theme-Updates gelöscht.") | 1 |
| multisite main, super admin | 1 ("… für alle Websites des Netzwerks gelöscht.") | 0 | 1 |
| multisite `/child/`, super admin | 0 | 0 | 0 |
| multisite main, subadmin | 0 | 0 | 0 |
| multisite `/child/`, subadmin | 0 | 0 | 0 |

Purge by form POST (nonce from the purge form, phrase typed): on `/child/` as super admin → `/child/` settings gone, network token and records kept; on the main site as `subadmin` → report `sfx-options=7`, `wp_sitemeta` still holds `sfx_github_updater_token`, `_last_error`, `_rejection`; on the main site as super admin → `sfx-options=10`, no `sfx_github_updater_*` row left in `wp_sitemeta`. **Pass.**

### Rejection notice placement (multisite, wrong token, repository public)

Wrong (fake) token saved on the main site → connection test "401", German message; rejection `{code 401, category auth}`. Notice "Theme-Updates sind blockiert." shown to the super admin on network admin, the main site and `/child/`; not on `/other/` (the child theme's code does not run on a site using another theme — expected); `subadmin` sees it nowhere. **Pass.**

### Logs

Both sites' `debug.log`: no PHP fatal, warning, notice or deprecation; the updater's lines are code + category only (`SFX theme updater: HTTP 401, auth`); R0's lines from step 1 are the old format (`GitHub API Error: Response code 401 - Response: …`, GitHub's body, which holds no token). Slices of every token used so far in `debug.log` and the request log: 0.

## Open (needs T-ok / T-other)

- Step 1 with a valid token in the constant (R0 → bridge).
- Steps 4–6 (private phase, single site): fine-grained token, repository private, R2 found and installed via the asset URL; wrong and deleted token; T-other before and after the flip.
- Multisite step 7 with the repository private: token on the main site, network update screen shows R2 and installs it.
- Step 6 decision (spec Fact 6, `X-GitHub-Api-Version: 2022-11-28`).
- Teardown.
