# Todos — sfx-bricks-child

Backlog of stories, follow-ups, and prerequisites referenced by
`docs/hardening-log.md` (`pending` rows point here by `ref`), plus valid review
findings that were out of scope where they surfaced. Tick entries when done and
move them to `## Done` — `docs/hardening-log.md` is append-only, so a row that
references an entry here must still be able to find it.

## Now
- [ ] **Private-repo updater (token form, private release download, multisite)** — story
      [2026-12-05](docs/superpowers/stories/2026-12-05-private-repo-updater-story.md); spec
      [2026-12-05](docs/superpowers/specs/2026-12-05-private-repo-updater-design.md); plan
      [2026-12-05](docs/superpowers/plans/2026-12-05-private-repo-updater.md); branch
      `feat/private-repo-updater`. Unit 1 (Tasks 1–6) built, counterfactual
      [evidence](docs/superpowers/evidence/2026-12-05-private-repo-updater-counterfactual.md).
      Unit 2 done: live rehearsal passed, public and private phase
      ([evidence](docs/superpowers/evidence/2026-12-05-private-repo-updater-rehearsal.md)); Gate B
      cycle updr7k2m9q closed; PR #122. Open: Daniel's merge "ja", then release and the rollout
      checklist (AC-11) in the CHANGELOG's `## [Unreleased]`; after the merge decision delete
      `dsnger/sfx-updater-rehearsal` and revoke T-ok / T-other.

- [x] **llms.txt exclusion from the settings page** — story
      [2026-12-05](docs/superpowers/stories/2026-12-05-llms-txt-exclude-from-settings-page-story.md),
      spec [2026-12-05](docs/superpowers/specs/2026-12-05-llms-txt-exclude-from-settings-page-design.md);
      PR #118 (combobox, include again), unreleased.
- [x] **llms.txt settings-page follow-ups (Gate B cycle llexgb7r4t risk pass 3)** — closed before
      v0.43.0: no suggestion or key pick during IME composition, an emptied later page of the left-out
      list shows the last page with rows, `ExcludeField::set()` reads back from the database and treats a
      failed read as failure; combobox behaviour pinned by `tests/markdown-llms-exclude-combo-test.mjs`.
- [x] **llms.txt left-out list: race in the last-page fallback (Gate B cycle llexfu4k8m risk pass 3,
      MINOR, accepted, not repaired at the cap)** — when a later page of the left-out list is empty,
      `AdminPage::render_page()` counts on page 1 and then loads the last page; if the list shrinks
      between those two queries (another administrator, same moment) or the second query fails, the
      page says "No page is left out." and loses the pager. Fix: keep the page-1 result when the second
      read is empty; test a list that changes between the queries. Done 2026-12-05 on branch dsnger/llms-exclude-picker (page 1 kept when the last page reads empty; test 9a2 race).
- [x] **Shared post picker: no IME composition guard (Gate B cycle llexpb8w3v risk pass 3, MINOR,
      accepted, not repaired at the cap)** — `assets/js/backend/post-picker.js` searches on `input`
      and on Enter also while an input method composes (Japanese, Chinese), so confirming a
      candidate with Enter searches the unfinished text and replaces the list; this affects the
      Redirects target picker and llms.txt "Leave a page out". The old llms.txt combobox had the guard
      (removed with it). Fix: track compositionstart/compositionend, search on compositionend, ignore
      Enter with `isComposing` or keyCode 229; add the case to `tests/post-picker-test.mjs`.
      Done 2026-12-06 on branch dsnger/picker-ime-guard (guard as described; test fails on the old picker).
- [x] **llms.txt spec § 3 opening paragraph still names the removed search fields (Gate A cycle
      llexpk4m2q pass 2, MINOR, accepted, not repaired at the cap)** — the first paragraph of § 3 in
      `docs/superpowers/specs/2026-12-05-llms-txt-exclude-from-settings-page-design.md` still says
      both forms post `sfx_llms_find` and `sfx_llms_find_page`; step 6 and § 1 have the right
      five-field payload (`sfx_llms_out_page`). Fix: reword that paragraph to match step 6.
      Done 2026-12-06 on branch dsnger/picker-ime-guard.
