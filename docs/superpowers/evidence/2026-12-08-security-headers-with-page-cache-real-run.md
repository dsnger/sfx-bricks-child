# Security headers with page cache — real run (Task 10, AC-13)

Date: 2026-12-08. Plan: `docs/superpowers/plans/2026-12-08-security-headers-with-page-cache.md` Task 10.
Site: throwaway DDEV project `sfx-proof-headercache` (Apache 2.4.68 with PHP-FPM 8.2, WordPress,
WP Fastest Cache 1.5.5, Bricks 2.4.6), deleted after the run. mod_php: a `php:8.2-apache` container,
removed by the harness' `trap`. Nothing ran against a live site.

Theme copies came from `git archive` of the `SHIPPED` entries: `main` at `bcaa83b` for the
counterfactual, the branch at `46ce94b` for everything after. Requests went inside the web
container straight to Apache over TLS (`curl --resolve <host>:443:127.0.0.1 --max-time 10`), except
where "via the router" is named: that path enters Apache as plain HTTP from DDEV's router, so WP
Fastest Cache's `RewriteCond %{HTTPS} on` does not match and the plugin answers from PHP before
the theme (`<!-- via php -->`).

The `.htaccess` under test held WP Fastest Cache's block, the WordPress block, the image
optimizer's MIME block and hand-written lines (`<FilesMatch "\.pdf$">` with `Header set
X-Robots-Tag`), with **no final newline**. "Bytes outside the block" means the file with the
`# BEGIN/END SFX Security Headers` lines and everything between them cut out, compared with `cmp`.

## Counterfactual on `main` (before)

| Answer | Status | Module headers |
|---|---|---|
| `/sample-page/` from the cache file (`WP Fastest Cache file was created` in the body) | 200 | **0** |
| `/sample-page/` via the router (`via php`) | 200 | **0** |
| `style.css` | 200 | **0** |
| image (`proof-image.webp`) | 200 | **0** |
| PDF | 200 | **0** |
| PHP page (`/hello-world/?nocache=1`) | 200 | 13 |
| 301 (`/sample-page`) | 301 | 13 |
| 404 | 404 | 13 |
| `/wp-login.php` | 200 | 3 |
| `/wp-json/` | 200 | 2 |

## Branch, switch on (after)

| Answer | Status | Module headers |
|---|---|---|
| `/sample-page/` from the cache file | 200 | **13**, each once, values identical to `main`'s PHP page |
| `/sample-page/` via the router (`via php`) | 200 | 0 — out of scope (AC-1 narrowed), reported red, see below |
| `style.css`, image, PDF | 200 | **13** each, once, identical to `main`'s PHP page |
| PHP page, 301, 404, `/wp-login.php`, `/wp-json/` | as before | unchanged against `main` (same header lines) |

The cached page after the switch-on carried: Strict-Transport-Security `max-age=63072000`,
Content-Security-Policy `upgrade-insecure-requests;`, X-Frame-Options `SAMEORIGIN`,
X-Content-Type-Options `nosniff`, Cross-Origin-Embedder-Policy(-Report-Only),
Cross-Origin-Opener-Policy(-Report-Only), Cross-Origin-Resource-Policy, Access-Control-Allow-Methods,
Access-Control-Allow-Headers, Referrer-Policy, X-Permitted-Cross-Domain-Policies — and still WP
Fastest Cache's own `Cache-Control` from its `FilesMatch`.

- **CSP change reaches the cached page (AC-6):** `sfx_csp` set to `upgrade-insecure-requests;
  frame-ancestors 'self'`, next admin request → the re-created cache file and the PHP page both
  answered `Content-Security-Policy: upgrade-insecure-requests; frame-ancestors 'self'`.
- **"via php" red (AC-9):** Check now on the module page and the Site Check `security_headers`
  item both reported every header "fehlt" on the cached home page and "kommt an" on `style.css`,
  with the cause text naming WP Fastest Cache's `via php` and the remedy (screenshots 3 and 7).

## `.htaccess` bytes and metadata (AC-3, AC-4, AC-14)

| Step | Trigger | Result |
|---|---|---|
| Branch theme installed, frontend request, `wp cron event run --due-now`, switch off | — | file byte-identical (nothing written) |
| Switch on | settings via WP-CLI, then admin request | block written at the top; bytes outside identical |
| Switch on | settings form in the browser | block written; bytes outside identical |
| CSP update | admin request | block replaced; bytes outside identical |
| Switch off | setting change | block removed; file byte-identical to before the switch-on (sha256 `d7894426a8f23dee…`, 2,503 bytes, no final newline kept) |
| Module disabled (General Theme Options) | option change | block removed; file byte-identical |
| Rollback (below) | admin request | file byte-identical to before the write |
| Hand-deleted block + WP Fastest Cache settings saved (it rewrote its block) | next admin request | block restored (AC-5); bytes outside identical to WP Fastest Cache's new file |
| `.htaccess` read-only (`chmod 400`), CSP changed in the form | — | nothing written; notice "Server-Header veraltet … die .htaccess ist nicht beschreibbar" with link (screenshot 4) |

Inode, owner, group and mode (`stat -c '%i %U %G %a'` in the container: `1648601 daniel dialout
600`) were unchanged after create, update and remove.

## Rollback live (AC-4)

A test-only mu-plugin on the throwaway site hooked `pre_http_request`: on the first origin-proof
request after the state recorded `write_started`, it inserted `ThisIsNotADirective on` into the
theme's block (one shot). The theme's own requests during that admin request:

