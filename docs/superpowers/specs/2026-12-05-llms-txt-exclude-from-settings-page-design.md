# Leave pages out of llms.txt from the settings page — Design

**Date:** 2026-12-05 · **Story:** [2026-12-05 story](../stories/2026-12-05-llms-txt-exclude-from-settings-page-story.md) (level 1)
**Profile:** risk standard; security standard; evidence battery+check (from the story header)
**Gate A:** runs — risk standard; security standard; evidence battery+check (lean mode: security is not `none`)
**Builds on:** [llms.txt curation design](2026-12-04-llms-txt-curation-languages-definition-design.md) (D1 per-post exclusion, settings-page overview)

**Changed 2026-12-05 — change of direction.** Decided by Daniel, in this session's chat at 11:57 CET ("Die UI muss aber schon ein bisschen besser sein … so eine Combo-Box mit Suchvorschlägen und Auto-Suggestions für die Seiten, also nicht so eine billige UI"). Baseline: fb6f9f4 (Gate A cycle llexa7q2m4 closed). The "Leave a page out" field becomes a combobox with suggestions while typing; picking a suggestion leaves that post out at once. The GET search of § 1 stays as the path without JavaScript and for paging through many matches.

| Earlier condition | Fate | AC operation |
|---|---|---|
| D1 "GET search with a results list instead of live suggestions (AJAX/REST) … no new endpoint" | dropped — per the decision: "so eine Combo-Box mit Suchvorschlägen und Auto-Suggestions" | none |
| § 1 GET search form and results list | kept (path without JavaScript, paging) | none |
| Anti-goal "a new public endpoint (REST/AJAX)" | moved → § 1a: one logged-in admin-ajax read endpoint, nonce and capability checked, no `nopriv` | none |
| Non-goal "a live (as-you-type) suggestion list" | dropped — per the decision quoted above | none |
| § 3 the one write path | kept: picking a suggestion submits the same admin-post form | none |

- **Added without an earlier condition:** § 1a (combobox and its read endpoint); D7 → per the decision: "Combo-Box mit Suchvorschlägen und Auto-Suggestions".
- **Unaccounted:** none.
- **Intervening changes:** the build of § 1–3 (uncommitted at the time of this change) → kept; § 1a is built on top.
- **Scope boundary:** in: combobox on the settings page; out: changes to the write path, the left-out list, the checkbox.
- **Open questions:** none.
- **Dependent artifacts:** docs/superpowers/plans/2026-12-05-llms-txt-exclude-from-settings-page.md → updated in this change; story → unchanged (AC-1 "search by title, see matching posts … and leave one of them out" still holds).
- **Reviews already run:** Gate A cycle llexa7q2m4 → it reviewed the GET design; the new read endpoint is security-relevant, so a new Gate A cycle reviews this amended spec, per `.claude/review-gates.md` ("Gate A … reviews a spec … at … security not `none`").

## Intent

Bricks sites rarely open the WordPress edit screen, so the per-post checkbox "Leave out of
llms.txt" is hard to reach. The Markdown settings page gets two single-post actions: leave a
found post out, and include a left-out post again. Both write the same post meta as the
checkbox. Nothing saves the set of all exclusions at once (the reason D1 rejected a
checklist: 500-post display cap, `max_input_vars` truncation, stale-tab overwrites).

## Goals and non-goals

- **Goals:** story AC-1 … AC-7.
- **Non-goals:** bulk actions; changing the per-post
  checkbox; exporting exclusions; a new option key.
- **Anti-goals:** any request that carries more than one post; a write path weaker than the
  checkbox's; an endpoint reachable without login, nonce or the write path's capabilities.

## Design

### 1. Search ("Leave a page out")

A section on the settings page, below the intro form, titled "Leave a page out", with a GET
form (`page=sfx-markdown`, text field `sfx_llms_find`, button "Search"). Without JavaScript,
the admin types part of a title, presses Search, then picks one row; with JavaScript the same
field also suggests while typing (§ 1a), and this form remains the fallback and the way to page
through many matches.

**The term.** One normalisation for GET and POST, `ExcludeField::search_term($raw)`: only a
string counts, `wp_unslash`, `sanitize_text_field`, then cut to 100 characters
(`mb_substr`). Empty after that: no search.

With a non-empty term, the page runs one `WP_Query` (it needs `found_posts` for paging):

- `s` = the term, `search_columns` = `['post_title']` (WP 6.2+; on 6.1 WordPress ignores the
  argument and also matches content and excerpt, accepted);
