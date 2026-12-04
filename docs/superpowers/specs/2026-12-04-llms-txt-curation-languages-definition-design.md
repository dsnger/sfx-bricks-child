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
1. *Checklist on the Markdown settings page* (chosen): every post the file would list, grouped
   as in the file, with a checkbox "leave out". Saved by the existing `options.php` form
   (capability + nonce already enforced), one new option. Cost: a long list on a site with
   hundreds of posts (folded per section).
2. *Per-post meta box* "leave out of llms.txt": scales to big blogs, but Bricks users rarely
   open the WordPress edit screen, it needs its own save handler with nonce and `edit_post`
   check, and the administrator loses the overview the file itself gives.
3. *Textarea of addresses*: no UI to build, but typo-prone and breaks when a slug changes.

**Language sections.** Group by Polylang's language of each post (`lang` query var per
language) — chosen; the alternative of reading the URL prefix of each permalink depends on the
URL mode and fails for the default language without a prefix.

**Definition lists.** A `dl` frame in the converter's existing one-pass frame stack (chosen),
like `list` and `table`; a post-processing regex over the Markdown would violate the HTML
parser rule (AGENTS.md Don'ts) and cannot see the pairs.

## Design

### 1. Exclusion (AC-1)

- New option `sfx_markdown_llms_exclude`: a list of post IDs (positive ints, unique, sorted).
  Registered in `Markdown\Settings` under the same option group `sfx_markdown_options`, with
  its own sanitize callback; `Settings::excluded(): int[]` reads it sanitized.
- `LlmsTxt` adds the excluded IDs to `post__not_in` (together with the posts index) in every
  listing query, so an excluded post appears in no section, and the LIMIT counts only listed
  posts. `newest_listed_url()` follows the same listing.
- Nothing else changes for that post: its Markdown version, `Accept` handling and head link
  stay (story open question 2 → decided: only the entry goes, as AC-1 says).
- Settings page: a "Leave out of llms.txt" field lists, per section of the file (language and
  post type, as in § 3), the posts the file would list without exclusions (the same queries,
  same limit), each with a checkbox, checked when excluded. Each section sits in a
  `<details>` (open when it holds a checked post). Excluded IDs that the list does not show
  (beyond the limit, or of a type no longer listed) are kept through hidden inputs, so saving
  never silently re-includes them.
- When no section has a post, the field says there is nothing to list yet.

### 2. Intro text (AC-3, narrowed)

- `sfx_markdown_options` gains `intro` (string, default `''`). Sanitize: string only, invalid
  UTF-8 dropped (`wp_check_invalid_utf8`), CR/CRLF → LF, control characters other than LF and
  TAB removed, trimmed. No tag stripping: the intro is Markdown written by an administrator
  (`manage_options`), taken verbatim so links and lists work, and the file is served as
  `text/plain`.
- Output: after the H1 and the tagline blockquote, before the first `##`, as its own block:
  `"\n" . intro . "\n"`. Empty intro → file byte-identical to today's (for the same posts).
- Settings page: a textarea "Intro text" with a description that Markdown is allowed and the
  text appears above the lists.

### 3. Language sections (AC-4, narrowed)

- Active when `pll_languages_list()` and `pll_is_translated_post_type()` exist and Polylang
  reports **two or more** languages (decision: a one-language site keeps today's flat file).
- Languages in Polylang's order, `pll_languages_list(['fields' => 'slug'])` and
  `['fields' => 'name']`. For each language: `## <language name>`, then for each listed type
  that Polylang translates and that has posts in that language, `### <type label>` and its
  entries; the query adds `'lang' => <slug>`. A language with no listed post is left out.
- Listed types that Polylang does not translate follow after the language sections as today's
  `## <type label>` sections, queried with `'lang' => ''` (all languages).
- Without grouping on a Polylang site, every query passes `'lang' => ''`, so Polylang's
  current-language filter never narrows the flat list. Without Polylang no `lang` key is
  passed: file unchanged.
- No URL, `home_url()` or request-language reading is involved: language comes from the
  post's Polylang language through the query. Posts of a translated type with no language
  assigned are not listed in grouped mode (decision; Polylang assigns one on save and offers
  to assign the default to old content).
- WPML (story open question 1 → decided): not supported; a WPML site behaves as today.
  Recorded under Decisions.
- LIMIT (500) applies per section (language × type), with today's "more entries" line.

### 4. Definition lists (AC-6)

In `Converter`, a `DL` opened in a container pushes a `dl` frame. Inside it:
- `DT` and `DD` push one-line frames (`dt`, `dd`) that behave like a heading line: inline text,
  links and images kept; blocks inside become spaces (nested lists, paragraphs, a nested `dl`
  flatten into the line).
- A `DIV` directly in the `dl` (HTML's pair wrapper) is transparent: no frame, no boundary.
- Whitespace text is ignored; any other text or element directly in the `dl` (or in its
  wrapper `div`) is doubt → `convert()` returns null and the HTML is served, like a stray
  element in a `ul` or `table` today.
- Pairing: consecutive `dt` terms join with `, `; the `dd` values after them join with `; `;
  a new `dt` after a value starts the next line. Line: `- <terms>: <values>`; terms only →
  `- <terms>`; values only → `- <values>`; empty term and value text is skipped.
  `Escape::block_start` applies to the content after `- `.
- No `**` or other emphasis (owner decision 2026-11-21). The finished `dl` is a bullet list
  block and goes through the `list` case, so a `dl` right after a bullet list gets the other
  bullet character like any adjacent list. An empty `dl` writes nothing.
- `DT`/`DD` outside a `dl` stay unwrapped blocks as today.

### 5. Safeguards (AC-5, narrowed)

`LlmsTxt::matches()`, `headers()`, `maybe_serve()` and the password gate are not changed. The
new output parts go only into `render()`.

### 6. Purge and export (AC-7)

- `DataPurge` lists `sfx_markdown_llms_exclude` beside `sfx_markdown_options`.
- Export: `sfx_markdown_options` (post types and intro) stays exported; the export
  description names the intro. `sfx_markdown_llms_exclude` is **not exported**: post IDs are
  site-local and would exclude unrelated posts on another site.

### 7. Settings page text (AC-8)

New labels and descriptions use `sfxtheme`. Wording (English source):
- "Intro text" — "Appears in llms.txt above the lists. Markdown is allowed, e.g. links and
  lists. Leave empty for no intro."
- "Leave out of llms.txt" — "Checked pages are not listed in llms.txt. Their Markdown version
  stays available."
- On a Polylang site with two or more languages: "llms.txt lists each language in its own
  section."

## Decisions (made in the autonomous run, 2026-12-04)

- D1 Exclusion lives on the settings page as a checklist in a new, unexported option (see
  Approaches; IDs are site-local).
- D2 An excluded post keeps its Markdown version and head link (story open question 2).
- D3 Polylang only; WPML unchanged (story open question 1): WPML support in this theme is
  untested and would need its own API calls.
- D4 Grouping only with two or more Polylang languages.
- D5 The intro is Markdown taken verbatim from the administrator; one intro for all languages;
  exported with the other Markdown settings.
- D6 `dl` joins: terms `, `, values `; `; flattening inside `dt`/`dd`; anything unexpected
  directly in a `dl` serves the HTML.
- D7 Translated posts without a language are not listed in grouped mode.

## Constraints and invariants touched

- Inv. 2: both options are saved only through `options.php` for the group (capability
  `manage_options` + nonce from `settings_fields`). No new handler.
- Inv. 3: the settings page escapes at output (`esc_html`, `esc_attr`, `esc_textarea`); the
  llms.txt output uses `Escape::*` for titles, labels and language names; the intro is
  intentional Markdown in `text/plain`.
- Inv. 4: new strings in `sfxtheme`.
- Don'ts: option prefix `sfx_markdown_`, purge list, export decision; `<dl>` read through the
  HTML API frame stack, no regex.
- Architecture: Polylang is a third-party plugin checked with `function_exists`; no other
  module is named.

## Sources and impact boundary

- Polylang 3.9.2 (local test site's copy): Context7 `/polylang/polylang` — `pll_languages_list(
  $args)` with `fields` (`slug`, `name`), `pll_is_translated_post_type($post_type)`; the `lang`
  query var filters posts by language and an empty `lang` turns the language filter off
  (changelog 2.2.4). The post-query use of `lang` is confirmed in the live check, not by the
  docs alone.
- WordPress `WP_HTML_Processor` as already used by `Converter` (WP 6.7+).
- Code: `inc/Markdown/{LlmsTxt,Settings,AdminPage,Converter}.php`, `inc/DataPurge.php`,
  `inc/ImportExport/Controller.php`; tests `tests/markdown-*-test.php`, `tests/data-purge-test.php`.
- Not touched: `Request`, `Response`, `matches()`, the password gate, other modules.

## Acceptance checks (battery + check)

- Battery: `./quality.sh` with new cases in `markdown-llms-txt-test.php` (exclusion, intro,
  language grouping with stubbed Polylang functions, `lang` args, untranslated types, one
  language), `markdown-settings-test.php` (intro and exclude sanitize), `markdown-converter-
  test.php` (dl variants incl. div wrapper, several dt/dd, empty, stray content → null,
  emphasis inside), `markdown-admin-page-test.php` (fields, hidden kept IDs, escaping),
  `data-purge-test.php` (new key), CommonMark check of a dl output in the JS battery.
- Check (live, local DDEV site, inside a DB snapshot that is restored afterwards): with
  Polylang active and two languages, `/llms.txt` shows language sections; an excluded page is
  missing from it while its `?markdown=1` answers; the intro appears; a page with a `<dl>`
  converts to `- term: value` lines.