- [ ] **One combobox for page pickers (spec 2026-12-05 D8; partly done by D9: the Redirects and llms.txt pickers now share `assets/js/backend/post-picker.js`, Custom Scripts Manager's Select2 remains)** — the llms.txt "Leave a page
      out" combobox (`inc/Markdown/assets/llms-exclude.js`) and the Redirects target picker
      (`inc/Redirects/assets/redirects-admin.js`) solve similar problems with separate code;
      Custom Scripts Manager loads every post into Select2. When one of them is touched next,
      decide whether a shared combobox under `assets/js/backend/` replaces the others.
- [x] **Untitled posts cannot be found by the settings-page search (Gate A cycle llexa7q2m4 pass 1,
      MINOR, accepted, not repaired)** — a title search on WP 6.2+ never matches an empty title, so
      an untitled listable post can be left out only with its edit-screen checkbox. Fix when a site
      needs it: an ID or address lookup next to the search.
      Superseded 2026-12-06: the shared picker (PR #121) lists a type's entries without a search,
      sorted by title, so untitled posts come first as "(no title)" (`ExcludeField::search()`,
      `PICKER_LIMIT` 200); only more than 200 untitled posts of one type would hide some.

## Next
- [x] **Theme settings pages: switch covers the start of its label** (seen 2026-12-28 while measuring colours) —
      done 2026-12-29. Not permanent, as first written here: the text was covered only for about 40 ms while the page
      loads, and [the screenshot](docs/superpowers/evidence/2026-12-28-dashboard-colours-settings-after.jpg) caught that
      moment. The switch's width animated from the native 16px to 42px (`assets/css/backend/styles.css`); the input is
      out of the transition now. Settled state, 335 switches on 31 settings views at 1500 and 600px: no text covered.
- [ ] **Theme author test: align the esc_url double with core** (Gate B gbtaut5m quality pass 1, MINOR, accepted,
      not repaired) — `tests/theme-author-test.php`'s `esc_url()` stub keeps `HTTP://` upper-case and turns an
      existing `&amp;` into `&#038;#038;`; WordPress lower-cases the scheme (seen on 7.2:
      `esc_url_raw('HTTP://A.example')` → `http://A.example`). Production is unaffected (`ThemeAuthor::sanitize_uri()`
      checks `https?://` case-insensitively); fix the stub and expectation, add an `&amp;` case.
- [ ] **Theme author: multisite network Themes list** (Gate A gataut3k spec pass 2, MINOR, accepted, not
      repaired) — the spec [2026-12-14-theme-author-design.md](docs/superpowers/specs/2026-12-14-theme-author-design.md)
      lists the network Themes list under "no hook", but WordPress 7.2 passes its author entry through
      `theme_row_meta` (`class-wp-ms-themes-list-table.php:802`). Correct the spec's Limits to "hook exists, left
      out" (network admins see what is installed), or decide to filter it.
- [ ] **Living-docs build record in every Gate B call** (Gate B lc7pll4x quality pass 1, MINOR, accepted, not
      repaired) — the record was sent only with the spec slot; send it in both slots' `whatWasImplemented`.
- [ ] **Site Check delivery line: boundary wording** (Gate B gblook5r risk pass 3, MINOR, accepted, not repaired) —
      `HeaderChecks::delivery_green_line()` counts the protective headers the uncached answer sends, not each
      column's matching cells: with no protective header expected it says "delivery matches the uncached answer"
      even when other module headers are missing; with only X-Frame-Options expected and covered by CSP
      frame-ancestors it says "(1 of 6) arrive". Derive the wording per column from the cells that arrive,
      describe the CSP substitution separately, say "the site sends none of the protective headers" for an
      empty set; one test each. Grade is right in both cases.
- [ ] **Security Header: back off the admin reconcile when loopbacks time out** (ponytail pre-review
      of the page-cache header delivery, should-fix 4) — on a host where loopback requests time out,
      `cannot_check` is retried every 5 minutes and that admin request blocks for 10–30 s while it
      holds the `.htaccess` lock. A longer throttle (e.g. 1 hour) for an unchanged `cannot_check`
      would change the spec's retry rule (D13), so it needs an owner decision.
- [ ] **Loopback checks: bound the transfer, not only the kept bytes** (PR #134 Greptile P2, Gate B cycle pr134cap
      pass 1 quality #1; orchestrator decision msg_e8d62391d862) — `limit_response_size` in `wp_remote_get()` only caps
      what WordPress keeps: its cURL and fsockopen transports still read the whole response (WordPress 6.1–6.9
      Requests). So `SecurityHeader\Origin::fetch()`, `HtaccessBlock::all_ok()` and `SiteCheck\Fetch::remote()` still
      wait for a large page or stylesheet to finish, the first two inside the `.htaccess` lock. A real bound needs its
      own request path beside the WordPress HTTP API (stop after the prefix, keep status and headers).
- [ ] **Security headers with page cache: align the spec lifecycle paragraph with D26** (Gate B cycle gbhc8m3q
      pass 7 quality #1, MINOR) — [the spec](docs/superpowers/specs/2026-12-08-security-headers-with-page-cache-design.md)'s
      lifecycle paragraph (around line 307) still says Try again and a settings change clear the pause right before
      their attempt; since pass 6 the pause stays until the attempt succeeds (D26). Docs only; the code is right.
- [ ] **General Theme Options: throttle the block removal while the module is disabled** (ponytail
      pre-review, nice-to-have 5) — a removal that keeps rolling back (`site_failed`) repeats four
      loopbacks and two writes on every admin page load; rely on the daily cleanup after a failure.
- [ ] **Site-check uploads guard: case aliases of the web root** (Gate B cycle gbhtx5r2wq risk pass 3,
      MAJOR, accepted at the cap) — `Template::uploads_withheld()` compares `realpath()` results by
      string; on a case-insensitive filesystem an uploads dir spelled `/SRV/www` for the web root
      `/srv/www` is not recognised, so the Apache uploads block is offered for the root folder. Compare
      file identity (`stat` dev+ino of the web/WordPress dir and its ancestors) instead, with a real
      case-alias fixture.
- [ ] **Site-check spec: name `Limit` for Order/Deny** (Gate A cycle htac7q2m pass 2, MINOR 1) — the
      `.htaccess` template section groups `Require` and `Order` under `AuthConfig`; `Order`/`Deny`
      need `AllowOverride Limit`. Spec wording only; the page does not name the class.
- [ ] **Site-check: passive uploads indicator should say why it gave no evidence** (Gate A cycle
      htac7q2m pass 2, MINOR 2) — every non-differential outcome keeps "Nicht angefordert"; a timeout,
      a refused location or an inconclusive pair could each name its own reason.
- [x] **Security headers with page cache: delivery evidence on the module page (Gate A spec cycle shpc7k2m pass 5 #1, AC-9)** —
      an empty `style.css` answer or a catch-all/maintenance page answering 200 must give "not checked"
      on the module page and in the after-write check, not a verdict. To be settled in the plan of
      [the spec](docs/superpowers/specs/2026-12-08-security-headers-with-page-cache-design.md) and reviewed by its Gate A
      (orchestrator msg_693cd647028e). Done: plan P2, `HeaderDelivery::usable()` and `catch_all()` for the module page,
      the after-write classification and Site Check (`tests/header-delivery-test.php`, `tests/security-header-server-sync-test.php`).
- [x] **Security headers with page cache: shared challenge detector (Gate A spec cycle shpc7k2m pass 5 #2)** —
      `SiteCheck\Observations::challenge()` becomes a root shared class under `inc/` that Site Check delegates to
      (behaviour unchanged) and Security Header uses; AGENTS.md § Architecture root-service list updated in the
      same PR. Settled in the plan (orchestrator msg_693cd647028e). Done: `inc/Challenge.php`
      (`tests/challenge-test.php`), AGENTS.md § Architecture lists it.


- [x] **Updater token encryption: record the WordPress 6.1 sources** (Gate A cycle encr6t4kq2 pass 2 #2,
      MINOR) — the spec's Sources note cites `wp_salt` from the current reference and the
      `sodium_compat` loader from a 7.1 install; read both in the 6.1 source and note them. No behaviour
      depends on it: a save whose sealing fails is refused (story AC-13). Done 2026-12-06: recorded in the spec's Sources note (PR #126).
- [ ] **Updater purge: report a token row the purge could not delete** — Gate B cycle updr7k2m9q risk pass 3 finding 1 (MINOR, accepted, not repaired): `inc/DataPurge.php` counts a failed `delete_site_option` of `sfx_github_updater_token` like an absent row, so a purge on a failing database reports success while the token stays stored. Same class as the purge's unverified option deletes; fix both with an authoritative read-back and a partial-purge warning, with tests.
- [ ] **Danger Zone preview: count the updater rows on a single site** — Gate B cycle updr7k2m9q quality pass 1 finding 3 (MINOR, accepted, not repaired): `DataPurge::option_names()` feeds the preview count and omits `sfx_github_updater_token` and `sfx_github_updater_rejection`, so a single site's preview undercounts by up to two (the purge deletes and reports them).
- [x] **Changelog: form error triangle says "always"** — Gate B cycle frmerr7q2k pass 1, spec 1 and quality 1 (NIT, accepted, not repaired): the [Unreleased] Form Styles entry says the triangle "always" takes the message colour; an explicit `--form-error-triangle-color` still wins. Write "by default" when the next release moves the entry. Done 2026-12-07 in the 0.44.2 release.
- [ ] **Token field autocomplete** — spec pins `autocomplete=off`; password managers ignore it — consider
      `autocomplete=new-password` (spec amendment, Daniel decides).
- [x] **llms.txt follow-ups (cycle llmspll7k2, 2026-12-03)** — collected, never iterated:
      the settings page's llms.txt URL now comes from the `home` option without
      `set_url_scheme()`, so an HTTP home option on an HTTPS admin checks HTTP and, with
      redirects off in `LoopbackCheck`, reports a redirect instead of checking HTTPS (Codex MINOR).
      Same pattern, not changed: `PasswordProtected\Controller::request_path_is()` takes the
      site path from `home_url('/')`, which Polylang turns into `/de/` from theme code; that only
      keeps the gate active (fail-closed) and is reached only when `$wp` did not decide.
      Done 2026-12-05 on `fix/llms-txt-followups`: the settings-page URL goes through
      `set_url_scheme()`, and `request_path_is()` takes the site path from the `home` option
      (tests: `tests/markdown-admin-page-test.php` 11, `tests/password-protected-predicates-test.php` 7d).
- [x] **llms.txt curation, language sections, definition lists** — story
      [2026-12-03](docs/superpowers/stories/2026-12-03-llms-txt-curation-languages-definition-story.md)
      (conrizon wishes, decided by Daniel 2026-12-03, narrowed 2026-12-04: one file with
      language sections, exclude pages, intro text); spec
      [2026-12-04](docs/superpowers/specs/2026-12-04-llms-txt-curation-languages-definition-design.md),
      Gate A closed (cycle llcur4a7k2); merged in PR #114, released in v0.42.0.
- [x] **llms.txt spec source note (Gate A cycle llcur4a7k2 pass 2, MINOR, accepted)** — the spec's
      WordPress source note cites an unversioned Context7 reference. The plan's "Sources and
      impact boundary" records what was actually read: the local site's WordPress 7.1.5 source
      for the post-meta and meta-query functions, with 6.7 compatibility INFERRED from their
      @since tags; no 6.7 copy was read. Open until someone reads the 6.7 sources or decides the
      inference is enough.
      Closed 2026-12-05 as accepted inference (orchestrator, for Daniel): WordPress 6.7 is the
      module's floor and the live sites run newer versions; no 6.7 copy was read.
- [ ] **Markdown module follow-ups (final review triage, 2026-11-21)** — backlog, none leaks
      content: Accept parameters other than `q` are dropped (`text/html;level=1`);
      `Vary: *` becomes `*, Accept`; a memory/time limit during conversion (a PHP fatal error, which
      cannot be caught) still ends the request without the page; an enhancement-filter callback that
      closes buffers is not contained; enhanced sites convert twice per Markdown request; the `Link`
      header passes bytes ≥ 0x80 unencoded;
      no per-post status re-check after `get_posts`; `LlmsTxt::newest_listed_url()` repeats the
      listing query on every settings load; the unreachable "module off" notice in
      `inc/Markdown/AdminPage.php`; a 3xx without `Location` prints "redirects to ."; the guidance
      names other plugins' menus in English; `tests/site-check-translations-test.php` does not scan
      `inc/Markdown`; live harness: Action Scheduler options/tables not snapshotted, post 1121's type
      unguarded, base64 snapshot (password hash, token) on the ddev command line, theme-copy guard
      compares only `inc/`; FPM test: SIGINT skips its teardown.
- [ ] **Schema: optional Google fields image and priceRange** (Rich Results Test, 2026-11-21):
      Google lists "image" (organization and locations) and "priceRange" (locations) as
      missing optional fields. Consider a photo and a price-range field in Contact Infos.
- [ ] **Schema: collected Minors from the build reviews** (cycle sch7b2qx, collected, never
      iterated): Rank Math entity-encodes `&` as `&amp;` in every value (plugin behaviour,
      documented only);
      `PostType::save_custom_fields()` does not bind to the submitted `post_ID` (pre-existing);
      TSF-on detection relies on TSF's HTML comments; the area label is kept after a contact
      changes type; per-task review Minors
      in the branch's SDD ledger (`.superpowers/sdd/2026-11-20-schema-from-contact-infos/progress.md`, local).
- [ ] **Kit: risk-pass.sh read helpers treat a failed read as EOF** (Gate B cycle
      k53rfr4m8x, risk 3, Minor, accepted, not repaired): in the kit 0.54.0 template
      `.agents/skills/gate-b-review/scripts/risk-pass.sh` the `create`, `sread` and `place`
      helpers do not tell a read error from end of file, so an I/O error after validation
      could publish an empty or truncated canonical findings or evidence file and record
      its hash as done. The file must stay byte-identical to the template, so fix it in
      the dev-workflow kit and take it with the next refresh.
- [ ] **PR bots doc: two sentences predate the requested Greptile route** (Gate B cycle
      k550gr8x2m, quality 1, Minor, accepted, not repaired): `docs/pr-review-bots.md`
      still names only the **Wait for** list as authoritative (intro) and says a `0`
      review count "needs no record" (per-head section), while
      `/dev-workflow:process-pr-review` Step 2 records a `Greptile:` status line in the PR
      body for every outcome, a timeout included. Point the intro at all routing lists and
      replace the no-record sentence with a reference to that Step 2 line (a `0` stays
      inconclusive and does not block).
- [ ] **Live checks: run the manual harnesses against the DDEV test site** (Daniel,
      2026-10-20 — MAMP crashes at the moment; the local site runs on DDEV, likely for
      good). The six `tests/support/*-live-check.php` that boot WordPress were written for
      the MAMP site and have not been run against the DDEV one: `redirects-`, `site-check-` and
      `site-check-mutex-live-check.php` hard-code that site's paths and the host
      `sfx-bricks-child.local`; `rest-guest-` and `tel-format-live-check.php` load
      `wp-load.php` relative to their own folder, so they must sit in the site's theme
      folder, which `bin/test-instance.sh` now fills with the `SHIPPED` files only (no
      `tests/`); `media-credits-rest-live-check.php` takes `WP_ROOT`. How they run under DDEV
      (`ddev exec`, a mounted checkout, or another route) is undecided — its own design
      pass, keeping the AGENTS.md harness rule (one teardown, fatal location guards).
- [ ] **Social Accounts: `class` lands on the wrapper and on every account; `style`/`size`
      only add classes and the theme ships no CSS for them** (found 2026-10-02). Left as is on
      purpose: sites may already style against those classes, and the help documents it.
      Change only with a decision on migrating existing CSS.
- [ ] **Live harness `tests/support/rest-guest-live-check.php`: concurrent edits during
      a run are overwritten by the restore** (Greptile on PR #48, 2026-10-02). A correct
      guard needs an atomic compare-and-swap restore per row; documented in the harness
      header for now.
- [ ] **Editor Prose: test which elements `EDITOR_FRAME_RESET` matches** (Greptile on
      PR #46, 2026-10-01): the payload test pins the selector text only; nothing runs
      the selectors against a frame-vs-block DOM, so a later edit that also catches a
      real block (with `!important` widths) would pass once the pin is updated. Needs a
      DOM engine the battery does not have (no dependency today); until then the browser
      verification in the PR covers it.
- [ ] **Database-backed tests in CI for the Redirects module** (Greptile on PR #41,
      2026-09-29; deferred by Daniel): schema install, database-backed matching, the
      slug monitor and the loop simulation are only exercised by the manual harness
      `tests/support/redirects-live-check.php` against a local site;
      `quality.sh` and CI cannot catch regressions there. Needs a WordPress + MySQL
      test environment in CI (e.g. a MySQL service + wp-env or the core test suite) —
      its own design pass.

- [ ] **Dashboard logos: Remove leaves the file, purge leaves the files** — pre-existing, read while
      building the theme preview image ([spec](docs/superpowers/specs/2026-12-14-dashboard-footer-design.md)
      D10, D11): the logo fields' "Remove" only clears the URL, the uploaded `dashboard-logo-*` file
      stays; replacement deletes the old file from inside the sanitizer with a string-prefix check (no
      realpath containment); `DataPurge` deletes the option but no logo file (the theme preview image's
      files it does delete, `inc/ThemePreviewImage.php`). Decide whether purge removes them and move logo deletion onto the preview
      image's guarded, after-save path.

- [ ] **Theme preview image: accepted limits (Gate A cycle gaprev5m, findings 4–6)** —
      [spec](docs/superpowers/specs/2026-12-14-dashboard-footer-design.md) D16: a request over PHP's
      `post_max_size` ends on core's `options.php` page without our message; a failed database write
      after a successful upload leaves the new `theme-screenshot-*` files unreferenced; a file that
      cannot be deleted stays without a report (purge result included). Revisit if a site reports one.

## Someday
- [ ] **Sicherheits-Check placeholder rule: per-folder source encoding not seen** (Gate A
      cycle sl10ph7q pass 2, accepted limit decided by Daniel 2026-12-10). A `.user.ini`
      (any `user_ini.filename`), `php_value` or server setting that turns on `zend.multibyte`
      only for an uploads folder could make a comment-only file run code; only the
      request's own setting is checked. Revisit only if such a setting can be placed
      without already allowing `auto_prepend_file`. Spec: site-check design, "Changed 2026-12-10".
- [ ] **Idea: read-only theme status over MCP** (Daniel, 2026-12-03, parked: too much
      effort for unclear value). Expose a few read-only WordPress abilities (core
      Abilities API, no Bricks dependency) so an AI client can survey many sites: active
      modules, settings overview, Sicherheits-Check result, 404 log. No write tools; Custom
      Scripts, Security Header, password protection and the Danger Zone stay out. If taken
      up: risk and security both `high` (new outside read path to admin data), via intake.
- [ ] No static analyser installed (PHPStan/Psalm). `AGENTS.md` § Commands
      lists the `typecheck` row as TODO and points here.
- [ ] **Most admin JavaScript is still untested** (follow-up to the Node test leg,
      2026-08-28): the leg runs in CI. Since then the Editor Prose and Redirects
      picker scripts got their own tests (4 JS tests in all, 2026-10-09);
      `tests/smooth-scroll-lifecycle-test.mjs` pins wiring rather than real bfcache
      semantics — its premise is set by its own stub. As counted on 2026-08-28, the
      other 12 own files held ~4,130 lines;
      one of them, `inc/SecurityHeader/assets/admin-script.js`, is an empty
      placeholder. The remaining 11 (largest: `inc/CustomDashboard/assets/admin-script.js`
      at 1,318) are admin UI, and between them — not each of them — they touch real
      DOM, jQuery (9 of the 11) and admin-ajax (5 of the 11). Hand-stubbing that is
      not practical, so covering them needs jsdom or a browser runner: the first npm
      dev dependency and the `package.json` this repo has so far avoided. Decide
      whether that trade is worth it before writing tests one file at a time.

## Tooling revalidation
- [x] **Report a dev-workflow template defect upstream** — reported 2026-10-12 as dsnger/dev-workflow-kit#66 (both open defects below) (PR #58, kept
      unpatched here by owner decision 2026-10-10, files stay byte-identical to the
      templates). A second one — `.claude/review-gates.md` saying findings follow "the
      format above" without defining the six-field line — is fixed in the 0.23.0
      template adopted 2026-10-12. Still open: CLAUDE.md §5 treats a missing
      `.claude/review-gates.md` as "no gate rules" without first checking the agent
      is in the right checkout, so `/workflow-init` could write it in the wrong one
      (CodeRabbit on PR #58). Also from the 0.23.0 template: the ledger check counts
      "`fixed` lines, each `same as` pair counted once", which can count one repair
      twice when a `fixed` finding has several `same as` aliases; every alias should
      collapse into its referenced finding (CodeRabbit on PR #62).
      Resolved by kit 0.48+ (checked 2026-11-12): CLAUDE.md §5 now runs
      `git rev-parse --show-toplevel` before concluding the file is missing, and the
      closing act counts distinct fixed findings, so neither defect is open.
- [ ] Re-check `docs/prompt-standards.md` against the current model-specific
      prompting pages on every model-generation change (new Claude model in Claude
      Code, new Codex model for the gates).
- [ ] **codebase-memory MCP identity** (recorded 2026-10-10, confirmed by Daniel 2026-10-10, this installation only).
      Name(s) codebase-memory-mcp, user scope, command `/Users/daniel/.local/bin/codebase-memory-mcp`; version 0.9.0; sha256 `04ee3048810c19099502adc8bb83039423f02f2553d17677892a7f03b924e01f`; platform darwin x86_64.
      Source: unknown (no release evidence checked).
      Install route: unknown (binary in ~/.local/bin). Updates: unknown. Network reach: unknown.
      Launch env: none. Store: ~/.cache/codebase-memory-mcp.
      Human refresh: `'/Users/daniel/.local/bin/codebase-memory-mcp' cli index_repository --repo-path '/Users/daniel/DEVELOPMENT/LOCALHOST/sfx-bricks-child.local/wp-content/themes/sfx-bricks-child'` — run by a human only.
      Protects against: accidental or instructed agent misuse, on the client paths the canary showed. Not against: deliberate bypass, a manipulated binary, the server's own store changes, other clients.
      A `worker crashed` answer from `index_repository` can be a refusal or a technical failure; it is no evidence that any boundary works.

## Done
- [x] **Private-repo updater: Gate A open Minors (cycle slva0k78f3 pass 3, accepted, not repaired)** — for the plan
      of `docs/superpowers/specs/2026-12-05-private-repo-updater-design.md`: (1) a stale rejection written in the
      accepted D12 window survives later non-blocking failures; show and keep a rejection only while its revision
      matches the stored token's, and test final-read/save/stale-write followed by repeated transient failures;
      (2) the GitHub REST lookup is recorded against current docs, not explicitly API version `2022-11-28`; the
      plan records the version-specific source (or Context7's lack of it plus GitHub's own versioned material).
      Done 2026-12-05 on `feat/private-repo-updater`: (1) `UpdaterStatus::record()` writes the rejection only for
      blocking categories and `UpdaterStatus::blocking_rejection()` returns it only for the current token
      revision (`tests/updater-status-test.php`: `stale_rejection_hidden`,
      `concurrent_transient_writer_cannot_erase_rejection`, `transient_writer_never_deletes_rejection`);
      (2) the plan's "Sources and impact boundary" records GitHub's OpenAPI description
      `api.github.com.2022-11-28.json` at `b92256c` (Context7 serves current docs only); the live check with
      the `2022-11-28` header is Task 7.
- [x] **Markdown: two risk-pass Minors of cycle mdrd5v2n8q** (accepted, not repaired at the cap):
      (1) `inc/Markdown/Response.php` cleanup loop retries a non-removable buffer forever when an
      error handler turns ob_end_clean()'s notice into an exception; (2) `inc/Markdown/Converter.php`
      accepts a void element (e.g. `img.tab-menu`) as a tab menu, so pairing can splice out visible
      output. Planned right after this cycle, before the release.
      Done 2026-11-22: the cleanup loop in `Response::finish()` stops at a non-removable buffer or
      when an attempt does not lower the level, and passes the HTML through (FPM scenario
      `canonical-non-removable-notice`); `Converter::tabs_open()` takes only a wrapper that expects a
      closer as tab menu or content, and `tabs_close()` needs at least one pair, else today's output
      (`tests/markdown-converter-test.php`, three checks).
- [x] **Markdown: header restore before draining callback buffers** (Gate B cycle mdfu4w8k2r, risk
      pass 3, Minor, accepted, not repaired): in `inc/Markdown/Response.php` the fail-closed path restores
      headers before closing buffers a canonical filter left open, and that cleanup sits outside the
      Throwable guard. A leftover buffer whose handler throws or changes the status can still give an
      empty body or a wrong status. Drain first, inside the guard, then restore. Planned for the next round.
      Done 2026-11-22: `Response::finish()` drains the leftover buffers first, each close inside a
      Throwable guard, then restores the headers and status; FPM scenarios
      `canonical-throw-buffer-clean-throw` and `canonical-throw-buffer-status` in
      `tests/markdown-fpm-test.php` give the module-off response.
- [x] **Markdown: llms.txt heading loses a trailing `#` followed by spaces** (Gate B cycle
      mdgb4k7r2x, pass 5, Minor, accepted, not repaired): `Escape::heading_tail`
      (`inc/Markdown/Escape.php`) checks only the last byte, so a site name `Studio # ` or a
      post-type label `Posts # ` renders as `Studio` / `Posts`. Trim trailing whitespace before the
      escape; add rendered tests for both headings in `tests/markdown-llms-txt-test.php`.
      Done 2026-11-22: `Escape::heading_tail` trims trailing spaces and tabs before the escape;
      rendered tests for both headings in `tests/markdown-llms-txt-test.php`, CommonMark check
      `llms_heading_space` in `tests/markdown-commonmark-test.mjs`.
- [x] **Rank Math llms.txt answers past the site-wide password gate** (Gate A cycle mdag7k2p,
      pass 3, found while specifying the Markdown module): Rank Math 1.0.282's
      `maybe_serve_llms_txt()` (`includes/modules/llms/class-llms-txt.php`) checks only its
      `llms_txt` query var, so `/llms.txt?robots=1` and `/llms.txt?feed=rss2` (seen live 2026-11-21) —
      which `PasswordProtected` exempts as robots and feed requests — get Rank Math's index of titles and URLs on a password-protected site. Exists with
      or without the Markdown module. Decide whether the theme's gate should also cover it.
      Done 2026-11-22 (owner decision: gate it): a request for `/llms.txt` (relative to the home
      path, trailing slash included) is never exempted as robots or feed, in `is_active()` and
      `maybe_show_login()`; tests in `tests/password-protected-predicates-test.php` (7b) and
      `tests/password-protected-controller-test.php` (Test E).
- [x] **Markdown module: Gate A pass-5 findings to settle in the plan** (cycle mdag7k2p, closed at
      the cap; spec `docs/superpowers/specs/2026-11-21-markdown-for-agents-design.md` § Markdown
      response): (1) Major — calling `wp_template_enhancement_output_buffer` from the wrapper runs it
      twice on pass-through and skips core's finalization action on commit; (2) Minor — a
      non-removable outer buffer can mix pre-template HTML or a suffix into the Markdown; (3) Minor —
      equal buffer depth does not prove the capture is intact (`ob_flush()`, close and reopen).
      Each needs a decision in the plan and a request-level test.
      Done 2026-11-21: settled as P1–P3 in `docs/superpowers/plans/2026-11-21-markdown-for-agents.md`,
      pinned by `tests/markdown-fpm-test.php` (enhance-*, close-own-buffer, ob-flush, close-and-reopen,
      non-removable-outer scenarios).
- [x] **Schema: settings save reports success when a selection write fails** (Gate B cycle
      sch7b2qx, risk 4, Major, accepted, not repaired): `Selection::save_choice()`
      (`inc/ContactInfos/Schema/Selection.php`) ignores the results of its metadata writes and
      `SettingsPage` then says "Settings saved"; a failed exclusion write leaves the location in
      the public schema. Check each write and report a failure.
      Done 2026-11-21: `save_choice()` checks every write (re-reading where core's `false` means
      unchanged) and the settings page shows an error notice instead of "Settings saved".
- [x] **Schema release check: restore fails if an activated plugin breaks WordPress** (Gate B
      cycle sch7b2qx, risk 4, Major, accepted, not repaired):
      `tests/support/contact-schema-release-check.sh` restores through `ddev wp`, which loads
      the plugins it just activated; a plugin that fatals blocks the restore. Restore with
      `--skip-plugins`/`--skip-themes` (or direct option writes).
      Done 2026-11-21: every snapshot and restore call runs with `--skip-plugins --skip-themes`,
      and the active plugin list is restored as the stored `active_plugins` option.
- [x] **Schema release check: no lock against two parallel runs** (Gate B cycle sch7b2qx,
      risk 4, Minor, accepted, not repaired): two runs can snapshot each other's temporary
      state. Add a site-scoped lock.
      Done 2026-11-21: an atomic `mkdir` lock in the site directory, taken before the snapshot and
      released by the same EXIT trap only by the run that took it.
- [x] **Schema spec: API provenance for `home_url()` and `wp_head`** (Gate A cycle
      k7schm42, spec pass 2, Minor, accepted, not repaired): the approved spec
      `docs/superpowers/specs/2026-11-20-schema-from-contact-infos-design.md` names no lookup for
      these two WordPress APIs. The implementation plan records them; amend the spec's Sources
      note at its next amendment.
      Done 2026-11-20: the implementation plan's Sources note records both lookups.
- [x] **Kit: risk-pass prompt should name `docs/prompt-standards.md`** (Gate B cycle
      k52lvd7n3q, quality 1, Minor): `.agents/skills/gate-b-review/scripts/risk-pass.sh`
      builds its prompt without the prompt-standards citation AGENTS.md asks for when a
      range touches prompt artifacts. The file is the kit 0.52 template unchanged, so fix
      it upstream in the dev-workflow kit and take it with the next refresh.
      Done 2026-11-16: fixed in kit 0.53.0, taken with the 0.53 refresh.
- [x] **Kit: harden the 0.52 review scripts upstream** (Gate B cycle k52lvd7n3q, risk 2;
      all in kit template files taken unchanged, so fix them in the dev-workflow kit):
      `risk-pass.sh` writes its evidence/canonical files through paths the reviewer can
      preplant as symlinks (Major, declined here: needs a hostile reviewer), opens the state
      file before rejecting a FIFO, and promotes a pass without reviewer evidence;
      `check-doc-links.sh` reports `ok` when its grep/sed/awk extraction crashes;
      `run-tests.sh` skips the checkout fingerprint on HUP/INT/TERM.
      Done 2026-11-16: all five fixed in kit 0.53.0, taken with the 0.53 refresh.
- [x] **Tooling note on the review-gates defects is stale after kit 0.48** (Gate B cycle
      k48rfr7q2m, spec 1, Minor): § Tooling revalidation still calls the missing-checkout
      guard open and quotes the old ledger-counting rule; kit 0.48's `CLAUDE.md` §5 has the
      guard and the new rules replace that rule. Append the resolution, keep the history.
      Done 2026-11-12: resolution appended under § Tooling revalidation.
- [x] **Ignore `.context/archive/codex-reviews/` in the tracked `.gitignore`** (Gate B cycle
      k48rfr7q2m, quality 1, Minor): kit 0.48 archives closed cycles there; only this
      machine's `.git/info/exclude` keeps it out of a commit, a fresh clone does not.
      Done 2026-11-12: added to the tracked `.gitignore`.
- [x] **Sicherheits-Check: a backup removed between the targets and observe requests loses
      the leak it showed** (Greptile on PR #59, 2026-10-11). `OutsideChecks::observe()`
      re-derives the issued URLs from disk and drops observations for URLs it did not issue,
      so a SQL dump rotated away mid-run grades Grün although its contents were served. Fix
      needs the issued list sealed into the targets answer and accepted back in observe.
      Done 2026-11-12: targets() seals its plan (run- and check-bound); observe() works from that plan and keeps an issued file that left the disk. Regression test in `tests/site-check-outside-checks-test.php`.
- [x] **Two pre-existing docs disagree with `AGENTS.md`** (Codex Gate B pass 3,
      2026-08-26): `inc/SFXBricksChildTheme.php:12`'s registry docblock still says
      controllers register themselves — `auto_register_features()` does it at
      :335-338 — and `.cursor/rules/feature-registry-structure.mdc:63` lists 10
      modules where there are 14 (missing SmoothScroll, NavMenuQuery,
      PasswordProtected, ThemeSettingsOverview). Both were already wrong before this
      PR; left alone to keep its diff to the workflow scaffolding.
      Done 2026-11-12: docblock corrected; the Cursor rule lists all 18 modules.
- [x] **Add `composer validate --strict` to CI** (from the stale-lock entry, Codex Gate B
      on the workflow-init PR, 2026-08-26). The lock was regenerated when Parsedown was
      dropped (2026-10-20) and `composer validate --strict` now passes locally; the CI
      step is still missing.
      Done 2026-11-12: a step before `composer install` in `.github/workflows/quality.yml`.
- [x] **Purge confirmation says "this site only", but the Redirects list sizes are network-wide**
      (Gate B cycle k4rp2x9mta, quality 1, Minor): on multisite `DataPurge::run()` also resets
      `USER_META_KEYS` for users of the other sites, which `inc/GeneralThemeOptions/AdminPage.php:474`
      does not say. Fixed: those keys are skipped on multisite.
- [x] **Contact Infos: WPML translation never matched** (Gate B, 2026-10-03; closed
      2026-10-21). The WPML lookup is removed rather than aligned (owner decision D7), and
      the Polylang registration, which had never run either, is rebuilt — see
      `docs/superpowers/specs/2026-10-21-contact-infos-polylang-strings-design.md`.
- [x] **Obsolete with the old release scripts** (2026-10-20, Theme PR 1 of the skillset's
      part E): `release.sh`, `release` and `build-theme.sh` were removed for the canonical
      `bin/release.sh` block, so three entries closed without a fix: "release.sh rollback
      leaves the bump commit as HEAD" (Greptile on PR #30), "the release rollback does not
      fire for failures inside its helpers" (Codex Gate B, 2026-08-28) and
      "`./build-theme.sh` is not run in CI" (Codex Gate B, 2026-08-26). The block has no
      destructive rollback, and its `publish` refuses a ZIP whose files differ from
      `SHIPPED` at `HEAD`.
- [x] **A Node test leg now covers the theme's own JavaScript** (raised by Codex
      Gate B on PR #36 in all three passes; done 2026-08-28): `quality.sh` used to
      run `tests/*-test.php` only, so 13 own JS files under `inc/*/assets/`
      (~4,370 lines, excluding the vendored `jquery.mjs.nestedSortable.js`) had no
      regression signal at all — including the bfcache rAF lifecycle fixed in
      v0.22.3, which shipped with `tests/smooth-scroll-bfcache-test.html`, a
      *manual* harness. Step (1) is complete: `quality.sh` resolves and probes
      `$NODE` the way it already did `$PHP`, runs a `tests/*-test.mjs` battery with
      the same empty-glob guard, and CI sets up Node in every PHP leg. Step (2) has
      barely started — see the open follow-up under `## Someday`.
