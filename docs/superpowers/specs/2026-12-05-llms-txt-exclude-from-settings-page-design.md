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

**Changed 2026-12-05 (second change) — the Redirects picker instead of the combobox.** Decided by Daniel after seeing v0.43.0 on the DDEV site, relayed by the orchestrator session (dispatch msg_705640f85def, "Warum machst du es nicht baugleich?") and in this session's chat at 15:57 CET ("Da kommen irgendwie diese Vorschläge unten drunter, kein verschissenes Dropdown … Krieg das jetzt in Griff."). Baseline: f4069a5 (v0.43.0 plus the #120 follow-ups). "Leave a page out" becomes the Redirects target picker, built from the same code; the left-out list becomes a list table.

| Earlier condition | Fate | AC operation |
|---|---|---|
| § 1 GET search form, its results list and paging (`sfx_llms_find`, `sfx_llms_find_page`) | dropped — per the decision: "baugleich" to the Redirects picker, which has no form fallback; without JavaScript the edit-screen checkbox remains | AC-1 narrowed |
| § 1a combobox (ARIA listbox, keyboard, announcements, `#sfx-llms-pick` filled by the script on a pick) | dropped — per the decision quoted above | none |
| § 1a read endpoint `sfx_markdown_llms_find` (nonce, capability, `can_edit` filter, per-item nonce) | kept, now takes a `type` and lists without a term (§ 1) | none |
| D7 combobox in plain JavaScript | dropped — superseded by D9 | none |
| D8 "a shared combobox for the Redirects picker is a follow-up" | moved → D9: the Redirects picker itself is now shared | none |
| § 2 left-out list as a plain list with paging | kept, rendered as a list table (§ 2a) | none |
| § 3 the one write path | kept unchanged | none |

- **Added without an earlier condition:** the shared picker files (`assets/js/backend/post-picker.js`, `assets/css/backend/post-picker.css`) → per the decision: "Reuse its code, do not write a second picker".
- **Unaccounted:** none.
- **Intervening changes:** the unmerged fix of the last-page race (todos.md row from Gate B cycle llexfu4k8m) → kept, built in this change.
- **Scope boundary:** in: the picker, the list table, the shared picker code and the Redirects page's use of it; out: the write path, the checkbox, the Redirects endpoint and behaviour, Custom Scripts Manager's Select2.
- **Open questions:** none.
- **Dependent artifacts:** story → AC-1 narrowed (dated note); the plan → not updated (historical, the build followed the dispatch).
- **Reviews already run:** Gate A cycles llexa7q2m4 and llexb3k8p5 → reviewed the GET search and the combobox; the endpoint's contract changes (a `type` parameter, a list without a term), so this amendment gets its own Gate A cycle.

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

### 1. "Leave a page out": the Redirects picker (amendment 2026-12-05, second change)

