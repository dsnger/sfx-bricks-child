# Security headers with page cache — Story

**Date:** 2026-12-08 · **Size:** story · **Checkpoints:** merge
**Risk:** high · **Security:** high · **Validation:** battery+check+verification+abuse-path

**Changed 2026-12-08 — changed requirement.** Decided by Daniel (16:21, relayed by the orchestrator, msg_7d3b5d6a2db4: "Die .htaccess wird nie überschrieben, nur sinnvoll ergänzt – wie Cache-Plugins es tun … Beim Ausschalten wird nur der eigene Block entfernt.") and by the orchestrator (decision A on the block's scope, decided by Daniel and relayed in msg_e0900645ecaa: "Block gilt nur für nicht-PHP-Antworten (Cache-Dateien und statische Dateien); PHP-Seiten behalten ihre PHP-Kopfzeilen; Lücke „via php“ wird von der Prüfung rot mit Ursache und Abhilfe gemeldet."). Baseline: `818fe82`. Gate A pass 1 (cycle shpc7k2m) showed that a block applying to PHP responses needs exceptions Apache cannot make reliably (builder, admin, REST, duplicates); the block now applies only to responses Apache serves from a file.

| Earlier condition | Fate | AC operation |
|---|---|---|
| AC-1 "a page served from the cache … answer with every security header" | kept for pages the cache serves as a file; a cache answering from PHP before the theme stays uncovered and is reported red with cause and remedy (AC-9) | narrowed |
| AC-4 "the previous file is restored at once" | kept as: the theme's previous block is restored, the rest of the file is never rewritten | reworded |
| AC-2, AC-3, AC-5 … AC-13 | kept | none |

- **Added without an earlier condition:** AC-14: "Only the theme's own marked block in the `.htaccess` is created, replaced or removed; every other byte stays identical, also when switching off" → per the decision: "nur der eigene markierte Block … wird angelegt/ersetzt/entfernt, alle anderen Zeilen bleiben byte-gleich. Bitte als Akzeptanzkriterium aufnehmen und testen".
- **Unaccounted:** none.
- **Intervening changes:** none.
- **Scope boundary:** in: file-served responses on Apache/LiteSpeed, the check, the snippets; out: headers on PHP responses from the server, caches answering from PHP before the theme, multisite writes.
- **Open questions:** none.
- **Dependent artifacts:** docs/superpowers/specs/2026-12-08-security-headers-with-page-cache-design.md → updated in this change.
- **Reviews already run:** Gate A spec cycle shpc7k2m pass 1 → its findings are dispositioned against the amended spec in pass 2, per `.claude/review-gates.md` (passes continue on the artifact as left).

**Changed 2026-12-08 (second) — gap found.** Decided by the orchestrator, msg_a2f8ca9b85d6 (answer to the AC-4/AC-6 question raised by Gate A spec cycle shpc7k2m): "1) Ja (Ausschalten entfernt immer, danach Prüfung falls möglich, Rücknahme wenn die Seite bricht; Anlegen/Ändern bleibt streng). 2) Ja, mit: Hinweis „Server-Kopfzeilen veraltet“ nur für Nutzer mit der Modul-Berechtigung, mit Link zur Modulseite und genanntem Grund (schreibgeschützt / nicht prüfbar / Wert nicht schreibbar); Wiederholung alle 5 Min bei Admin-Aufrufen + täglich per Cron, ohne Spam ins Log." Baseline: `f455420`.

| Earlier condition | Fate | AC operation |
|---|---|---|
| AC-4 "When the check cannot be made, nothing is written" | kept for creating and changing the block; removal always runs and is checked when possible, the old block returns if the site breaks | reworded |
| AC-6 "cached pages and static files never keep an older value than PHP-generated pages" | kept for every successful sync; a failed sync is shown as "Server headers outdated" with reason and link to users with the module's permission, and retried every 5 minutes in admin and daily by cron, without repeated log entries | reworded |
| Desired outcome "every response … carries the module's configured security headers" | kept as narrowed by the first change record: file-served responses through the server, PHP responses through PHP, the "via php" path reported red | none |
| every other condition | kept | none |

- **Added without an earlier condition:** none.
- **Unaccounted:** none.
- **Intervening changes:** the first change record of 2026-12-08 (above).
- **Scope boundary:** unchanged from the first change record.
- **Open questions:** none.
- **Dependent artifacts:** docs/superpowers/specs/2026-12-08-security-headers-with-page-cache-design.md → updated in this change.
- **Reviews already run:** Gate A spec cycle shpc7k2m pass 1 (counted) and an uncounted pass-2 attempt → the counted pass 2 reviews the spec as amended, per `.claude/review-gates.md`.

**Changed 2026-12-08 (third) — gap found.** Decided by the orchestrator, msg_78d290abe1b4 (question raised by Gate A spec cycle shpc7k2m pass 3): "Ja. Zusage für Apache 2.4; auf LiteSpeed derselbe Block mit Prüfung danach (Seite 200 sonst Rücknahme, Kopfzeilen da → grün, sonst rot mit Hinweis „LiteSpeed: nicht zugesagt, Hoster fragen“)." Baseline: `61aac74`.

| Earlier condition | Fate | AC operation |
|---|---|---|
| Desired outcome "On Apache and LiteSpeed sites … every response carries the module's configured security headers" | kept as a promise for Apache 2.4; on LiteSpeed the same block is written and checked, without a promise, and missing headers are shown red with "ask your host" | none |
| every other condition | kept | none |

- **Added without an earlier condition:** none.
- **Unaccounted:** none.
- **Intervening changes:** the second change record of 2026-12-08 (above).
- **Scope boundary:** in: Apache 2.4 as the promised server; out: a LiteSpeed promise.
- **Open questions:** none.
- **Dependent artifacts:** docs/superpowers/specs/2026-12-08-security-headers-with-page-cache-design.md → updated in this change.
- **Reviews already run:** Gate A spec cycle shpc7k2m passes 1–3 → pass 4 reviews the spec as amended, per `.claude/review-gates.md`.

**Changed 2026-12-08 (fourth) — gap found.** Decided by the orchestrator, msg_9ad801415f33, after the real run (Daniel asked for a break-safe solution): "Wenn die Rücknahme wegen eines Serverfehlers durch unseren eigenen Block nötig war: Zustand „angehalten – Server verträgt die Zeilen nicht“, keine automatische Wiederholung mehr (weder Admin-Takt noch Cron), roter Hinweis mit Grund und einem Knopf „Erneut versuchen“; erst eine Einstellungsänderung oder dieser Knopf versucht es wieder. Automatische Wiederholung bleibt nur für Fälle ohne Ausfall (schreibgeschützt, nicht prüfbar)." and, for the Site Check: "zu einem Befund zusammenfassen … die bestehenden 6 Einzelbefunde nicht zusätzlich für dieselbe Ursache wiederholen". Baseline: `557d0d5`. The real run showed that the retry rule of the second change record makes a block the server rejects answer 500 to visitors for about a second at every retry, without end.

| Earlier condition | Fate | AC operation |
|---|---|---|
| AC-6 "retried every 5 minutes in admin and daily by cron" (second change record) | kept for failures without an outage (read-only, not checkable, busy, refused value); dropped — per the decision ("keine automatische Wiederholung mehr") — after a rollback because the site failed | narrowed |
| AC-5 "the theme notices … restores it under the same safety check as AC-4" | kept, except while paused after a write the site failed on — dropped there per the decision ("keine automatische Wiederholung mehr") | narrowed |
| AC-9 "mark missing or wrong headers red" | kept; the Site Check says it in one delivery finding, and the browser part's "missing" for a header the delivery part found missing for the same reason is not repeated | none |
| every other condition | kept | none |

- **Added without an earlier condition:** AC-15: "After the theme took its block back because the site failed, it makes no further automatic attempt; a red notice names the reason and offers Try again, and only that button or a settings change tries again" → per the decision: "keine automatische Wiederholung mehr (weder Admin-Takt noch Cron), roter Hinweis mit Grund und einem Knopf „Erneut versuchen“; erst eine Einstellungsänderung oder dieser Knopf versucht es wieder … Test dazu."
- **Unaccounted:** none.
- **Intervening changes:** the third change record of 2026-12-08; the build (Units 1–3) and the real run, `docs/superpowers/evidence/2026-12-08-security-headers-with-page-cache-real-run.md`.
- **Scope boundary:** in: pausing after a rollback, the Try again action, the Site Check's single delivery finding; out: any change to when the theme writes otherwise.
- **Open questions:** none.
- **Dependent artifacts:** docs/superpowers/specs/2026-12-08-security-headers-with-page-cache-design.md → updated in this change; docs/superpowers/plans/2026-12-08-security-headers-with-page-cache.md → open — permitted by CLAUDE.md §4 "Local choices" (the plan's tasks are done; the change is built and reviewed in this unit's Gate B).
- **Reviews already run:** spec Gate A cycle shpc7k2m (closed) and plan Gate A cycle plhc4m7q (closed) reviewed the earlier retry rule → the amended spec gets its own Gate A cycle amhc5p8r, since `.claude/review-gates.md` runs Gate A on a spec at risk `high` (orchestrator, msg_86225c9f84e3: run it if the rules ask for it); one extra pass at the cap authorised (orchestrator, msg_a537bdc8f78f); at the cap again, closed with the pass-3 repairs left to the unit's Gate B cycle, which reviews the code including its risk pass (orchestrator, msg_2fe7e95b25f8).

**Changed 2026-12-09 — gap found.** Decided by the orchestrator after Daniel's complaint 2026-12-09 ("geht gar nicht", relayed in the task brief of the worker session on `dsnger/sitecheck-header-red`): "Rot im Auslieferungs-Teil nur, wenn einer der sechs schützenden Header (dieselben, die der Browser-Teil bewertet; framing = X-Frame-Options ODER CSP frame-ancestors) auf gecachter Seite oder Datei fehlt, abweicht oder doppelt kommt. Fehlen nur nicht schützende Header (die acht oben): höchstens Info, mit einem Satz, warum das unkritisch ist. Kein Rot, kein Gelb." and "Gleiche Regel im Status-Panel der Security-Header-Seite". Baseline: `93bca84`. On conrizon.com (theme 0.45.0) a hand-kept `.htaccess` sends exactly the six protective headers once everywhere; the Site Check still showed red because eight module headers with neutral values (COEP/COOP and their report-only forms, CORP, Access-Control-Allow-Methods/-Headers, X-Permitted-Cross-Domain-Policies) were missing compared with the uncached PHP answer.

| Earlier condition | Fate | AC operation |
|---|---|---|
| AC-9 "mark missing or wrong headers red" | kept for the six protective headers (Strict-Transport-Security, Content-Security-Policy, X-Frame-Options — not when the same answer carries one Content-Security-Policy whose frame-ancestors is exactly 'none' or 'self' —, X-Content-Type-Options, Referrer-Policy, Permissions-Policy) missing, differing or sent twice; dropped — "Fehlen nur nicht schützende Header …: höchstens Info … Kein Rot, kein Gelb." — for every other module header and for a header sent although the uncached answer (or the settings) do not send it, which then shows as a hint with one sentence saying these are compared for delivery, not judged (Gate A: a blanket "harmless" cannot be said truthfully for every value) | narrowed |
| AC-1 "is reported red with cause and remedy" (first change record) | kept for the six protective headers; dropped — per the same passage — for the others | none |
| every other condition | kept | none |

- **Added without an earlier condition:** none.
- **Unaccounted:** none.
- **Intervening changes:** releases v0.45.0 (PR #134, #135) since the fourth change record; this record's baseline is after them.
- **Scope boundary:** in: which delivery results are red in the Site Check and in the Security Header page's check table and texts; out: the browser part's grading, what is measured and how, the block itself.
- **Open questions:** none.
- **Dependent artifacts:** docs/superpowers/specs/2026-12-08-security-headers-with-page-cache-design.md → updated in this change; docs/superpowers/plans/2026-12-08-security-headers-with-page-cache.md → open — permitted by CLAUDE.md §4 "Local choices" (its tasks are done; this narrowing is built and reviewed in its own Gate B cycle).
- **Reviews already run:** spec Gate A cycles shpc7k2m and amhc5p8r (closed) reviewed the earlier red rule → the amended spec gets its own Gate A cycle, since `.claude/review-gates.md` runs Gate A on a spec at risk `high`; closed as cycle am9red4k (passes 1–2, every pass-1 finding fixed, pass 2 clean).

**Changed 2026-12-09 (second) — changed requirement.** Decided by the orchestrator after Daniel's instruction "Es muss so gut wie möglich aussehen" (msg_d9244c205cde, 2026-12-09): "Kommen alle sechs schützenden Header an (Browser-Teil grün, Auslieferung ohne Rot), ist der Punkt GRÜN, nicht Info … Bei grünem Ergebnis: eine kurze Zeile … Header-Namen der neutralen nur in einem aufklappbaren Detail oder gar nicht … Status-Panel: ‚nicht geprüft: kein Cache beobachtet …‘ einmal als Satz über der Tabelle, in der Spalte nur ‚nicht geprüft‘. Neutrale Header-Zeilen mit ‚fehlt‘ grau/gedämpft und mit Kennzeichnung ‚neutral‘". Baseline: `38506c8`.

| Earlier condition | Fate | AC operation |
|---|---|---|
| AC-9 as narrowed by the fifth change record: other deviations "a hint with one sentence" | kept as not red; the hint dropped — per the decision ("ist der Punkt GRÜN, nicht Info"): without a red result the delivery finding is Grün, in one short line naming the protective headers' state per column and the number of other module headers that differ, without their names and without calling the difference harmless (Gate A gr4look7: it is compared, not judged) | narrowed |
| Spec "The check": "cache not observed with the reason, not green" | dropped for the grade — per the decision (a page column not checked because no cache was seen, with no red result, leaves the finding Grün); kept as a stated reason in the line | none |
| Site Check guidance "fill each header … copy this start" shown whenever the check is not Grün | narrowed — per the decision ("dürfen bei grünem Ergebnis nicht zum Nachrüsten auffordern … Nur zeigen, was noch fehlt"): replaced by one sentence in the Hinweis state and when only the delivery part is red (spec "Guidance in mixed states") | none |
| Security Header page: one reason per cell | kept as content; a reason shared by every unmeasured cell of a column is said once above the table, the cells say "not checked"; a deviation that is not red is shown muted and marked "neutral" — per the decision | none |
| every other condition | kept | none |

- **Added without an earlier condition:** none.
- **Unaccounted:** none.
- **Intervening changes:** the fifth change record (this branch).
- **Scope boundary:** in: the grade and wording of the delivery finding without a red result, the Security Header table's layout; out: what is red, what is measured.
- **Open questions:** none.
- **Dependent artifacts:** docs/superpowers/specs/2026-12-08-security-headers-with-page-cache-design.md → updated in this change.
- **Reviews already run:** Gate A cycle am9red4k reviewed the hint rule → this record gets its own Gate A cycle (spec at risk `high`); closed as cycle gr4look7 (passes 1–2; pass 2's MINOR fixed in the spec and reviewed in Gate B gblook5r).

## 1. Problem statement

The Security Header module sends its headers only from PHP. On conrizon.com (Apache, WP Fastest
Cache) a cached page such as `/de/` answers without Content-Security-Policy, X-Frame-Options,
X-Content-Type-Options, Referrer-Policy and Permissions-Policy, while the uncached `/de/kontakt/`
carries all of them; Screaming Frog listed 71 URLs, plus images, CSS and PDFs that never reach PHP.
Daniel: "Wir brauchen eine bulletproof Lösung. Das kann nicht sein, dass wir bei Seiten-Cache die
Sicherheitskopfzeilen nicht liefern … wir haben ja im Regelfall immer Seiten-Cache."

Which caches lose the headers depends on how they serve a page (orchestrator, 2026-12-08): server
and host caches (Varnish, nginx FastCGI cache, LiteSpeed) store the whole response with its
headers; caches that serve a static file through rewrite rules (WP Fastest Cache, WP Rocket, W3TC
Disk Enhanced) lose them. Reproduced on 2026-12-08 on a throwaway Apache site with WP Fastest
Cache: the cached `/sample-page/` and a static CSS file answer with none of the module's headers,
and WP Fastest Cache's own PHP fallback ("via php"), which runs before the theme loads, also
serves the cached page without them. Today nothing tells the site owner.

## 2. Desired outcome

On Apache 2.4 sites (LiteSpeed: same behaviour, measured but not promised, see the third change
record), once the site owner has switched this on, every response carries
the module's configured security headers exactly once: PHP-generated pages through PHP as today,
pages a cache plugin serves as files and all plain files through the server (narrowed 2026-12-08,
see the first change record). A cache that answers from PHP before the theme cannot be covered by
the theme; the check reports it red with cause and remedy. The theme keeps this true by itself when a cache plugin rewrites the
`.htaccess` (except while paused after a write the site failed on, until the owner presses Try
again or changes a setting — fourth change record, AC-15), never leaves the site broken after changing that file, and shows the real state:
the module page and the Site Check fetch a cached page and a static file and say in red when
headers are missing, naming the cache plugin found. Where the theme cannot write server
configuration (nginx, unknown server), the owner gets a ready-made snippet and a clear message
instead.

## 3. Acceptance criteria
_IDs are permanent once the story is committed: never renumber or reuse one; a new criterion takes the next number unused here and on the branch it merges into, and a collision stops for a human; a removed one stays, struck through and dated; a narrowed one keeps its ID with a dated note; cite as `<story path> AC-<n>`; full rules: dev-workflow:intake, "Acceptance-criterion IDs"._
- [ ] **AC-1** On an Apache site with WP Fastest Cache and the new switch on, a page served from the cache and a static file (CSS, image, PDF) answer with every security header the module has enabled, with the values its settings define. (narrowed 2026-12-08: pages the cache serves as a file; a cache answering from PHP before the theme is reported red with cause and remedy, not covered)
- [ ] **AC-2** No response carries one of the module's headers twice — PHP-generated pages, cached pages, static files, redirects and 404s alike — under PHP-FPM and under mod_php.
- [ ] **AC-3** The switch is a separate setting on the Security Header page and is off by default (Daniel's decision, 2026-12-08); while it is off the theme never writes the `.htaccess`, and turning it off removes what the theme wrote.
- [ ] **AC-4** After every write to the `.htaccess`, the site is checked from outside; if the site no longer answers as it did before the write, the theme's previous block is restored at once (reworded 2026-12-08: never the whole file) and the admin sees why. When the check cannot be made, nothing is written and the admin sees why. (reworded 2026-12-08, second record: removing the block always runs and is checked when possible)
- [ ] **AC-5** When a cache plugin or anything else removes or alters the theme's part of the `.htaccess`, the theme notices without the admin having to do anything, restores it under the same safety check as AC-4, and reports what happened. (narrowed 2026-12-08, fourth record: not while paused after a failed write, AC-15)
- [ ] **AC-6** A change to a Security Header setting reaches the server-level headers, so cached pages and static files never keep an older value than PHP-generated pages. (reworded 2026-12-08, second record: when a sync fails, users with the module's permission see "Server headers outdated" with the reason and a link, and it is retried every 5 minutes in admin and daily by cron) (narrowed 2026-12-08, fourth record: no automatic retry while paused after a write the site failed on, AC-15)
- [ ] **AC-7** No setting value can add server directives to the `.htaccess` or break it: a value that cannot be written safely is not written, and the admin is told which setting to fix.
- [ ] **AC-8** On nginx or an unknown server the theme writes nothing; the Security Header page shows a ready configuration snippet with the current values and says where it goes.
- [ ] **AC-9** The Security Header page and the Site Check fetch a cached page and a static file from outside and mark missing or wrong headers red, naming the page cache found, and with the switch off they point to it. (narrowed 2026-12-09: red only for the six protective headers missing, differing or sent twice — X-Frame-Options not when a Content-Security-Policy with frame-ancestors 'none' or 'self' arrives —; other deviations are a hint, see the fifth change record; narrowed again 2026-12-09: without a red result the finding is Grün in one short line, see the sixth change record)
- [ ] **AC-10** The Bricks builder keeps working for users allowed to use it: they get no Content-Security-Policy, as today.
- [ ] **AC-11** An existing hand-written header block in the `.htaccess` (as now on conrizon.com) is not touched, and the Security Header page warns that it sets the same headers.
- [ ] **AC-12** Deactivating the module or purging the theme's data removes the theme's part of the `.htaccess`.
- [ ] **AC-13** Real run on an Apache site with WP Fastest Cache: before the change a cached page and a static file lack the headers; after it they carry them, with screenshots of the settings UI.
- [ ] **AC-14** Only the theme's own marked block in the `.htaccess` is created, replaced or removed; every other byte of the file stays identical, also when the switch is turned off (Daniel, 2026-12-08), tested on a file with WordPress and WP Fastest Cache blocks and hand-written lines.
- [ ] **AC-15** After the theme took its block back because the site failed, it makes no further automatic attempt; a red notice names the reason and offers Try again, and only that button or a settings change tries again (added 2026-12-08, fourth change record).

## 4. Affected AGENTS.md invariants
- `## Key invariants` — "**Every admin settings write checks a capability AND a nonce.**"
- `## Key invariants` — "**All output is escaped at the point of output**, never at assignment."
- `## Key invariants` — "**Every NEW user-facing string uses the `sfxtheme` text domain.**"
- `## Key invariants` — "**The theme loads its classes without `vendor/`, and a release ships only `SHIPPED`.**"
- `## Don'ts` — "**Don't write option keys without the module's prefix, and don't stop there.** Purge (`inc/DataPurge.php`) and export (`inc/ImportExport/`) both work from explicit ownership lists"
- `## Don'ts` — "**Don't add a runtime dependency.**"
- `## Don'ts` — "**Don't edit the Bricks parent theme or `wp-includes/`.**"
- `## Architecture` — "`ThemeSettingsOverview` → WPOptimizer and SecurityHeader — the latter by mirroring its option names and defaults in `SecurityHeaderStatusResolver`, so a SecurityHeader contract change silently makes the overview lie"
- `## Architecture` — "Anything beyond those is new coupling — don't add it." (Site Check reading Security Header state would be a new edge.)

## 5. Open questions
- None. (Profile, checkpoints and the default-off switch were answered by the orchestrator on 2026-12-08, the switch decided by Daniel.)

## 6. Suggested size
story — one feature of one module plus its check; one spec, one plan, one pull request.
