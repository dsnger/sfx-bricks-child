# Leave pages out of llms.txt from the settings page — Story

**Date:** 2026-12-05 · **Size:** story · **Checkpoints:** none
**Risk:** standard · **Security:** standard · **Validation:** battery+check

## 1. Problem statement

Since v0.42.0 an administrator can leave a page out of `/llms.txt` only with the checkbox
"Leave out of llms.txt" on the page's WordPress edit screen. On Bricks sites the editors
build pages in Bricks and rarely open that edit screen, so the switch is hard to reach.
The Markdown settings page (`admin.php?page=sfx-markdown`) already lists the left-out
pages, but only as links to their edit screens; it cannot change anything.

The earlier spec (`docs/superpowers/specs/2026-12-04-llms-txt-curation-languages-definition-design.md`)
rejected a settings checklist that saves every exclusion in one form, because of the
500-post display cap, `max_input_vars` truncation and a stale tab overwriting newer
changes.

## 2. Desired outcome

Owner decision (Daniel, 2026-12-05, relayed by the orchestrator session): on the Markdown
settings page an administrator can leave a page out of `/llms.txt` and take it back in
without opening the page's edit screen.

- A search field "Seite weglassen" / "Leave a page out": the administrator types a title,
  picks a post of a type `/llms.txt` lists, and that post is left out.
- In the existing list of left-out pages each row gets a "Wieder aufnehmen" /
  "Include again" button.
- Each action changes exactly one post and stores the same flag the per-post checkbox
  stores, so both ways stay interchangeable. The per-post checkbox stays as it is.

## 3. Acceptance criteria
_IDs are permanent once the story is committed: never renumber or reuse one; a new criterion takes the next number unused here and on the branch it merges into, and a collision stops for a human; a removed one stays, struck through and dated; a narrowed one keeps its ID with a dated note; cite as `<story path> AC-<n>`; full rules: dev-workflow:intake, "Acceptance-criterion IDs"._
- [ ] **AC-1** On the Markdown settings page an administrator can search by title, see matching posts of the types `/llms.txt` lists, and leave one of them out; afterwards it is missing from `/llms.txt` and shown in the left-out list, and its edit screen checkbox shows it as left out. (narrowed 2026-12-05: the post is chosen from a list of its type, as on the Redirects target picker; the title search box appears when the list is longer than 20, was cut, or failed to load.)
- [ ] **AC-2** Each row of the left-out list has an "Include again" button; using it takes exactly that post back (it appears in `/llms.txt` again when it is otherwise listable) and its edit-screen checkbox is unticked.
- [ ] **AC-3** Every action changes exactly one post's flag (`_sfx_markdown_llms_exclude`, the checkbox's meta); no request carries or rewrites the set of all exclusions, so a stale second tab, a site with more than 500 left-out posts, or a low `max_input_vars` cannot change any other post.
- [ ] **AC-4** A request without a valid nonce, or from a user who may not use the per-post checkbox for that post, or for a post whose type is not offered, changes nothing.
- [ ] **AC-5** All new text is translatable in the `sfxtheme` domain and has a German translation; every new output is escaped.
- [ ] **AC-6** The per-post checkbox on the edit screen behaves as before.
- [ ] **AC-7** A real browser run on the local DDEV demo site shows leaving a page out and including it again from the settings page.

## 4. Affected AGENTS.md invariants
- `## Key invariants` — "2. **Every admin settings write checks a capability AND a nonce.**"
- `## Key invariants` — "3. **All output is escaped at the point of output**, never at assignment."
- `## Key invariants` — "4. **Every NEW user-facing string uses the `sfxtheme` text domain.**"
- `## Don'ts` — "**Don't write option keys without the module's prefix, and don't stop there.**" (only if a new option key is needed; the post meta is already purged)

## 5. Open questions
- None.

## 6. Suggested size
story — one coherent addition to one settings page, one spec → plan → PR.
