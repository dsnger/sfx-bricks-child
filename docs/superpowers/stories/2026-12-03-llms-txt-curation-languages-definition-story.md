# llms.txt curation, language sections and definition lists — Story

**Date:** 2026-12-03 · **Size:** story · **Checkpoints:** none
**Risk:** standard · **Security:** standard · **Validation:** battery+check

## 1. Problem statement

Reported from the conrizon site (Polylang with `/de/` and `/en/`, 2026-12-03), where the
Markdown-for-AI-agents module replaced a hand-made `llms.txt`:

- `/llms.txt` can only list whole post types. A site cannot leave out single pages
  (placeholders, private sample pages) or add a page from a type it does not list.
- There is no way to write a curated `llms.txt`: no free intro text and no own sections
  (e.g. "Fakten", "Rechtliches"). The old conrizon site had them.
- On a Polylang site every language lands in one list, and there is no `/de/llms.txt` or
  `/en/llms.txt`. The old site had both.
- In the Markdown version of a page (`?markdown=1`), a definition list
  (`<dl><dt>Merkmal</dt><dd>Wert</dd></dl>`, also with a `<div>` around each pair) comes
  out as separate paragraphs, so a term and its value lose their pairing
  (`/de/fakten/?markdown=1`).

## 2. Desired outcome

An administrator can shape `/llms.txt` without code: leave out single pages or add single
ones, write an intro text, and add own sections that appear above the automatic lists
(they complement the lists, never replace them). On a Polylang site each language also
gets its own file, `/<lang>/llms.txt`, listing only that language's pages, while
`/llms.txt` stays and holds every language in its own sections. In the Markdown version, a
definition list reads as a list of `term: value` lines, so an AI agent sees which value
belongs to which term.

**Narrowed by Daniel on 2026-12-04** (in conversation, after weighing the llms.txt convention
at llmstxt.org, which knows one file at the site root): `/llms.txt` stays the only file,
grouped into one section per language on a Polylang site; no `/<lang>/llms.txt`. An
administrator can exclude single pages and set an intro text; adding single pages and own
sections are dropped. This replaces the conflicting parts of the paragraph above and of the
decision below.

Decided by Daniel on 2026-12-03 in conversation: one file per language plus `/llms.txt`
with all languages; own sections and intro complement the automatic lists; definition
lists as a `Merkmal: Wert` list without bold. Emphasis stays dropped from the Markdown
(owner decision 2026-11-21, `docs/superpowers/specs/2026-11-21-markdown-for-agents-design.md`
§ Changes): `<strong>` gets no `**…**`.

## 3. Acceptance criteria
_IDs are permanent once the story is committed: never renumber or reuse one; a new criterion takes the next number unused here and on the branch it merges into, and a collision stops for a human; a removed one stays, struck through and dated; a narrowed one keeps its ID with a dated note; cite as `<story path> AC-<n>`; full rules: dev-workflow:intake, "Acceptance-criterion IDs"._
- [ ] **AC-1** An administrator can exclude a single published post or page of a listed type; it then appears in no `llms.txt` the theme serves, while its Markdown version stays available as before.
- [ ] **AC-2** ~~An administrator can add a single published post or page of a type that is not listed; it then appears in the theme's `llms.txt`. A post that is not published or has a password is never listed, whichever way it was chosen.~~ — withdrawn 2026-12-04: Daniel dropped adding single pages; published pages of listed types are already listed.
- [ ] **AC-3** An administrator can set an intro text and own sections (heading plus entries) in the settings; they appear in the served `llms.txt` above the automatic lists, which still follow below. An empty intro or no sections leaves the file as it is today. (narrowed 2026-12-04: intro text only, no own sections; Daniel's decision.)
- [ ] **AC-4** On a site with Polylang and languages in the URL, `/<lang>/llms.txt` answers for each language with only that language's posts; `/llms.txt` keeps answering and lists every language in its own sections. On a site without Polylang, `/llms.txt` behaves as today and no `/<lang>/llms.txt` exists. (narrowed 2026-12-04: no `/<lang>/llms.txt` at all; on a Polylang site `/llms.txt` groups its entries into one section per language, and without Polylang it behaves as today. Daniel's decision.)
- [ ] **AC-5** Every `llms.txt` the theme serves keeps today's safeguards: the same headers, no answer while Bricks maintenance applies, no answer to a query string or a method other than GET/HEAD, and the theme's password gate covers the per-language files as it covers `/llms.txt`. (narrowed 2026-12-04: with no per-language files, this covers `/llms.txt` only.)
- [ ] **AC-6** In a page's Markdown version, each `dt`/`dd` pair of a `<dl>` (with or without a `<div>` around the pair) comes out as one list line `- term: value`; several `dd` for one `dt` join on that line; no `**` or other emphasis marker appears.
- [ ] **AC-7** New settings are covered by data purge, and the decision whether they are exported is recorded; they carry the module's option prefix.
- [ ] **AC-8** The Markdown settings page explains the new controls, and every new user-facing string uses the `sfxtheme` text domain.

## 4. Affected AGENTS.md invariants

- `## Key invariants` — "2. **Every admin settings write checks a capability AND a nonce.**"
- `## Key invariants` — "3. **All output is escaped at the point of output**, never at assignment."
- `## Key invariants` — "4. **Every NEW user-facing string uses the `sfxtheme` text domain.**"
- `## Don'ts` — "**Don't write option keys without the module's prefix, and don't stop there.** Purge (`inc/DataPurge.php`) and export (`inc/ImportExport/`) both work from explicit ownership lists, never by `sfx_` prefix match"
- `## Don'ts` — "**Don't read HTML in a check with a hand-written regex or DOMDocument.**" (applies to how the converter reads `<dl>`)
- `## Architecture` — "Dependency direction — modules depend on the theme bootstrap and on WordPress." (Polylang support must add no new module-to-module coupling)

## 5. Open questions

- WPML: should the language sections also work there, or Polylang only for now (contact infos support WPML only through documented hooks, untested)?
- Should an excluded page also lose its `<link rel="alternate" type="text/markdown">` head link, or only its `llms.txt` entry? AC-1 assumes only the entry.

## 6. Suggested size

story — one module (Markdown), one spec; the definition-list part is small and could ship first if the llms.txt part takes longer.
