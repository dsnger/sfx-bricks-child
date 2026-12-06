# Private-repo updater — counterfactual check

Plan [Task 6, Step 1](../plans/2026-12-05-private-repo-updater.md); spec
[Verification](../specs/2026-12-05-private-repo-updater-design.md); story
[AC-11](../stories/2026-12-05-private-repo-updater-story.md).

- Date: 2026-12-05
- Tested: `ec52565dfd827d4255f5c79d6426f7b209c438ca` (`feat/private-repo-updater`, Tasks 1–5), in a detached
  scratch worktree; the real working tree was compared before and after and was unchanged.
- Baseline: the five test files below passed unmodified (exit 0) before any break.
- Result: **11 of 11 breaks FAIL**, each with its named case among the failures. No test gap found, no test changed.
- Teardown: `TEARDOWN: ok` — `git worktree remove --force` and `git worktree prune` ran, the copy is gone
  (`git worktree list` afterwards shows no `cf` entry).

## Breaks

Each break is one literal replacement (exactly one match required) in the copy, then `php <test>` in the copy,
then `git checkout -- .` in the copy. "Result" is the test file's outcome: exit code non-zero **and** a
`FAIL:` line containing the named case.

| # | Break | File: what was changed | Test file: named case | Exit | Result |
|---|---|---|---|---|---|
| B1 | Token echoed in the page | `inc/GitHubThemeUpdater.php` `token_section()`: the Status cell also prints `esc_html(UpdaterToken::get())` | `github-updater-page-test.php`: `page_never_contains_token` ("stored token: no substring of it on the page") | 1 | FAIL |
| B2 | Nonce check skipped | `inc/UpdaterToken.php` `handle_post()`: `\|\| !wp_verify_nonce(` → `\|\| false && !wp_verify_nonce(` | `updater-token-test.php`: `denied_without_nonce` | 1 | FAIL |
| B3 | `http_request_args` filter adds `Authorization` for the CDN host | `inc/GitHubThemeUpdater.php` `download_asset()`: registers a filter adding `Bearer <token>` for `objects.githubusercontent.com` | `github-updater-private-download-test.php`: `download_two_step` ("two-step step 2: no Authorization after filters") | 1 | FAIL |
| B4 | Host check loosened | `inc/GitHubThemeUpdater.php` `is_own_asset_url()`: the anchored regex → `str_contains($url, 'api.github.com')` | `github-updater-private-download-test.php`: `download_untouched_cases` ("untouched: …", all 7) | 1 | FAIL |
| B5 | `redirection` 0 removed on `releases/latest` | `inc/GitHubThemeUpdater.php` `fetch_release()`: the `'redirection' => 0` line deleted | `github-updater-private-download-test.php`: `latest_sends_bearer_no_redirect` ("latest: redirection 0") | 1 | FAIL |
| B6 | Inner `WP_Error` message passed through | `inc/GitHubThemeUpdater.php` `download_asset()`: step-1 transport error returns `$response->get_error_message()` | `github-updater-private-download-test.php`: `reflected_secret_paths` ("reflected: no 8-char secret substring …") | 1 | FAIL |
| B7 | A transient failure writes the rejection | `inc/UpdaterStatus.php` `record()`: rejection written for every category | `updater-status-test.php`: `concurrent_transient_writer_cannot_erase_rejection` | 1 | FAIL |
| B8 | A transient failure deletes a rejection of another revision | `inc/UpdaterStatus.php` `record()`: non-blocking categories `delete_site_option(REJECTION_OPTION)` | `updater-status-test.php`: `transient_writer_never_deletes_rejection` ("transient writer keeps newer rejection") | 1 | FAIL |
| B9 | A query error read as "absent" | `inc/UpdaterToken.php` `revision_fresh()`: `last_error` set → `'none'` instead of `null` | `updater-token-test.php`: `failed_read_back_is_failure` (single and multisite) | 1 | FAIL |
| B10 | `suppress_errors` wrapper removed | `inc/UpdaterToken.php` `guarded()`: `$previous = null;`, the restoring `suppress_errors($previous)` deleted | `updater-token-test.php`: `failed_write_does_not_leak` (single and multisite) | 1 | FAIL |
| B11 | A subsite purge deletes the network token (Task 5) | `inc/DataPurge.php` `deletes_network_updater_token()`: `is_main_site()` dropped | `updater-purge-test.php`: `purge_subsite_keeps_network_records…` ("subsite: the network records stay, even for a super admin") | 1 | FAIL |

