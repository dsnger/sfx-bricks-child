# Leave pages out of llms.txt from the settings page — Plan

**Spec:** [2026-12-05 design](../specs/2026-12-05-llms-txt-exclude-from-settings-page-design.md) (Gate A closed, cycle llexa7q2m4)
**Story:** [2026-12-05 story](../stories/2026-12-05-llms-txt-exclude-from-settings-page-story.md) (level 1)
**Gate A on this plan:** skipped — risk standard (lean: plans only at risk high).

## Steps

1. **ExcludeField write path** (spec § 3). Add `set()`, `search_term()`, `handle_toggle()`, the
   `admin_post_sfx_markdown_llms_exclude` hook; `save()` calls `set()`; `excluded_posts()`
   becomes a paged `WP_Query` (spec § 2); add the search query (spec § 1).
   Tests in `tests/markdown-exclude-field-test.php`: valid leave-out / include writes and
   redirects (`excluded`, `included`); repeat submit still succeeds; a read-back mismatch
   redirects `failed`; bad nonce, nonce for the other direction or another post, each capability
   gate, unoffered type, missing post, malformed `post_id`/`exclude` → `wp_die`, nothing
   written; search term with `&`, `+`, `#`, `'` round-trips into the redirect; query args of
   both lists (types, meta, `lang`, `search_columns`, paging, order). Existing `save()` tests
   stay green.
2. **AdminPage** (spec § 1, § 2, § 2a). Search section, results with the state-matching
   button, the left-out list with "Include again", paging links, notices for
   `sfx_llms_done`. Tests in `tests/markdown-admin-page-test.php`: escaping of term, title,
   path; buttons only where `can_edit` holds; notice texts; paging links keep the term.
2a. **Combobox** (spec § 1a, amendment 2026-12-05). Read endpoint in `ExcludeField`
   (`handle_find`), page-only enqueue of `inc/Markdown/assets/llms-exclude.{js,css}` (plain
   JS combobox, `wp-a11y`), hidden pick form. Tests in `tests/markdown-exclude-field-test.php`
   for the endpoint gates and item shape; the browser run covers the widget.
3. **Text.** German translations in `languages/de_DE.po`, `msgfmt` to `de_DE.mo`.
   CHANGELOG `[Unreleased]`, README module paragraph.
4. **Battery** `./quality.sh` green.
5. **Browser run** (AC-7): refresh the DDEV demo site's theme copy
   (`bin/test-instance.sh refresh`), open `admin.php?page=sfx-markdown` in a real browser,
   search, leave out, check `/llms.txt` and the edit-screen checkbox, include again, check
   both again. Evidence: `.context/llms-exclude-ui-live-check.md`. Restore the page's state.
6. **Gate B** (lean, floor 1, cap 3; risk pass due: security code), PR,
   `/dev-workflow:process-pr-review`, squash-merge, handover `.context/handover-exclude-ui.md`.

Remaining decision space: markup and CSS classes (house `sfx-card`, WP `button`, `tablenav`
style paging), helper split inside `ExcludeField`/`AdminPage`.

Long runs: none expected (battery ~1 min). Handover boundary: the merged story.
Actions outside the repository: the local DDEV site's theme copy is refreshed and one page's
exclusion flag toggled and restored (local test site, no human needed).

## Sources and impact boundary

As in the spec's note (WordPress reference via Context7; installed WP 7.1.5 and Polylang
3.9.2 sources for `add_query_arg`, `update_metadata`, `check_ajax_referer`, `wp.a11y.speak`,
`pll_get_post_language`). Impact:
`inc/Markdown/ExcludeField.php`, `inc/Markdown/AdminPage.php`, `inc/Markdown/assets/`, their tests, `languages/`,
CHANGELOG, README.
