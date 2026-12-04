# llms.txt curation, language sections and definition lists — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: superpowers:subagent-driven-development. Steps use checkbox (`- [ ]`) syntax.

**Goal:** per-post exclusion from `/llms.txt`, an intro text, one section per Polylang language, and `<dl>` as `- term: value` in the Markdown.
**Architecture:** all inside `inc/Markdown/` plus the purge list; Polylang reached only through `function_exists`-guarded `pll_*` calls.
**Tech stack:** PHP 8, WordPress ≥ 6.7 (`WP_HTML_Processor`), plain PHP test scripts + Node CommonMark check, run by `./quality.sh`.
**Spec:** [2026-12-04 design](../specs/2026-12-04-llms-txt-curation-languages-definition-design.md) — read it; this plan does not repeat its rules.
**Gate A on this plan:** none (risk standard). **Gate B:** lean, floor 1 / cap 3; risk pass due (security code: capability/nonce save handler).

## Global constraints

- Strings in `sfxtheme`; escape at output; no new runtime dependency; no other module named.
- Option `sfx_markdown_llms_intro`, meta `_sfx_markdown_llms_exclude` (value `'1'`); both purged; neither exported.
- `LlmsTxt::matches()`, `headers()`, `maybe_serve()` untouched (AC-5).
- No emphasis markers in the Markdown.

## Review focus (inputs no AC names; each has a test in its task)

1. A Bricks page whose `<dl>` holds a stray `<p>` or text: whole page falls back to HTML, not a broken list (Task 1).
2. Polylang active but the admin language filter set to one language: overview still shows all exclusions (Task 3).
3. The posts index page translated: none of its translations listed (Task 2).
4. Intro with Windows line endings and a NUL byte: stored with LF, NUL gone; invalid UTF-8: previous intro kept (Task 3).
5. A save of another post in the same request (`save_post` fired for a different ID): flag untouched (Task 3).

---

### Task 1: Definition lists in the converter (AC-6)

**Files:** Modify `inc/Markdown/Converter.php`; Test `tests/markdown-converter-test.php`, `tests/markdown-commonmark-test.mjs`.
**Interfaces:** none outside the class.

- [ ] **Step 1: failing tests** in `markdown-converter-test.php`, inside `<main id="brx-content">`, asserting exact output:
  - `<dl><dt>Merkmal</dt><dd>Wert</dd></dl>` → `- Merkmal: Wert\n`
  - div wrapper per pair, two pairs → two lines.
  - `<dt>A</dt><dt>B</dt><dd>1</dd><dd>2</dd>` → `- A, B: 1, 2`
  - `<dt>Phone</dt><dd></dd><dt>Email</dt><dd>x</dd>` → `- Phone\n- Email: x`
  - dt only → `- A`; dd only → `- 1`; empty `<dl></dl>` → nothing (page with other text keeps that text).
  - `<strong>` in dd → no `*`; link in dd kept as `[t](<url>)`; `# x` as term → `- \# x: …`.
  - stray `<p>` or text directly in `dl` or its wrapper div → `convert()` returns `null`.
  - `<script>` inside `dl` → dropped, no null.
  - dl in a table cell → cell text `Color, Colour: Red, Blue; Size: 10`; nested dl in a dd → inline group in that line; dl inside `<a>` → link becomes own paragraph as for other blocks.
  - `<ul><li>x</li></ul><dl><dt>a</dt><dd>b</dd></dl>` → second list uses `*`.
  - hidden `<dd hidden>` between Phone and Email → `- Phone, Email: x` (absent, as seen).
- [ ] **Step 2:** run `php tests/markdown-converter-test.php` → FAIL on the first dl case.
- [ ] **Step 3: implement.** In `open()`: when top is `dl`, accept `DT`/`DD` (push `dt`/`dd` line frames) and `DIV` (no frame), anything else → `false`. `DL` pushes a `dl` frame in any non-`pre` context (in a line frame call `boundary()` first). In `text()`: `dl` accepts whitespace only. In `boundary()`: `dl` top → no-op. In `finish()`: `dt`/`dd` write into the parent `dl` group state (phase `terms|values`; a `dt` while in `values` closes the group first); `dl` closes the last group, then: parent is a container → items `- ` + `Escape::block_start(group)` and fall through to the `list` case (`ordered=false, start=1`); else append groups joined `; ` to the parent line with a space on each side. Local choices (frame fields, helper name) are the implementer's.
- [ ] **Step 4:** add a CommonMark case to `markdown-commonmark-test.mjs` (dl output renders as a `<ul>` with one `<li>` per group); run `./quality.sh` → green.
- [ ] **Step 5:** commit `feat(markdown): definition lists as term: value lines`.

