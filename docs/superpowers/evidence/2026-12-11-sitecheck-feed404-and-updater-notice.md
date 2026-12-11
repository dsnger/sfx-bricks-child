# Feed 404 under Polylang and the stale theme update notice — reproduction

Local DDEV site `sfx-bricks-child`, WordPress 7.2, Polylang 3.9.2 (languages de = default, en),
admin user DevAdmin with a German interface. Two faults reported on conrizon.com after theme 0.45.3
(check of 2026-12-11 09:08). The site was restored afterwards (theme 0.44.1 copy, `SFX_THEME_DEV_MODE`
true, Polylang inactive with its earlier options, static front page, WP Optimizer "Disable Feeds" on);
the saved Sicherheits-Check result is the last test run, not the one from before.

## Fault 1 — "Versionsnummern": "Selbst prüfen" with feeds switched off

### Cause

- conrizon.com, as a guest (curl, 2026-12-11): `/` answers 302 → `/de/`; `/feed/` answers 404 with the
  theme's 153 KB HTML error page; `/de/feed/` and `/en/feed/` answer 404 with WP Optimizer's 243/237-byte
  `wp_die` XML ("Feed disabled by WP Optimize.").
- Since 0.45.3 (PR #140) the check's admin-ajax requests carry `pll_ajax_backend`, so Polylang treats them
  as admin requests. There `get_feed_link()` has no language. A probe in admin-ajax on the local site
  (Polylang with a `/de/` prefix for the default language too):
  with the flag `get_feed_link()` = `/feed/`, `pll_current_language()` = false;
  without it `/en/feed/`, `en` (from the `pll_language` cookie). Before 0.45.3 the check therefore read the
  cookie language's feed; since then `/feed/`, which on such a site is no feed but the 404 page.
- That page is larger than the 64 KB the check reads, so it arrives cut; a cut 404 page is no proof that the
  feed is absent (rule 4), so the source became Nicht prüfbar: "/feed/ — der Feed antwortete mit Status 404".
- The same feed URL fed "Für Gäste sichtbare Login-Namen". There a cut HTML error page counts as a closed
  source, so a login in the real feed was missed (false calm).
- The other URLs the checks build (`home_url('/')`, REST, sitemap, `?author=1`, the comparison page) were
  compared run by run below: no other result changed.

### Fix

`Observations::feed_url()`: under Polylang the feed of the default language, through Polylang's links model
(`PLL()->links_model->switch_language_in_link()`; Polylang has no API function for this). Without Polylang,
or when that model is missing, `get_feed_link()` as before. `PLL_Model::get_language()` is reached through
`__call`, so the guard uses `is_callable` (a `method_exists` guard silently fell back to `/feed/` in the first
live run; the unit test now models `__call`).

### Runs (local, Polylang with `/de/` prefix, front page = latest posts, `/feed/` = 119 KB theme 404)

| Run | Code | Versionsnummern | Login-Namen | Screenshot |
|---|---|---|---|---|
| feeds off, before | 0.45.3 (main 6e0e6d1) | Selbst prüfen: "/feed/ — der Feed antwortete mit Status 404" | Hinweis (as after) | [before](2026-12-11-sitecheck-feed-before.jpg) |
| feeds off, after | this branch | Grün: "/de/feed/ — Feed durch den WP Optimizer dieses Themes abgeschaltet" | Hinweis (unchanged) | [after](2026-12-11-sitecheck-feed-after.jpg) |
| feeds on, before | 0.45.3 `inc/` | Selbst prüfen (same) | Hinweis: DevAdmin "öffentlich nicht gefunden", although `/de/feed/` names `DevAdmin` | — |
| feeds on, after | this branch | Grün: "/de/feed/ — WordPress-Version in den geprüften Quellen nicht gefunden" | Gelb: "Benutzer #1: Der Login-Name ist für Gäste sichtbar (Feed)" | [after](2026-12-11-sitecheck-usernames-feed-after.jpg) |

Each before/after pair was compared over every saved finding: only the lines above differ.
That a version in `/de/feed/` is still found (Gelb) is proved in `tests/site-check-outside-checks-test.php`,
not live: the local site removes the generator through WP Optimizer.

## Fault 2 — stale English "Theme Update Available" notice

### Cause

Reproduced with a fixture mu-plugin that answered the GitHub release request with `v0.45.3` and served a
local ZIP, `SFX_THEME_DEV_MODE` set to false (the updater is off in dev mode), and theme 0.45.2 installed;
then the theme alone was updated on update-core.php, as on conrizon. A logger on the transient showed, in the
update request (`update.php?action=update-selected-themes`):

1. `Theme_Upgrader::bulk_upgrade()` deletes `update_themes` (`wp_clean_themes_cache`), then fires
   `upgrader_process_complete`.
2. The updater's `clear_update_transient` runs first on that hook (registered before core's admin filters)
   and finds nothing to delete.
3. Core's `wp_update_themes()` rebuilds the transient; the updater's `modify_transient` compared the release
   with the version read when the request started (0.45.2) and stored `new_version 0.45.3` next to
   `checked 0.45.3`.

The next admin request normally removes it (`check_version_change` sees the stored version change). If an
admin request (heartbeat, a second tab) ran between the file swap and the rebuild, that clean-up had already
happened and the entry stayed until WordPress' next full update check. The run below simulates that request
by setting `sfx_theme_version_stored` to 0.45.3, as `check_version_change` does. Which request it was on
conrizon is not recorded.

### Fix

`modify_transient` reads the installed version from `style.css` when it runs, removes an offer that is not
newer than it (also when GitHub cannot be read), and removes its offer when the release is not newer. The
notice appears only for an offer newer than the installed version; its texts use `sfxtheme`, with German in
`languages/de_DE.po`/`.mo`.

### Runs

| Run | Code during the update | Transient after the update | Notice on the Sicherheits-Check page | Screenshot |
|---|---|---|---|---|
| before | 0.45.2 → 0.45.3 (main) | `new_version 0.45.3`, `checked 0.45.3` | "Theme Update Available: Smilefx Bricks Child Theme version 0.45.3 is available. Update now" | [before](2026-12-11-updater-notice-before.jpg) |
| genuine offer | this branch, labelled 0.45.2 | — | "Theme-Aktualisierung verfügbar: Smilefx Bricks Child Theme Version 0.45.3 ist verfügbar. Jetzt aktualisieren" | [german](2026-12-11-updater-notice-german.jpg) |
| after | this branch, 0.45.2 → 0.45.3 | no offer, `checked 0.45.3` | none | [after](2026-12-11-updater-notice-after.jpg) |

The fix takes effect for updates made from a version that contains it: the request that replaces the theme
runs the old code. On a site still on 0.45.3, an entry left behind goes at WordPress' next full update check,
or at once with "Erneut überprüfen" on Dashboard → Aktualisierungen.