Other cases that failed with the same break (recorded by the script, first 8 `FAIL:` lines each): B1 also the
two `SFX_GITHUB_TOKEN` child runs; B2 also `denied_with_foreign_nonce` and the array-nonce case; B3 also "step 1
redirect not followed with the token" and "no http_request_args filter registered"; B4 also the rehearsal-repo
case; B5 also both `latest_redirect_is_failure` cases; B6 also "step 1 WP_Error → updater's own WP_Error"; B7 and
B8 also `rejection_survives_transient_failure` and `stale_rejection_hidden`; B9 also "revision_fresh returns null
on failed query"; B10 also "failed replacement … no leak".

## Script

Run as `bash cf-run.sh` from the session scratchpad; not committed elsewhere, so its full text is here.

```bash
#!/usr/bin/env bash
# Counterfactual check for the private-repo updater (plan Task 6, Step 1).
# Every break is an edit in a detached scratch worktree only; the real tree is never edited.
set -euo pipefail

REPO=/Users/daniel/orca/workspaces/sfx-bricks-child/private-repo-updater
SCRATCH=/private/tmp/claude-501/s/934246888138/scratchpad
CF="$SCRATCH/cf"
RESULTS="$SCRATCH/cf-results.txt"
PATCH="$SCRATCH/cf-patch.php"

[ -d "$REPO/.git" ] || [ -f "$REPO/.git" ] || { echo "FATAL: $REPO is not a git checkout"; exit 1; }
[ ! -e "$CF" ] || { echo "FATAL: $CF already exists; refusing to reuse it"; exit 1; }
REAL_STATUS_BEFORE=$(git -C "$REPO" status --porcelain)

# One teardown, declared before the first fixture.
teardown() {
  local rc=$? status=ok
  if [ -e "$CF" ]; then
    git -C "$REPO" worktree remove --force "$CF" || status="failed (worktree remove)"
  fi
  git -C "$REPO" worktree prune || status="failed (worktree prune)"
  [ ! -e "$CF" ] || status="failed ($CF still present)"
  rm -f "$PATCH"
  echo "TEARDOWN: $status" | tee -a "$RESULTS"
  exit "$rc"
}
trap teardown EXIT

: > "$RESULTS"
git -C "$REPO" worktree add --detach "$CF" HEAD
CF_REAL=$(cd "$CF" && pwd -P) || { echo "FATAL: cannot enter $CF"; exit 1; }
[ "$(git -C "$CF" rev-parse --show-toplevel)" = "$CF_REAL" ] || { echo "FATAL: $CF is not its own worktree root"; exit 1; }
[ "$CF_REAL" != "$(cd "$REPO" && pwd -P)" ] || { echo "FATAL: copy resolves to the real checkout"; exit 1; }
echo "HEAD $(git -C "$CF" rev-parse HEAD)" | tee -a "$RESULTS"

# Literal replacement, each old string must occur exactly once: php cf-patch.php <file> <old> <new> [<old> <new> ...]
cat > "$PATCH" <<'PHP'
<?php
$f = $argv[1];
$s = file_get_contents($f);
for ($i = 2; $i + 1 < $argc; $i += 2) {
    if (substr_count($s, $argv[$i]) !== 1) {
        fwrite(STDERR, "old string not found exactly once in {$f}: {$argv[$i]}\n");
        exit(3);
    }
    $s = str_replace($argv[$i], $argv[$i + 1], $s);
}
file_put_contents($f, $s);
PHP

run_test() { # <test file> → prints output, returns php's exit code
  (cd "$CF_REAL" || exit 99; php "$1" 2>&1)
}

# Baseline: every test file used below passes unmodified.
for t in tests/github-updater-page-test.php tests/updater-token-test.php tests/github-updater-private-download-test.php \
         tests/updater-status-test.php tests/updater-purge-test.php; do
  set +e; run_test "$t" > /dev/null; code=$?; set -e
  echo "baseline $t exit=$code" | tee -a "$RESULTS"
  [ "$code" -eq 0 ] || { echo "FATAL: baseline red"; exit 1; }
done

brk() { # <id> <test> <expected FAIL pattern> <file> <old> <new> [<old> <new> ...]
  local id=$1 test=$2 pat=$3 file=$4
  shift 4
  php "$PATCH" "$CF_REAL/$file" "$@"
  if git -C "$CF_REAL" diff --quiet; then echo "FATAL: break $id changed nothing"; exit 1; fi
  local out code res
  set +e; out=$(run_test "$test"); code=$?; set -e
  if [ "$code" -ne 0 ] && grep -qF "FAIL: " <<<"$out" && grep "FAIL: " <<<"$out" | grep -qF "$pat"; then res=FAIL; else res=PASS; fi
  printf '%s | %s | exit=%s | %s | named case: %s\n' "$id" "$test" "$code" "$res" "$pat" | tee -a "$RESULTS"
  grep "FAIL: " <<<"$out" | sed 's/^/    /' | head -8 | tee -a "$RESULTS" || true
  git -C "$CF_REAL" checkout -- .
  git -C "$CF_REAL" diff --quiet || { echo "FATAL: reset of copy failed"; exit 1; }
}

U=inc/GitHubThemeUpdater.php

brk B1-token-echoed tests/github-updater-page-test.php 'stored token: no substring of it on the page' "$U" \
  "esc_html__('No token saved.', 'sfxtheme')) . '</td></tr>';" \
  "esc_html__('No token saved.', 'sfxtheme')) . esc_html(UpdaterToken::get()) . '</td></tr>';"

brk B2-nonce-skipped tests/updater-token-test.php 'denied_without_nonce' inc/UpdaterToken.php \
  '|| !wp_verify_nonce(' '|| false && !wp_verify_nonce('

brk B3-cdn-auth-filter tests/github-updater-private-download-test.php 'two-step step 2: no Authorization after filters' "$U" \
  "    \$this->debug_log('Downloading release asset: ' . \$package);" \
  "    \$this->debug_log('Downloading release asset: ' . \$package);
    add_filter('http_request_args', static function (\$r, \$url) use (\$token) { if (parse_url(\$url, PHP_URL_HOST) === 'objects.githubusercontent.com') { \$r['headers']['Authorization'] = 'Bearer ' . \$token; } return \$r; }, 10, 2);"

brk B4-host-check-loose tests/github-updater-private-download-test.php 'untouched: ' "$U" \
  "return preg_match('#^https://api\.github\.com/repos/' . \$repo . '/releases/assets/\d+\$#iD', \$url) === 1;" \
  "return str_contains(\$url, 'api.github.com');"

brk B5-latest-redirection tests/github-updater-private-download-test.php 'latest: redirection 0' "$U" \
  "      'redirection' => 0, // a 3xx is a failure; never follow it with the token
" ""

brk B6-inner-wp-error tests/github-updater-private-download-test.php 'reflected: no 8-char secret substring' "$U" \
  "new \\WP_Error('sfx_updater_download_transport', __('GitHub could not be reached for the theme update.', 'sfxtheme'));" \
  "new \\WP_Error('sfx_updater_download_transport', \$response->get_error_message());"

BLOCK="        if (in_array(\$category, self::BLOCKING, true)) {
            update_site_option(self::REJECTION_OPTION, \$entry);
        }"

brk B7-transient-writes-rejection tests/updater-status-test.php 'concurrent transient writer: rejection intact' inc/UpdaterStatus.php \
  "$BLOCK" "        update_site_option(self::REJECTION_OPTION, \$entry);"

brk B8-transient-deletes-rejection tests/updater-status-test.php 'transient writer keeps newer rejection' inc/UpdaterStatus.php \
  "$BLOCK" "$BLOCK else {
            delete_site_option(self::REJECTION_OPTION);
        }"

brk B9-query-error-as-absent tests/updater-token-test.php 'failed_read_back_is_failure' inc/UpdaterToken.php \
  "        if (\$wpdb->last_error !== '') {
            return null;
        }" \
  "        if (\$wpdb->last_error !== '') {
            return 'none';
        }"

brk B10-suppress-removed tests/updater-token-test.php 'failed_write_does_not_leak' inc/UpdaterToken.php \
  "\$previous = \$wpdb->suppress_errors(true);" "\$previous = null;" \
  "            \$wpdb->suppress_errors(\$previous);
" ""

brk B11-subsite-purges-token tests/updater-purge-test.php 'subsite: the network records stay' inc/DataPurge.php \
  "return is_multisite() && is_main_site() && current_user_can('manage_network_options');" \
  "return is_multisite() && current_user_can('manage_network_options');"

[ "$(git -C "$REPO" status --porcelain)" = "$REAL_STATUS_BEFORE" ] || { echo "FATAL: real tree changed"; exit 1; }
echo "real tree unchanged" | tee -a "$RESULTS"
```