### Task 2: llms.txt — exclusion filter, intro, language sections (AC-1 listing, AC-3, AC-4)

**Files:** Modify `inc/Markdown/LlmsTxt.php`, `inc/Markdown/Settings.php`; Test `tests/markdown-llms-txt-test.php`, `tests/markdown-settings-test.php`.
**Interfaces — produces:**
- `Settings::INTRO_OPTION = 'sfx_markdown_llms_intro'`; `Settings::intro(): string` (stored value re-sanitized on read); `Settings::sanitize_intro($raw): string` (Task 3 wires its error path).
- `ExcludeField::META = '_sfx_markdown_llms_exclude'` — defined in Task 3's class; Task 2 may reference the literal through that constant, so create the class file with the constant in this task if Task 3 is not done yet.
- `LlmsTxt::sections(bool $apply_exclusion = true): list<array{lang: ?string, type: string, posts: \WP_Post[]}>` (`lang` = language name, null for untranslated/no-Polylang); `render()` and `newest_listed_url()` use it.
- `LlmsTxt::index_ids(): int[]` — posts index plus every Polylang translation.

- [ ] **Step 1: failing tests** in `markdown-llms-txt-test.php` (extend the stubs: `get_posts` records args and filters stub posts by `lang` and by a stub meta map when `meta_query` NOT EXISTS is present; define `pll_*` stubs only in a second process or behind a global switch, since functions cannot be undefined — implementer's choice):
  - every query carries `meta_query` `[['key' => '_sfx_markdown_llms_exclude', 'compare' => 'NOT EXISTS']]`; an excluded post is absent; post 501 behaviour unchanged (limit counts listed posts).
  - intro `"Line 1\n\n- [a](https://x)"` appears after the tagline block, before `## Pages`; empty intro → today's exact output (existing assertions stay).
  - Polylang stubs (`de`/Deutsch, `en`/English; page translated, a custom type `job` untranslated): output `## Deutsch` → `### Pages` …, `## English` …, then `## Jobs`; queries carry `lang` `de`/`en` and `''` for `job`; a language without posts is left out; one configured language still gets its `## Deutsch` section.
  - `page_for_posts` 7 with translations `{de:7, en:8}` → `post__not_in` holds 7 and 8.
  - without `pll_*` functions no query has a `lang` key.
  - `Settings::sanitize_intro`: CRLF/CR → LF, NUL and other controls removed (TAB/LF kept), trimmed, array → `''`, invalid UTF-8 (`"a\xC0b"`) → returns the previous stored value.
- [ ] **Step 2:** run both tests → FAIL.
- [ ] **Step 3: implement** per spec §§ 2–3. `render()` output order: H1, tagline, intro, language sections (`##` language, `###` type), then untranslated-type sections (`##` type). Escape language names like type labels. Invalid-UTF-8 rejection inside `sanitize_intro()` returns `Settings::intro()`'s stored value and calls `add_settings_error(INTRO_OPTION, 'invalid_utf8', <sfxtheme string>)` when that function exists.
- [ ] **Step 4:** `./quality.sh` → green.
- [ ] **Step 5:** commit `feat(markdown): llms.txt intro, exclusions and language sections`.

### Task 3: Exclusion checkbox, settings page, purge (AC-1 UI, AC-7, AC-8)

**Files:** Create `inc/Markdown/ExcludeField.php`; Modify `inc/Markdown/Controller.php` (register), `inc/Markdown/Settings.php` (`register_setting` for the intro option in group `sfx_markdown_options`, sanitize `sanitize_intro`), `inc/Markdown/AdminPage.php`, `inc/DataPurge.php`; Test new `tests/markdown-exclude-field-test.php`, `tests/markdown-admin-page-test.php`, `tests/data-purge-test.php`.
**Interfaces — consumes:** Task 2's `Settings::intro()`, `INTRO_OPTION`, `LlmsTxt::index_ids()`. **Produces:** `ExcludeField::register()`, `can_edit(int $post_id): bool`, `add_meta_box($post_type, $post)`, `render_meta_box($post)`, `save($post_id)`, `excluded_posts(): \WP_Post[]` (overview query: offered types, `post_status` any minus trash/auto-draft, meta key exists, `lang` `''` when Polylang, `numberposts` 501, newest first).

Mirror `inc/ContactInfos/Schema/PageField.php` (nonce action `sfx_markdown_llms_exclude_save`, field `sfx_markdown_llms_exclude`, nonce field `sfx_markdown_llms_exclude_nonce`); capability = `manage_options` AND `edit_post`.

- [ ] **Step 1: failing tests.** `markdown-exclude-field-test.php`: save stores `'1'` when checked, deletes when unchecked; no-op on missing/array/invalid nonce, `post_ID` mismatch, autosave, revision, user without `manage_options`, user without `edit_post`; meta box added only for offered types and capable users, not for `attachment`; rendered box escapes and contains the checkbox `checked` state. `markdown-admin-page-test.php`: intro textarea named `sfx_markdown_llms_intro` with `esc_textarea` content; excluded list shows titles linked via `get_edit_post_link`, the "none" text, the 500 "more" line; Polylang note shown only with `pll_languages_list`. `data-purge-test.php`: option in the list; meta key deleted on purge.
- [ ] **Step 2:** run → FAIL.
- [ ] **Step 3: implement.** Controller registers `ExcludeField::register()` before the parser check (admin only needs it). AdminPage: intro row in the existing form; "Left out of llms.txt" section below the form. DataPurge: `sfx_markdown_llms_intro` after `sfx_markdown_options`; new `MARKDOWN_META_KEYS = ['_sfx_markdown_llms_exclude']` deleted beside `SCHEMA_META_KEYS` and returned where that list is (follow its pattern and its test). Settings-page wording verbatim from spec § 7.
- [ ] **Step 4:** `./quality.sh` → green.
- [ ] **Step 5:** commit `feat(markdown): per-page llms.txt exclusion and settings`.

### Task 4: Docs, live check, Gate B, PR

- [ ] README Markdown bullet and CHANGELOG `## [Unreleased]` entries; spec § Changes pointer in the 2026-11-21 design; `todos.md` story row → done, Gate A source-note row closed by this plan's sources.
- [ ] Build record (living docs) in the PR body and handover.
- [ ] Live check per spec § Acceptance checks: `ddev snapshot --name pre-llms-curation`, refresh the test instance (`bin/test-instance.sh refresh`, memory note on `SFX_TEST_*`), activate Polylang, add `de`/`en`, assign languages, exclude one page, set intro, add a page with a `<dl>`; curl `/llms.txt` and `?markdown=1`; then `ddev snapshot restore pre-llms-curation`. Evidence into `.context/llms-curation-live-check.md`. Limit 30 min; restore in a trap.
- [ ] Gate B (lean) + risk pass; PR; `/dev-workflow:process-pr-review`; squash-merge; handover.

## Long runs

None ≥ 45 min (battery ≈ 1–2 min). Handover boundary: the completed story.

## Actions outside the repository

Only the local DDEV test site (snapshot → change → restore). No accounts, no paid runs.

## Sources and impact boundary

- Spec § Sources. Versioned WordPress sources (closes the Gate A pass-2 Minor): the local site's
  WordPress 7.1.5 source was read — `wp-includes/post.php` `update_post_meta()`,
  `delete_post_meta()` (@since 1.5.0), `delete_post_meta_by_key()` (@since 2.3.0);
  `wp-includes/class-wp-meta-query.php` `NOT EXISTS`; all @since tags predate the 6.7 floor;
  no 6.7 copy was read (INFERRED: unchanged contracts, from the @since tags). `add_meta_box()`
  per Context7 reference (4.4 signature).
- Impact: `inc/Markdown/*`, `inc/DataPurge.php`, tests, docs. Not: `Request`, `Response`,
  `PasswordProtected`, `ImportExport`.
