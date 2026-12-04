# llms.txt curation, language sections and definition lists — Design

**Date:** 2026-12-04 · **Story:** [2026-12-03 story](../stories/2026-12-03-llms-txt-curation-languages-definition-story.md) (level 1)
**Profile:** risk standard; security standard; evidence battery+check (from the story header)
**Gate A:** runs — risk standard; security standard; evidence battery+check (lean mode: security is not `none`)
**Builds on:** [Markdown for agents design](2026-11-21-markdown-for-agents-design.md) (D13 llms.txt, § Changes)

## Intent

The conrizon site (Polylang, `/de/` and `/en/`) replaced a hand-made `llms.txt` with the
theme's. Three things got worse: an administrator cannot leave single pages out, cannot write
an intro, and every language lands in one list. Separately, a `<dl>` in a page's Markdown
loses the pairing of term and value. This change lets an administrator shape `/llms.txt`
without code and keeps term/value pairs together.

Scope as narrowed by Daniel on 2026-12-04 (story § 2): one `/llms.txt`, grouped into one
section per language on a Polylang site; exclude single pages; one intro text; definition
lists as `- term: value`. Not built: `/<lang>/llms.txt`, adding single pages (AC-2 withdrawn),
own sections.

## Goals and non-goals

- **Goals:** AC-1, AC-3 (narrowed), AC-4 (narrowed), AC-5 (narrowed), AC-6, AC-7, AC-8.
- **Non-goals:** per-language files; own sections; adding pages of unlisted types; WPML
  language sections; changing the Markdown page itself for an excluded post; translating the
  intro per language.
- **Anti-goals:** an excluded post's Markdown or head link disappearing (AC-1 keeps it); a
  language detection that uses theme-side `home_url()` (Polylang trap, PR #112); any new
  module-to-module coupling; settings that leak site-local data through export.

## Approaches considered

**Excluding pages.**
1. *Per-post checkbox* "Leave out of llms.txt" in a meta box on the post's edit screen, shown
   to administrators only (chosen). Same pattern as the Contact Infos per-page schema field
   (`inc/ContactInfos/Schema/PageField.php`): nonce, capability, posted-post check. No limit
   on how many posts can be excluded, no form that carries every exclusion at once (so no
   `max_input_vars` truncation and no stale-tab overwrite of other exclusions), and post meta
   is not part of the theme's settings export. The settings page lists the excluded posts
   with edit links for the overview.
2. *Checklist on the settings page* (rejected after an uncounted review of an earlier draft): only the first 500 posts
   per section could be shown, one form carrying every exclusion can be truncated by PHP's
   `max_input_vars` (default 1000) and a stale tab re-includes pages another save excluded.
3. *Textarea of addresses*: typo-prone and breaks when a slug changes.

**Language sections.** Group by Polylang's language of each post (`lang` query var per
language) — chosen; reading the URL prefix of each permalink depends on the URL mode and fails
for a default language without a prefix.

**Definition lists.** A `dl` frame in the converter's existing one-pass frame stack (chosen),
like `list` and `table`: the pairing is only visible while the HTML structure is read; a pass
over the finished Markdown comes after the converter has already merged terms and values into
separate paragraphs.

## Design

### 1. Exclusion (AC-1)

- New class `Markdown\ExcludeField` with post meta `_sfx_markdown_llms_exclude` (value `'1'`;
  absent = listed). The leading underscore keeps it protected: no Custom Fields box, no REST
  write. Not registered with `register_post_meta`.
- Meta box "llms.txt" (side, low) on edit screens of every type in
  `Settings::offered_post_types()`, only when the user has `manage_options` and
  `edit_post` for that post. One checkbox "Leave out of llms.txt", a nonce, and a line that the
  Markdown version stays available.
- Save on `save_post`, only when: the posted `post_ID` equals the saved post, the nonce field
  is a string and verifies, not an autosave or revision, and the user passes the same
  capability check. Checked → `update_post_meta(..., '1')`; unchecked (field absent) →
  `delete_post_meta`. Quick Edit, REST and other saves carry no nonce and leave it untouched.
