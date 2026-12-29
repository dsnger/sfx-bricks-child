<!-- markdownlint-disable MD024 -->
# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).


## [Unreleased]

## [0.49.0] - 2026-12-29

### Changed

- Custom Dashboard: the default header is the solid primary color; the gradient is off by default and stays available under Brand & Styling → Welcome Header. Sites that saved their dashboard settings keep what is stored there.
- Custom Dashboard: links, the update line and the status badges use a darkened (light mode) or lightened (dark mode) variant of the brand and status colors, so they reach a contrast of 4.5:1. Surfaces, buttons and icons keep the original color. New CSS variables for "Additional CSS": `--primary-text`, `--success-text`, `--warning-text`, `--destructive-text`.
- Custom Dashboard: "Primary Foreground" and "Secondary Foreground" as header, card or card-hover text now mean black or white, whichever is readable on the chosen background (both ends of a gradient, light and dark mode). On sites with a medium-light brand color (white below 3:1, for example orange, sky blue or light green) this text can change from white to black. Other text color picks are not touched.

### Fixed

- Custom Dashboard: "View Details" (Site Health) had white text on the orange or green button (2.2:1); it is black now (at least 4.5:1 in every state, light and dark). The tip card's white text on a nearly white background is readable again.
- Custom Dashboard: links and buttons no longer turn blue on keyboard focus, which was unreadable in dark mode.
- Custom Dashboard settings: the color preview beside the color selects is visible, "Border Color" also works with the automatic colors, and settings that were never saved give the same colors on the dashboard as the settings page shows.
- Theme settings pages: the on/off switches no longer cover the start of the text beside them for a moment while the page loads.

## [0.48.0] - 2026-12-14

### Added

- General Theme Options → "Theme Preview": new fields "Theme Author" and "Author Link" below the theme name change who this theme names as its author on this site, for sites built for clients. They replace "Daniel Sänger (smilefx.io)" and its link to smilefx.io under Appearance → Themes (the card's "By …", Theme Details, also the Customizer's theme list), while this theme is active. Empty keeps the author and link from `style.css`, so nothing changes until a value is entered. An author name without a link is shown without a link; a link without a name links the original author name to it. The link takes only `https://` or `http://` addresses (a bare `example.com` becomes `https://example.com`). These keep the original author: Dashboard → Updates, the Theme File Editor, the multisite network themes list, Site Health, update e-mails, the REST API and the theme updater's details popup. The values are not exported; the theme data purge deletes them.

### Fixed

- WP Optimizer → "Disable jQuery" no longer applies inside the Customizer preview. Its preview scripts need jQuery: with the option on, the live preview stayed at "Loading …", changes did not show, and every preview load wrote "dependencies that are not registered: jquery" notices to `debug.log`. The normal front end still loads without jQuery.

## [0.47.0] - 2026-12-14

### Added

- General Theme Options → "Theme Preview": new field "Theme Name" changes the name this theme shows on this site, for sites built for clients. It replaces "Smilefx Bricks Child Theme" under Appearance → Themes (card and Theme Details, also the Customizer's theme list), in the Customizer's "Active theme" panel and in the Dashboard's "At a Glance" box, while this theme is active. Empty keeps the name from `style.css`, so nothing changes until a name is entered. Plain text up to 100 characters. Places that read `style.css` directly keep the original name: Dashboard → Updates, the Theme File Editor, the multisite network themes list, Site Health, update e-mails and the REST API; so does the theme updater. The name is not exported; the theme data purge deletes it. Both fields of the tab now have their label above the field.

## [0.46.0] - 2026-12-14

### Added

- Custom Dashboard: the footer line "Made by smilefx.io" can be switched off, and its text and link changed, under Custom Dashboard → General ("Show Footer Line", "Footer Text", "Footer Link"). Empty fields keep today's line; your own text with an empty link shows without a link. Only full `http`/`https` addresses are used as the link. Sites that never touch the fields look exactly as before, also after saving another tab or importing an older export.
- General Theme Options: new tab "Theme Preview" with "Theme Preview Image" replaces this theme's preview image under Appearance → Themes (grid, details and the Customizer's theme list). The image is uploaded into the uploads folder like the Custom Dashboard's agency logo (PNG, JPG or WebP, up to 2 MB; no media-library entry). `screenshot.png` stays untouched, so theme updates keep the setting, and without an image everything looks as before. It applies while this theme is active; the updates page, the multisite network themes list and the REST API still show `screenshot.png`. The field works like the Custom Dashboard's agency-logo field ("Choose Image" / "Remove", the same preview; the logo fields now share its script, which also restores the previous preview when a chosen file is refused); without JavaScript a plain file input and a "Remove image" checkbox do the same. Replacing or removing the image deletes the earlier file and the copies the Image Optimizer made of it, and so does the theme data purge. The image is not exported. The page now also shows WordPress' "Settings saved" and error notices.

## [0.45.4] - 2026-12-11

### Fixed

- Sicherheits-Check on sites with Polylang where the default language has its own prefix too (`/de/`): since 0.45.3 the check read the feed at `/feed/`, which on such a site is no feed but the theme's 404 page, so "Versionsnummern" showed "Selbst prüfen: /feed/ — der Feed antwortete mit Status 404" on a correct site, and "Für Gäste sichtbare Login-Namen" could miss a login shown in the real feed. Both checks now read the default language's feed (for example `/de/feed/`), taken from Polylang's own link handling. A version or login in that feed is found as before.
- Theme update notice: after updating the theme on Dashboard → Aktualisierungen, "Theme Update Available: … version 0.45.3 is available" could stay although 0.45.3 was installed. WordPress rebuilds its list of updates in the request that replaced the theme, and the updater still compared against the version it had read before the files were replaced. It now reads the installed version from the theme's `style.css` at that moment, drops an offer that is not newer than the installed version, and shows the notice only for a newer version. The notice is now translatable and in German on German sites ("Theme-Aktualisierung verfügbar: … Jetzt aktualisieren").

## [0.45.3] - 2026-12-10

### Fixed

- Sicherheits-Check on sites with Polylang: the findings were saved in the language of the site's front end (for an admin who last visited an English page, English) instead of the admin's own language. The check's AJAX requests now carry Polylang's `pll_ajax_backend` flag, so Polylang treats them as admin requests and the texts come in the admin interface's language. Results saved before the update keep their language until the next run.
- Redirects target picker on sites with Polylang: the search found only pages and terms in the front-end language (for an admin who last visited an English page, only English ones), or in the language chosen in Polylang's admin-bar filter. It now finds entries in every language. The messages of this picker, of the Markdown page picker and of the Custom Dashboard note now come in the admin's language too. Same cause as the Sicherheits-Check entry.

## [0.45.2] - 2026-12-10

### Fixed

- Sicherheits-Check, PHP files in the uploads folder: an `index.php` that contains no code — only the opening `<?php`, comments and whitespace, optionally `?>`, at most 512 bytes, or an empty file — now counts as a harmless placeholder (Grün, "harmless placeholder without code") instead of "check it". Before, only the exact line `<?php // Silence is golden` counted, so a protective `<?php // Silence` was marked Gelb. Anything with code or text outside comments is graded as before. The same rule decides whether a folder holding such an index file may be requested for the directory-listing check.

## [0.45.1] - 2026-12-09

### Fixed