- `post_type` = the types `/llms.txt` lists (`Settings::get()['post_types']`); none listed:
  no query, the page says "No post type is listed in llms.txt.";
- `post_status` = `any` (as the left-out list: no trash, no auto-draft), so a draft can be left
  out before it is published, like with the checkbox;
- no meta filter: the results show left-out **and** listed posts, so every post of a listed
  type is reachable here in either state, whatever the size of the left-out list;
- `post__not_in` = `LlmsTxt::index_ids()` (never listed anyway); with Polylang `lang` = `''`;
- `orderby` `['title' => 'ASC', 'ID' => 'ASC']`, 20 per page, `paged` from `sfx_llms_find_page`
  (positive integer, default 1); below the rows, "Previous"/"Next" links when there are more
  (the term kept, rawurlencoded).

Each result row (§ 2a) gets "Leave out" when the post is listed, "Include again" when it is
left out (its state shown as "Left out"). No match: "No page found."

### 1a. Combobox with suggestions (amendment 2026-12-05)

§ 1 stays as the path without JavaScript, for paging through many matches and as the
fallback when suggestions fail. With JavaScript, its field also becomes a combobox (the
WAI-ARIA "combobox with listbox popup" pattern), written for this page in plain JavaScript
(no jQuery UI: its Tab-selects, English announcements and disabled menu ARIA would each need
overriding, Gate A cycle llexb3k8p5 pass 1).

**Markup and ARIA.** The input keeps its label and gets `role="combobox"`,
`aria-autocomplete="list"`, `aria-expanded` (`true` only while options are shown),
`aria-controls` → a `<ul role="listbox">` right below it, labelled by the same label, and
`aria-activedescendant` = the active option's id, removed whenever no option is active or the
list closes. Each post is one `<li role="option" id="sfx-llms-opt-<n>">`, written with
`textContent` only: the title, the § 2a details line, and for a left-out post "already left
out" with `aria-disabled="true"`; the active option has `aria-selected="true"`. The listbox
holds only posts: "No page found.", "More pages match; press Enter to see all." and the error
text go into a status line below it, never into the list.

**Requests.** Every `input` event increments a generation counter, closes the list and
clears the active option at once, so nothing from an earlier term can be picked. Fewer than 2
characters (trimmed): nothing more. Otherwise, after 300 ms without typing, one GET to
`admin-ajax.php` (action, nonce, `q`). A response is applied only if its generation is still
the latest; every request ends in exactly one of: options shown, "No page found.", or the error
state. The error state (non-2xx such as the bare `-1`/403 of an expired nonce, a network
error, a body without `success: true` and an `items` array) shows "The suggestions could not
be loaded. Press Enter to search, or reload the page." and leaves no option to pick.

**Keyboard and mouse.** ArrowDown/ArrowUp open the list (when options exist) and move the
active option through all options, wrapping; Home/End are left to the text field. Enter with
an active option that is not disabled leaves that post out (below); Enter otherwise (no active
option, or a disabled one) is the native submit of the § 1 GET form. Escape closes the list and
clears the active option (a second Escape clears the text, as browsers do for search fields).
Tab and Shift+Tab move focus as usual and never write; leaving the field closes the list. A
click (`mousedown`, so the field keeps focus) on an option that is not disabled leaves it out;
on a disabled one does nothing.

**Announcements.** Through core's `wp.a11y.speak()` (script `wp-a11y`, polite), with
`sfxtheme` texts passed from PHP: "%d pages found." (`_n`, the count of posts in the list
only), plus "More pages match; press Enter to see all." when `more`; "No page found."; the
error text. Leaving out is announced by the page's notice after the reload.

**The write.** The page renders one hidden form (`#sfx-llms-pick`) for the § 3 handler:
`action`, `exclude=1`, `post_id`, `_wpnonce`, `sfx_llms_find`, `sfx_llms_find_page`,
`sfx_llms_out_page`. On a pick the script sets `post_id` and `_wpnonce` from the item,
`sfx_llms_find` to the field's current text and `sfx_llms_find_page` to 1 (the typed term may
differ from the rendered view), keeps `sfx_llms_out_page`, and submits. The handler is § 3,
unchanged; the redirect shows the notice and the typed term's results.