- `LlmsTxt` adds `meta_query` `[['key' => '_sfx_markdown_llms_exclude', 'compare' =>
  'NOT EXISTS']]` to every listing query, so an excluded post appears in no section and the
  limit counts only listed posts. `newest_listed_url()` follows the same listing.
- Nothing else changes for that post: its Markdown version, `Accept` handling and head link
  stay (story open question 2 → decided: only the entry goes, as AC-1 says).
- Settings page: section "Left out of llms.txt" lists excluded posts of the offered types (any
  status but trash and auto-draft, newest first, up to 500, then a "more" line), each title
  linked to its edit screen; with Polylang active the query passes `'lang' => ''`, so the
  admin language filter never hides an exclusion in another language; none → "No page is left out. Use the checkbox on a page's edit
  screen."
- Concurrency: each post's flag is written alone; two administrators editing different posts
  never undo each other. Two editors of the same post: last save wins, as for any post field.

### 2. Intro text (AC-3, narrowed)

- New option `sfx_markdown_llms_intro` (string, default `''`), registered in the existing
  option group `sfx_markdown_options` with its own sanitize callback, saved by the existing
  settings form through `options.php` (`manage_options` + `settings_fields` nonce).
- Sanitize: non-string → `''`; text that is not valid UTF-8 (`preg_match('//u', $s) !== 1`,
  independent of `blog_charset` and of the WordPress version) is rejected: the previous intro
  is kept and a settings error says so; otherwise CR/CRLF → LF; control characters other than LF and TAB removed;
  trimmed. No tag stripping: the intro is Markdown written by an administrator
  (`manage_options`), kept verbatim so links and lists work; the file is served as
  `text/plain`.
- Output: after the H1 and the tagline blockquote, before the first `##`, as
  `"\n" . intro . "\n"`. With an empty intro the renderer writes nothing extra.
- Accepted limit: the intro is not validated as Markdown. An unclosed code fence or HTML comment
  in it swallows the lists after it when the file is rendered as Markdown; the settings
  description asks to close what is opened. The raw file still holds every entry.
- Not exported (see § 6).
- Settings page: textarea "Intro text" in the existing form.

### 3. Language sections (AC-4, narrowed)

- Active when `pll_languages_list()` and `pll_is_translated_post_type()` exist and
  `pll_languages_list()` returns at least one language.
- Languages in Polylang's order, `pll_languages_list(['fields' => 'slug'])` and
  `['fields' => 'name']`. For each language: `## <language name>`, then for each listed type
  that Polylang translates and that has listed posts in that language, `### <type label>` and
  its entries; the query adds `'lang' => <slug>`. A language with no listed post is left out.
- Listed types that Polylang does not translate follow after the language sections as today's
  `## <type label>` sections, queried with `'lang' => ''` (all languages).
- Without Polylang no `lang` key is passed and the file is as today.
- Posts index: Polylang filters the `page_for_posts` option by the request's language, so the
  index's translations would slip into other sections. With `pll_get_post_translations()`
  present, every translation of the index page is excluded (all IDs into `post__not_in`), in
  the listing, the newest-page choice and the excluded-posts overview alike.
- No URL, `home_url()` or request-language reading decides a post's section: it comes from the
  post's Polylang language through the query. Posts of a translated type with no language
  assigned are not listed (decision; Polylang assigns one on save and offers to assign the
  default to older content).
- WPML (story open question 1 → decided): not supported; a WPML site behaves as today.
- LIMIT (500) applies per section (language × type), with today's "more entries" line.

### 4. Definition lists (AC-6)

In `Converter`, a `DL` pushes a `dl` frame in every context except `pre` (where nothing
changes). Inside it:
- `DT` and `DD` push one-line frames (`dt`, `dd`) that behave like a heading line: inline text,
  links and images kept; blocks inside become spaces.