- Sicherheits-Check, security headers: the delivery part marks red only when one of the six protective headers (HSTS, CSP, X-Frame-Options — not needed when the CSP's frame-ancestors is 'none' or 'self' —, nosniff, Referrer-Policy, Permissions-Policy) is missing, differs or comes twice on the cached home page or `style.css`. Without a red result the finding is green and one short line: where the protective headers arrive, which column was not checked and why, and how many other module headers (COEP, COOP, CORP, Access-Control-Allow-*, X-Permitted-Cross-Domain-Policies) do not arrive or differ; they are compared, not graded. When the protective headers are set, the check no longer asks to fill or copy them. The Security Header page's check uses the same red rule, says a shared "not checked" reason once above its table and shows the other headers muted as "(neutral)"; a check that measured nothing is no longer red.
- Sicherheits-Check: when the home page redirects on the same site (for example Polylang's `/` → `/de/`), the checks of the home page grade the page it leads to instead of "redirects are not followed".
- Sicherheits-Check: with WP Optimizer's "Disable Feeds" on, the feed counts as switched off (Grün) also when a page cache still serves a stored copy of its error answer; that copy is named so it can be purged. The login-name check closes the feed source the same way.
- Sicherheits-Check, version numbers and login names: in their Info state the steps for what is already done are replaced by one sentence naming what is left.
- Sicherheits-Check, PHP in uploads: the indication (HTTP 403 for a missing `.php` address) now also appears when the theme's 404 page is larger than the 64 KB that are read.
- WP Optimizer, "Disable Feeds": feeds answer 404 instead of 410, because WP Fastest Cache stored the 410 answer and served it afterwards with status 200. Purge the page cache once after updating so stored copies go away.

## [0.45.0] - 2026-12-09

### Added

- Security Header: a new switch, off by default, "Also deliver headers through the .htaccess (pages from a page cache and files)". On Apache the theme then adds its own marked block at the top of the root `.htaccess` that sets the headers on files only (pages a page cache serves as files, images, CSS, JS); PHP responses keep their headers as before. Every other line of the file stays byte for byte. The site is checked before and after each change, and the change is undone if the site stops answering; after such an undo the theme makes no further attempt by itself until you press "Try again" or change a setting. The block is removed when the switch goes off, the module is disabled, the theme is switched or the theme data is purged. nginx, unknown servers and multisite get the lines to add by hand.
- Security Header page: a status panel with "Check now", which measures whether the headers arrive on the cached home page and on `style.css`, and a notice on every admin page while the server lines are outdated.
- Sicherheits-Check, security headers: a server-side delivery part that compares the cached home page and `style.css` with the uncached answer and reports missing, differing or doubled headers in red, in one finding with the cause.

### Fixed

- Sicherheits-Check, .htaccess template: copying the whole tab into the root `.htaccess` no longer takes a site down. The `.git` block is now a root rule that only answers "not found" for `.git` addresses (it used to deny everything, meant for a file inside `.git`). The blocks are grouped by target file with the path as the heading, and the uploads block — which in the root would block `index.php` — sits behind a closed disclosure that names its file, so selecting and copying the page leaves it out; it is not offered at all where the uploads folder holds the site's own PHP files.

### Changed

- Sicherheits-Check, .htaccess template: a block is offered only when the last saved check found a problem it answers (red or yellow); the others are folded with the reason ("no check saved yet", "no problem found", "could not confirm"). `Options -Indexes` is offered only when directory listing was found open, with a warning about error 500. After a check is saved or reset, the tab says to reload the page.
- Sicherheits-Check, PHP in the uploads folder: without the active test, the check now asks the server for a `.php` and a `.txt` address in the uploads folder that do not exist; a 403 for the `.php` against a 404 for the `.txt` shows as "Info: indication — the server blocks .php in uploads" instead of "check yourself". The active test with a real file still gives certainty.

## [0.44.3] - 2026-12-08

### Fixed

- WP Optimizer: with "Disable search", "Disable author archives" or "Disable attachment pages" on, the redirect now goes straight to the home page with its trailing slash (`/de/` on a Polylang site) instead of to `/de`, which WordPress then redirected a second time.

## [0.44.2] - 2026-12-07

### Changed

- Form Styles: the background of a form error message now follows the site's `--error` colour (a light tint of it on `--bg-surface`) when the site sets neither `--form-error-bg` nor `--danger-bg`, instead of a fixed light red. The small triangle under the message now takes the message colour by default (`--form-error-triangle-color` still overrides it); before, it stayed light red on sites that set only `--danger-bg`. Sites that set `--form-error-bg` look as before.

## [0.44.1] - 2026-12-06

### Changed

- The theme updater's GitHub token is now stored encrypted (libsodium secretbox, key derived from the site's `AUTH_KEY`/`AUTH_SALT`, as in the SFX plugins). A token saved with 0.44.0 cannot be read any more: enter it again under Appearance → Theme Updates. If the security keys change, the page asks for the token again. Known limit: when `AUTH_KEY`/`AUTH_SALT` are not set in `wp-config.php`, WordPress keeps them in the database and the token is only as safe as the database; the page then shows a hint.

## [0.44.0] - 2026-12-06

### Changed

- Theme updates from a private GitHub repository: the access token is entered under Appearance → Theme Updates (a fine-grained token for this repository only, Contents: Read-only); on a multisite network once, on the main site, as super admin. The page never shows the saved token. The release check and the download send it as `Bearer` with redirects off; the download fetches the release asset through the API, then the signed file without the token.
- **`SFX_GITHUB_TOKEN` is no longer read.** The updater page shows a hint while the constant is still defined; remove it from `wp-config.php` after entering the token.
- Theme Updates page: GitHub failures are stored and logged as status code and category only, never with the response text. While GitHub rejects the current token (wrong, expired, no access), every admin screen shows administrators (on a network: super admins) a warning with a link to the page.
- Data purge: on a multisite network the update token and its status are deleted only by a super admin purging on the main site; a subsite purge keeps them.
- Markdown for AI agents: "Leave a page out" on the settings page now works like the target picker on the Redirects page and shares its code: choose the post type, then the page from the list (already left-out pages are listed but greyed out), and press "Leave out"; a search box appears for long lists. The left-out pages are shown as a table (title, address, type) with "Include again" as a row action under each title. The page's labels now sit above their fields. The earlier search field with suggestions is gone; without JavaScript, use the checkbox on the page's edit screen.
- Redirects: the target picker's list and search now come from a shared script used by both pages; its behaviour is unchanged.

### Fixed

- Markdown for AI agents: when the left-out list shrinks while a later page of it is being opened, the settings page shows the first page instead of claiming that no page is left out.
- Redirects and Markdown for AI agents: the page pickers' search box no longer searches while Japanese or Chinese text is still being composed; it searches the finished word.

### Rollout (manual steps before the repository goes private)

1. After merge and release: publish this bridge release while the repository is still public.
2. Create one fine-grained token: owner `dsnger`, "Only select repositories" → `dsnger/sfx-bricks-child`, Contents: Read-only, no expiry (or a calendar reminder). Confirm the repository selection and the permission in GitHub's token settings by hand: while the repository is public, a check on the sites passes with any token and cannot see either. The same token goes on every site, so one check covers all.
3. On every site: open the updater page (`themes.php?page=theme-updater-debug`; on the old version it is titled "Theme Updater Debug"). If it shows a failed connection while the repository is public, remove the `SFX_GITHUB_TOKEN` line (an expired or revoked old token blocks the old updater) and check again. Update to the bridge release.
4. On every site: enter the token, confirm "Token gespeichert" and a successful connection (a wrong or mistyped token already fails here), remove the `SFX_GITHUB_TOKEN` line. The page's own connection test is the current result; it counts over any older warning.
5. On every network: confirm the child theme is the main site's active theme (the updater page says so if not); enter the token once, as super admin, on the main site's updater page.
6. Only when steps 3–5 are done on every site and network: make `dsnger/sfx-bricks-child` private.
7. On every site: open the updater page (it runs a fresh check) and confirm a successful connection with the latest version number; note it per site. Anything else — a warning, a timeout, "unexpected" or "invalid response" — counts as not done: retry once; if it stays, make the repository public again (reversible), fix that site, repeat from step 6.
8. The old `wp-config.php` token: before revoking it, check whether anything else uses it (SFX plugins read their own constant `SFX_FEEDBACK_GITHUB_TOKEN` and settings; other automation). Revoke it only once nothing else does.

## [0.43.0] - 2026-12-05

### Added

- Markdown for AI agents: the settings page (Global Theme Settings → Markdown) can now leave a page out of `/llms.txt` and take it back in, without opening the page's edit screen. Type part of a page's title under "Leave a page out" and pick it from the suggestions (keyboard or mouse; without JavaScript a search button lists the matches); each page in the list "Left out of llms.txt" has an "Include again" button. Each click changes only that one page, and the "Leave out of llms.txt" checkbox on the edit screen stays. The list of left-out pages now pages through all of them instead of stopping at 500.

## [0.42.1] - 2026-12-05

### Fixed

- Markdown for AI agents: on an HTTPS admin with an `http://` site address, the settings page showed and checked `http://…/llms.txt` and reported a redirect instead of checking the real page. It now uses the scheme of the current request, as WordPress' own links do.
- Password protection: on Polylang sites with a language prefix (e.g. `/de/`), the path check behind the `/robots.txt` exception and the `/llms.txt` block used the language home instead of the site root. Where WordPress had not already matched the request, `/robots.txt` stayed behind the password. Both checks now use the site root.

## [0.42.0] - 2026-12-04

### Added

- Markdown for AI agents: `/llms.txt` can start with your own intro text (Global Theme Settings → Markdown; Markdown such as links and lists is allowed). A page or post can be left out of `/llms.txt` with the new "Leave out of llms.txt" checkbox on its edit screen (administrators only); its Markdown version stays available, and the settings page lists every page left out. On a Polylang site, `/llms.txt` now lists each language in its own section.
- Markdown for AI agents: a definition list (`<dl>`) in a page now comes out as `- term: value` lines, so an AI agent sees which value belongs to which term. Several terms or values join with commas.

## [0.41.1] - 2026-12-03

### Fixed

- Markdown for AI agents: `/llms.txt` answered 404 on Polylang sites with a language prefix for the default language (e.g. `/de/`). The theme took the site path from `home_url()`, which Polylang turns into the language home for theme code, so it waited for `/de/llms.txt`. The settings page now also links and checks `/llms.txt` at the site root instead of `/de/llms.txt`.

## [0.41.0] - 2026-12-03

### Added

- Editor Prose: new setting "Content width" (e.g. `72ch`) gives the title and all blocks in the editor one centred text column. Empty means the full editor width.

### Fixed

- Editor Prose: in the block editor, nested blocks (list items, blocks inside quote, group, details or columns) and the post title no longer keep WordPress' 840px centred column, so everything starts at the same left edge as on the frontend. Wide/full blocks and flex, grid and constrained layouts keep their widths. Note: on a site that relied on the 840px column, the editor text now spans the full editor width until "Content width" is set.

## [0.40.0] - 2026-11-26

### Changed

- Style modules: colour fallbacks also follow the newer token names. Where a site does not set `--danger`, `--danger-fg` or `--text`, the danger button, form error and remove colours, text buttons and form labels and fields now use `--error`, `--error-fg`, `--text-body` or `--text-title` when the site defines them, instead of a fixed colour. Sites that set the older names look exactly as before.
- Button Styles: `xl` buttons get their own radius token `--btn-xl-radius`; without it they keep the normal button radius as before. Text buttons no longer overwrite the public `--btn-*-padding-*` tokens, so those now appear in the "CSS Variables" list. The Animations list now shows `--animate-delay-step`.
- General Theme Options, Style Modules tab: the developer reference ("External token mapping" fold-outs, token model and cascade-layer notes) is gone. A short text with an example now says how to change a module's look; each module's variables stay listed under "CSS Variables" in its card. The Button Styles card no longer points to a help section that does not exist.

## [0.39.0] - 2026-11-26

### Changed

- Form Styles: a checkbox or radio button now sits on the first line of its label instead of in the middle, which matters for long labels such as a privacy consent; single-line labels look the same. A site can set the new token `--form-option-align` (for example `center`) to change it. Before, the theme forced the middle and a site could not override it.

- General Theme Options: General Options, Style Modules and the Danger Zone are now three tabs, and each option is a card with its title, its description and then the switch, laid out like the WP Optimizer page, so the page stays short. "Save Changes" sits above and below the options and saves both option tabs at once (the Danger Zone keeps its own delete button); after saving, the page opens the tab you were on. Without JavaScript both sections show one below the other.

## [0.38.1] - 2026-11-22

### Changed

- WP Optimizer: "Disable jQuery" is now off by default on new installs. Sites that already saved their WP Optimizer settings keep their choice.

### Fixed

- WP Optimizer: with "Disable jQuery" on, WordPress audio and video players (the Bricks Audio element, the `[audio]` and `[video]` shortcodes, the media widgets) no longer try to load their jQuery-based player skin. They show the browser's own player, as before, and debug mode no longer logs a notice. Playlists (`[playlist]`) still need jQuery.

## [0.38.0] - 2026-11-22

### Added

- Contact Infos: optional structured data (schema.org JSON-LD). The company, locations with opening hours, contact points (new contact type "Contact point for an area") and social profiles are published on every page, or added to the organization entry of Yoast SEO or Rank Math. Off by default; switch it on under Contact Infos -> Structured data. Admins can add a JSON-LD block to a single page. The data purge removes the new settings and fields.
- Markdown for AI agents: published pages and posts of the selected post types (password-protected posts only for visitors who entered the password; not the posts page) can be fetched as clean Markdown (add `?markdown=1`, send `Accept: text/markdown`, or follow the link in the page head), and `/llms.txt` lists your pages for AI tools. Choose the post types under Global Theme Settings -> Markdown, where the "Run checks" button checks llms.txt and the page cache. Off by default: switch it on in General Theme Options. Needs WordPress 6.7 or later. If Yoast SEO or AIOSEO already provides an llms.txt file, that file is used. Works with Bricks: accordion titles, tabs (each title above its content), counters and values Bricks splits across several tags come out readable.

### Fixed

- Password Protection: with the site-wide password on, `/llms.txt` now always goes to the login, also when the address is written differently (such as `/index.php/llms.txt`) or carries a query string such as `?robots=1` or `?feed=rss2`. Before, an SEO plugin's llms.txt (Rank Math) could answer such a request and list the site's page titles and addresses.
- Password protection: the robots.txt exception now applies only to /robots.txt itself, not to any address with ?robots=1.
- Contact Infos, structured data: when the organization or an exclusion cannot be stored, the settings page now says so in an error notice instead of "Settings saved". When the settings of an SEO plugin cannot be read before any plugin is detected, the status no longer shows empty brackets.

## [0.37.0] - 2026-11-15

### Added

- Redirects: the redirects list and the 404 log can show more or fewer entries per page. Set it under *Screen Options* at the top of the page; each user keeps their own number for each list (default 20).

### Fixed

- Sicherheits-Check: a backup, log or `.env` file that is removed while the check runs no longer turns its result green. If the browser was served the file, the check stays red, because the file was public.

## [0.36.1] - 2026-10-26

### Fixed

- Redirects: the redirects list and the 404 log no longer give every column the same width. Short columns (code, hits, dates, origin, enabled) are narrower, so source, target, 404 path and referrer get the room, and a long address breaks inside its cell instead of overflowing it.

## [0.36.0] - 2026-10-22

### Removed

- Unused bundled libraries in `assets/libs/` (Alpine, Flowbite, GSAP, Headless UI, htmx) and the orphan `assets/libs/controller.php`. The theme never loaded them. A site whose own custom code loads one of these files by URL needs its own copy. Lenis stays.

## [0.35.0] - 2026-10-22

### Added

- Media credits: a copyright icon (Media Credits → "Copyright icon"). With the credit style "Icons only" it replaces the copyright text and carries the full notice as its alternative text; "Icons and text" shows both. Without an icon the text stays as before.
- Media credits: Bricks image galleries can show the credit line in each image's caption ("Include galleries", off by default). An image with a copyright shows its credit instead of the WordPress caption; an image without one keeps its caption, with an AI marking added where it has one. The lightbox caption stays plain text, and `no-credit` on a gallery element excludes it.
- Media credits: the `sfx_media_credits_parts` and `sfx_media_credits_line` filters receive `copyright_icon_id`.

### Fixed

- Media credits: a credit filter that asks for the credit it is composing (or renders the same image) no longer recurses until the request fails; it gets no credit inside its own credit.

## [0.34.0] - 2026-10-22

### Added

- Contact infos: with Polylang, every contact field can be translated under Languages → Translations (group "Contact Information"); a translation applies until the original text changes.
- Contact infos: with WPML and its String Translation module, every contact field can be translated under WPML → String Translation (context "sfx-bricks-child contact infos"). The contact post type must stay "Not translatable" in WPML (its default for theme post types). Built from WPML's documentation; not yet tested against a live WPML.

### Security

- Theme updater: the URL-parameter update check is removed; "Force Update Check" on the Theme Updater Debug page remains. Debug logging switches on only for administrators.

## [0.33.0] - 2026-10-20

### Fixed

- Smooth Scroll: scrolling right after a page loads no longer jumps back and forth and then drags (pages whose loading finishes late, such as pages with a map). Smooth scrolling now takes over only once the page has been still for 200 ms and no finger is on the screen, and it leaves a scroll the browser is already running to the browser. An in-page anchor link clicked in that moment still scrolls with its offset.

### Changed

- Releases run through the canonical SFX release script (`bin/release.sh`, two phases: bump, review and merge, publish); the release ZIP is `sfx-bricks-child-<version>.zip` and ships only the files listed in `bin/plugin.conf`.
- The theme no longer loads Composer at runtime: its own autoloader is the only class loader, and the "Composer autoloader not found" admin notice is gone. Parsedown is no longer installed, so the theme's update details show the release notes as unconverted Markdown until the canonical updater replaces the old one.
- `style.css` declares `Requires PHP: 8.0` and `Requires at least: 6.1`.

### Added

- Development mode can be switched on with `define( 'SFX_THEME_DEV_MODE', true );` in `wp-config.php`, beside `.env.local`.
- `bin/test-instance.sh` copies the theme into a local test site and checks that the site and its admin answer.

### Removed

- The old `release.sh`, `release` and `build-theme.sh` scripts and their tests.

## [0.32.0] - 2026-10-12

- Sicherheits-Check: the security header guidance shows its starting values as blocks to copy: a Permissions-Policy, a safe Content-Security-Policy start that breaks nothing, and a stricter version to test on staging first.
- Sicherheits-Check: a Content-Security-Policy beyond the module default and a set Permissions-Policy now count as in order. The module default (upgrade-insecure-requests) shows as Info instead of a warning.
- Sicherheits-Check: a note to clear the page and server cache before "Jetzt prüfen". The manual item on accounts now reads "Ungenutzte Konten und Test-Konten entfernt."
- Sicherheits-Check: HTML pages are read with WordPress' own HTML parser; anything it cannot read with certainty shows as "Nicht prüfbar".
- .htaccess template: an optional block that blocks hidden files such as .user.ini or .htpasswd (nginx text included).
- Security Header: the Bricks builder no longer gets a Content-Security-Policy for users allowed to use it, so a strict policy no longer leaves the builder blank. The outdated X-Content-Security-Policy header is no longer sent.

## [0.31.0] - 2026-10-11

- Sicherheits-Check: new page layout. One verdict for the site at the top, "Jetzt prüfen" on every tab and a reset. Results grouped by what to do (Zu erledigen, Selbst prüfen, In Ordnung), filterable by area. Each check shows one traffic light; its findings are a plain list below it. Checks stay closed until opened.
- Sicherheits-Check: reads this theme's own WP Optimizer switches and no longer suggests a switch that is already on. The switch never replaces the real check: XML-RPC is graded from what the site actually answers.
- Sicherheits-Check: fewer false "Selbst prüfen". A site whose certificate the server cannot verify (local stacks, some hosts) still gets real answers; the HTTPS check still reports an invalid certificate. Large theme 404 pages count as "not reachable". The indexability check is removed.
- Sicherheits-Check: the security header guidance gives concrete starting values for Permissions-Policy and Content-Security-Policy.

## [0.30.0] - 2026-10-11

- New: Sicherheits-Check (Tools → Sicherheits-Check), off by default — enable it under Theme Settings. Checks a site for exposed files (backups, logs, .git, .env), risky settings and launch mistakes (indexing, sitemap, debug, headers), in three sections: Sicherheit, Live-Gang, Aufräumen. Each check explains why it matters and how to fix it; uncertain answers show as "Nicht prüfbar" instead of green.
- New: an optional active test whether PHP runs in the uploads folder (asks first, removes its test file afterwards), and a copy-only .htaccess template. The module itself never writes .htaccess.
- New: a summary box on the WordPress dashboard and in the Custom Dashboard for administrators.
- Custom Dashboard: other modules can add boxes through the filter `sfx/custom_dashboard/widgets`.
- Data purge also removes the Sicherheits-Check data and test files, even while the module is off. Export carries the Sicherheits-Check page lists.

## [0.29.1] - 2026-10-09

- Security: Custom Scripts can only be created and edited by administrators. Before, an Author could publish JavaScript that ran on every page. After updating, check the Custom Scripts list for entries not created by an admin.
- Security: `[contact_info tag=…]` and the Bricks `@tag` attribute only accept span, div, p, strong, em, b, i, small, address, li and h1–h6; any other tag becomes span. Before, `tag="script"` let a Contributor insert a script.
- Security: Media Replace (WP Optimizer) only swaps images the user may edit, and the replacement image must be one they may delete. Before, an Author could overwrite or delete other users' media.
- Security: the GitHub updater only sends its token with this theme's own downloads, not with every URL containing "github.com".

## [0.29.0] - 2026-10-08

- Bricks: `@format:tel` now works on simple Bricks tags, e.g. `tel:{acf_phone @format:tel}` gives a clean dialable link (`tel:+49…`) — only where the attribute is set; tags without it render as before.
- Contact Infos / Social Accounts: help texts, the Bricks picker and the README show tag attributes with a space before `@` (`{contact_info:phone @format:tel}`), like Bricks' own attributes. The old spelling keeps working.

## [0.28.0] - 2026-10-03

- Contact Infos: changes show at once after saving a contact or reordering on the Order screen, also for tags without an ID.
- Contact Infos: only published contact entries are shown; a fixed ID pointing at a draft, private entry or other post type outputs nothing (address included).
- Contact Infos: main/branch follows the Order field (on a tie, the newest).
- Contact Infos: on multilingual sites languages no longer share a cached translation. After updating, click "Clear Cache" once on multilingual sites.
- Contact Infos: icon_class works; without a registered [icon] shortcode no raw shortcode text is printed.
- Social Accounts: Bricks tag attributes can no longer override id or field.

## [0.27.0] - 2026-10-03

- Admin help: a "Help" tab on the Contact Infos and Social Media screens documents all shortcode fields, attributes, Bricks tags and examples (German included).
- Fix: a Bricks contact tag with an attribute but no value (e.g. {contact_info:email@link}) no longer crashes the page; bare link/wrap/debug mean on, other bare attributes are ignored.

## [0.26.1] - 2026-10-02

Contact Infos: a phone extension now stops at trailing note text ("…;ext=12 Büro 3" keeps extension 12) and accepts a slash as separator ("ext=12/34" -> 1234). The main number was never affected.

## [0.26.0] - 2026-10-02

WP Optimizer: REST API access for guests — open / allowlist / closed, per-namespace methods (GET only or all), hidden REST index and discovery links, new-namespace notice, Bricks warning and a 'Test as guest' button. The old 'REST only for logged-in users' switch maps to closed. 'Disable REST API' relabelled 'Remove REST discovery links and oEmbed': it never blocked REST requests. Contact Infos: phone and mobile links use a clean tel: number (+49…); format="tel" / {contact_info:phone@format:tel} outputs just the number for button links (country code via filter sfx_contact_info_default_country_code); [contact_info contact_id="…"] no longer fails. Redirects: page links below the lists as well.

## [0.25.1] - 2026-10-01

Editor Prose: wide/full images and Bricks component blocks now take the same widths in the block editor as on the frontend. WordPress' classic-theme editor frames are width-neutral, the wide/full alignment class is mirrored onto the block, and an author's own alignment classes are kept.

## [0.25.0] - 2026-10-01

New module: **Editor Prose** — the block editor shows Gutenberg content like the Bricks frontend. Off by default; switch it on under General Theme Options → *Enable Editor Prose*, then set the prose class(es) and the wrapper element (Rich Text or Post Content) under Global Theme Settings → Editor Prose. Requires Bricks 2.4+.

- **Mirroring:** the editor gets the frontend wrapper's classes, and the prose class CSS — compiled by Bricks itself, including UI settings, breakpoints and web fonts — is loaded into the editor canvas. Bricks' contextual spacing from the theme style applies as on the frontend. Optional gap below the post title.

- **Baseline (optional):** a token-based prose stylesheet (class `sfx-prose`) built on your Core Framework / Bricks variables — headings, links, lists, quotes, tables, captions, code. Your own prose class always wins.

- **Starter:** the settings page offers the baseline as copyable class CSS to start an own Bricks global class.

- Limits and authoring notes: see the README section "Editor Prose: authoring notes".

**Fixed:** *Disable Bricks Styling* never had an effect (the setting was saved under a different key). It works now and keeps the theme's own stylesheets. Sites where the box was ticked show it unticked after the update — tick it again if you want it.

**Theme settings overview widget:** each row now shows title and status badge on one line with the description below, at any width; long entries no longer break or overlap. The custom-dashboard widget is now titled "Theme Settings Overview".

## [0.24.0] - 2026-09-30

New module: **Redirects** — a redirect manager with a 404 log, built into the theme. Off by default; switch it on under General Theme Options → *Enable Redirects*. Managed under **Tools → Redirects** by administrators and editors (`edit_others_posts`).

- **Rules:** exact paths or regular expressions, answered with 301, 302, 307, 308 or 410 (gone). Each rule counts its hits and records the last one. Matching ignores case and a trailing slash; a path-only rule passes the query string on. Loops between rules are refused when saving (best effort), and targets are checked so a rule cannot send visitors to an unintended host.

- **404 log:** addresses that led nowhere, one row per path, with a "Create redirect" link. No IP addresses, no user agents, no query strings are stored; entries are removed after the retention time (30 days by default) and the log can be cleared by hand.

- **Automatic redirects:** when a published post or page gets a new slug or parent, a 301 from the old address is created, and earlier automatic redirects are updated so chains stay one hop. Rules an editor made are never touched.

- **Target picker:** choose a post type or a term archive in front of the target and pick an entry from the list — the address is filled in. Long lists (more than 20 entries) get a search box.

- **CSV import and export**, including files exported from the *Redirection* plugin: what behaves the same here is imported, everything else is skipped with a reason per row.

- **Browser cache time for 301/308** (1 hour by default, configurable): a mistaken permanent redirect no longer sticks in visitors' browsers indefinitely.

The module's two tables (`{prefix}sfx_redirects`, `{prefix}sfx_redirects_404`) are removed by the theme's data purge, which now says so before the confirmation.

## [0.23.0] - 2026-09-16

Media credit fields — copyright and AI marking — can now be read and written through the WordPress REST API, so an API client with an application password can set them.

- The two editor-facing fields were registered `show_in_rest => false`, so a REST write was accepted with **200 and silently dropped**. They are now exposed, with an `auth_callback` requiring `edit_post` on the attachment — the same gate wp-admin applies. Underscore-prefixed keys are protected meta, so exposing them alone would have made them readable and still refused every write; the explicit callback is what makes them writable.

- The AI marking carries a REST schema enum. An unrecognised slug is now a 400 naming the key, instead of being quietly stored as "no marking" — a typo used to clear the field and report success.

- The internal IPTC prefill marker stays closed. It records that a file's embedded data has already been read once; exposing it would only offer a way to disable the prefill by accident.

- All three keys are now scoped to attachments, so they no longer register for every post type.

- `sfx_media_credits_saved` now fires for writes that reach the meta API directly, under the new context `meta`. Without it, a credit set over REST left a page cache serving the old disclosure. It keys on the meta write rather than on a successful response, because WordPress writes REST meta key by key: a request carrying a valid copyright and an invalid AI slug persists the copyright and then answers 400. Deleting an attachment is deliberately silent, and re-submitting an identical value writes nothing and so announces nothing.

Note for site operators: the copyright is now readable by anonymous REST clients, since media items are public. That is intended — it is rendered under the image anyway — but the field should not be used for internal notes. WP Optimizer's REST switches block this path entirely where they are enabled.

## [0.22.3] - 2026-08-28

Fixes a page that cannot be scrolled after using the browser's Back button, when Smooth Scroll is active.

- Returning to a page via Back left it unscrollable — not merely without the smooth effect, but frozen to mouse wheel and trackpad alike. The module stopped its animation loop on pagehide, which also fires when the browser puts the page into its back/forward cache. On restore neither load nor the module's own interaction triggers fire again, so nothing started the loop back up, and there was no pageshow handler anywhere in the module.

- A stopped loop is worse than no smooth scroll. Lenis runs with smoothWheel and keeps calling preventDefault() on wheel events it no longer acts on, so native scrolling is disabled as well.

- The loop now resumes on a persisted pageshow, and cannot be started twice on one Lenis instance. pagehide stops it on every bfcache entry, so the guard that prevents a second loop stays accurate across repeated back/forward navigation.

- Closes a pre-existing race in the same loop: destroying Lenis from inside its own frame callback revived it, because cancelling only reaches a callback that has not fired yet. Measured both ways — the old code kept driving a destroyed instance on every frame that followed, the new code stops.

- The bug looked like it affected only logged-in users. Password-protected pages send no-store to logged-out visitors, which suppresses the back/forward cache entirely; pages without that protection affected everyone, so the fix does not rely on that distinction.

- Adds tests/smooth-scroll-bfcache-test.html, a manual browser harness, excluded from the distributed package. It counts calls to the module's own driver against an independent frame clock, because counting requestAnimationFrame requests reports "resumed" even on the broken module — Lenis schedules frames of its own on restore.

## [0.22.2] - 2026-08-27

Hardens the Image Optimizer quality setting and removes dead code.

- An out-of-range or malformed sfx_webp_quality value is no longer used as an encoder setting. Two writers could store one: ImportExport sanitises the key with absint(), which makes a value non-negative without making it in range, and the legacy option migration copied a webp_quality across unexamined. This mattered because the lossless threshold is quality >= 100, so a stored 250 did not mean better quality, it silently selected lossless. On a 1672x941 PNG that measured 834,772 bytes in 1.94s against 87,622 bytes in 0.74s at quality 80.

- Invalid values now fall back to the default of 80 rather than being clamped to the nearest bound. Clamping 250 would select 100, which is the lossless threshold, and would leave the site on the slow path this guards against. A deliberate 100 set in the admin UI is in range and still selects lossless.

- The type is validated before the range. Casting first would accept malformed data, because (int) is 1 for true and for a non-empty array, which is in range and the worst quality the module encodes at.

- Validation runs at both ends: a pre_update_option_sfx_webp_quality filter registered before the legacy migration, and on read, since the filter is absent while the feature is disabled, is not reached by direct SQL, and never saw rows written by earlier versions.

- Removed inc/ImageOptimizer/image-optimizer-orig.php, 2,424 lines of the original PixRefiner v3.6 kept after the module was rewritten. Nothing loaded it. It shipped in every package, had no ABSPATH guard, defined 42 functions in the global namespace, and contained a GET-driven option write with no nonce.

## [0.22.1] - 2026-08-27

Fixes two defects in the Image Optimizer WebP encoder that broke media uploads, each affecting a different class of host.

- GD-only hosts: IMG_WEBP_LOSSLESS was named without a defined() guard, so an upload at quality 100 raised a fatal Undefined constant error on GD builds that do not define it (observed on PHP 8.4 at IONOS, while PHP 8.5 under MAMP does define it). Uploads returned HTTP 500 with the file written to disk but no attachment row created. The marker is now resolved behind its own defined() check and passed to a testable helper.

- Imagick hosts: the encoder forced webp:method 6, libwebp's maximum effort level. Measured on ImageMagick 7.1.0-23, that cost 6.13s per encode against 0.79s at the default method 4, for a file only 4 percent smaller. Across the configured sizes a single upload ran about 56s and overran the 30s FastCGI idle timeout, returning HTTP 500 after the converted files had already been written. The override is removed, so libwebp's default applies.

ENCODER_VERSION deliberately stays at 2: existing WebP files remain valid and are not reprocessed.

## [0.22.0] - 2026-08-26

### Fixed

- **Filled buttons no longer lose their border and background to unlayered framework rules.** Both properties sat inside `@layer sfx.components`, where any unlayered author rule wins regardless of specificity — Core Framework's config-dependent `:where(:root) * { border-color: var(--border-primary) }` reset painted a pale frame around every filled button, and its `.bricks-background-<v>` compat rule kept `--btn-<v>-bg` from ever reaching the background. Background and border (idle, hover, active) now live in an unlayered "FILLED CHROME" block — the same pattern the outline button already used. The `--btn-<v>-bg` token contract now applies to the background as documented, hover/active color-mix included; Bricks element settings (`#brxe-…`) still win. The cascade comments now attribute the competing rules correctly: the `:where(:root)` globals come from Core Framework, and Bricks ships its static `.bricks-color-<v>` / `.bricks-background-<v>` rules inside `@layer bricks` since 2.0. (#28)
- **A theme package can no longer be built without the Composer autoloader.** A zip built from a clean git export ships without `vendor/` and fatals on activation ("Composer autoloader not found"). `build-theme.sh` now refuses to package when `vendor/autoload.php` is missing, and `release.sh` checks the same prerequisite in its preflight — before the release commit, tag, and push, so a late failure cannot leave a half-rolled-back release. Published release assets (v0.19.7, v0.20.0, v0.21.0 checked) were never affected. (#30)

### Added

- `tests/buttons-cascade-test.html` — browser acceptance test reproducing the hostile cascade (Bricks in `@layer bricks` plus unlayered Core Framework rules) against the real theme CSS, with structural checks pinning the unlayered hover/active declarations.
- `tests/build-vendor-guard-test.php` — behavioural fixture test for the build guard and the release preflight.
- `docs/pr-review-bots.md` — the per-repo PR-review-bot matrix for the dev-workflow.

## [0.21.0] - 2026-08-26

### Added

- **Danger Zone** on General Theme Options — deletes every setting this theme stored, on demand, while the theme is still active. WordPress runs no uninstall routine for a theme, so this is the only moment it can happen at all.
  - Double confirmation: type the theme slug into a field, then press the button. The phrase is verified **on the server**, so a request built by hand meets the same guard; the browser-side enabling is convenience only, and the button stays usable with JavaScript off.
  - Settings, caches and the theme's own transients go. Your content stays — contact infos, social accounts, custom scripts, posts, pages and media files are untouched.
  - The copyright and AI markings on your media are **kept unless you tick a second box**. They are typed by an editor and can matter legally, so they need their own deliberate act.
  - The notice reports what was actually removed rather than assuming success, and the action is scoped to the current site.

### Changed

- The **Delete Data on Uninstall** switch is gone. It promised to delete theme data "when the theme is deleted", which WordPress cannot deliver: `uninstall.php` is a plugin convention, `delete_theme()` never includes it, and an active theme cannot be deleted — by the time the files go, none of the theme's code is loaded to run anything. The Danger Zone replaces it with a control that runs.

### Removed

- `uninstall.php`. Never executed by WordPress for a theme, and with the opt-in switch gone it would have purged unconditionally behind no gate but `ABSPATH`. It also resolved its own dependencies through `get_stylesheet_directory()`, which names the *active* theme rather than the one being deleted.
- The Text Snippets migration helper, obsolete since the feature was removed in v0.13.0. Its one-time option cleanup is long finished, and the legacy-post purge it advertised was never reachable — the admin notice had been reporting leftover snippets with no way to remove them.

### Fixed

- The purge list inherited from `uninstall.php` named `thumbnail_size_w`, a **WordPress core option**, directly beside a comment claiming core options were excluded. Running it would have reset the site's thumbnail width. It never ran, so this never bit; making the purge reachable would have armed it.
- Options belonging to plugins are no longer at risk. This theme and several plugins share the `sfx_` prefix, so the purge works from an explicit list of options traced to this theme's own history — never a prefix sweep. The same rule now applies to transients, which an earlier draft swept by prefix and would have cleared other plugins' rate limits and form state.

## [0.20.0] - 2026-08-25

### Added

- **Media Credits** — an opt-in module giving every media attachment a copyright notice and an AI/alteration marking, rendered from Bricks image elements. Off by default: with the toggle off not one hook is registered and no stored data is ever touched.
- Two attachment fields — free-text copyright and a closed five-value AI marking — in the media modal and in a sidebar box on the attachment edit screen.
- One-shot IPTC copyright prefill on upload, behind two independent guards so a site-wide thumbnail regeneration cannot backfill hundreds of attachments and a later upload cannot resurrect a value an editor deliberately cleared.
- Media library: a Credit column, and a filter for images without a copyright, with any AI marking, or per label.
- Bricks: three dynamic tags, automatic caption output, an optional overlay with a per-label seal image, and a machine-readable `data-sfx-ai` attribute on the image.
- Settings page with output mode, display style, per-label seal uploader, site-wide fallback copyright, and a reference card documenting all twelve extension hooks.
- German translations throughout.

### Changed

- Import/Export accepts `subset` as an alias for `dashboard_subset`. Both spellings are honoured on export and on import, so existing export files continue to import unchanged.

### Security

- Every credit string is brace-escaped as its final operation before it reaches page content. The copyright field is free text typed by anyone who can upload media, and Bricks parses the finished document for `{tags}` — so an unescaped `{echo:some_function}` would otherwise execute. The escaping sits at each of the four sinks rather than at one gate, and each is asserted separately.

## [0.19.7] - 2026-08-21

### Changed

- WP Optimizer Disable Version Query Args is now off by default. Removing ver query args from script and style URLs broke cache busting after WordPress updates. Existing installs are turned off once; the setting can still be enabled manually.

### Fixed

- WP Optimizer page slug body class no longer passes a function return value into end(), which PHP requires as a variable by reference.

## [0.19.6] - 2026-08-19

### Fixed

- Custom dashboard no longer fatals on frontend previews. is_site_dashboard() ran on init and called get_current_screen(), which is not loaded outside wp-admin.

## [0.19.5] - 2026-08-19

### Fixed

- Custom dashboard no longer replaces the WordPress network or user admin dashboards. It hooked admin_head-index.php, so it rendered unstyled on /wp-admin/network/ and hid the native network UI.

## [0.19.4] - 2026-08-18

### Fixed

- Image Optimizer stored height 0 on custom sizes in width mode. WordPress then clamped that to 1, so frontend images got height="1" and caused cumulative layout shift. New conversions write the real pixel size; existing attachments are repaired on read. Repair is limited to Image Optimizer custom-{int} sizes, and the fallback does not invent dimensions larger than the source.
- Smooth scroll no longer intercepts same-path links that only change the query string, so those navigations are not treated as in-page jumps.

## [0.19.3] - 2026-08-17

### Fixed

- Production zip no longer includes development files. Local-tool folders (.superpowers, .claude, .conductor, .remember, .cursor), docs, tests, and related scripts are excluded, and the build fails if any of them leak through.

## [0.19.2] - 2026-08-17

### Removed

- Unused Iconify [icon] shortcode feature. It was gated on ACF (acf/init and enable_iconify) after that dependency was already gone, so the shortcode never registered. Contact Info and Social Account shortcodes are unchanged.

## [0.19.1] - 2026-08-14

### Fixed

- Linux and GitHub zipball installs no longer fatal with Class SFX\WPOptimizer\AdminPage not found. Git had stored inc/wpoptimizer (and a few other feature paths) in the wrong case, so PSR-4 autoload could not find the class on case-sensitive filesystems. Indexed paths now match namespaces. A git-index case test and a release.sh preflight block this from shipping again.

## [0.19.0] - 2026-08-13

### Added

- Menu Items query type for Bricks - an optional Bricks query loop over WordPress menu items, so a navigation can be built from ordinary Bricks elements instead of `wp_nav_menu()` markup. Toggle it in General Theme Options (`enable_nav_menu_query`); it adds no settings page of its own.
  - Three controls appear on every loop-capable element next to the query control, gated on the query type: a menu **location**, a specific **menu**, and a **parent**. Location wins over the stored menu id, and an unassigned location deliberately yields nothing rather than silently falling back. On elements that group their query UI (Map's `addresses` group) the controls join that group instead of forming a panel of their own.
  - The parent select lists every item as a full path with its child count, so a title that repeats across levels stays distinguishable, and it is repopulated over AJAX when the menu or location changes. Its first entry, *Children of the current item*, resolves against the enclosing loop, so a two-level navigation is one outer loop plus one inner loop.
  - Nine `{sfx_menu_item_*}` dynamic tags - title, url, id, target, rel, classes, description, is_active, is_ancestor - registered in the builder's tag picker under "Menu item" and resolved in both text content and single-value contexts. Active and ancestor state comes from WordPress' own `_wp_menu_item_classes_by_context()`, computed across the whole menu rather than the filtered subset, so `current-menu-item` and `{sfx_menu_item_is_active}` are correct inside a filtered loop. A tag that cannot be resolved is left visible rather than blanked, so an unhooked element is obvious in the builder instead of rendering an empty `href`.

## [0.18.0] - 2026-07-17

### Added

- Contact Infos (sfx_contact_info) can now be used in Bricks query loops, matching the social account CPT.
  - The CPT is now selectable as a query-loop source via a `bricks/registered_post_types_args` marker filter, without making it public. The filter shares the same inert marker property as the social account module, so both CPTs compose and stay selectable together.
  - `{contact_info:field}` without an explicit id/type now resolves the current loop post, so each iterated contact renders its own values. Non-loop usage on ordinary pages still falls back to the `type=main` contact, so existing header/footer tags are unaffected.
  - `page-attributes` support adds the Order box, so contacts can be sorted by menu_order in loops. `exclude_from_search` and `show_in_nav_menus` are now set explicitly to keep the CPT out of the front end and sitemaps.

### Changed

- Password Protection login screen is now compatible with the WordPress / password-protected login hook and DOM contract, so login styles loaded via `login_enqueue_scripts` take effect on the gate.
  - The template fires `login_enqueue_scripts`, `password_protected_login_head`, and `password_protected_before_login_form` / `password_protected_after_login_form`, then prints the enqueued styles itself (core login CSS, dashicons, and any snippet stylesheets plus their `wp_add_inline_style()` CSS). Only styles enqueued within the login hooks print — the wider frontend queue is never flushed onto the gate, and it still does not call `wp_head()`.
  - DOM aligned with wp-login.php: the form is addressable via `#loginform`, the logo link/text run through the `login_headerurl` / `login_headertext` filters, and the submit button keeps `.button.button-primary.button-large`. Internal field names (`sfx_pp_pwd`, `sfx_pp_rememberme`), the nonce, and `redirect_to` are unchanged, so authentication, cookie signing, redirect validation, and bypass links are untouched.

## [0.17.0] - 2026-07-17

### Added

- Password Protection - optional module that gates the entire frontend behind a single shared password, shown as a wp-login-styled prompt. Toggle it in General Theme Options (enable_password_protected); configure it under Global Theme Settings > Password Protection.
  - WordPress-standard password hashing. The auth cookie is HMAC-signed against the password hash, so changing the password ends every session.
  - Shareable bypass link for clients and reviewers via a neutral ?access=<key> query parameter, with a copy button and an editable, memorable custom key. Rotating the key issues a new link without evicting current visitors; a separate "lock out previous visitors" switch ends bypass sessions only, never touching password sessions or exempt administrators / logged-in users.
  - Exemptions for administrators, logged-in users, RSS feeds, and the REST API; an IP allowlist; an optional "stay logged in" checkbox with a configurable lifetime; and a bypass redirect target.
  - Real HTTP no-cache headers on protected responses (not just DONOTCACHEPAGE), a noindex login page, and robots.txt left reachable.

### Fixed

- Global Theme Settings: tiles are now hidden for features whose activation option is off, so their "Go to settings" button no longer lands on a "not allowed" page. Both the feature loader and the tile renderer require the activation option name and key before evaluating the gate.
- The frontend login prompt no longer renders unstyled when WP Optimizer has deregistered dashicons on the frontend; the handle is re-registered so the login stylesheet dependency graph resolves.
- Password Protection permission toggles now have vertical spacing between rows.

### Changed

- German (de_DE) translations completed for every previously-untranslated admin string and the new module; de_DE.mo recompiled.

## [0.16.0] - 2026-07-17

### Added

- Social Media Accounts: the `sfx_social_account` CPT can now drive a Bricks query loop. One loop element renders every published account instead of hardcoding one element per platform.
  - Exposed the CPT in Bricks' post type dropdowns via `bricks/registered_post_types_args`, without making it public. Sitemap exclusion and the `noindex` header are unaffected, and no other internal CPT is newly exposed.
  - `{social_account:<field>}` without an ID now resolves against the current loop/post context. It still returns an empty string unless that post is a published `sfx_social_account`, so element conditions using `empty_not` keep working.
  - Added `page-attributes` support so `menu_order` is editable, plus an Order column; the admin list now defaults to the same `menu_order` order the frontend queries with.

### Notes

- Icons in a loop: set a custom attribute `style="--icon: url({social_account:icon})"` on the loop item and use `mask-image: var(--icon); background-color: currentColor`. This keeps SVG icons recolorable via CSS, which an `<img>` cannot do. The `bricks/dynamic_data/render_tag` filter remains deliberately unhooked (see 0.6.1/0.6.3).

## [0.15.3] - 2026-07-14

### Fixed

- Content Grid: align gutter with Bricks --container-padding-inline so content-grid tracks line up with the page container at any max-screen-width.

## [0.15.2] - 2026-07-14

### Fixed

- Custom Dashboard: prevent admin menu dead end when sidebar toggle is disabled while default or saved state is collapsed.

## [0.15.1] - 2026-07-08

### Changed

- Content Grid: split breakout layouts now activate at 1024px by default, keeping tablet widths stacked.
- Content Grid: add `.content--split-md` to opt specific split layouts into the earlier 768px breakpoint, including reverse splits.

## [0.15.0] - 2026-07-02

Fix content grid horizontal overflow when Max screen width exceeds 1400px by pinning the feature/feature-max breakout widths to fixed defaults in sync with their breakpoints. Add configurable split-breakout ratios via the --cg-split token with 30/70, 40/60, 60/40, and 70/30 presets.

## [0.14.6] - 2026-06-30

Contact and social data management moves to dedicated admin menus; Social Media gains Bricks dynamic data parity with Contact Infos.

### Added

- Social Media Accounts: Bricks dynamic data tags (`{social_accounts}`, `{social_account:field}`) with `FieldRegistry`.
- Contact Infos: `FieldRegistry` for Bricks dynamic tag field definitions.
- Tests: social Bricks dynamic data suite and WP Optimizer security behavior coverage.

### Changed

- Contact Infos and Social Media Accounts: top-level admin menus (`dashicons-building`, `dashicons-share`) for editor-level users; removed from Global Theme Settings cards and submenus.
- Global Theme Settings: `SFX_THEME_ADMINS` access only; removed editor partial-access workaround.
- Contact Infos admin menu label: "Company Information" (German: Firmeninformationen).
- Contact and Social Media admin lists: explicit column order with post ID column.

### Fixed

- Social Media Accounts: Bricks dynamic data escaping and cache invalidation on post save/delete.
- Contact Infos and Social Media Accounts: `map_meta_cap` PHP notices on admin list screens (WordPress 6.1+).

## [0.14.5] - 2026-06-21

Link-style text buttons now read idle and hover text colors from theme tokens instead of relying on Bricks defaults alone.

### Changed

- Buttons module: text-style buttons (bricks-background-text, bricks-color-text, btn--text) use --btn-text-color (chains to Bricks --text) and --btn-text-hover-color (chains to --primary).
- Buttons module: unlayered text-button chrome so Bricks global color rules do not override themed text button colors.

## [0.14.4] - 2026-06-18

Defers Lenis smooth scroll initialization so it no longer competes with critical rendering and inflates page-load metrics when the feature is active.

### Changed

- Smooth Scroll: defer Lenis instantiation and its per-frame requestAnimationFrame loop until `window.load` (or the first scroll intent — wheel/touchstart/keydown/pointerdown — if the user interacts sooner), removing main-thread cost during page load while leaving smooth-scroll behavior unchanged.

## [0.14.3] - 2026-06-17

Adds a Theme Settings Overview dashboard widget that surfaces active built-in modules, WP Optimizer sections, and security header status.

### Added

- Theme Settings Overview: native WordPress dashboard widget and custom dashboard widget integration.
- Theme Settings Overview: accordion UI with active/inactive/partial status, per-group settings links, and support contact footer.
- Theme Settings Overview: `OverviewProvider`, `OverviewRenderer`, and `SecurityHeaderStatusResolver` with provider behavior tests.
- German translations for overview strings and the WP Optimizer "Users & Authors" section label.

### Changed

- Custom Dashboard: registers the SFX Theme Settings Overview widget when the custom dashboard is enabled.

## [0.14.2] - 2026-06-16

Publishes WP Optimizer revision limiting and README updates since v0.14.0. See CHANGELOG.md for the full 0.14.1 entry.

### Changed

- README: align documented features with the codebase, add requirements, and remove outdated claims.

## [0.14.1] - 2026-06-16

Fixes WP Optimizer revision limiting so configured caps are enforced reliably, including when revisions are disabled.

### Added

- WPOptimizer: `RevisionLimiter` class centralizes revision cap logic, post-type scoping, and post-save pruning.
- WPOptimizer revision limiting: behavior tests for filter logic, pruning, hook registration, and settings clamping.

### Changed

- WPOptimizer: default revision limit is now `3` (was `0`, which disabled revisions on fresh installs).
- WPOptimizer: revision pruning runs on `wp_after_insert_post` priority 15, after core revision creation.
- WPOptimizer: revision limit settings are clamped to 0-10 on save and at runtime.

### Fixed

- WPOptimizer: revision limit filter now registers even when `WP_POST_REVISIONS` is `false` in `wp-config.php`.
- WPOptimizer: existing revisions are pruned on post save when the limit is `0` (core skips pruning in that case).
- WPOptimizer: unsupported post types no longer have revision limits overridden by the theme filter.

## [0.14.0] - 2026-06-12

Adds WPOptimizer Hide Login URL with custom slug support and hardening from review.

### Added

- WPOptimizer: optional Hide Login URL setting with custom login slug, homepage redirect for direct `/wp-login.php` and `/wp-admin` access, and rewritten login-related URLs.
- WPOptimizer Hide Login: `network_site_url` rewriting for password reset (`action=rp`) and resetpass links.

### Fixed

- WPOptimizer Hide Login: unauthenticated `/wp-admin` no longer redirects to the custom login slug (which exposed the hidden URL); guests are sent to the homepage instead.
- WPOptimizer Hide Login: slug validation now rejects published posts, public post type rewrite bases, and taxonomy rewrite bases.
- WPOptimizer Hide Login: `wp-admin/admin-post.php` remains available for public `admin_post_nopriv_*` handlers.
- WPOptimizer admin: custom login slug field renders for all field types in combined conditional cards; invalid slug saves show a settings error.
- WPOptimizer Hide Login: invalid slug edits preserve the last known-good slug when Hide Login URL is already enabled.

## [0.13.0] - 2026-06-12

Stable release promoted from 0.13.0-rc.2 after RC testing. Includes all changes since 0.11.0.

### Added

- Smooth Scroll: Lenis-based smooth scrolling (optional; replaces Bricksforge Scroll Smoother).
- Security Header: optional "Restrict Sensitive Browser Features" Permissions-Policy toggle.
- CSS: site-wide accessible focus baseline and centralized frontend layer ordering.
- Text Snippets removal helper: admin notice for legacy snippet posts and uninstall purge support.

### Changed

- CSS modules (buttons, forms, lists, content-grid): tokenization refactor with Bricks core chain defaults and scoped internal tokens.
- Buttons: outline variant styling fixed against Bricks global rules without !important.
- Lists: `.list--icon` now renders a default check icon.
- WPOptimizer: runtime option resolution honors field defaults; user-enumeration guards default to enabled; XML-RPC blocked with HTTP 403.
- General Theme Options: feature activation and defaults resolve correctly before first save.
- Import/Export: taxonomy term assignments, Smooth Scroll settings, and dashboard notes coverage.

### Fixed

- Image Optimizer: cleanup and conversion bugs that could blank media library entries or delete wrong files.
- General Theme Options: explicit falsy field defaults preserved in feature activation fallback.

### Removed

- Text Snippets: feature, CPT, shortcode, and Bricks dynamic tags (legacy posts remain until migrated or uninstall purge).

## [0.13.0-rc.2] - 2026-06-12

### Fixed

- Tests: WP Optimizer security behavior test now uses the git-tracked lowercase `inc/wpoptimizer` include paths for case-sensitive filesystems.
- Tests: private-method reflection helpers remain compatible with PHP 8.0 by calling `setAccessible(true)` only where it is still needed.
- Tests: XML-RPC subprocess coverage now captures stdout, stderr, and exit code before asserting the hard-block behavior, making process failures visible.
- General Theme Options: feature activation fallback now casts explicitly defined field defaults instead of relying on `empty()`, preserving explicit falsy defaults.

### Changed

- Tests: Security Header permissions-policy test now uses an obviously static include path to avoid false-positive dynamic-include warnings.

## [0.13.0-rc.1] - 2026-06-12

### Fixed

- WPOptimizer: `is_option_enabled()` now reads through `Settings::get()` so missing saved keys no longer leave security toggles disabled while the admin UI shows them on.
- General Theme Options: call `maybe_set_default_options()` on boot so `enable_wp_optimizer` resolves before the settings page is first saved.
- SFXBricksChildTheme: feature activation checks fall back to General Theme Options field defaults when a toggle key is missing from the saved option array.

### Changed

- WPOptimizer: `block_rest_users_anonymous` and `block_author_query` now default to enabled to harden user enumeration out of the box.
- WPOptimizer: `disable_xmlrpc` now returns HTTP 403 and exits on `XMLRPC_REQUEST` before WordPress can serve `xmlrpc.php`.

### Added

- Security Header: optional "Restrict Sensitive Browser Features" toggle forces geolocation, camera, and microphone to `()` in Permissions-Policy while preserving other directives.
- Tests: standalone PHP scripts for WP Optimizer security defaults/XML-RPC blocking and Security Header Permissions-Policy merging.

## [0.12.0-rc.12] - 2026-06-10

### Fixed

- Image Optimizer (`cleanup_originals`): no longer deletes files that are the main file of an excluded attachment. The cross-attachment protection set is now built from all attachments; the cleanup loop still skips excluded IDs.
- Image Optimizer (`cleanup_originals`): `preserve_originals` again keeps all jpg/jpeg/png candidates within the bounded candidate set (restores pre-refactor contract; safe candidate boundary retained).

### Added

- CSS: site-wide accessible focus baseline in `@layer sfx.utilities` (`--focus-*` external wireup tokens consumed directly in rules). Layer order updated to `reset → utilities → components → theme` so Bricks form/button module focus still wins where both apply.

## [0.12.0-rc.11] - 2026-05-22

### Changed

- Buttons (outline variant): replaces the rc.10 `!important` fix with a cleaner architectural solution. The variant-color `color` and `border-color` declarations (idle + hover) are now lifted *out* of `@layer sfx.components` to a small unlayered block at the bottom of `buttons.css`. They compete with Bricks' two conflicting global rules (`:where(:root) * { border-color: var(--border-primary) }` and `:where(:root) .bricks-color-<v> { color: var(--<v>) }`) on plain specificity — our selector resolves to 0,5,0 / 0,6,0 vs Bricks' 0 / 0,1,0, so ours wins without `!important`. All other outline behavior (transparent bg, hover bg-fill, transform, border-width) stays inside the layer so users can still override the non-identity chrome the normal way. The four `!important` declarations from rc.10 are removed.

## [0.12.0-rc.10] - 2026-05-22

### Fixed

- Buttons (outline variant): variant-colored border and hover text-color swap were being neutralized by two unlayered global rules Bricks ships — `:where(:root) * { border-color: var(--border-primary) }` and `:where(:root) .bricks-color-<v> { color: var(--<v>) }`. Because unlayered author declarations always beat layered ones (regardless of selector specificity), our `@layer sfx.components` outline rules lost every time. Result: outline buttons rendered with a generic `--border-primary` border instead of the variant color, and hovering an outline button kept the text in the variant color instead of swapping to the paired foreground (poor contrast on hover). Fix in rc.10 used `!important` inside the layer; superseded by the architectural fix in rc.11 (see above) which removes the `!important` declarations.

## [0.12.0-rc.8] - 2026-05-19

### Changed

- Buttons module: per-variant token blocks consolidated. Each variant's `--sfx-btn-color` / `--sfx-btn-color-fg` (and where applicable `--sfx-btn-mix`) chain is now declared once in a combined selector (`&.bricks-background-primary, &.bricks-color-primary { … }`) instead of twice (once for filled, once for outline). Cuts ~50 lines of duplicate token definitions without behavior change — `.bricks-background-primary` (filled) and `.outline.bricks-color-primary` (outline) render identically to rc.7, and `.outline.bricks-color-primary:hover` continues to render identical to a plain `.bricks-background-primary` button. The `&.outline { … }` block now contains only the transparent-bg + idle/hover behavior, not variant token definitions.

## [0.12.0-rc.7] - 2026-05-18

### Changed

- Buttons module: per-variant foreground now chains through the matching Bricks core *pair* (`--<v>-fg`) instead of a single global `--btn-color-fg` token. Each variant's chain is `--sfx-btn-color-fg: var(--btn-<v>-fg, var(--<v>-fg, #fff))` — define the semantic pair (`--primary` + `--primary-fg`, `--accent` + `--accent-fg`, `--secondary` + `--secondary-fg`, etc.) in your core framework and buttons follow without per-variant button tokens. This is the pre-refactor convention preserved on top of the scoped `--sfx-btn-*` system. Light and dark variants are special-cased: light bg swaps the pair to `--dark` as the fg fallback, dark bg swaps to `--light` (so contrast is locked even when the user's core tokens don't define explicit `-fg` counterparts for those two). Hover-mix per-variant defaults reinstated for `secondary` and `dark` (white mix — lighter hover for already-dark colors, original module behavior). Per-variant `--btn-<v>-fg` and `--btn-<v>-mix` overrides remain chainable. The global `--btn-color-fg`, `--btn-color-fg-on-light`, and `--btn-mix-on-light` tokens are removed; base `.btn--text` and no-variant buttons default to `currentColor`.
- General Theme Options admin: per-module field descriptions and the "External token mapping" help blocks rewritten to reflect the chain-to-Bricks-pair contract. Added previously missing mapping blocks for Lists and Content Grid (now that they ship with proper external `--list-*` / `--cg-*` wireup layers). Buttons mapping documents the new per-variant pair chain (`--btn-<v>-bg` → `--<v>`, `--btn-<v>-fg` → `--<v>-fg`), light/dark pair swap, and `--btn-mix` flip on `secondary` / `dark`. Forms mapping documents the new state-surface tokens, component-wide transitions, file-result spacing tokens, and the chains to `--primary` / `--text` / `--danger` / `--success`. CSS-vars transient cache key bumped (`sfx_css_vars_v7_` → `sfx_css_vars_v8_`) so the previously cached (pre-token-rename) lists invalidate on first read.

## [0.12.0-rc.6] - 2026-05-18

### Changed

- Buttons module: `.bricks-background-dark` and `.bricks-color-dark` (outline) foreground fallback locked to `#fff` literal — same semantic-name treatment as the rc.5 `light` fix. The chain through global `--btn-color-fg` is bypassed for both `light` and `dark` variants since their semantic names guarantee bg lightness. A user-set `--btn-color-fg: #000` no longer corrupts dark-bg buttons. Per-variant `--btn-dark-fg` override still chains first.

## [0.12.0-rc.5] - 2026-05-18

### Fixed

- Buttons module: `.bricks-background-light` and `.bricks-color-light` (outline) foreground fallback now resolves to a dark literal (`#111`) instead of chaining through the global `--btn-color-fg` (which defaults to `#fff`). The `light` variant is semantically guaranteed to be a light background — defaulting its text to white reproduced the unreadable rendering rc.4 fixed for accent-style cases. Per-variant `--btn-light-fg` override still chains first, so explicit theme settings continue to win.

## [0.12.0-rc.4] - 2026-05-18

### Fixed

- Buttons module: the rc.3 simplification introduced a wrong assumption that specific variants (`accent`, `light`, `warning`) would always resolve to light backgrounds and therefore needed dark foreground text via `--btn-color-fg-on-light`. The module cannot know what a user's `--accent`/`--light`/`--warning` actually resolve to — they may be dark colors in a given palette, producing dark-on-dark text. Same wrong-assumption applied to `--btn-mix-on-light` for `secondary`/`dark`/`muted` hover direction. Collapsed both splits to single global fallbacks: every filled variant now chains foreground through `--btn-color-fg` (default `#fff`) and every variant inherits the global `--btn-mix` (default `black`) from the base scoped block. Per-variant `--btn-<variant>-fg` overrides remain available — define them when your specific palette needs a non-white foreground for a given variant. Same uniform treatment applied to `.outline` (`bricks-color-*`) variants.

## [0.12.0-rc.3] - 2026-05-18

### Changed

- Buttons module: simplified per-variant color tokenization. Per-variant `--btn-<variant>-bg` tokens now default-chain to Bricks core tokens (`--primary`, `--secondary`, `--accent`, `--light`, `--dark`, `--muted`, `--info`, `--success`, `--danger`, `--warning`) instead of literal hex values — define the Bricks core colors once and buttons follow without redefining every `--btn-<variant>-bg` / `--btn-<variant>-fg` pair. Foreground/mix split into globals + per-variant overrides: dark-bg variants chain through new `--btn-color-fg` (default `#fff`); light-bg variants (`light`/`accent`/`warning`) chain through new `--btn-color-fg-on-light` (default `#111`); `secondary`/`dark`/`muted` hover mix chains through new `--btn-mix-on-light` (default `#fff`); other variants use the existing `--btn-mix` (default `black`). Per-variant `--btn-<variant>-fg` / `--btn-<variant>-mix` overrides remain chainable for edge cases. Same colors render; configuration radically smaller. Same chain pattern applied to `.outline` variants (`bricks-color-*`).
- Lists module: aligned tokenization with the buttons pattern. Renamed internal scoped tokens from `--list-*` to `--sfx-list-*` and introduced a proper external `--list-*` wireup layer that chains through Bricks core spacing/color tokens (`--space-s`, `--space-2xs`, `--radius-full`, `--secondary`, `--tertiary-l-4`) with literal fallbacks. Both base `.list--icon` and the `.is-check` variant now default to a check-mark mask SVG — `<ul class="list--icon">` renders an icon out-of-the-box (previously rendered nothing without `.is-check`). Variant override chains fall back to the base `--list-*` token before the literal, so a user-supplied `--list-icon-color` applies to both plain and `.is-check` lists.
- Content-grid module: aligned tokenization with the buttons pattern. Renamed internal `--cg-*` tokens to `--sfx-cg-*` and introduced a proper external `--cg-*` wireup layer at `:root` that chains through Bricks core tokens (`--container-padding-horizontal`, `--max-screen-width`, `--container-xlarge`, `--container-2xlarge`, `--grid-gap`, `--space-m`) with literal fallbacks. External `--cg-*` surface (`--cg-gutter`, `--cg-content`, `--cg-feature`, `--cg-feature-max`, `--cg-gap`) becomes the stable theme-options handle. Breakpoint literals in `@media` queries (768/1400/2100/2450) remain hardcoded — CSS forbids `var()` inside `@media` rules. User-visible behavior unchanged.
- Forms module: chained six existing tokens through Bricks core color tokens (literal fallbacks preserved) — `--form-focus-color` and `--form-radio-active-color` → `var(--primary, …)`; `--form-label-color` and `--form-color` → `var(--text, …)`; `--form-error-bg` → `var(--danger-bg, …)`; `--form-error-color` → `var(--danger-fg, …)`; `--form-file-remove-color` and `--form-file-remove-hover-bg` → `var(--danger, …)`. Added `--form-transition` (default `all .15s ease`) and `--form-placeholder-transition` (default `opacity .2s ease`) replacing 5 hardcoded transition strings (placeholder, choose-files, file-result, file-result `.remove`, checkbox/radio). Added state-surface tokens for file-result inline feedback — `--form-success-surface-fg` / `--form-success-surface` and `--form-error-surface-fg` / `--form-error-surface` (defaults chain to `--success` / `--danger`; background defaults to `color-mix(5% surface-fg, input-bg)` so customizing surface-fg automatically updates the background tint). Existing `--form-error-bg` / `--form-error-color` names retained — they style the validation-message tooltip, a distinct visual context from the new state-surface tokens. Added file-result spacing tokens (`--form-file-result-gap`, `--form-file-result-padding`, `--form-file-result-icon-size`, `--form-submit-sending-gap`).
- General Theme Options: per-module CSS-variables admin surface now applies an allowlist filter after the "referenced but not defined" computation — only tokens matching the module's own prefix survive. After the tokenization alignment refactor, every module references Bricks core tokens (`--primary`, `--space-s`, `--container-padding-horizontal`, etc.) as default-chain fallbacks inside `var(...)`; those tokens belong to the Bricks/core framework surface and are managed there. Mapping: `buttons.css` → `--btn-`, `forms.css` → `--form-`, `lists.css` → `--list-`, `content-grid.css` → `--cg-`, `animations.css` → `--animate-`. Transient cache key bumped (`sfx_css_vars_v6_` → `sfx_css_vars_v7_`) so the previously cached (unfiltered) lists invalidate on first read.

## [0.12.0-rc.2] - 2026-05-18

### Changed

- General Theme Options: the per-module "CSS Variables" admin surface now hides internal scoped tokens (`--sfx-*`, `--cg-*`) and exposes only the external wireup tokens a theme would actually override. Implementation-detail tokens that a module declares and consumes in its own scope previously surfaced as theme-option wiring, which was misleading — overriding them at `:root` had no effect because the module redefines them inside its own selector. The extractor in `inc/GeneralThemeOptions/Settings.php::get_css_variables()` switched to "referenced via `var()` but not declared with `--name:`" inside the file, correctly distinguishing outside-supplied wireup tokens from in-module scoped longhands across all current naming conventions (`--sfx-*`, `--cg-*`, plus any future module prefix). Comments are stripped before scanning so wildcard placeholders in header comments (e.g. `var(--btn-*, literal)`) don't surface as bogus tokens like `--btn-`. CSS-vars transient bumped (`sfx_css_vars_v5_` → `sfx_css_vars_v6_`) so the old (inclusive) lists invalidate on first read. Net token counts: buttons 46 → 45 (36 internals hidden), forms 128 → 64 (64 internals hidden), content-grid 11 → 6 (5 internals hidden), animations 7 → 3 (4 internals hidden), lists 32 → 18 (14 internals hidden).

### Added

- Docs: design spec for the upcoming CSS tokenization alignment refactor (`docs/superpowers/specs/2026-05-18-css-tokenization-alignment-design.md`). Extends the buttons-module pattern (internal `--sfx-btn-*` scoped tokens fed by external `--btn-*` wireup) to forms, lists, and content-grid; simplifies the buttons surface so per-variant color tokens default-chain to Bricks core tokens (`--primary`, `--secondary`, etc.) instead of requiring a literal definition per variant. Spec only — no runtime change in this release.

## [0.12.0-rc.1] - 2026-05-13

### Fixed

- Image Optimizer: blank media library entries after running "Cleanup Images". The cleanup loop used `glob("$base_name*")` to enumerate candidate files, which silently matched files belonging to *other* attachments with prefix-overlapping basenames (e.g. processing `photo` swept up `photo-portrait.webp` and its sized variants). Those sibling files were `@unlink`-ed even though their attachment rows still pointed at them, producing blank thumbnails. Replaced the wildcard with an explicit per-attachment candidate set built from the attached file, metadata-tracked sizes, and the deterministic main/thumbnail/sized paths in every managed extension. Same keep-set logic, no wildcard scope.
- Image Optimizer: original file could be deleted during upload conversion when `max_values` resolved to empty (saved option as empty string bypassing the `get_option` default). `ImageConversionService::convertImage` returned `STATUS_SUCCESS` with `main_file=null`; the upload handler skipped the `$upload['file']` rewrite but still ran the original-deletion block, destroying the source the attachment was about to be created against. `convertImage` now fails fast on an empty `valid_max_values` array and rejects null `main_file` before returning success; both the upload and batch handlers bail before deletion when `main_file` is null. `Settings::get_max_widths`/`get_max_heights` never return `[]` — empty or all-invalid options fall back to `Constants::DEFAULT_MAX_*`.
- Image Optimizer: `cleanup_leftover_originals` could compound damage on already-broken attachments. When `get_attached_file()` returned a path missing on disk, the function `continue`d without protecting any of the attachment's expected siblings. The recursive walk then treated preserved originals and surviving intermediates as orphan files and `@unlink`-ed them — wiping the auto-recovery candidates that `fix_format_metadata` would have rebound to. The missing-file branch now marks every recovery candidate (main file, thumbnail, sized variants in every managed extension) plus every `wp_get_attachment_metadata`'s `sizes[*]['file']` path as active before continuing.
- Image Optimizer: `cleanup_originals` missed stale sized variants whose dimension was no longer in `metadata['sizes']` *and* no longer in current `max_values` (e.g., `photo-900.webp` left over after `max_values` shrank). Added a bounded exact-basename `scandir` pass matching `^<base_name>(?:|-\d+|-\d+x\d+)\.<managed-ext>$` — anchored regex with a `preg_quote`d basename so prefix collisions can't bleed in. Cross-attachment safety: every attachment's main file is pre-computed and excluded from scan results, so a numeric-suffix basename collision (e.g., attachments named `photo` and `photo-300`) cannot delete the sibling's main file.

### Changed

- Image Optimizer: `fix_format_metadata` recovery writes (`update_attached_file` + `wp_update_post`) now run only in known metadata-generation contexts (`is_admin`, `wp_doing_ajax`, `wp_doing_cron`, `WP_CLI`, `REST_REQUEST`). Filter-time DB writes on public-facing reads are wasteful and surprising to other code; gating prevents that while still allowing legitimate regeneration paths (e.g. `wp media regenerate`, REST media flows). A per-request static guard de-dupes recovery for the same attachment if anything downstream re-enters the filter.
- Forms module: typography cascade extended with `--form-font-family`, `--form-font-weight`, `--form-letter-spacing`. Placeholders and selects inherit these via `--form-placeholder-*` / `--form-select-*` overrides and fall back to the field tokens when omitted. Added `--form-select-padding-inline-end` for native dropdown arrow clearance. Inputs, textarea, and select now share chrome (border, radius, padding, background, color, font) via a single `:is(input[type=text], …, textarea, select)` selector; the duplicate standalone textarea block was removed. CSS-vars transient bumped (`sfx_css_vars_v2_` → `sfx_css_vars_v5_`) so the admin token mapping reflects the new keys.
- CSS Layers: declared module sub-layer order centrally in `assets/css/frontend/styles.css` (`@layer sfx.reset, sfx.components, sfx.utilities, sfx.theme;`). Module priority is now fixed by this declaration rather than emerging from WP enqueue order, so adding new sub-layers later won't reshuffle existing precedence. Added intent comments at the top of every layered module (`animations.css`, `buttons.css`, `content-grid.css`, `forms.css`, `lists.css`) explaining that the `@layer` wrapper is the mechanism letting Bricks Builder element styles, child themes, and user custom CSS override the baseline automatically — preventing the "remove the layer so we win" refactor.

## [0.13.0_rc] - 2026-06-07

### Removed

- Text Snippets: Removed the entire Text Snippets feature, including its custom post type, taxonomy, settings, admin page, shortcode (SC_Snippet), and associated admin assets. The feature is no longer registered and its Import/Export integration has been dropped.

### Added

- Text Snippets: Added a one-time migration/removal helper (TextSnippetsRemoval) that detects legacy snippet data, shows a dismissible admin notice with the count of remaining legacy posts, and purges legacy posts, taxonomy terms, options, and transients on uninstall when delete-on-uninstall is enabled.

## [0.12.0_rc] - 2026-06-06

### Added

- Smooth Scroll: New Lenis-based smooth scrolling feature that replaces the Bricksforge smooth scroll dependency. Adds a dedicated admin settings page (duration, mouse/touch multipliers, direction, gesture direction, easing, infinite scroll) and is toggled via General Theme Options (enable_smooth_scroll).
- Smooth Scroll: Smooth anchor-link scrolling with a configurable anchor offset, load-time hash handling, and slash-aware anchor resolution.
- Import/Export: Smooth Scroll settings (sfx_smooth_scroll_options) are now included in theme settings export and import.
- Import/Export: Custom post type exports now capture taxonomy term assignments (Script Categories, Text Snippet Categories), including parent relationships for hierarchical taxonomies, and rebuild them on import.
- Import/Export: Added the Custom Dashboard 'Allow User Notes' field to dashboard section import/export coverage.

### Fixed

- Import/Export: Taxonomy term assignments are no longer silently dropped when wp_insert_term reports an existing term (term_exists); the existing term ID is now recovered and assigned to the imported post.

## [0.11.0] - 2026-05-05

### Added

- Image Optimizer: Direct libwebp encoder (`WebpEncoder`) that bypasses WordPress's `WP_Image_Editor::save()` for WebP output. The quality slider now has visible effect across its full range — `quality=100` produces lossless WebP; values 1–99 use libwebp encoder method 6 for smaller files at the same perceptual quality. On any encoder failure (Imagick without libwebp, GD without `imagewebp`, etc.) the code falls back to the WP editor so behavior is never worse than before.
- Image Optimizer: Atomic write — encoded WebP files are written to a `.tmp` path first, verified for non-empty + decodable bytes via `getimagesize`, then atomically renamed to the live path. Prevents partial/corrupt `.webp` files from being left behind by mid-write timeouts or fatals.
- Image Optimizer: Live conversion log — both the standard "Convert/Scale" and "Run All" batch flows now stream per-image log lines (skipped, converted, fallback notices, "Using preserved original as source") into the on-page log panel. Previously only start/end markers appeared.
- Image Optimizer: Auto-upgrade existing images when a max width/height is increased. When the batch encounters a converted attachment whose preserved JPG/PNG sibling on disk is larger than the current converted file, it now uses the original as the source and forces a reprocess (bypassing the optimization stamp). The rediscovered original is preserved regardless of the current "Preserve Originals" toggle so it stays available for future bumps.

### Fixed

- Image Optimizer: Quality slider produced near-identical file sizes regardless of value because the underlying encoder was not tuned for libwebp. The new direct encoder honors the slider faithfully and gives a clear progression in size and quality across the range.
- Image Optimizer: 50-second batch timeout on lossless WebP encoding of high-resolution images. Each batch image now resets the time budget via `set_time_limit(60)` instead of sharing one batch-wide budget across five images.
- Image Optimizer: Cropped thumbnails in the Media Library showed blank previews after WebP conversion because Imagick's leftover page geometry from the crop survived into `writeImage`. Encoder now resets the page rectangle before writing, mirroring `WP_Image_Editor_Imagick::_save`.
- Image Optimizer: Some uploaded images (especially those not requiring a resize) produced corrupt WebP files because the encoder was cloning the Imagick instance, which has subtle bugs across PHP/Imagick versions. Encoder now operates on the editor's image directly, matching WordPress core's pattern.

### Changed

- Image Optimizer: Bumped optimization stamp shape with a new `enc` key (`Constants::ENCODER_VERSION`). On the first batch run after upgrade, every existing optimized image is flagged for one-time reprocessing so legacy files pick up the new encoder. Subsequent batch runs skip them as before.

## [0.10.14] - 2026-05-01

### Fixed

- Custom Dashboard: Headings inside admin notices (e.g. the `<h3>` in UpdraftPlus's "Thanks for installing" dashboard notice) now adopt the dashboard's theme-aware foreground color instead of staying black on a dark background. Extended the inherit-color rule inside `.sfx-admin-notices` to cover `h1`–`h6`, `li`, `dt`, `dd`, `em`, and `code` across `.notice`, `.updated`, `.error`, and `.update-nag` containers.

## [0.10.13] - 2026-05-01

### Fixed

- Custom Dashboard: Welcome header gradient and solid background now honor user-picked `brand_header_gradient_start` / `brand_header_gradient_end` / `brand_header_bg_color` settings in dark mode. Previously dark mode ignored those settings and called `ColorUtils::generateHeaderGradient($primary, 'dark')`, which derived the gradient solely from the primary color. Hex picks are darkened via a new `AssetManager::adapt_for_dark_mode()` helper for legibility; semantic CSS-variable picks pass through unchanged so the underlying var auto-adapts between modes.
- Custom Dashboard: Admin notices (e.g. from User Switching) now reliably appear at the top of the dashboard. The previous `ob_start` / `ob_get_clean` capture chain was brittle — any plugin nesting an output buffer failed the strict level check and dropped the captured notices. Replaced with a JS-driven relocation: `.sfx-admin-notices` is always rendered as an empty mount point, and stray `.notice` / `.updated` / `.error` / `.update-nag` elements are moved into it on `DOMContentLoaded` plus via a `MutationObserver` for late-injected notices.
- Custom Dashboard: Notices now use theme-aware colors inside `.sfx-admin-notices` (`--card` background, `--card-foreground` text, `--primary` link color, themed dismiss button). Eliminates white-on-white and dark-on-dark contrast issues in dark mode.

### Changed

- Custom Dashboard: Dark-mode lightness clamp for user-picked Secondary / Accent narrowed from `[12, 30]` to `[15, 25]` so brand picks sit closer to the auto-derived dark surface baseline (l=18) and don't visually overpower neighboring muted surfaces.

## [0.10.12] - 2026-04-29

### Fixed

- Custom Dashboard: Brand color pickers (Secondary, Accent, Border) had no visible effect because they emitted `--secondary-color`, `--accent-color`, `--border-color` CSS variables that no rule consumed; the dashboard rendered using auto-derived `--secondary` / `--accent` / `--border` values from the primary color only. The user-picked Secondary and Accent now override the corresponding palette entries (with contrast-based foregrounds and dark-mode lightness clamping to 12-30); the Border color picker overrides `--border` / `--input` when it resolves to a hex value. Inline-CSS cache key bumped so existing cached output is invalidated on first load.

### Changed

- Image Optimizer: Increased the maximum number of custom image sizes from 4 to 5 (`Constants::MAX_CUSTOM_SIZES`). Defaults remain at four widths (`1920,1200,600,300`) and four heights (`1080,720,480,360`); users can now configure a fifth size in the settings UI. The previously hardcoded slice in `Settings::register_custom_sizes()` now derives from the constant instead of a literal `3`, and the admin help text uses the constant.

## [0.10.11] - 2026-04-26

### Fixed

- Image Optimizer Settings: guard against missing `thumbnail` key in `limit_image_sizes()` to prevent PHP warning "Undefined array key 'thumbnail'" when another plugin or filter has removed the default thumbnail size; the original sizes array is returned unchanged in that case.

## [0.10.10] - 2026-04-25

### Added

- Contact Infos shortcode and Bricks dynamic tag: new `wrap` attribute (default `false`) to opt out of the wrapping element, returning bare output suitable for use inside custom markup.
- Contact Infos shortcode and Bricks dynamic tag: new `tag` attribute to choose the wrapper element (default `span`); allowed tags are alphanumeric only and fall back to `span` for invalid values. Setting `tag` implicitly enables wrapping.

### Changed

- Contact Infos renderers (email, phone, default field, map link, address fallback) now route through a single `wrap_output()` helper for consistent behavior across the shortcode and the `{contact_info:field}` Bricks dynamic tag.
- Default output behavior: `[contact_info ...]` and `{contact_info:...}` no longer emit a wrapping `<span class="contact-info-...">` by default. Existing usages that rely on those classes for styling must opt back in by adding `wrap=true`, `tag=...`, or any `class=...` attribute (each implicitly enables wrapping).

## [0.10.9] - 2026-04-10

### Removed

- HTML Copy/Paste (Bricks Builder) feature: removed `inc/HtmlCopyPaste/`, related admin settings and assets, custom dashboard shortcut, and import/export bundle. Option `sfx_html_copy_paste_options` is still deleted on theme uninstall for sites that had the feature enabled.

## [0.10.8] - 2026-04-09

### Changed

- Frontend Content Grid module: Removed .content--split-50-breakout.no-breakout rules (full-bleed column, gutter padding, 768px two-column, reverse variant, and large-screen adjustments) to simplify layout handling and reduce maintenance.

## [0.10.7] - 2026-04-09

### Changed

- Frontend Buttons module: Commented out default display and justify-content on .brxe-button / button.bricks-button so upstream layout can apply; exclude .bricks-background-text from the solid background hover and active color-mix rules.
- Frontend Content Grid module: Styles for .content--split-50-breakout.no-breakout (full-width grid column, --cg-gutter inline padding, two-column template from 768px) and .content--split-50-breakout.no-breakout.reverse.

### Fixed

- release.sh: Changelog prepend keeps the prior version section heading (correct tail offset when merging Keep a Changelog).

## [0.10.6] - 2026-03-31

### Changed

- Frontend Buttons module: refactored solid and outline styles to use shared custom properties (--btn-color, --btn-color-fg, --btn-mix) for hover and active color-mix behavior; extended selectors so btn-- utility classes match Bricks background variants; consolidated duplicate per-variant rules.
- Frontend Forms module: submit controls (.bricks-button, button[type=submit], input[type=submit]) share the same min-height as fields via --form-input-height (42px fallback), with border-box sizing and inline-flex alignment for plain submit buttons.


## [0.10.5] - 2026-03-14

Update form input background color for consistency


Fix comments menu and editor role access - Comments menu now correctly hidden when disable_comments is enabled; init, admin_menu, and admin_init hooks moved to constructor to fire at the right time. Editors now see the Global Theme Settings menu and can access Contact Infos. Feature controllers load for all admin users regardless of role.


### Fixed
- Form error text color variable reference for improved styling consistency

## [0.10.2] - 2026-01-25

### Added
- Custom Dashboard: User notes widget for personal reminders and quick notes

## [0.10.1] - 2026-01-19

Form Submissions Dashboard: displays form name and ID with submission count, clickable links to Bricks admin


Enhanced Dashboard Form Submissions: clickable links to Bricks admin, parsed form fields (name, email, subject), total count badge, View All button, improved card layout with form icons and view actions, responsive styles, empty state handling


### Added
- Style Modules: Copy CSS and Copy Variables buttons for easy customization
- Style Modules: Dynamic CSS variable detection from module files (auto-updates on theme update)
- Transient caching for parsed CSS variables (cleared on theme update)

### Changed
- Style Modules section description now explains CSS variable-based presets

### Fixed
- German translations: use informal "du" consistently

## [0.9.9] - 2026-01-18

### Added
- Optional CSS style modules (Content Grid, Forms, Buttons, Lists, Animations) with admin toggles in General Theme Options
- German translations for style module settings

### Changed
- Theme styles split into optional modules; style.css contains only theme header and base styles
- General Theme Options: new Style Modules section with per-module toggles

### Fixed
- WPOptimizer: Settings now use field defaults for backwards compatibility (options work without saving)

## [0.9.7] - 2026-01-12

### Added
- **Localization**: German translations for dashboard updates section (View Updates, updates available, Plugin/Plugins, Theme/Themes)

## [0.9.6] - 2026-01-12

### Fixed
- **Custom Dashboard**: Site health status calculation now matches WordPress native weighted formula

## [0.9.5] - 2026-01-12

### Fixed
- **Custom Dashboard**: Site health status now matches WordPress native behavior (issue-based, not percentage-based)

## [0.9.4] - 2026-01-12

### Added
- **Custom Dashboard**: Target options for quicklinks (open in new tab/same window)

## [0.9.3] - 2026-01-11

### Added
- **Image Optimizer**: Centralized `ImageConversionService` class for shared conversion logic
- **Image Optimizer**: WordPress hooks for extensibility (`sfx_image_before_convert`, `sfx_image_after_convert`, etc.)

### Refactored
- **Image Optimizer**: Extracted shared conversion logic from `Controller.php` and `Ajax.php` into service class

### Fixed
- **Image Optimizer**: Fixed `_sfx_was_restored` protection in batch processing (was checking wrong location)
- **Image Optimizer**: Fixed responsive button layout on smaller screens


### Fixed
- **Custom Dashboard**: Restored quicklinks admin styles accidentally removed during statistics refactoring

### Changed
- **CSS**: Button icon slide animation now opt-in via `.btn--icon-slide` modifier class

## [0.9.1] - 2025-12-07

### Added
- **Custom Dashboard**: Custom statistics support with flexible data retrieval, home link button

### Enhanced
- **Import/Export**: Granular dashboard settings export with 8 sub-groups (Export v2.0.0)
- **Custom Dashboard**: Improved logo handling, enhanced statistics styling
- **TextSnippets**: Cache invalidation with proper timeout cleanup and namespace fixes
- **CSS**: Responsive content grid, refactored color variables, animation distance handling

### Refactored
- Removed ACF dependency, enhanced URL validation in quicklinks

## [0.9.0_rc] - 2025-12-06

### Added
- **Import/Export**: Complete module for theme settings backup/restore with JSON export/import
- **Custom Dashboard**: Widget management, sidebar toggle, quicklink groups with role-based visibility, URL suggestions modal
- **Localization**: German translation (de_DE) support with 4,000+ translated strings

### Enhanced
- **Image Optimizer**: Refactored settings, improved legacy support, enhanced AdminPage logic
- **Form Styles**: Major CSS improvements for forms and button interactions (733 lines)
- **Theme Initialization**: Refactored for better performance and maintainability

### Fixed
- **Security**: Escaped attributes in quicklink input placeholders
- **Release Script**: Added Release Candidate (RC) support for testing


### Refactored

- **WPOptimizer**: Simplified Controller code and improved Bricks Builder context checks

## [0.7.4] - 2025-12-03

### Fixed

- **Custom Dashboard**: Site health status detection now matches WordPress native display
  - Fixed incorrect "Good" status when issues were present
  - Now uses WordPress's actual status from transient data
  - Proper fallback logic based on critical vs recommended issues
  - Badge displays correctly for all status levels

## [0.7.3] - 2025-12-03

### Enhanced

- **GitHub Updater**: Improved authentication and error handling
  - Fixed Authorization header format (classic vs fine-grained tokens)
  - Added download package authentication for private repos
  - Removed deprecated URL parameter authentication
  - Added JSON decode error handling
  - Fixed custom asset download link in theme popup
  - Added nonce verification for debug page actions

## [0.7.2] - 2025-12-03

### Added

- **GitHub Updater**: Authentication support and improved error handling for private repos

## [0.7.1] - 2025-12-03

### Fixed

- **Custom Dashboard**: Updated settings for border and shadow options

## [0.7.0] - 2025-12-03

### Added

- **Custom Dashboard Module**: New admin dashboard replacement with extensive customization
  - Custom welcome message with user personalization
  - Brand color management with primary/secondary colors and reset functionality
  - Quicklinks management with sortable UI for custom dashboard links
  - Custom CSS injection for dashboard styling
  - Media editor integration for brand assets
  - Color mode settings with light/dark theme toggle
  - Dashboard gap/layout configuration
  - Form submissions, stats, and system info providers

### Enhanced

- **Access Control**: Two-tier access control system for theme settings and dashboard
- **Uninstall Cleanup**: Added `uninstall.php` to properly clean up theme data on removal

## [0.6.5] - 2025-01-15

### Enhanced

- **SecurityHeader Module**: Improved security header delivery with multiple methods
  - Added direct header sending via `header()` function for better compatibility
  - Implemented multiple hooks (`send_headers`, `template_redirect`) to ensure headers are sent regardless of caching
  - Added duplicate header prevention to avoid conflicts
  - Improved Permissions-Policy handling to only add header when value is not empty
  - Refactored code to extract shared `build_headers_array()` method
  - Maintained backward compatibility with `wp_headers` filter

## [0.6.4] - 2025-01-15

### Enhanced

- **jQuery Migrate Handling**: Improved jQuery Migrate disabling to be frontend-only
  - Added `is_admin()` checks to prevent jQuery Migrate disabling in admin areas
  - Replaced multiple hooks with single `template_redirect` hook for better control
  - Simplified logic and removed redundant Bricks Builder context checks
  - Preserves admin functionality while maintaining frontend performance optimization

### Changed

- **Version Update**: Incremented theme version to 0.6.4 for maintenance and tracking purposes

## [0.6.3] - 2025-09-01

### Fixed

- **Bricks Builder Compatibility**: Fixed critical regression in Bricks Builder dynamic data functionality
  - **Issue**: Fatal errors when using dynamic data fields in Bricks builder (regression from v0.6.2)
  - **Root Cause**: `bricks/dynamic_data/render_tag` filter was accidentally re-added in ContactInfos Controller
  - **Fix**: Removed problematic `bricks/dynamic_data/render_tag` filter to restore v0.6.1 compatibility
  - **Impact**: 
    - ✅ Bricks Builder dynamic data fields work correctly again
    - ✅ No more fatal errors when using dynamic data in Bricks
    - ✅ Contact info functionality remains intact
    - ✅ Restored compatibility with Bricks framework

## [0.6.2] - 2025-09-01

### Added

- **Contact Info Cache Management**: Added manual cache clearing functionality for Contact Info module
  - **New Feature**: "Clear Cache" button in Contact Info admin list page
  - **Functionality**: Clears all contact info caches including type-based and field-specific caches
  - **Security**: Nonce protection and user permission checks
  - **User Experience**: Success message confirmation and automatic page refresh
  - **Use Cases**: Useful for troubleshooting, development, and ensuring fresh data after updates

### Fixed

- **Contact Info Bricks Dynamic Content**: Fixed individual field selection in Bricks Builder
  - **Issue**: Only generic `{contact_info}` tag was available in Bricks dynamic content picker
  - **Fix**: Each contact info field now available as individual dynamic tag (e.g., `{contact_info:vat}`, `{contact_info:address}`)
  - **Implementation**: Registered individual fields as separate dynamic tags in Bricks picker
  - **Address Field Logic**: Enhanced address field to return "full address" if available, otherwise build from street/ZIP/city with line breaks
  - **Type Safety**: Fixed type casting issues for contact_id parameters
  - **Meta Data Handling**: Improved array-to-string conversion for meta field values

### Removed

- **Company Logo Feature**: Completely removed Company Logo functionality from theme
  - **Files Removed**: All CompanyLogo directory files and assets
  - **Code Cleanup**: Removed all references and documentation mentions
  - **Settings Cleanup**: Removed font MIME types setting (no longer needed)

## [0.6.1] - 2025-08-17

### Fixed

- **Bricks Dynamic Data Compatibility**: Fixed fatal errors when using dynamic data fields in Bricks builder
  - **Issue**: Fatal error "Argument #1 ($tag) must be of type string, array given" when using dynamic data fields
  - **Root Cause**: ContactInfos and TextSnippets controllers were registering global `bricks/dynamic_data/render_tag` filters that interfered with all dynamic data rendering
  - **Fix**: Removed global `bricks/dynamic_data/render_tag` filters and kept only content-specific filters
  - **Implementation**: 
    - Removed `bricks/dynamic_data/render_tag` filter registration from all three controllers
    - Kept `bricks/dynamic_data/render_content` and `bricks/frontend/render_data` filters for content processing
    - Maintained backward compatibility for contact info and text snippet functionality
    - Added robust error handling for array/string type compatibility
  - **Impact**: 
    - No more fatal errors when using dynamic data fields in Bricks
    - Dynamic image data, post titles, and other Bricks dynamic fields work correctly
    - Contact info and text snippet tags still work in content areas
    - Better separation of concerns between global and content-specific dynamic data processing
    - Improved compatibility with Bricks framework updates

## [0.6.0] - 2025-08-15

### Added

- **Media Replacement Functionality**: Complete media replacement system integrated into WPOptimizer
  - **New Feature**: Replace media files while preserving IDs, URLs, and metadata
  - **Admin Integration**: "Replace Media" button appears on attachment edit screens
  - **AJAX-Based**: Modern, non-blocking replacement process with real-time feedback
  - **Smart File Handling**: Automatic thumbnail regeneration and metadata updates
  - **Cache Busting**: Built-in timestamp system ensures immediate visibility of replaced media
  - **Security**: Nonce verification, user permission checks, and file validation
  - **User Experience**: Loading states, success/error messages, and automatic page refresh
  - **File Safety**: Comprehensive validation prevents accidental file deletion or corruption

### Enhanced

- **WPOptimizer Module**: Extended with new media replacement capabilities
  - **Asset Management**: CSS and JavaScript files for media replacement interface
  - **Settings Integration**: Media replacement option in WPOptimizer settings
  - **Context Awareness**: Only shows on full attachment edit screens, not in modals
  - **Error Handling**: Graceful failures with user-friendly error messages
  - **Performance**: Efficient file operations with fallback copy methods

## [0.5.0] - 2025-01-07

### Enhanced

- **Content Order Functionality**: Added comprehensive content ordering system for hierarchical post types
  - **New Feature**: Drag & drop interface for reordering posts, pages, and custom post types
  - **Post Type Support**: Automatic detection of hierarchical post types and those supporting page attributes
  - **Performance Optimized**: Hardware-accelerated dragging with smooth animations and responsive feedback
  - **Admin Integration**: New "Order" submenu under each supported post type for easy access
  - **Asset Management**: Efficient loading of required libraries (jQuery UI, nestedSortable) only when needed
  - **User Experience**: Visual feedback during operations, success/error states, and mobile-responsive design

## [0.4.73] - 2025-08-14

Fixed: admin/Bricks guards for defer CSS/JS; Fixed: invalid loadCSS entries; Changed: safer admin menu removal timing; Fixed: REST/context options timing; Fixed: search redirect hook timing


### Enhanced

- **Font Optimization**: Improved CSS font rendering and performance
  - Added missing `-moz-text-size-adjust` vendor prefix for Firefox
  - Moved `backface-visibility` from universal selector to body only for better performance
  - Enhanced cross-browser compatibility and code organization

## [0.4.71] - 2025-01-07

### Fixed

- **Critical Environment.php Missing File Error**: Fixed fatal PHP error when Environment.php file is missing from deployed theme
  - **Issue**: Fatal error "Failed opening required '/inc/Environment.php'" causing site to crash
  - **Root Cause**: Environment.php file missing from deployed theme package
  - **Fix**: Added file existence check before requiring Environment.php
  - **Implementation**: 
    - Added `file_exists()` check before requiring Environment.php
    - Added `class_exists()` checks before using Environment class methods
    - Graceful fallback when Environment class is not available
    - Prevents fatal errors when files are missing from deployment
  - **Impact**: 
    - ✅ Site no longer crashes when Environment.php is missing
    - ✅ Graceful degradation when optional files are not present
    - ✅ Maintains functionality even with missing files
    - ✅ Better error handling for deployment issues

## [0.4.70] - 2025-01-07

### Fixed

- **ContactInfos WYSIWYG Editor HTML Rendering**: Fixed HTML content from WYSIWYG editors being output as text instead of rendered HTML
  - **Issue**: HTML tags like `<strong>`, `<em>`, `<br>` were being displayed as text (`&lt;strong&gt;`) instead of rendered formatting
  - **Root Cause**: Shortcode was using `esc_html()` instead of `wp_kses_post()` for WYSIWYG editor fields
  - **Fix**: Updated shortcode rendering methods to properly handle HTML content from WYSIWYG editors
  - **Implementation**: 
    - **Address Field**: Changed from `nl2br(esc_html($value))` to `wp_kses_post($value)` in `render_address_field()`
    - **Opening Field**: Added dedicated `render_opening_field()` method using `wp_kses_post($value)`
    - **Span Wrapper Removal**: Removed unnecessary `<span>` wrapper for WYSIWYG fields to prevent HTML structure conflicts
    - **Debug Mode**: Added `debug` parameter to shortcode for troubleshooting HTML content issues
    - **Enhanced Cache Clearing**: Improved cache invalidation to ensure fresh HTML content retrieval
  - **Impact**: 
    - ✅ Opening Hours WYSIWYG editor content now renders with proper HTML formatting
    - ✅ Formatted Address WYSIWYG editor content now renders with proper HTML formatting
    - ✅ HTML tags like `<strong>`, `<em>`, `<br>`, `<ul>`, `<li>`, `<a>` render correctly
    - ✅ No more unwanted `<span>` wrappers around WYSIWYG content
    - ✅ Security maintained using `wp_kses_post()` for safe HTML rendering
    - ✅ Backward compatibility preserved for existing functionality
    - ✅ Debug mode available for troubleshooting: `[contact_info field="opening" debug="1"]`

### Enhanced

- **ContactInfos Shortcode Debugging**: Added debug mode for troubleshooting HTML content issues
  - **New Parameter**: `debug` attribute for shortcode to display raw database content
  - **Usage**: `[contact_info field="opening" debug="1"]` shows raw HTML content from database
  - **Benefit**: Easier troubleshooting of HTML rendering issues and content validation

## [0.4.68] - 2025-01-07

### Fixed

- **WPOptimizer Bricks Builder Compatibility**: Enhanced multiple functions to prevent interference with Bricks Builder
  - **`disable_embed()`**: Added Bricks Builder context checks to prevent `wp-embed` script deregistration
  - **`defer_js()`**: Added Bricks Builder context checks to prevent script deferring in builder
  - **`defer_css()`**: Added Bricks Builder context checks to prevent CSS deferring in builder
  - **Context-Sensitive Options**: Added `disable_embed`, `defer_js`, and `defer_css` to context-sensitive handling
  - **Impact**: Resolves "wp is not defined" errors and ensures Bricks Builder functionality is preserved
  - **Root Cause**: Functions were deregistering/deferring scripts and CSS needed by Bricks Builder
  - **Solution**: Added comprehensive Bricks Builder context checks across all script/CSS optimization functions

## [0.4.67] - 2025-01-07

### Fixed

- **WPOptimizer jQuery Safeguards**: Ensure jQuery and jQuery Migrate are not disabled in Admin or Bricks Builder
  - Added admin and Bricks Builder context checks to `disable_jquery_migrate()` (aligned with `disable_jquery()` logic)
  - Frontend-only disabling preserved for performance, while protecting backend and builder functionality

## [0.4.66] - 2025-01-07

### Enhanced

- **Native HTML Accordion for Post Type Selection**: Improved WPOptimizer settings interface with native HTML accordion
  - **Problem**: Default browser summary marker was still visible in post type selection
  - **Root Cause**: Incomplete CSS styling for hiding default browser markers
  - **Enhanced Implementation**:
    - Added comprehensive CSS to hide default summary markers across all browsers
    - Added Firefox-specific styling (`list-style: none` and `::-moz-list-bullet`)
    - Enhanced accordion styling with proper transitions and hover effects
    - Moved all inline styles to CSS file for better maintainability
    - Added smooth arrow rotation animation when accordion opens/closes
  - **Impact**:
    - ✅ Default browser triangle marker completely hidden
    - ✅ Cross-browser compatibility (Chrome, Firefox, Safari, Edge)
    - ✅ Professional appearance with smooth animations
    - ✅ Clean separation of HTML and CSS
    - ✅ Better user experience in WPOptimizer settings

## [0.4.65] - 2025-01-07

### Fixed

- **WordPress Core jQuery Migrate Disabling**: Fixed jQuery Migrate loading from WordPress core (`wp-includes`)
  - **Problem**: jQuery Migrate was still loading from WordPress core despite being disabled
  - **Root Cause**: WordPress core itself loads jQuery Migrate, not just plugins
  - **Enhanced Implementation**:
    - Added `wp_default_scripts` hook to prevent core registration
    - Added `init` hook for early deregistration
    - Enhanced script dependency removal from WordPress core
    - Added complete script removal from WordPress core scripts object
  - **Impact**:
    - ✅ jQuery Migrate completely prevented from WordPress core loading
    - ✅ No more console messages about jQuery Migrate from wp-includes
    - ✅ Works at the WordPress core level, not just plugin level
    - ✅ Most comprehensive jQuery Migrate disabling approach

## [0.4.64] - 2025-01-07

### Fixed

- **Enhanced jQuery Migrate Disabling**: Fixed issue where jQuery Migrate was still loading despite being disabled
  - **Problem**: Console message "JQMIGRATE: Migrate is installed, version 3.4.1" appearing even when disabled
  - **Root Cause**: Other plugins/themes loading jQuery Migrate after our function runs
  - **Enhanced Implementation**: 
    - Added `wp_head` hook to catch late registrations
    - Added `wp_script_loader_tag` filter to prevent script loading
    - Added `script_loader_tag` filter to remove script tags
    - Added `wp_default_scripts` hook to prevent registration
    - Added `wp_print_scripts` hook for final cleanup
  - **Impact**: 
    - ✅ jQuery Migrate completely prevented from loading
    - ✅ No more console messages about jQuery Migrate
    - ✅ More aggressive and comprehensive disabling approach
    - ✅ Works even when other plugins try to load jQuery Migrate

## [0.4.63] - 2025-01-07

### Changed

- **WPOptimizer Comments Consolidation**: Consolidated all comment-related settings into a single comprehensive option
  - **Removed**: Individual settings for "Limit Comments JS", "Remove Comments Style", "Disable Comment RSS Feeds", and "Disable Comments on Media Attachments"
  - **Enhanced**: Single "Disable Comments" setting now handles all comment functionality comprehensively
  - **Implementation**: 
    - Removed redundant settings from Settings.php
    - Enhanced `disable_comments()` function to include all comment-related functionality
    - Removed individual comment functions (`limit_comments_js`, `remove_comments_style`, `disable_comment_rss_feeds`, `disable_comments_on_attachments`)
    - Consolidated functionality into single `disable_comments()` method
  - **Impact**: 
    - ✅ Cleaner admin interface with single comment control
    - ✅ Simplified user experience - one setting controls all comment features
    - ✅ Reduced code complexity and maintenance overhead
    - ✅ All comment functionality properly disabled when setting is enabled

## [0.4.62] - 2025-01-07

### Fixed

- **WPOptimizer AdminPage Fatal Errors**: Fixed critical PHP errors in AdminPage.php
  - **Fatal Error**: Fixed `in_array(): Argument #2 ($haystack) must be of type array, null given` on line 137
  - **Warning**: Fixed `Undefined array key "limit_revisions_post_types"` on line 128
  - **Root Cause**: Improper handling of null/undefined array values in post type selection
  - **Fix**: Added proper null checks and array validation before using `in_array()` function
  - **Implementation**: 
    - Added `isset()` checks before accessing array keys
    - Added `is_array()` validation before using array values
    - Initialized empty arrays as fallbacks for null values
  - **Impact**: 
    - ✅ WPOptimizer admin page now loads without fatal errors
    - ✅ Post type selection checkboxes work correctly
    - ✅ Revision settings display properly
    - ✅ No more PHP warnings or fatal errors

- **Comments Menu Removal**: Enhanced menu removal to prevent foreach warnings
  - **Added**: Higher priority (999) for menu removal hooks
  - **Added**: Additional submenu removal for discussion settings
  - **Added**: Node existence check before admin bar removal
  - **Impact**: Reduced foreach warnings from menu removal operations

## [0.4.61] - 2025-01-07

### Fixed

- **WPOptimizer Function Issues**: Fixed multiple critical issues in WPOptimizer functions
  - **Indentation Error**: Fixed incorrect indentation in `disable_jquery_migrate()` function
  - **Missing Visibility Modifier**: Added `private` modifier to `check_json_mime_types()` function
  - **Missing Property Declaration**: Added `private $styles = [];` property for `defer_css()` function
  - **Enhanced Error Handling**: Added null checks and proper initialization in `defer_css()` function
  - **Impact**: All WPOptimizer functions now work correctly without PHP errors

- **Comments Menu Removal**: Improved comments disabling functionality
  - **Simplified Approach**: Replaced complex menu removal with clean WordPress functions
  - **Comprehensive Disabling**: Single setting now disables all comment functionality (database, post types, frontend, admin, capabilities, feeds)
  - **No More Warnings**: Eliminated foreach warnings by using proper WordPress API calls

## [0.4.60] - 2025-01-27

### Fixed

- **WYSIWYG Editor HTML Formatting**: Fixed HTML formatting not being saved in Contact Info WYSIWYG editor fields
  - **Issue**: MetaFieldManager was using `sanitize_text_field` for all fields, which strips HTML tags from WYSIWYG editor content
  - **Root Cause**: WordPress's meta field sanitization was overriding the `wp_kses_post()` sanitization used in individual post type save methods
  - **Fix**: Enhanced MetaFieldManager to support HTML fields with `wp_kses_post` sanitization
  - **Implementation**: 
    - Updated `MetaFieldManager::register_fields()` to accept optional `$html_fields` parameter
    - Modified sanitize callback logic to use `wp_kses_post` for HTML fields and `sanitize_text_field` for regular fields
    - Updated ContactInfos PostType to specify `['address', 'opening']` as HTML fields
    - Updated CustomScriptsManager PostType to specify `['script_content']` as HTML field
  - **Impact**: 
    - ✅ Opening Hours WYSIWYG editor now saves HTML formatting (bold, italic, lists, links, etc.)
    - ✅ Formatted Address WYSIWYG editor now saves HTML formatting
    - ✅ Script Content textarea now properly handles HTML content
    - ✅ Backward compatibility maintained for existing functionality
    - ✅ Security preserved using `wp_kses_post()` for proper HTML sanitization

### Changed

- **MetaFieldManager Enhancement**: Added support for HTML field registration
  - **New Parameter**: `$html_fields` array to specify which fields should allow HTML content
  - **Smart Sanitization**: Automatic selection of appropriate sanitize callback based on field type
  - **Maintainability**: Centralized HTML field management for consistent behavior across features

## [0.4.59] - 2025-01-27

### Fixed

- **ImageOptimizer JavaScript Error**: Fixed "ImageOptimizerAjax is not defined" console error
  - **Issue**: JavaScript was trying to access `ImageOptimizerAjax.ajax_url` and `ImageOptimizerAjax.nonce` but these values were never localized
  - **Fix**: Added `wp_localize_script()` in AssetManager to pass AJAX URL and nonce to JavaScript
  - **Impact**: All ImageOptimizer AJAX functionality now works properly (Convert/Scale, Cleanup Images, Fix URLs, etc.)
  - **Implementation**: Added script localization with `admin_url('admin-ajax.php')` and `wp_create_nonce('webp_converter_nonce')`

## [0.4.58] - 2025-01-27

### Fixed

- **Theme Settings Button Links**: Fixed incorrect button URLs for features that use post type edit pages
  - **ContactInfos (Company Informations / Branches)**: Now correctly links to `edit.php?post_type=sfx_contact_info`
  - **CustomScriptsManager**: Now correctly links to `edit.php?post_type=sfx_custom_script`
  - **SocialMediaAccounts**: Now correctly links to `edit.php?post_type=sfx_social_account`
  - **Implementation**: Added `url` field to feature configurations for custom URL handling
  - **Maintainability**: Each feature controls its own URL through feature configuration

- **TextSnippets Feature Exclusion**: Excluded TextSnippets from theme settings page since it's a standalone feature
  - **Added**: `show_in_theme_settings` flag to feature configuration system
  - **Implementation**: TextSnippets now uses `show_in_theme_settings => false` to exclude from admin cards
  - **Benefit**: Cleaner admin interface without redundant standalone feature cards

- **Global Hook Performance Issues**: Fixed critical performance bugs with global `delete_post` hooks
  - **TextSnippets Shortcode**: Changed from global `delete_post` to `delete_post_cpt_text_snippet`
  - **ContactInfos Shortcode**: Changed from global `delete_post` to `delete_post_sfx_contact_info`
  - **SocialMediaAccounts Shortcode**: Changed from global `delete_post` to `delete_post_sfx_social_account`
  - **ContactInfos PostType**: Changed from global `delete_post` to `delete_post_sfx_contact_info`
  - **SocialMediaAccounts PostType**: Changed from global `delete_post` to `delete_post_sfx_social_account`
  - **CustomScriptsManager PostType**: Changed from global `delete_post` to `delete_post_sfx_custom_script`
  - **CustomScriptsManager Controller**: Changed from global `delete_post` to `delete_post_sfx_custom_script`
  - **Performance Impact**: Eliminated unnecessary function calls for unrelated post types
  - **WordPress Best Practices**: Now using proper post-type-specific hooks throughout

### Changed

- **Feature Configuration System**: Enhanced feature registration with custom URL support
  - **Added**: `url` field for features that need custom URLs (post type edit pages)
  - **Added**: `show_in_theme_settings` flag for excluding standalone features
  - **Maintainability**: Each feature controls its own display and URL behavior

## [0.4.57] - 2025-08-03

### Added

- **HTML Copy/Paste for Bricks Builder**: New advanced theme feature to paste regular HTML into Bricks Builder
  - **Core Functionality**: Copy HTML code and paste directly into Bricks Builder to auto-generate elements
  - **Smart Conversion**: Converts HTML elements (divs, headings, images, links, etc.) to proper Bricks element structure
  - **Modal Editor**: Clean dark-themed modal with textarea editor for HTML input
  - **Button Integration**: Seamlessly integrates paste buttons into Bricks Builder toolbar
  - **Root-level Insertion**: Supports pasting at root level when no element is selected
  - **Settings Panel**: Configurable options for HTML conversion behavior, editor mode, and attribute preservation
  - **Theme Integration**: Fully integrated into theme's `/inc/HtmlCopyPaste/` directory structure
  - **Production Ready**: Clean console output with essential error logging only

### Technical Implementation

- **Bricks Builder API**: Direct integration with Bricks' internal Vue.js API for seamless element creation
- **Clipboard API**: Modern clipboard access with fallbacks for browser compatibility
- **Asset Management**: Proper WordPress asset enqueuing with builder context detection
- **Settings API**: WordPress-compliant settings registration and sanitization
- **Cache Busting**: Automatic file versioning for development and production environments

### Changed

- **Asset Naming Convention**: Renamed frontend assets to builder assets for clarity
  - `frontend.css` → `builder.css` (for Bricks Builder interface styling)
  - `frontend.js` → `builder.js` (for Bricks Builder functionality)
  - Updated AssetManager to reflect proper naming (builder vs. frontend user assets)

- **Admin UI Improvements**: Enhanced admin card layout and button alignment
  - **Button Alignment**: All admin feature cards now have buttons aligned at the bottom
  - **Flexbox Layout**: Implemented CSS flexbox for consistent card heights and button positioning
  - **Responsive Design**: Mobile-optimized with full-width buttons on smaller screens
  - **Visual Consistency**: Uniform card appearance regardless of content length

### Fixed

- **Debug Cleanup**: Removed verbose development logging for production readiness
  - **Before**: ~30+ console.log statements flooding browser console
  - **After**: Clean console with essential error reporting only
  - **Retained**: Critical error messages and user operation feedback
  - **Performance**: Slightly improved due to reduced string operations

## [0.4.56] - 2025-08-01

### Fixed

- **ContactInfos PostType**: Fixed array to string conversion error in WYSIWYG editors
  - **Issue**: Batch meta retrieval could return arrays instead of strings for meta values
  - **Fix**: Added array to string conversion for all meta field values before passing to wp_editor()
  - **Impact**: ContactInfos edit pages now load without PHP errors

### Changed

- **Back to List Button**: Simplified button design by removing notice wrapper
  - **Before**: Button wrapped in notice div with background and border
  - **After**: Pure button with direct styling and hover effects
  - **Impact**: Cleaner, more minimal design that integrates better with WordPress admin

## [0.4.55] - 2025-07-31

### Added

- **Back to List Button**: Added "Back to List" button on all custom post type edit pages
  - **Location**: Admin notice area (top of edit pages)
  - **Post Types**: CustomScriptsManager, ContactInfos, SocialMediaAccounts, TextSnippets
  - **Features**: WordPress-styled button with hover effects and responsive design
  - **Implementation**: Global functions in SFXBricksChildTheme class with global CSS styling in backend styles

## [0.4.54] - 2025-07-31

### Fixed

- **ContactInfos Shortcode**: Fixed TypeError where `get_translated_field()` received array instead of string
  - **Issue**: Batch meta retrieval could return arrays instead of strings for meta values
  - **Fix**: Added array to string conversion before calling translation method
  - **Impact**: ContactInfos shortcodes now handle multiple meta values correctly

## [0.4.53] - 2025-07-31

### Fixed

- **ContactInfos Shortcode**: Fixed TypeError where `get_translated_field()` received string instead of integer
  - **Issue**: Cached contact_id from transient was being passed as string to `get_translated_field()`
  - **Fix**: Added integer casting and validation for contact_id before calling translation method
  - **Impact**: ContactInfos shortcodes now work correctly without type errors

## [0.4.52] - 2025-07-31

### Fixed

- **GitHubThemeUpdater**: Fixed transient caching issue where "update available" message persisted after theme update
  - **Issue**: WordPress cached `update_themes` transient wasn't cleared after theme updates
  - **Fix**: Added hooks to clear transient on theme updates and version changes
  - **Impact**: Update notifications now properly disappear after theme updates

## [0.4.51] - 2025-07-31

### Fixed

- **ContactInfos Controller**: Fixed fatal error `Call to a member function render_contact_info() on null` in Bricks dynamic tags
  - **Issue**: `self::$shortcode_instance` was null because it was never properly initialized
  - **Fix**: Properly initialize shortcode instance in constructor and add safety check in render method
  - **Impact**: ContactInfos dynamic tags now work correctly in Bricks builder

## [0.4.50] - 2025-07-31

### Added

- **Performance Optimizations (CRITICAL)**:
  - **Database Query Optimization**: Implemented batch `get_post_meta()` calls to eliminate N+1 query problems across all features
  - **Hook Priority Standardization**: Standardized all `admin_enqueue_scripts` hooks to priority `20` for consistent loading order
  - **Conditional Loading**: Implemented `should_load_assets()` methods for all AssetManagers to load assets only where needed
  - **Select2 Asset Optimization**: Removed Select2 loading from features that don't use it, kept only in CustomScriptsManager
  - **Autoloader Performance**: Replaced manual class map with clean PSR-4 compliant fallback autoloader
  - **Dynamic Admin Page Detection**: Replaced hardcoded `$allowed_pages` array with dynamic detection using `sfx_is_theme_related_page()` and `sfx_get_theme_post_types()`
  - **Hook Consolidation**: Centralized and phased `init` and `admin_init` hooks for better performance and consistency
  - **Sitemap Exclusion System**: Added automatic exclusion of private post types (`sfx_custom_script`, `