**Read endpoint** `wp_ajax_sfx_markdown_llms_find` (logged-in only, GET, no `nopriv`):
`check_ajax_referer('sfx_markdown_llms_find')` (a bad nonce ends with `-1` and 403, which the
script treats as the error state); `AccessControl::can_access_theme_settings()` and
`current_user_can('manage_options')`, else `wp_send_json_error` 403; the term through
`search_term()`; fewer than 2 characters → `items: [], more: false` without a query. Then
`ExcludeField::search($term, 1)` (§ 1: listed types, both states, 20). A post the user may not
change (`can_edit`) is dropped from the response, so the endpoint discloses nothing the user
could not act on. Each item: `id`, `title` (plain text: `wp_strip_all_tags` of
`get_the_title`, entities decoded; empty → "(no title)"), `details` (the § 2a line as plain
text), `left_out` (bool), and for a listed post `nonce` = `wp_create_nonce(toggle_action($id,
true))`. `more` is `true` when the search has a second page.

**Assets.** `inc/Markdown/assets/llms-exclude.js` and `.css`, enqueued only on this settings
page (its `add_submenu_page` hook suffix), the script depending on `wp-a11y`, configured by
`wp_localize_script` (ajax URL, nonce, texts). The style follows DESIGN.md: white list with a
1px `line` border, square corners, 13px text with the details line in ink-3 12px, the active
option in `--wp-admin-theme-color` with white text (as core's tag suggestions), a disabled
option in ink-3, no shadow beyond core's focus ring, at most ~16 rows tall with scrolling.

### 2. "Include again" in the left-out list

The existing list keeps its query (`ExcludeField::excluded_posts()`, offered types, any
status, meta `EXISTS`, posts index left out, `lang => ''` with Polylang) but becomes a paged `WP_Query`: 100 per page, `orderby`
`['date' => 'DESC', 'ID' => 'DESC']`, `paged` from `sfx_llms_out_page`, "Previous"/"Next"
links. This replaces the 500-row cap and its "More pages are left out than are listed here."
line, so every left-out post is on some page of the list. Each row gets "Include again".
The intro sentence changes to "Leave a page out here or with the checkbox on its edit screen.
Its Markdown version stays available." and the empty state to "No page is left out."

### 2a. A row

Both lists render rows the same way, so the administrator can tell same-titled posts apart:
the title (or "(no title)"; in the left-out list linked to the edit screen as today), then in
smaller text the post's path (`wp_make_link_relative(get_permalink())`, so `/ueber-uns/kontakt/`
and `/team/kontakt/` differ, a draft shows `?page_id=<n>`), the post type's label, the status
label when it is not `publish`, and with Polylang the language name
(`pll_get_post_language($id, 'name')`; `false` → nothing). The button is shown only when
`ExcludeField::can_edit($id)` holds.

### 3. The one write path

Both buttons are their own small `<form method="post" action="admin-post.php">` with hidden
`action=sfx_markdown_llms_exclude`, `post_id`, `exclude` (`1` leave out, `0` include again),
`sfx_llms_find` and `sfx_llms_find_page` (the current search, to return to it), and a nonce field whose action binds the
direction and the post: `sfx_markdown_llms_exclude_<exclude>_<post_id>`.

`ExcludeField::handle_toggle()` on `admin_post_sfx_markdown_llms_exclude` (logged-in only;
no `nopriv` hook):

1. `post_id` a positive integer, `exclude` exactly `'1'` or `'0'`, else `wp_die` 400.
2. Nonce: `wp_verify_nonce($_POST['_wpnonce'], 'sfx_markdown_llms_exclude_<exclude>_<id>')`,
   only a string counts; fails: `wp_die` "The link has expired. Please reload the page and try
   again." 403.