- A `DIV` directly in the `dl` (HTML's pair wrapper) is transparent: no frame, no boundary.
- Whitespace text is ignored; any other text or element directly in the `dl` (or in its
  wrapper `div`) is doubt → `convert()` returns null and the HTML is served, as for a stray
  element in a `ul` or `table` today. Dropped elements (script, template …) stay dropped.
- Pairing works on structure, not on text: a group starts with the first `dt` after a `dd`
  (or the first element of the `dl`); every `dt` and `dd` counts for the group boundary even
  when its text is empty. Terms join with `, `, values join with `, `. Serialized group:
  `<terms>: <values>`; terms only → `<terms>`; values only → `<values>`; a group with neither
  writes nothing. So `<dt>Phone</dt><dd></dd><dt>Email</dt><dd>x</dd>` gives `Phone` and
  `Email: x`, never `Phone, Email: x`. A hidden or otherwise dropped `dt`/`dd` counts as absent,
  as the visitor does not see it.
- In a container (root, quote, list item) each group is one list line `- <group>`;
  `Escape::block_start` applies to the content after `- `.
- No `**` or other emphasis (owner decision 2026-11-21). The finished `dl` is a bullet list
  block through the `list` case, so a `dl` right after a bullet list gets the other bullet
  character like any adjacent list. An empty `dl` writes nothing.
- **One-line contexts.** Where a `dl` sits in a frame that holds one line (a table cell, a
  link label, a heading, or a `dt`/`dd` of an outer `dl`), no list fits. There the same groups
  are written inline, joined with `; `, with a space on each side of the whole run:
  `Color, Colour: Red, Blue; Size: 10`. Opening it counts as a block boundary in that line, as
  any block does today (a link around it becomes its own paragraph).
- `DT`/`DD` outside any `dl` stay unwrapped blocks as today.

### 5. Safeguards (AC-5, narrowed)

`LlmsTxt::matches()`, `headers()`, `maybe_serve()` and the password gate are not changed. The
new output parts go only into `render()`.

### 6. Purge and export (AC-7)

- `DataPurge` deletes the option `sfx_markdown_llms_intro` (in its option list beside
  `sfx_markdown_options`) and the post meta `_sfx_markdown_llms_exclude` on every purge (a new
  meta-key list beside `SCHEMA_META_KEYS`, deleted the same way).
- Export: `sfx_markdown_options` stays exported unchanged. **Not exported:**
  `sfx_markdown_llms_intro` — it describes this one site, and the generic importer flattens
  multi-line strings with `sanitize_text_field`; and the exclusion meta — the importer/exporter
  exports post meta only for its own non-public post types (`collect_post_type_data()`), which
  are disjoint from `Settings::offered_post_types()`, so no post that can carry the flag is
  exported. The flag is a site-local editorial choice and must stay out if that allowlist ever
  grows; recorded here as the export decision.

### 7. Settings page text (AC-8)

New strings use `sfxtheme`. Wording (English source):
- "Intro text" — "Appears in llms.txt above the lists. Markdown is allowed, e.g. links and
  lists; close every code block you open. Leave empty for no intro."
- "Left out of llms.txt" — the list from § 1, with the note "Leave a page out with the
  checkbox on its edit screen. Its Markdown version stays available."
- Meta box: title "llms.txt", checkbox "Leave out of llms.txt", note "The Markdown version of
  this page stays available."
- On a Polylang site: "llms.txt lists each language in its own section."

## Decisions (made in the autonomous run, 2026-12-04)

- D1 Exclusion is a per-post, admin-only checkbox (post meta), with an overview on the settings
  page (Approaches; findings of the uncounted review on the checklist).
- D2 An excluded post keeps its Markdown version and head link (story open question 2).
- D3 Polylang only; WPML unchanged (story open question 1): WPML support in this theme is
  untested and would need its own API calls.
- D4 Grouping whenever Polylang reports at least one language (AC-4 as narrowed, no threshold).
- D5 The intro is Markdown taken verbatim from the administrator; one intro for all languages;
  its own option, not exported; invalid UTF-8 is rejected, keeping the previous intro.
- D6 `dl`: groups by structure (empty `dt`/`dd` still mark boundaries, hidden ones are
  absent); terms and values join with `, `; one list line per group in containers, groups
  joined with `; ` in one-line contexts; flattening inside `dt`/`dd`; anything unexpected
  directly in a `dl` serves the HTML.
- D7 Translated posts without a language are not listed in grouped mode.
- D8 All translations of the posts index page are left out on a Polylang site.

## Constraints and invariants touched

- Inv. 2: the intro is saved only through `options.php` for the group (`manage_options` +
  nonce). The exclusion flag is saved only with its own nonce, `manage_options` and
  `edit_post` (the post context's narrower capability plus the admin gate).
- Inv. 3: the settings page and meta box escape at output (`esc_html`, `esc_attr`,
  `esc_textarea`, `esc_url`); llms.txt output uses `Escape::*` for titles, labels and language
  names; the intro is intentional Markdown in `text/plain`.
- Inv. 4: new strings in `sfxtheme`.
- Don'ts: prefixes `sfx_markdown_` / `_sfx_markdown_`, purge lists, export decision recorded;
  `<dl>` read through the HTML API frame stack.
- Architecture: Polylang is a third-party plugin checked with `function_exists`; no other
  theme module is named.

## Sources and impact boundary

- Polylang 3.9.2 (the local test site's copy): Context7 `/polylang/polylang` —
  `pll_languages_list($args)` with `fields` (`slug`, `name`),
  `pll_is_translated_post_type($post_type)`; the `lang` query var filters posts by language and
  an empty `lang` turns the language filter off (changelog 2.2.4); `page_for_posts` is filtered
  by the request language (Polylang 3.9.2 `src/static-pages.php`, cited by the uncounted
  review); in admin, Polylang's `parse_query` adds the admin language filter when `lang` is
  absent, even for `get_posts()` (3.9.2 `src/query.php`, cited by Gate A pass 1).
  `pll_get_post_translations($post_id)` returns language slug → post ID. The post-query use of
  `lang` is confirmed in the live check, not by the docs alone.
- WordPress, floor 6.7 (the module's front-end floor), checked up to the local site's version:
  Context7 `/websites/developer_wordpress_reference_functions` (current reference, no version
  pin in that collection; the versioned `/wordpress/wordpress-develop` had no match) —
  `add_meta_box()` (signature unchanged since 4.4), `save_post` with nonce and `edit_post`
  checks, `get_posts()` `meta_query`. These APIs are unchanged across 6.7–6.9. The earlier
  `wp_check_invalid_utf8()` plan was dropped because its behaviour differs between 6.8 and 6.9
  (Context7 reference plus WordPress' 6.9 UTF-8 dev note); PCRE's `u` check replaces it. `WP_HTML_Processor` as already used by
  `Converter` (WP 6.7+). `options.php` saves every option registered in the group.
- Code: `inc/Markdown/{LlmsTxt,Settings,AdminPage,Converter,Controller}.php`, new
  `inc/Markdown/ExcludeField.php`, `inc/DataPurge.php`; pattern from
  `inc/ContactInfos/Schema/PageField.php`. `inc/ImportExport/` unchanged (nothing new
  exported).
- Not touched: `Request`, `Response`, `matches()`, the password gate, other modules.

## Acceptance checks (battery + check)

- Battery: `./quality.sh` with new cases in `markdown-llms-txt-test.php` (meta_query on every
  query, intro placement and empty intro, language grouping with stubbed Polylang functions,
  `lang` args, untranslated types, one language, index translations excluded),
  `markdown-settings-test.php` (intro sanitize), a new `markdown-exclude-field-test.php`
  (save: nonce, capability, post_ID mismatch, autosave, check/uncheck),
  `markdown-converter-test.php` (dl variants incl. div wrapper, several dt/dd, empty, stray
  content → null, emphasis inside, dl in a table cell and in a link, nested dl),
  `markdown-admin-page-test.php` (intro field, excluded list, escaping), `data-purge-test.php`
  (new option and meta key), CommonMark check of a dl output in the JS battery.
- Check (live, local DDEV site, inside a DB snapshot restored afterwards): with Polylang
  active and two languages, `/llms.txt` shows language sections; a page excluded through its
  edit screen is missing from it while its `?markdown=1` answers; the intro appears; a page
  with a `<dl>` converts to `- term: value` lines.
