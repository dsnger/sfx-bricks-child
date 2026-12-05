# Leave pages out of llms.txt from the settings page — Design

**Date:** 2026-12-05 · **Story:** [2026-12-05 story](../stories/2026-12-05-llms-txt-exclude-from-settings-page-story.md) (level 1)
**Profile:** risk standard; security standard; evidence battery+check (from the story header)
**Gate A:** runs — risk standard; security standard; evidence battery+check (lean mode: security is not `none`)
**Builds on:** [llms.txt curation design](2026-12-04-llms-txt-curation-languages-definition-design.md) (D1 per-post exclusion, settings-page overview)

## Intent

Bricks sites rarely open the WordPress edit screen, so the per-post checkbox "Leave out of
llms.txt" is hard to reach. The Markdown settings page gets two single-post actions: leave a
found post out, and include a left-out post again. Both write the same post meta as the
checkbox. Nothing saves the set of all exclusions at once (the reason D1 rejected a
checklist: 500-post display cap, `max_input_vars` truncation, stale-tab overwrites).

## Goals and non-goals

- **Goals:** story AC-1 … AC-7.
- **Non-goals:** bulk actions; a live (as-you-type) suggestion list; changing the per-post
  checkbox; exporting exclusions; a new option key.
- **Anti-goals:** any request that carries more than one post; a write path weaker than the
  checkbox's; a new public endpoint (REST/AJAX).

## Design

### 1. Search ("Leave a page out")

A section on the settings page, below the intro form, titled "Leave a page out", with a GET
form (`page=sfx-markdown`, text field `sfx_llms_find`, button "Search"). It is a GET form,
not live suggestions: no JavaScript, no AJAX endpoint, and it works the same with and without
Polylang. The admin types part of a title, presses Search, then picks one row.

With a non-empty term (trimmed, `sanitize_text_field`, at most 100 characters), the page runs
one `get_posts()`:

- `s` = the term, `search_columns` = `['post_title']` (WP 6.2+; on 6.1 WordPress ignores the
  argument and also matches content and excerpt, accepted);
- `post_type` = the types `/llms.txt` lists (`Settings::get()['post_types']`); none listed:
  no query, the page says "No post type is listed in llms.txt.";
- `post_status` = `any` (as the left-out list: no trash, no auto-draft), so a draft can be left
  out before it is published, like with the checkbox;
- `meta_query` flag `NOT EXISTS` (already left-out posts are not offered again);
  `post__not_in` = `LlmsTxt::index_ids()` (never listed anyway); with Polylang `lang` = `''`;
- `orderby` title ASC, `numberposts` 21: 20 rows shown, a 21st means "More pages match;
  type more of the title."

Each result row: the title (or "(no title)"), the post type's label, the status label when it
is not `publish`, the language name with Polylang (`pll_get_post_language($id, 'name')`), and
a "Leave out" button. Rows the current user cannot edit (`ExcludeField::can_edit`) get no
button. No match: "No page found."

The search runs only when `$_GET['sfx_llms_find']` is a non-empty string after sanitizing.

### 2. "Include again" in the left-out list

Each row of the existing list (same query `ExcludeField::excluded_posts()`, same 500 cap)
keeps its title link and gets an "Include again" button, when `can_edit` holds for that post.
The intro sentence changes to "Leave a page out here or with the checkbox on its edit screen.
Its Markdown version stays available." and the empty state to "No page is left out."

### 3. The one write path

Both buttons are their own small `<form method="post" action="admin-post.php">` with hidden
`action=sfx_markdown_llms_exclude`, `post_id`, `exclude` (`1` leave out, `0` include again),
`sfx_llms_find` (the current term, to return to it), and a nonce field whose action binds the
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
5. Write through `ExcludeField::set($id, bool)`: `update_post_meta($id, META, '1')` or
   `delete_post_meta($id, META)`. `save()` (the checkbox) is changed to call the same
   `set()`, so both paths write identically.
6. `wp_safe_redirect` to `admin.php?page=sfx-markdown&sfx_llms_done=excluded|included`, plus
   `sfx_llms_find` when one was posted (urlencoded via `add_query_arg`), then `exit`.

Order matters: nothing is written before steps 1–4 pass. The action is absolute ("leave out"
or "include", never "toggle"), so a repeated or stale submit only re-asserts the state of that
one post; it cannot touch another post. Large lists and `max_input_vars` are irrelevant: each
request has five fields.

The settings page shows a success notice for `sfx_llms_done` = `excluded` ("The page is left
out of llms.txt.") or `included` ("The page is no longer left out of llms.txt."); any other
value shows nothing. The notice is fixed text, no title from the URL.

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
- Search term with HTML or quotes: sanitized, and echoed back only through `esc_attr`.
- Polylang: the search sees all languages (`lang => ''`), and each row names its language,
  so two same-titled translations can be told apart.

## Decisions

- D1 GET search with a results list instead of live suggestions (AJAX/REST): fewer moving
  parts, no new endpoint, works without JS; the owner's "type a title, pick a post" is met
  with one extra click (Search). (Chosen by the implementing session, autonomous run.)
- D2 One admin-post action with an absolute direction bound into the nonce, instead of two
  actions or a toggle: a stale or replayed request cannot flip the state.
- D3 The handler checks the page's gate (`SFX_THEME_ADMINS`) in addition to the checkbox's
  gate, because the action originates on that page; stricter than the checkbox, never weaker.
- D4 Search covers the types `/llms.txt` lists (owner: "a post of a listed type"); "Include
  again" covers every offered type, so a post left out under an earlier type selection can
  still be taken back.
- D5 Profile set by the implementing session without a question round (autonomous run,
  Daniel talks only to the orchestrator): risk standard (behaviour change, no named trigger),
  security standard (touches an authorization-checked write without changing what it permits).

## Verification

- Unit tests (`tests/markdown-exclude-field-test.php`, `tests/markdown-admin-page-test.php`):
  handler writes for valid input in both directions; writes nothing for a bad nonce, a nonce
  for the other direction or another post, a missing capability (each gate), an unoffered
  type, a missing post, malformed input; `save()` still behaves as before; the search query
  arguments (types listed, `NOT EXISTS`, `lang`, `search_columns`); the page escapes the
  search term and titles, shows the buttons only where `can_edit` holds, renders the notices.
- Battery: `./quality.sh`.
- Browser run on the local DDEV demo site (AC-7): search, leave out, see the page gone from
  `/llms.txt` and the checkbox ticked on its edit screen, include again, see it back.

## Sources and impact boundary

Read: `inc/Markdown/{ExcludeField,AdminPage,Settings,LlmsTxt,Controller}.php`,
`inc/AccessControl.php`, the curation design, AGENTS.md, `.claude/review-gates.md`.
Context7: WordPress reference (`/websites/developer_wordpress_reference_classes`, current
reference, not version-pinned; theme requires WP 6.1): `WP_Query` `search_columns` (since 6.2,
unsupported columns ignored). Impact: the Markdown settings page and `ExcludeField`; no
front-end change (`LlmsTxt` reads the same meta).
