# Sicherheits-Check texts in the front-end language under Polylang — reproduction

Local DDEV site `sfx-bricks-child`, WordPress 7.2, Polylang 3.9.2 (languages de = default, en),
site language de_DE, admin user DevAdmin with German interface. Theme files copied from this
branch; the site was restored afterwards (theme 0.44.1 copy, Polylang inactive, de_DE).

## Cause

Polylang decides in `Polylang::is_ajax_on_front()` (`src/class-polylang.php`) that an admin-ajax
request without `pll_ajax_backend` is a front-end request. For those, `PLL_OLT_Manager`
(`src/olt-manager.php`) reloads all translations in the front-end language — taken from the
`pll_language` cookie, else the default language. wp-admin's jQuery requests carry the flag
through Polylang's ajax prefilter; the Sicherheits-Check posts with `fetch()` and did not, so
every text a run saved was translated in the front-end language.

## Runs

| Run | Constellation | Saved texts | Screenshot |
|---|---|---|---|
| before (main 474ec89) | Polylang on, `/en/` visited (cookie `en`) | English, e.g. "/wp-content/debug.log — publicly readable — remove it or block access at once"; date "December 10, 2026" | [before](2026-12-10-sitecheck-locale-before.jpg) |
| after (this branch) | same | German, e.g. "/wp-content/debug.log — öffentlich lesbar – sofort entfernen oder den Zugriff sperren"; date "Dezember 10, 2026" | [after](2026-12-10-sitecheck-locale-after.jpg) |
| control (this branch) | Polylang off, site en_US, user de_DE | German (only plugin names English) | — |

The control shows WordPress alone uses the user's language in admin-ajax; the fault needs Polylang.

## Other modules (fixed in the same change)

wp-admin's jQuery requests get the flag from Polylang's prefilter (it adds it to string and plain-object
data; every jQuery admin-ajax call in the theme sends a plain object). Two other admin scripts called
admin-ajax with `fetch()` and missed it; both now send `pll_ajax_backend=1`:

- **Post picker** (`assets/js/backend/post-picker.js`, Redirects target and Markdown "leave a page out").
  Polylang on, cookie `en`, two test pages "SFX Pickertest DE" (de) and "SFX Pickertest EN" (en),
  search "Pickertest" on the Redirects page against `sfx_redirects_search`:
  without the flag only `SFX Pickertest EN` was found and an error read "Unknown content type.";
  with the flag both pages were found and the error read "Unbekannter Inhaltstyp.".
  The picker with the changed script lists both pages: [screenshot](2026-12-10-picker-all-languages.png).
  The Markdown page did not load the picker on the local site, so its endpoint was not called live;
  it uses the same script.
- **Polylang's admin language filter** (Gate B p8lladdx pass 1): with the flag the request counts as
  admin, where Polylang still applies the language chosen in its admin-bar filter. With the filter set
  to Deutsch, the Redirects search found only `SFX Pickertest DE`. The Redirects post and term queries
  now pass `lang => ''` when Polylang is active, as the Markdown picker already did; then both pages were
  found with the filter still on Deutsch: [screenshot](2026-12-10-picker-admin-filter.jpg). The term
  query was not checked live (unit test only).
- **Custom Dashboard note** (`inc/CustomDashboard/assets/dashboard-script.js`): `sfx_save_user_note`
  with an invalid nonce answered "Security check failed." without the flag and
  "Sicherheitsprüfung fehlgeschlagen." with it.

The two test pages and the admin filter were removed and Polylang deactivated afterwards.
