# Private theme repo with token settings for the updater — Story

**Date:** 2026-12-05 · **Size:** story · **Checkpoints:** merge
**Risk:** high · **Security:** high · **Validation:** battery+check+verification+abuse-path

**Changed 2026-12-06 — changed requirement.** Decided by Daniel, via AskUserQuestion in the orchestrator session (relayed in its dispatch of 2026-12-06): the token is to be stored encrypted "like in all my plugins", before any site gets a token. Baseline: `95df82c` (v0.44.0). Rationale: v0.44.0 stores the token in plain text in the options table; a database dump or backup would expose it.

| Earlier condition | Fate | AC operation |
|---|---|---|
| AC-1 … AC-3, AC-5, AC-7 … AC-11 | kept | none |
| AC-4 "never output in readable form" | kept; the stored form now also encrypted (AC-12) | none |
| AC-6 prefix, purge, no export | kept | none |

- **Added without an earlier condition:** AC-12, AC-13 → per the decision: "Updater-Token verschlüsselt speichern (wie in den Plugins)".
- **Unaccounted:** none.
- **Intervening changes:** v0.44.0 released 2026-12-06 with plain storage → a plain record saved under it is handled by AC-12 (needs re-entry).
- **Scope boundary:** in: how the token is stored and read, and what an administrator sees when it cannot be read; out: key rotation, encrypting other options, a licence model.
- **Open questions:** none.
- **Dependent artifacts:** `docs/superpowers/specs/2026-12-05-private-repo-updater-design.md` → updated in this change.
- **Reviews already run:** Gate A cycle slva0k78f3 and Gate B cycle updr7k2m9q reviewed the plain storage → the changed storage gets its own Gate A (security high) and Gate B, per `.claude/review-gates.md` ("A spec is approved when its Gate A closes … then it changes only by `intake`'s amendment route"; "Gate B … reviews every code diff").

## 1. Problem statement
The theme repository `dsnger/sfx-bricks-child` is public, and every client site gets its updates from its public GitHub releases. Daniel wants to make the repository private ("Repo auf privat") as a first step towards later monetisation, without running installations losing updates. Today a site can only pass a GitHub token through the `SFX_GITHUB_TOKEN` constant in `wp-config.php` (decision of 2026-10-09: "repo public, token only in wp-config"), which needs file access on every site, and it is unverified whether today's download path (`browser_download_url` of the release asset) works at all once the repository is private. If the repository is flipped as things stand, every site stops receiving updates silently.

## 2. Desired outcome
After a bridge release, every site can keep receiving theme updates from the then private code repository `dsnger/sfx-bricks-child`, the same way Daniel's private SFX plugins already do: releases stay in that repository (no separate release repository, no change to `bin/release.sh`), and each site holds a read-only GitHub token that an administrator enters on a settings page in wp-admin instead of in `wp-config.php`. The token is a secret: once stored it is never shown again, only replaced or deleted. A site with a missing or rejected token keeps working and tells its administrator why updates stopped. This is an interim solution; a licence model off GitHub will replace it later and is not part of this story.

## 3. Acceptance criteria
_IDs are permanent once the story is committed: never renumber or reuse one; a new criterion takes the next number unused here and on the branch it merges into, and a collision stops for a human; a removed one stays, struck through and dated; a narrowed one keeps its ID with a dated note; cite as `<story path> AC-<n>`; full rules: dev-workflow:intake, "Acceptance-criterion IDs"._
- [x] **AC-1** A site on today's released version receives the bridge release through the normal WordPress theme update, with and without a `SFX_GITHUB_TOKEN` in `wp-config.php`.
- [x] **AC-2** After updating to the bridge release, all theme settings and modules work unchanged; the only difference is that `SFX_GITHUB_TOKEN` is no longer read (no automatic takeover of its value).
- [x] **AC-3** While the repository is still public, a site on the new version keeps receiving updates without any token.
- [x] **AC-4** An administrator can store, replace and delete the GitHub token on a settings page in wp-admin; after saving, the stored value is never output in readable form, not even partially (page source, form field, notices, REST, export), only the fact that a token is stored.
- [x] **AC-5** Saving or deleting the token is refused without both the required capability and a valid nonce.
- [x] **AC-6** The token's option key carries the module prefix, is removed by the theme's data purge, and is never included in the settings export.
- [x] **AC-7** With a valid read-only token for the private repository, a site detects a newer release and installs it from that private repository, and the site works afterwards.
- [x] **AC-8** With a missing, wrong or expired token, the front end and wp-admin stay fully functional and an administrator sees a notice that the update check was rejected and what to do; no PHP warning or fatal error is logged.
- [x] **AC-9** The token is sent only to GitHub requests for this theme's own repository, never to any other host or download.
- [x] **AC-10** Before the repository is flipped to private, a real run on a test site proves the chain: today's version → bridge release → a later release from the private repository with a token, with the site working afterwards; the evidence is recorded.
- [x] **AC-11** The change carries a checklist of Daniel's manual steps: create a read-only token for the code repository, enter it on every site, verify the update check on each site, then flip the repository to private.
- [ ] **AC-12** The stored token is encrypted with a key specific to the site's security keys; every save by the amended version stores no plain token (a plain record left by v0.44.0 stays until the administrator saves a new token or deletes it; see the spec's D16). A stored record that cannot be decrypted (security keys changed, a plain record saved by v0.44.0, a damaged value) counts as no usable token: nothing is sent to GitHub, the administrator sees that the saved token cannot be read and must be entered again, and no PHP warning is logged.
- [ ] **AC-13** If the server cannot encrypt the token, saving is refused with a clear message and nothing is stored, never a plain-text fallback.

## 4. Affected AGENTS.md invariants
- `## Key invariants` — "2. **Every admin settings write checks a capability AND a nonce.**"
- `## Key invariants` — "3. **All output is escaped at the point of output**, never at assignment."
- `## Key invariants` — "4. **Every NEW user-facing string uses the `sfxtheme` text domain.**"
- `## Key invariants` — "5. **The theme loads its classes without `vendor/`, and a release ships only `SHIPPED`.**"
- `## Key invariants` — "6. **The release version lives in `style.css`, and only `bin/release.sh` changes it.** *Why:* it is what WordPress and the GitHub updater read."
- `## Key invariants` — "7. **Work finishes as a pull request; never merge to `main` directly.**"
- `## Don'ts` — "**Don't write option keys without the module's prefix, and don't stop there.** … A new key must carry the prefix *and* be added to `DataPurge`, or it is never purged. Export is a separate, deliberate decision per key: secrets and site-local data stay out"
- `## Don'ts` — "**Don't add a runtime dependency.**"
- `## Don'ts` — "**Don't bypass the module convention.** A feature registered from `functions.php` instead of a Controller is invisible to the feature registry and to the settings overview."

## 5. Open questions
- Which rights does the token currently placed on the sites have? A classic token with full `repo` scope on client sites would be a real risk and should be revoked once the new token is in place. (Asked of Daniel, unanswered.)
- What is the maximum lifetime of a fine-grained GitHub token? An expiry would stop updates on all sites at once; the rollout needs to know how often the token must be renewed.
- How many sites run the theme, and can Daniel reach every site's settings page to enter the token before the flip?
- Unverified: does the release asset's `browser_download_url` fail for a private repository even with a token? Must be tested against a real private repository before anything is built on it.

## 6. Suggested size
story — one coherent change to the theme updater plus one settings page, with a rollout; fits one spec → plan → PR.