A section on the settings page, below the intro form, titled "Leave a page out", holding the
same controls, markup classes, CSS and script as the Redirects target picker ("To" → "Target"),
in one row of a `form-table` (label "Page", as the page's other rows):

- a type select with the types `/llms.txt` lists (`Settings::get()['post_types']`, labels from
  `Settings::offered_post_types()`); none listed: no picker, the page says "No post type is
  listed in llms.txt.";
- a result select (`.sfx-picker-results`) that lists the chosen type's entries at once, first
  "Choose a result", then one option per post: "<title> — <§ 2a details line>"; a left-out post
  is listed with " (already left out)" and `disabled`, so it cannot be chosen twice;
- a search box (`Search…`) below them that appears, as on the Redirects page, when the list has
  more than 20 entries, was cut, or failed to load; typing narrows the list by title (300 ms
  debounce, Enter searches at once and never submits);
- a button "Leave out" on its own line in the field column, below them, that posts the chosen
  entry through § 3;
- the note "Leave a page out here or with the checkbox on its edit screen. …" as the row's
  `p.description` under the field.

Layout (orchestrator review of the screenshots and owner decision, 2026-12-05): every label on
the Markdown page sits above its field, the settings rows' and this row's alike (the page's
`form-table` rows display as blocks), so no wide empty label column is left; type and entry
select share one line, the entry select taking the rest of the
field and cutting long entries (the open list shows them whole); the type select has the
Redirects picker's minimum width (`.sfx-picker-type`, 10em). "Leave out" sits below rather than
below them, as the Redirects search box is, and keeps that place now that the field is wider.
The heading "Leave a page out" stays, like "Left out of llms.txt" and "Addresses for this site",
because the row has its own form and cannot join the settings form's table.

**Shared code.** The list, search and stale-answer logic of the Redirects picker moves into
`assets/js/backend/post-picker.js` (`window.sfxPostPicker`), and the form-row and picker CSS into
`assets/css/backend/post-picker.css`, theme-wide backend assets like Select2 in the same folder;
both pages enqueue them (handles `sfx-post-picker`) before their own script and style. The
Redirects page keeps its own behaviour (Custom URL mode, the address line) in
`redirects-admin.js` on top; its endpoint and its results are unchanged. This adds no
module-to-module edge (AGENTS.md § Architecture).

**The write.** The picker sits in one form (`#sfx-llms-pick`) for the § 3 handler: `action`,
`exclude=1`, `post_id`, `_wpnonce`, `sfx_llms_out_page`. On submit the script sets `post_id` and
`_wpnonce` from the chosen entry; with nothing chosen, a left-out entry, or a list still
loading, it sends nothing and moves focus to the list. The form and its note are always
rendered; the controls (`#sfx-llms-pick-controls`) and the button line (`#sfx-llms-pick-submit`)
ship `hidden` and the script shows them, so without JavaScript only the note remains, which
names the edit-screen checkbox.

**Read endpoint** `wp_ajax_sfx_markdown_llms_find` (logged-in only, GET, no `nopriv`):
`check_ajax_referer('sfx_markdown_llms_find')`; `AccessControl::can_access_theme_settings()` and
`current_user_can('manage_options')`, else 403; `type` must be one of the listed types, else 400
"Unknown content type."; the term through `ExcludeField::search_term()` (string only, unslashed,
sanitized, 100 characters); fewer than 2 characters list the type, more search titles
(`search_columns` = `['post_title']`, WP 6.2+; on 6.1 also content, accepted). The query:
that type, `post_status` `any` (no trash, no auto-draft), both states, `post__not_in` =
`LlmsTxt::index_ids()`, with Polylang `lang` = `''`, ordered by title then ID, at most 200
(`ExcludeField::PICKER_LIMIT`, as the Redirects picker); `more` when there are more. A post the
user may not change (`can_edit`) is dropped. Each item: `id`, `title` (plain text, empty →
"(no title)"), `details` (§ 2a, plain text), `left_out`, and for a listed post `nonce` =
`wp_create_nonce(toggle_action($id, true))`.

**Texts** are the Redirects picker's ("Loading…", "Choose a result", "No results.", "The search
failed. Try again.", "Only the first entries are shown — type in the search box to narrow them
down.", "Search…"), plus "already left out".

### 2. "Include again" in the left-out list

The existing list keeps its query (`ExcludeField::excluded_posts()`, offered types, any
status, meta `EXISTS`, posts index left out, `lang => ''` with Polylang) but becomes a paged `WP_Query`: 100 per page, `orderby`
`['date' => 'DESC', 'ID' => 'DESC']`, `paged` from `sfx_llms_out_page`, "Previous"/"Next"
links. This replaces the 500-row cap and its "More pages are left out than are listed here."
line, so every left-out post is on some page of the list. Each row gets "Include again".
Since the second change of 2026-12-05 the list is a list table (`wp-list-table widefat fixed
striped`, as the Redirects lists) with the columns Title | Address | Type and "Include again"
as a row action under the title (a POST button styled as a link, shown on hover and on
keyboard focus: the table carries core's `table-view-list`, the cell `has-row-actions`, plus a
`:focus-within` rule; no `column-primary`, so below 782px address and type stay visible instead
of folding behind a toggle this table does not have); an empty list is one row "No page is left out.".
The intro sentence changes to "Leave a page out here or with the checkbox on its edit screen.
Its Markdown version stays available." and the empty state to "No page is left out."

### 2a. A row

The picker's entries and the list's rows show the same details, so the administrator can tell same-titled posts apart (in the list table, the path is the Address column and the rest the Type column):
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
   `excluded`, `included` or `failed` and `sfx_llms_out_page` (the posted list page through
   `page_number()`, default 1), each `rawurlencode`d because `add_query_arg` expects encoded
   values, then `exit`. Both the picker form and every "Include again" form post the shown
   `sfx_llms_out_page`. (Changed 2026-12-05, second change: the search state `sfx_llms_find`,
   `sfx_llms_find_page` is gone with the GET search; authorization and the meta write are
   unchanged.)

Order matters: nothing is written before steps 1–4 pass. The action is absolute ("leave out"
or "include", never "toggle"), so a repeated or stale submit only re-asserts the state of that
one post; it cannot touch another post. Large lists and `max_input_vars` are irrelevant: each
request has at most five fields (`action`, `post_id`, `exclude`, `_wpnonce`, `sfx_llms_out_page`).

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
release script. German labels: "Seite weglassen", "Seite", "Inhaltstyp", "Weglassen", "Wieder aufnehmen"; the
picker texts are the Redirects picker's existing translations.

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
- Search text with HTML, quotes, `&`, `+`, `#`: normalised once on the server; the entries go
  into the page with `textContent` only.
- A paging parameter past the last page: the left-out list shows its last page with rows instead
  (so including the last row of a later page lands on the page before), or "No page is left
  out." when none is (changed 2026-12-05 after Gate B cycle llexgb7r4t risk pass 3). The count
  comes from page 1; when the last page then reads empty (the list shrank between the two reads,
  or the read failed), page 1 is shown (Gate B cycle llexfu4k8m risk pass 3).
- More than 200 posts of a type: the picker shows the first 200 by title with the "Only the
  first entries are shown" hint; the search box narrows them. More than 200 posts of one type
  whose titles all match the typed text (e.g. 201 posts titled "Kontakt"): the 201st cannot be
  chosen here; the edit-screen checkbox leaves it out (accepted limit, D6).
- An expired or rejected read (page open longer than the nonce lives, or logged out): the
  picker shows "The search failed. Try again." and offers the search box, as the Redirects
  picker does; a retry fails the same way until the page is reloaded. Accepted for parity
  with the Redirects picker (D9, "baugleich"); the write itself still checks its own nonce.
- Untitled posts: a title search cannot find them (WP 6.2+); they stay reachable with the
  edit-screen checkbox, and a left-out one appears in the left-out list as "(no title)" with
  its path (accepted limit, Gate A pass 1 finding 3).
- Polylang: the search sees all languages (`lang => ''`), and each row names its language,
  so two same-titled translations can be told apart.

## Decisions

- D1 ~~GET search with a results list instead of live suggestions (AJAX/REST)~~ — superseded
  2026-12-05 by D7 (Daniel), and the GET search itself removed by D9 (second change).
- D2 One admin-post action with an absolute direction bound into the nonce, instead of two
  actions or a toggle: a stale or replayed request cannot flip the state.
- D3 The handler checks the page's gate (`SFX_THEME_ADMINS`) in addition to the checkbox's
  gate, because the action originates on that page; stricter than the checkbox, never weaker.
- D4 Search covers the types `/llms.txt` lists (owner: "a post of a listed type"); "Include
  again" covers every offered type, so a post left out under an earlier type selection can
  still be taken back.
- D7 ~~Combobox with suggestions~~ — superseded 2026-12-05 by D9 (Daniel). Was: (amendment 2026-12-05, Daniel), written in plain JavaScript on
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
  combobox for the Redirects picker is a follow-up in `todos.md`, not this change. Reversed by D9:
  the Redirects picker itself is now the shared code.
- D9 The Redirects target picker, shared, instead of the combobox (amendment 2026-12-05,
  second change, Daniel: "Warum machst du es nicht baugleich?"). Its list and search logic and
  its CSS move to `assets/{js,css}/backend/post-picker.*` and both pages use them; the
  form-based search and its paging go, because the Redirects picker has none and the
  edit-screen checkbox covers the case without JavaScript. Select2 stays with Custom Scripts
  Manager (its multi-select over all posts is another job).
- D6 Search shows both states and both lists page through all rows (Gate A pass 1 finding 1),
  instead of caps: a capped list could hide a post that a write just changed. Narrowed
  2026-12-05 by D9: the left-out list still pages through all rows; the picker shows at most
  200 entries per type and request, as the Redirects picker (Gate A cycle llexpk4m2q pass 1
  finding 1). Typing a title narrows the list; a post that still falls outside the first 200
  (more than 200 posts of one type with the same matching title) is left out or included with
  the edit-screen checkbox, and a left-out one is always reachable through the paged list.
- D5 Profile set by the implementing session without a question round (autonomous run,
  Daniel talks only to the orchestrator): risk standard (behaviour change, no named trigger),
  security standard (touches an authorization-checked write without changing what it permits).

## Verification

- Unit tests (`tests/markdown-exclude-field-test.php`, `tests/markdown-admin-page-test.php`):
  handler writes for valid input in both directions; writes nothing for a bad nonce, a nonce
  for the other direction or another post, a missing capability (each gate), an unoffered
  type, a missing post, malformed input; a write whose state does not read back redirects with
  `failed`; `save()` still behaves as before; the picker query (one listed type, both states,
  `lang`, `search_columns` with a term, ordering, 200, `more`) and the left-out list query and
  paging, including the last-page fallback and its race; the page escapes titles and paths,
  renders the picker's controls with listed types only, the list table, the buttons only where
  `can_edit` holds, the three notices, and enqueues the shared picker assets first.
- Endpoint tests: bad or missing nonce, no theme-settings access, no `manage_options` → 403;
  a missing, unlisted or non-string type → 400 without a query; a short term lists the type;
  items carry plain-text title/details, `left_out`, a nonce only for listed posts, and no post
  the user cannot edit; `more` from the page count.
- Script tests: `tests/markdown-llms-exclude-picker-test.mjs` (list at once, left-out entries
  marked and disabled, only a chosen entry is sent with its own nonce, type change, stale
  answers) and `tests/redirects-picker-test.mjs` (the shared list and search behaviour, now
  through `post-picker.js`).
- Battery: `./quality.sh`.
- Browser run on the local DDEV demo site (AC-7): full-page screenshots of the Markdown page
  (empty list, picker open with an already-left-out entry, list with entries) and of the
  Redirects picker for comparison; a real pick with "Leave out" lands in the list with the
  success notice; "Include again" takes it back.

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
object's prop, or `false`/`null` without a language). Second change (2026-12-05): no Context7 lookup was run for it; the query contract was read in the
installed source (WordPress 7.1.5, `wp-includes/class-wp-query.php`): `search_columns` since 6.2
(defaults to title, excerpt and content when empty), `max_num_pages` = `ceil(found_posts /
posts_per_page)`, so `more` = more than one page of 200 (inference for the 6.1 floor: the
argument is ignored there, as stated). Floor: the theme declares WP 6.1;
`search_columns` degrades as stated in § 1; `wp-a11y` exists since WP 4.2.
Impact: the Markdown settings page, `ExcludeField`, its two asset files, the Redirects page's
assets (now on the shared picker), two new shared backend asset files; no front-end change
(`LlmsTxt` reads the same meta).