3. Capability: `AccessControl::can_access_theme_settings()` (the page's gate) **and**
   `ExcludeField::can_edit($id)` (the checkbox's gate: `manage_options` and `edit_post`); fails:
   `wp_die` 403.
4. The post exists and its type is in `Settings::offered_post_types()` (the checkbox's scope;
   a revision, attachment or Bricks template is never offered); else `wp_die` 400.
5. Write through `ExcludeField::set($id, bool): bool`: `update_post_meta($id, META, '1')` or
   `delete_post_meta($id, META)`, then success is the requested state read back from the
   database (one `$wpdb` read of the post's rows for that key: all `'1'` for leave out, none for
   include; a failed read is a failure, because `get_post_meta()` answers `''` for that too —
   changed 2026-12-05 after Gate B cycle llexgb7r4t risk pass 3), not the write's return value — `update_post_meta` returns false for an unchanged value, so a repeat
   submit is a success, and a real failure is caught. `save()` (the checkbox) is changed to call
   the same `set()` and ignores its result, as today.
6. `wp_safe_redirect` to `admin_url('admin.php?page=sfx-markdown')` with `sfx_llms_done` =
   `excluded`, `included` or `failed`, plus, when posted, `sfx_llms_find` (normalised by
   `search_term()`, then `rawurlencode`d, because `add_query_arg` expects encoded values) and
   `sfx_llms_find_page`, then `exit`.

Order matters: nothing is written before steps 1–4 pass. The action is absolute ("leave out"
or "include", never "toggle"), so a repeated or stale submit only re-asserts the state of that
one post; it cannot touch another post. Large lists and `max_input_vars` are irrelevant: each
request has five fields.

The settings page shows a success notice for `sfx_llms_done` = `excluded` ("The page is left
out of llms.txt.") or `included` ("The page is no longer left out of llms.txt."); any other
value shows nothing; `failed` shows an error notice "The change could not be saved. Please try
again.". Notices are fixed text, no title from the URL.

### 4. Data, purge, export

No new option key or meta key. `_sfx_markdown_llms_exclude` is already purged by `DataPurge`
and deliberately not exported (curation design D-decisions); unchanged.

### 5. Text

New strings use `sfxtheme` and get German translations in `languages/de_DE.po` (du-form, as
the file), compiled to `de_DE.mo` with `msgfmt`; `languages/sfxtheme.pot` is left to the
release script. German labels: "Seite weglassen", "Suchen", "Weglassen", "Wieder aufnehmen".

## Edge, error and concurrency paths

- Two tabs: tab A leaves post 5 out, tab B (stale) still shows 5 in the search results and
  leaves it out again: no change. Tab B shows 7 as left out and includes it again while tab A
  left 9 out: only 7 changes.
- Expired nonce (page open > 24 h): the action dies with the reload message; nothing written.
- A post deleted between page load and click: step 4 fails, nothing written.
- A post whose type was removed from the listed types after it was left out: still in the
  left-out list (offered types), "Include again" works (step 4 checks offered, not listed).
- An editor without `manage_options`: never reaches the page; a forged POST fails step 3.
- An admin whom `SFX_THEME_ADMINS` does not cover: cannot open the page; a POST fails step 3.
  The edit-screen checkbox is still theirs (unchanged).
- Search term with HTML, quotes, `&`, `+`, `#`: normalised once, echoed back only through
  `esc_attr`, and rawurlencoded into the redirect and paging links, so it round-trips.
- A paging parameter past the last page: the search shows an empty page with the "Previous"
  link; the left-out list shows its last page with rows instead (so including the last row of a
  later page lands on the page before), or "No page is left out." when none is (changed
  2026-12-05 after Gate B cycle llexgb7r4t risk pass 3).
- Untitled posts: a title search cannot find them (WP 6.2+); they stay reachable with the
  edit-screen checkbox, and a left-out one appears in the left-out list as "(no title)" with
  its path (accepted limit, Gate A pass 1 finding 3).
- Polylang: the search sees all languages (`lang => ''`), and each row names its language,
  so two same-titled translations can be told apart.

## Decisions

- D1 ~~GET search with a results list instead of live suggestions (AJAX/REST)~~ — superseded
  2026-12-05 by D7 (Daniel): the GET search stays only as the fallback and paging path (§ 1).
- D2 One admin-post action with an absolute direction bound into the nonce, instead of two
  actions or a toggle: a stale or replayed request cannot flip the state.
- D3 The handler checks the page's gate (`SFX_THEME_ADMINS`) in addition to the checkbox's
  gate, because the action originates on that page; stricter than the checkbox, never weaker.
- D4 Search covers the types `/llms.txt` lists (owner: "a post of a listed type"); "Include
  again" covers every offered type, so a post left out under an earlier type selection can
  still be taken back.
- D7 Combobox with suggestions (amendment 2026-12-05, Daniel), written in plain JavaScript on
  the WAI-ARIA combobox pattern with core's `wp-a11y` for announcements, not on
  `jquery-ui-autocomplete`: overriding its Tab selection, English live-region texts and
  disabled menu ARIA would cost more than the widget itself (Gate A cycle llexb3k8p5 pass 1).
- D8 Reuse check (Daniel, 2026-12-05 12:12: "prüfe im Child Theme, ob wir … schon eine
  fertige UI … haben"). Found: Select2 4.1.0-rc.0 (`assets/js/backend/`, used only by Custom
  Scripts Manager as a multi-select over all posts, no AJAX); the Redirects target picker (a
  `<select>` list with a filter box and an admin-ajax endpoint); the Custom Dashboard's URL
  suggestion modal (a static grid). None is a combobox. Select2 would bring English-only
  messages (no German language file is shipped), jQuery and a release candidate, and weaker
  screen-reader support than § 1a requires. Reused instead: the Redirects picker's pattern
  (nonce-checked admin-ajax read, generation counter against stale answers). A shared
  combobox for the Redirects picker is a follow-up in `todos.md`, not this change.
- D6 Search shows both states and both lists page through all rows (Gate A pass 1 finding 1),
  instead of caps: a capped list could hide a post that a write just changed.
- D5 Profile set by the implementing session without a question round (autonomous run,
  Daniel talks only to the orchestrator): risk standard (behaviour change, no named trigger),
  security standard (touches an authorization-checked write without changing what it permits).

## Verification

- Unit tests (`tests/markdown-exclude-field-test.php`, `tests/markdown-admin-page-test.php`):
  handler writes for valid input in both directions; writes nothing for a bad nonce, a nonce
  for the other direction or another post, a missing capability (each gate), an unoffered
  type, a missing post, malformed input; a write whose state does not read back redirects with
  `failed`, a repeated submit with `excluded`/`included`; `save()` still behaves as before; the
  search term round-trips `&`, `+`, `#` and `'` into the redirect; the query arguments (listed
  types, both states, `lang`, `search_columns`, paging, ordering) of both lists; the page escapes
  the term, titles and paths, shows the buttons only where `can_edit` holds and the button that
  matches the state, renders the three notices and the paging links.
- Endpoint tests: bad or missing nonce, no theme-settings access, no `manage_options` → 403
  and no items; short term → empty; items carry plain-text title/details, `left_out`, a nonce
  only for listed posts, and no post the user cannot edit; `more` from the page count.
- Battery: `./quality.sh`.
- Browser run of the combobox (real Chrome, Playwright, German admin): suggestions after
  typing; ArrowDown + Enter leaves the post out and returns to the typed term; Tab with an
  active option writes nothing; an already-left-out option cannot be picked (Enter on it runs
  the GET search); typing a new term while a slow response for the old one is pending, then
  Enter, writes nothing from the old term (route delay); an expired nonce (route answering
  `-1`/403) shows the error text and Enter still runs the GET search; the accessibility tree
  shows combobox, listbox, options with details, `aria-activedescendant` following the arrows;
  the announcements are German and count only posts.
- Browser run on the local DDEV demo site (AC-7): type in the combobox, see suggestions,
  pick with the keyboard, leave out, see the page gone from
  `/llms.txt` and the checkbox ticked on its edit screen, include again, see it back.

## Sources and impact boundary

Read: `inc/Markdown/{ExcludeField,AdminPage,Settings,LlmsTxt,Controller}.php`,
`inc/AccessControl.php`, the curation design, AGENTS.md, DESIGN.md, `.claude/review-gates.md`,
`inc/Redirects/AdminPage.php` (`handle_search`) and `inc/Redirects/assets/redirects-admin.js`
(the house pattern for a nonce-checked admin-ajax picker and its stale-response guard).
Context7: WordPress reference (`/websites/developer_wordpress_reference_classes`, current
reference, not version-pinned): `WP_Query` `search_columns` (since 6.2, unsupported columns
ignored). The versioned Context7 library (`/wordpress/wordpress-develop/6.9.12`) had no match
for the other calls, so, per CLAUDE.md's fallback, read in the installed sources on the local
DDEV site (WordPress 7.1.5): `wp-includes/functions.php` `add_query_arg` ("Values are expected
to be encoded appropriately with urlencode() or rawurlencode()"); `wp-includes/meta.php`
`update_metadata` (false when unchanged); `wp-includes/pluggable.php` `check_ajax_referer`
(bad nonce: `wp_die(-1, 403)` for AJAX); `wp-includes/js/dist/a11y.js` `speak(message,
ariaLive)` (polite by default) and `wp-includes/script-loader.php` (handle `wp-a11y`);
`wp-admin/js/tags-suggest.js` and jQuery UI 1.14.2 `autocomplete.js` (read for D7, not used).
Polylang 3.9.2 `src/api.php` `pll_get_post_language($post_id, $field)` (the language
object's prop, or `false`/`null` without a language). Floor: the theme declares WP 6.1;
`search_columns` degrades as stated in § 1; `wp-a11y` exists since WP 4.2.
Impact: the Markdown settings page, `ExcludeField`, two new asset files; no front-end change
(`LlmsTxt` reads the same meta).