```
200 https://…/                                     canonical URL
200 https://…/?sfx-hc=…                            before: page
200 https://…/wp-content/themes/sfx-bricks-child/style.css?sfx-hc=…
404 https://…/sfx-security-header-missing-…        before: comparison
500 https://…/?sfx-hc=…                            after the write: page
500 https://…/wp-content/themes/sfx-bricks-child/style.css?sfx-hc=…
500 https://…/sfx-security-header-missing-…
200 https://…/?sfx-hc=…                            after the rollback
200 https://…/wp-content/themes/sfx-bricks-child/style.css?sfx-hc=…
404 https://…/sfx-security-header-missing-…
```

Apache logged `/var/www/html/.htaccess: Invalid command 'ThisIsNotADirective'`. State:
`rolled_back`, reason `site_failed`, seen `page: status (HTTP 500); style.css: status (HTTP 500);
comparison: no usable answer (HTTP 500)`, nothing seen after the rollback. A direct request before
answered 200 and after answered 200; the file was byte-identical to before the write.

## mod_php (AC-2)

`php:8.2-apache` with `php_module` and `headers_module`, `AllowOverride All`, the generated block
as `.htaccess`, an `index.php` sending only `X-Frame-Options`:

| Answer | X-Frame-Options | Referrer-Policy | HSTS |
|---|---|---|---|
| `/style.css` | 1 | 1 | 1 |
| `/image.png` | 1 | 1 | 1 |
| `/index.php` | 1 (PHP's) | 0 | 0 |
| `/` | 1 (PHP's) | 0 | 0 |

## nginx / unknown server (AC-8)

A test-only mu-plugin set `$is_apache = false; $is_nginx = true` on `plugins_loaded`. The module
page showed server "nginx", the switch disabled with "Dein Server läuft mit nginx, und nginx liest
keine .htaccess …", and the nginx `add_header … always;` snippet with the current values
(screenshots 5 and 6).

## Found and fixed in this run

Under WP-CLI (and a system cron running `wp cron event run`) WordPress sets neither `$is_apache`
nor `$is_nginx`, so the reconcile recorded "refused: this server does not read the .htaccess" — a
wrong reason that the outdated notice would have shown in wp-admin. Fixed in `46ce94b`: with an
unknown server under the CLI and no `SERVER_SOFTWARE`, the reconcile records nothing and the next
admin request reconciles; a named non-Apache server is still refused
(`tests/security-header-server-sync-test.php`). Re-run on the site: the CLI switch-on wrote nothing
and left no state, the next admin request wrote the block.

## Observations, not changed

- Disabling the module deletes its settings (existing behaviour on `main`, `GeneralThemeOptions`
  → `Settings::delete_all_options()`); the switch is deleted with them.
- After a rollback the switch stayed on, so the write was retried at the next reconcile (admin every
  5 minutes, daily cron), as the spec's retry rule said; on a server where the block itself breaks
  the site, each retry gave visitors 500 for the length of one probe (about a second here).
  **Changed afterwards** (orchestrator, msg_9ad801415f33; story fourth change record, AC-15): after
  such a rollback the sync is paused until Try again or a settings change; see "Second run" below.
- On nginx the disabled checkbox is not submitted, so saving the form there stores the switch as off.

## Second run: pause after a rollback and the Site Check summary

The same throwaway project was set up again (Apache-FPM, WordPress, WP Fastest Cache, Bricks, the
theme from `git archive` of `a300394`, then the working tree's `inc/` for the Site Check storage fix
below) and deleted afterwards.

- **Pause (AC-15):** with the one-shot break from above, an admin request wrote the block, saw 500,
  took it back (`rolled_back`, `site_failed`; file byte-identical to before). Then, with the throttle
  cleared: one admin request, a `wp-cron.php` request and the daily reconcile hook — the theme made
  **0** requests and wrote nothing; the state stayed `rolled_back`. The module page showed the red
  notice "angehalten – der Server verträgt die Zeilen nicht …" with "Erneut versuchen" (screenshot 8);
  pressing it wrote and checked the block ("Aktuell", screenshot 9).
- **Site Check summary:** one finding "Auslieferung (vom Server geprüft): gecachte Startseite: fehlt
  (13): <all 13 names>; style.css: alle kommen an." with cause, remedy and "Gefundener Seiten-Cache:
  WP Fastest Cache" (screenshot 10); the six per-header browser findings for the same cause are gone.
  "Permissions-Policy: fehlt" stays: the field is empty in the module, so PHP does not send it either —
  a different cause. The first attempt showed the finding cut after about 300 bytes: the Site Check
  stores finding texts with a 300-byte limit. Fixed: a finding a check marks `long` (only this
  summary) keeps up to 1500 bytes (`tests/site-check-runs-test.php`).

## Not covered here

Purge (`DataPurge`) was not run live (unit tests `tests/data-purge-test.php`,
`tests/data-purge-handler-test.php`); the Bricks builder CSP rule (AC-10) and the hand-written
duplicate-header warning (AC-11) were not exercised in this run (unit tests).

## Screenshots

Sent to the orchestrator; kept in the session scratchpad only:
1 switch, 2 after saving (written and checked), 3 Check now ("via php" red with cause),
4 outdated notice (read-only `.htaccess`), 5 nginx snippet, 6 nginx switch disabled,
7 Site Check delivery rows (before the summary change), 8 paused notice with Try again,
9 after Try again, 10 Site Check summary finding.

## Cleanup

DDEV project `sfx-proof-headercache` deleted (`ddev delete -O -y`) and its directory removed, after both runs; the
mod_php container removed by the harness; the earlier mod_php scratch directory removed.
