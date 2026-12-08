# Site check: .htaccess template that cannot lock a site — Story

**Date:** 2026-12-08 · **Size:** story · **Checkpoints:** none
**Risk:** high · **Security:** standard · **Validation:** battery+check+verification

Profile reasons (decided in this session, autonomous run per CLAUDE.md §4): risk `high` — named effect trigger *outage exposure*: the template's text took a live site down; security `standard` — the change touches the request guard of the module's own Loopback fetches (spec rule 6) without changing who may do what; mode derived from max(2, 1) = 2. Checkpoints `none`: risk high but security not high and no irreversible data (intake step 3); the owner's brief also set `none`. Daniel will look at screenshots of the new tab before the merge (brief), which the orchestrator relays.

## 1. Problem statement

Live incident on conrizon.com (Apache, host web01.easy.de), reported by Daniel through the orchestrator on 2026-12-08: he copied everything in Sicherheits-Check → tab ".htaccess template" into the root `.htaccess`. The whole site answered "Forbidden", then 500. The original `.htaccess` brought it back.

- The `sfx-git` block holds only "Require all denied", meant for `.git/.htaccess`. In the root file it denies everything.
- The `sfx-uploads-php` block (`FilesMatch` on PHP names, meant for `wp-content/uploads/.htaccess`) sits on the same page among root blocks; in the root it denies `index.php`.
- `Options -Indexes` (`sfx-indexes`) gives a 500 on hosts whose `AllowOverride` excludes `Options`.
- The check does not reflect what the server already does: from outside, the host already denies PHP in uploads (even missing `.php`/`.phtml`/`.phar` → 403), the uploads listing, `.env`, `.htaccess`, `wp-config.php.bak`, `debug.log` and `xmlrpc.php` (all 403). Still the check says "PHP execution in the uploads folder: check yourself" and the tab offers every block.

## 2. Desired outcome

An admin who copies text from the template tab cannot take a site down by putting it into the wrong `.htaccess`: every block is either harmless in any `.htaccess` or says unmistakably which file it belongs in. The tab offers only blocks the last check found needed, and the uploads row reports a server rule that already blocks PHP instead of "check yourself".

## 3. Acceptance criteria
_IDs are permanent once the story is committed: never renumber or reuse one; a new criterion takes the next number unused here and on the branch it merges into, and a collision stops for a human; a removed one stays, struck through and dated; a narrowed one keeps its ID with a dated note; cite as `<story path> AC-<n>`; full rules: dev-workflow:intake, "Acceptance-criterion IDs"._
- [ ] **AC-1** Every Apache block in the template, placed in the root `.htaccess`, leaves the home page (`index.php`) and ordinary files reachable — except a block whose target is another file, which carries an unmistakable warning naming its file and what happens in the root.
- [ ] **AC-2** The tab groups blocks by target file, with the file shown prominently above each group; no single copy action takes text meant for two different files.
- [ ] **AC-3** A `.git` exposure can be blocked without a block that denies everything when pasted into the root.
- [ ] **AC-4** `Options -Indexes` is offered only when the last saved check did not find directory listing closed, and always with a warning that it can cause a 500 (AllowOverride) and what to do then.
- [ ] **AC-5** A block whose checks were all green in the last saved run is shown as not needed now, its text not in the normal copy flow; without a saved run every block is offered.
- [ ] **AC-6** Without the active uploads test, a server that refuses a never-created `.php` address in the uploads folder (403) while answering a never-created non-PHP address there with 404/410 grades `php_in_uploads` green, labelled as seen without a test file; every other answer stays "check yourself" as before. No PHP file that exists is ever requested by this.
- [ ] **AC-7** A reproduction shows the old template blocking the home page when pasted whole into the root `.htaccess`, and the new one not, on the local DDEV site; screenshots of the new tab are delivered before the merge.

## 4. Affected AGENTS.md invariants
- `## Key invariants` — "3. **All output is escaped at the point of output**, never at assignment."
- `## Key invariants` — "4. **Every NEW user-facing string uses the `sfxtheme` text domain.**"
- `## Don'ts` — "**Don't read HTML in a check with a hand-written regex or DOMDocument.** … grade whatever it cannot read with certainty as Nicht prüfbar."
- `## Don'ts` — "**Don't let a verification harness touch real state outside a guaranteed teardown.**"
- `## Architecture` — "`DataPurge` calls `\SFX\SiteCheck\Purge::run()` directly, because purge must remove the uploads probes even while the module is disabled."

## 5. Open questions
- None.

## 6. Suggested size
story — one module (SiteCheck), one amendment of its approved spec, one PR.