## Build record

As of `f5d9a5f` (merge base with `main`) + story 2026-12-05-private-repo-updater, unit 1 (Tasks 1–6), per
[`.claude/living-docs.md`](../../../.claude/living-docs.md) § In every change.

- `README.md | changed` — "GitHub updater authentication": the `wp-config.php` / classic-token instructions replaced by the token form (fine-grained, this repository only, Contents: Read-only; multisite: main site, super admin); states `SFX_GITHUB_TOKEN` is no longer read. Rest of README checked: no other updater statement.
- `CHANGELOG.md | changed` — `## [Unreleased]`: Changed entries (token form, `SFX_GITHUB_TOKEN` no longer read, credential-safe failure records and rejection notice, multisite purge rule) and the compact rollout checklist (spec § Rollout checklist, AC-11).
- `todos.md | changed` — `## Now` story row (unit 1 built; unit 2 = live rehearsal, Gate B, PR pending); "Private-repo updater: Gate A open Minors" ticked with where items 1 and 2 landed.
- `AGENTS.md | checked, unchanged` — Documentation map agrees with where documents live (the new `docs/superpowers/evidence/` sits under "Specs, plans and handovers — `docs/superpowers/`"); no sentence mentions `SFX_GITHUB_TOKEN`, `wp-config.php` tokens or the updater's storage, so none became false. The updater is no module; `UpdaterStatus`/`UpdaterToken` are root-level classes, covered by "a few theme-wide classes (e.g. `inc/DataPurge.php`)". Invariant 2's `manage_options` "default gate" stays true; the updater uses `manage_network_options` on multisite (spec D9).
- `CLAUDE.md | checked, unchanged` — its sentences about where things live (`AGENTS.md`, `.claude/review-gates.md`, `.claude/living-docs.md`, `todos.md`) agree with the Documentation map.
- `PRODUCT.md | checked, unchanged` — describes modules and users; nothing about updates or tokens.
- `DESIGN.md | checked, unchanged` — no updater page rules; the page follows plain wp-admin notices and form tables.
- `docs/TECH-STACK.md | absent` — home marked `not yet written`.
- `docs/features/ (updater) | absent` — home marked `not yet written`; the updater's behaviour lives in the spec until a feature doc is written.
- `docs/superpowers/stories/2026-12-05-private-repo-updater-story.md | checked, unchanged` — AC-11 is met by the CHANGELOG checklist; AC ticks wait for unit 2.
- `docs/superpowers/specs/2026-12-05-private-repo-updater-design.md | checked, unchanged` — Rollout checklist and Verification match what was built and tested; nothing to amend.
- `docs/superpowers/plans/2026-12-05-private-repo-updater.md | checked, unchanged` — Task 6 done as written; the counterfactual named-case mapping is recorded above.
- `docs/superpowers/evidence/2026-12-05-private-repo-updater-counterfactual.md | changed` — new, this file.
- `docs/pr-review-bots.md`, `docs/prompt-standards.md`, `docs/hardening-log.md`, `docs/hardening-taxonomy.md`, `docs/custom-dashboard/`, `docs/image-optimizer/`, `.claude/review-gates.md | checked, unchanged` — none describes the updater or the token.
- Link check: `sh scripts/check-doc-links.sh` → `doc links: ok`, exit 0; `./quality.sh` → `QUALITY: PASS` (85 PHP, 7 JS tests), exit 0, 165 s, on the working tree of this change before commit.
- `size alarm: README.md 15111`
- `size alarm: CHANGELOG.md 121369`
- `size alarm: todos.md 26810`
- `size alarm: AGENTS.md 16182`
- `size alarm: CLAUDE.md 19600`
- `size alarm: docs/superpowers/evidence/2026-12-05-private-repo-updater-counterfactual.md 15248` (the inline script is most of it)
- Effort, Task 6 (counterfactual + upkeep of README, CHANGELOG, todos, this file): start `2026-12-05T16:53:28+0100`, end `2026-12-05T17:00:19+0100` (`date` stamps taken at task start and after the quality run); tokens `unknown` (the harness reports none to the agent).
