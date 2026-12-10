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

## Other modules (reported, not changed)

wp-admin's jQuery requests get the flag from Polylang's prefilter. Two other admin scripts call
admin-ajax with `fetch()` and miss it: the Custom Dashboard note save
(`inc/CustomDashboard/assets/dashboard-script.js`) and the shared post picker of Markdown and Redirects
(`assets/js/backend/post-picker.js`). Under Polylang their replies are translated in the front-end
language; whether Polylang also filters the picker's post search by language was not checked. Tracked
in `todos.md`.
