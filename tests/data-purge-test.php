<?php

declare(strict_types=1);

require __DIR__ . '/support/data-purge-stubs.php';
require dirname(__DIR__) . '/inc/DataPurge.php';

use SFX\DataPurge;

// -------------- Case 1: nothing outside the theme's namespace may be listed
//
// A NECESSARY condition, not a sufficient one. The prefix does not prove
// ownership — plugins on this estate use `sfx_` too, which is exactly why the
// purge works from a list. What this case rules out is the opposite mistake:
// the old list in uninstall.php named `thumbnail_size_w`, a WordPress CORE
// option, right beside a comment claiming core options were excluded. It never
// mattered while the file could not run. The button can, so the rule is
// enforced rather than trusted. Whether a listed `sfx_` option really belongs
// to the theme is a judgement this test cannot make; Case 2 covers the
// declared ones, and the class docblock owns the rest.

$names = DataPurge::option_names();

assert_true($names !== [], 'Case 1a: the purge names at least one option');

foreach ($names as $name) {
    assert_true(
        strpos($name, 'sfx_') === 0 || in_array($name, DataPurge::LEGACY_OPTION_NAMES, true),
        "Case 1b: '{$name}' is either sfx_-prefixed or a declared legacy key — no foreign option may be deleted"
    );
}

assert_same(
    false,
    in_array('thumbnail_size_w', $names, true),
    'Case 1c: thumbnail_size_w is a WordPress core option and must never be purged'
);

// ---------------- Case 2: a module's own option must be on the purge list
//
// The drift guard. uninstall.php's list was written once and never revisited,
// so module after module shipped an option it never named. This walks every
// module for an `OPTION_NAME` constant — the way a module declares what it
// stores — and fails when one is missing from the purge.
//
// It cannot see options written as bare literals, which is why the class
// docblock still asks for the list to be maintained by hand. It catches the
// common case, and a red test is a better reminder than a comment nobody
// reads.

$declared = [];

$module_files = array_merge(
    glob(dirname(__DIR__) . '/inc/*.php') ?: [],
    glob(dirname(__DIR__) . '/inc/*/*.php') ?: []
);

foreach ($module_files as $file) {
    $source = (string) file_get_contents($file);

    if (preg_match_all('/OPTION_NAME\s*=\s*[\'"]([a-z0-9_]+)[\'"]/i', $source, $matches) === 0) {
        continue;
    }

    foreach ($matches[1] as $option) {
        $declared[$option] = str_replace(dirname(__DIR__) . '/', '', $file);
    }
}

assert_true($declared !== [], 'Case 2a: the scan found at least one declared OPTION_NAME');

foreach ($declared as $option => $where) {
    assert_true(
        in_array($option, $names, true),
        "Case 2b: {$where} declares '{$option}' but the purge does not name it — add it to DataPurge::OPTION_NAMES"
    );
}

// ------------------------- Case 3: run() deletes ours and only ours
//
// The foreign options here are real: sfx_animation_options belongs to the
// SFX Animations plugin, which shares the prefix. sfx_mailcatch has no owner
// anywhere in the theme's history or in any plugin, so it is left alone —
// unknown provenance is a reason not to touch something.
//
// sfx_company_logo_options is the interesting one. An earlier version of this
// test called it a plugin option and asserted it must SURVIVE. That was wrong:
// git history shows the theme's own CompanyLogo module created it and 46d83d0
// removed the module without the option. Grepping the current tree cannot tell
// a removed module's leftovers from a stranger's data.

test_reset();

$GLOBALS['test_options'] = [
    'sfx_general_options'            => ['a' => 1],
    'sfx_media_credits_options'      => ['b' => 2],
    'sfx_wpoptimizer_options'        => ['c' => 3],
    'webp_conversion_log'            => 'legacy',
    // ours, left behind by modules this theme removed
    'sfx_company_logo_options'       => ['d' => 4],
    'sfx_contact_infos_options'      => ['e' => 5],
    // not ours — a plugin that shares the prefix
    'sfx_animation_options'          => 'plugin',
    // not ours — no owner found anywhere
    'sfx_mailcatch'                  => 'unknown',
    // not ours — WordPress core
    'thumbnail_size_w'               => 150,
    'blogname'                       => 'Site',
];

DataPurge::run();

$left = array_keys($GLOBALS['test_options']);
sort($left);

assert_same(
    ['blogname', 'sfx_animation_options', 'sfx_mailcatch', 'thumbnail_size_w'],
    $left,
    'Case 3a: theme options go, including a removed module\'s leftovers; plugin, unowned and core options stay'
);

// ----------------- Case 4: the Media Credits meta only goes when asked
//
// Copyright notices and AI markings are typed by editors and can matter
// legally. They are content, no less than the Contact Infos posts the purge
// leaves alone, so the default must be to keep them.

test_reset();
DataPurge::run();

// The schema keys go on every run (Case 9); this case is about the media keys.
$media_meta_deleted = static fn(): array => array_values(array_diff($GLOBALS['test_meta_deleted'], DataPurge::SCHEMA_META_KEYS, DataPurge::MARKDOWN_META_KEYS));

assert_same([], $media_meta_deleted(), 'Case 4a: by default the attachment meta survives the purge');
assert_same(
    ['sfx_redirects_per_page' => true, 'sfx_redirects_404_per_page' => true],
    $GLOBALS['test_user_meta_deleted'],
    'Case 4a2: the Redirects list sizes are deleted for every user'
);

// User meta is shared across a network, and the purge promises "on this site only".
test_reset();
$GLOBALS['test_multisite'] = true;
DataPurge::run();
$GLOBALS['test_multisite'] = false;
assert_same([], $GLOBALS['test_user_meta_deleted'], 'Case 4a3: on multisite the list sizes stay');

test_reset();
DataPurge::run(true);

$deleted_media = $media_meta_deleted();
sort($deleted_media);

assert_same(
    ['_sfx_media_ai', '_sfx_media_copyright', '_sfx_media_iptc_prefilled'],
    $deleted_media,
    'Case 4b: asked explicitly, all three keys go — the IPTC marker with them, or a reinstall skips the prefill'
);

// ------------------------- Case 5: transients, by prefix but not by `sfx_`
//
// The first version of this swept `_transient_sfx_%`, which would have taken
// SFX Feedback's abuse rate limit (sfx_feedback_shot_rl_<user>) and its
// half-filled form state with it — the very mistake the option list exists to
// avoid, repeated one method further down. These assertions pin the narrower
// behaviour: named theme prefixes, escaped, and demonstrably NOT a bare sfx_.

test_reset();
DataPurge::run();

// The transient statements only: the table drop (Case 7) talks to the
// database too, and is not what these assertions are about.
$sql = implode("\n", array_filter(
    $GLOBALS['test_queries'],
    static fn(string $q): bool => strpos($q, '_transient_') !== false
));

assert_true(strpos($sql, '_transient_sfx\_dashboard\_sys\_%') !== false, 'Case 5a: a theme prefix is swept, with its LIKE wildcards escaped');
assert_true(strpos($sql, '_transient_timeout_sfx\_css\_vars\_%') !== false, 'Case 5b: timeout rows go with their transient');
assert_true(strpos($sql, '_transient_sfx\\_page\\_schema\\_error\\_%') !== false && strpos($sql, '_transient_sfx\\_contact\\_hours\\_errors\\_%') !== false, 'Case 5f: schema error notices are swept')
;assert_true(strpos($sql, "'_transient_sfx_%'") === false, 'Case 5c: no blanket sfx_ sweep — plugins share that prefix');
assert_true(strpos($sql, 'gh_block') === false, 'Case 5d: no gh_block_ sweep — nothing in the theme or the plugins produces one');
assert_true(strpos($sql, 'feedback') === false, 'Case 5e: no prefix reaches the Feedback plugin transients');
assert_true(
    strpos($sql, 'wp_options') !== false && strpos($sql, 'wp_postmeta') === false,
    'Case 5f: the statements touch the options table only'
);

// ---------------------- Case 6: the typed confirmation, checked strictly
//
// This is the second half of the double confirmation and the only half that
// survives a request built by hand. The browser disables the button until the
// field matches; that is convenience. This is the guard.
//
// Surrounding whitespace is forgiven because a stray space is a typing
// accident, not a change of intent. Case is NOT forgiven: the field shows the
// exact phrase, and someone typing it in a different shape has not read what
// they were asked to type.

assert_same(
    true,
    DataPurge::confirmed(DataPurge::CONFIRMATION_PHRASE),
    'Case 6a: the exact phrase confirms'
);

assert_same(
    true,
    DataPurge::confirmed('  ' . DataPurge::CONFIRMATION_PHRASE . "\t"),
    'Case 6b: surrounding whitespace is forgiven'
);

foreach (
    [
        ''                              => 'an empty field',
        ' '                             => 'whitespace alone',
        'sfx-bricks'                    => 'a prefix of the phrase',
        'sfx-bricks-child-theme'        => 'the phrase with something appended',
        'SFX-BRICKS-CHILD'              => 'the phrase in a different case',
        'yes'                           => 'a confirmation that is not the phrase',
    ] as $input => $why
) {
    assert_same(false, DataPurge::confirmed($input), "Case 6c: {$why} does not confirm");
}

// ------------------- Case 7: the Redirects tables, dropped under the lock
//
// The rules table is written only under a MySQL named lock, and the purge
// takes the same one — computed from the same formula, because DataPurge must
// not depend on the module's classes. A table counts only when it existed
// before and is gone after: DROP TABLE IF EXISTS "succeeds" on nothing.

$lock = 'sfx_redirects_' . md5(DB_NAME . 'wp_');
$both = ['wp_sfx_redirects', 'wp_sfx_redirects_404'];

assert_same(['sfx_redirects', 'sfx_redirects_404'], DataPurge::table_names(), 'Case 7a: the purge names both Redirects tables');
assert_same(46, strlen($lock), 'Case 7b: the lock name is the 46-character per-site name the module uses');

test_reset();
$GLOBALS['test_tables'] = $both;
$report = DataPurge::run();
$sql    = implode("\n", $GLOBALS['test_queries']);

assert_same(2, $report['tables'], 'Case 7c: both existing tables are dropped and counted');
assert_same(false, $report['tables_locked'], 'Case 7d: a free lock is not reported as held');
assert_same([], $GLOBALS['test_tables'], 'Case 7e: and they are gone');
assert_true(strpos($sql, "SELECT GET_LOCK('{$lock}', 5)") !== false, 'Case 7f: the drop takes the module\'s lock, 5 s timeout');
assert_true(strpos($sql, "SELECT RELEASE_LOCK('{$lock}')") !== false, 'Case 7g: and releases it');
assert_same(
    2,
    substr_count($sql, "SELECT IS_USED_LOCK('{$lock}') = CONNECTION_ID()"),
    'Case 7h: the lock is re-checked before each DROP'
);
assert_true(strpos($sql, "SHOW TABLES LIKE 'wp\_sfx\_redirects\_404'") !== false, 'Case 7i: the existence check escapes the LIKE wildcards');
assert_true(in_array('sfx_redirects_cleanup', $GLOBALS['test_cleared_hooks'], true), 'Case 7j: the cleanup cron is unscheduled');

test_reset();
$GLOBALS['test_tables'] = ['wp_sfx_redirects'];
$report = DataPurge::run();

assert_same(1, $report['tables'], 'Case 7k: a table that never existed is not counted');

test_reset();
$GLOBALS['test_tables']     = $both;
$GLOBALS['test_drop_fails'] = true;
$report = DataPurge::run();

assert_same(0, $report['tables'], 'Case 7l: a DROP that left the table behind is not counted');

// Another redirect change holds the lock: nothing is dropped, the screen is
// told why, and the settings purge still goes ahead.
test_reset();
$GLOBALS['test_tables']    = $both;
$GLOBALS['test_lock_free'] = false;
$GLOBALS['test_options']   = ['sfx_general_options' => ['a' => 1]];
$report = DataPurge::run();
$sql    = implode("\n", $GLOBALS['test_queries']);

assert_same(0, $report['tables'], 'Case 7m: without the lock no table is dropped');
assert_same(true, $report['tables_locked'], 'Case 7n: and the held lock is reported');
assert_same($both, $GLOBALS['test_tables'], 'Case 7o: both tables survive');
assert_true(strpos($sql, 'DROP TABLE') === false, 'Case 7p: no DROP was even attempted');
assert_same(1, $report['options'], 'Case 7q: the settings are purged regardless');

// The lock is lost between the two drops (a silent reconnect): the second
// table stays, the loss is reported, and the release still runs.
test_reset();
$GLOBALS['test_tables']           = $both;
$GLOBALS['test_lock_checks_left'] = 1;
$report = DataPurge::run();
$sql    = implode("\n", $GLOBALS['test_queries']);

assert_same(1, $report['tables'], 'Case 7r: the drop made before the lock was lost is counted');
assert_same(true, $report['tables_locked'], 'Case 7s: the lost lock is reported');
assert_same(['wp_sfx_redirects_404'], $GLOBALS['test_tables'], 'Case 7t: the table after the loss is not dropped');
assert_true(strpos($sql, "SELECT RELEASE_LOCK('{$lock}')") !== false, 'Case 7u: the lock is released on the early exit too');

// ---------------------- Case 8: SiteCheck's eight options are on the purge list
//
// DataPurge is a root service and keeps literal lists, so the literals are
// compared against the module's own Options namespace here.

require_once dirname(__DIR__) . '/inc/SiteCheck/Options.php';

$site_check = [];
foreach (\SFX\SiteCheck\Options::KEYS as $key) {
    $site_check[] = \SFX\SiteCheck\Options::name($key);
}

assert_same(8, count($site_check), 'Case 8a: the module owns eight options');
assert_same($site_check, DataPurge::SITE_CHECK_OPTION_NAMES, 'Case 8b: the purge constant carries exactly the module\'s option names, in order');
foreach ($site_check as $name) {
    assert_true(in_array($name, DataPurge::option_names(), true), "Case 8c: {$name} is in option_names()");
}
assert_same(count(DataPurge::option_names()), count(array_unique(DataPurge::option_names())), 'Case 8d: no option is listed twice');

assert_true(in_array('sfx_markdown_options', DataPurge::option_names(), true), 'Case 8u: the Markdown option is on the list');

// SiteCheck's options are SiteCheck\Purge::run()'s to delete (in the spec's
// order, inside the module's critical section): the generic loop skips them,
// and the report adds what that segment says it did.
test_reset();
$GLOBALS['test_options'] = array_fill_keys($site_check, 'x');
$GLOBALS['test_options']['sfx_general_options'] = ['a' => 1];
$GLOBALS['test_options']['sfx_animation_options'] = 'plugin';
\SFX\SiteCheck\Purge::$report = ['options' => 7, 'probes_failed' => ['/up/sfx-site-check/a.php'], 'busy' => false];
$report = DataPurge::run();
assert_same(1, \SFX\SiteCheck\Purge::$calls, 'Case 8e: run() calls SiteCheck\\Purge::run() once');
$left = array_keys($GLOBALS['test_options']);
sort($left);
$want = array_merge($site_check, ['sfx_animation_options']);
sort($want);
assert_same($want, $left, 'Case 8f: the generic loop leaves the SiteCheck options to SiteCheck\\Purge and still deletes the theme\'s others');
assert_same(8, $report['options'], 'Case 8g: the report adds the segment\'s count to its own');
assert_same(['/up/sfx-site-check/a.php'], $report['probes_failed'], 'Case 8h: probes that could not be deleted are reported');
assert_same(false, $report['busy'], 'Case 8i: not busy');
assert_same('sfx_site_check_probe_cleanup', \SFX\SiteCheck\Options::hook('probe_cleanup'), 'Case 8j: the cleanup hook keeps the name the module schedules');

// Busy: the module's critical section was held. Nothing is deleted, so a
// retry finds everything where it was.
test_reset();
$GLOBALS['test_options'] = ['sfx_general_options' => ['a' => 1], 'sfx_site_check_settings' => 'x'];
$GLOBALS['test_tables'] = ['wp_sfx_redirects'];
\SFX\SiteCheck\Purge::$report = ['options' => 0, 'probes_failed' => [], 'busy' => true];
$report = DataPurge::run(true);
assert_same(true, $report['busy'], 'Case 8k: busy is reported');
assert_same(['sfx_general_options', 'sfx_site_check_settings'], array_keys($GLOBALS['test_options']), 'Case 8l: busy → no option deleted');
assert_same([], $GLOBALS['test_meta_deleted'], 'Case 8m: busy → no meta deleted');
assert_same([], $GLOBALS['test_user_meta_deleted'], 'Case 8m2: busy → no user meta deleted');
assert_same(['wp_sfx_redirects'], $GLOBALS['test_tables'], 'Case 8n: busy → no table dropped');
assert_same(0, $report['options'] + $report['tables'] + $report['transients'] + $report['meta_keys'], 'Case 8o: busy → nothing counted');

// Gate B pass 1 (spec-9, quality-2): SiteCheck options whose delete was refused
// and kept unregistered test files travel in the report; the other modules'
// data is still deleted (they do not depend on SiteCheck's run).
test_reset();
$GLOBALS['test_options'] = ['sfx_general_options' => ['a' => 1], 'sfx_site_check_manual' => 'x'];
\SFX\SiteCheck\Purge::$report = ['options' => 1, 'probes_failed' => [], 'probes_unregistered' => ['/up/sfx-site-check/u.php'], 'refused' => ['sfx_site_check_manual'], 'busy' => false];
$report = DataPurge::run();
assert_same(['sfx_site_check_manual'], $report['site_check_refused'], 'Case 8p: refused SiteCheck deletes are reported');
assert_same(['/up/sfx-site-check/u.php'], $report['probes_unregistered'], 'Case 8q: unregistered test files are reported');
assert_same(false, $report['busy'], 'Case 8r: a refused delete is no busy purge');
assert_true(!isset($GLOBALS['test_options']['sfx_general_options']), 'Case 8s: the other theme data is still deleted');
\SFX\SiteCheck\Purge::$report = ['options' => 0, 'probes_failed' => [], 'refused' => [], 'hooks_failed' => ['sfx_site_check_probe_cleanup'], 'busy' => false];
$report = DataPurge::run();
assert_same(['sfx_site_check_probe_cleanup'], $report['site_check_hooks_failed'], 'Case 8t: a cron hook that could not be unscheduled is reported');

// ------------- Case 9: Contact Infos structured data goes on every purge

assert_same(
    ['_sfx_page_schema', '_sfx_contact_schema_area', '_sfx_contact_schema_hours', '_sfx_contact_schema_org', '_sfx_contact_schema_excluded'],
    DataPurge::SCHEMA_META_KEYS,
    'Case 9a: the five schema meta keys'
);
assert_true(in_array('sfx_contact_infos_schema', DataPurge::option_names(), true), 'Case 9b: the schema option is on the list');

test_reset();
$GLOBALS['test_options'] = ['sfx_contact_infos_schema' => ['enabled' => true], 'sfx_animation_options' => 'plugin'];
DataPurge::run();
$deleted = $GLOBALS['test_meta_deleted'];
sort($deleted);
$want = array_merge(DataPurge::SCHEMA_META_KEYS, DataPurge::MARKDOWN_META_KEYS);
sort($want);
assert_same(['sfx_animation_options'], array_keys($GLOBALS['test_options']), 'default_purge_removes_schema_option_and_meta: option gone, foreign stays');
assert_same($want, $deleted, 'default_purge_removes_schema_option_and_meta: schema meta deleted without the media flag');
assert_true(
    array_intersect($deleted, ['_sfx_media_copyright', '_sfx_media_ai', '_sfx_media_iptc_prefilled', '_phone', '_contact_type']) === [],
    'default_purge_keeps_contact_meta_and_media_credits: media credits and contact meta are not touched'
);

// ------------- Case 10: Markdown llms.txt intro and exclusion flag go on every purge

$names = DataPurge::option_names();
$at = array_search('sfx_markdown_options', $names, true);
assert_same('sfx_markdown_llms_intro', $names[$at + 1] ?? null, 'Case 10a: the intro option follows sfx_markdown_options');
assert_same(['_sfx_markdown_llms_exclude'], DataPurge::MARKDOWN_META_KEYS, 'Case 10b: the exclusion meta key');

test_reset();
$GLOBALS['test_options'] = ['sfx_markdown_llms_intro' => 'Hi', 'sfx_animation_options' => 'plugin'];
DataPurge::run();
assert_same(['sfx_animation_options'], array_keys($GLOBALS['test_options']), 'Case 10c: intro option deleted, foreign stays');
assert_true(in_array('_sfx_markdown_llms_exclude', $GLOBALS['test_meta_deleted'], true), 'Case 10d: exclusion meta deleted without the media flag');

// ------------- Case 11: the Security Header block in the .htaccess goes first

$state_option = 'sfx_security_header_server_state';
$cron_hooks = ['sfx_security_header_reconcile_daily', 'sfx_general_options_htaccess_cleanup'];
$wordpress_block = "# BEGIN WordPress\nRewriteEngine On\n# END WordPress\n";
assert_true(in_array('sfx_security_header_htaccess', DataPurge::option_names(), true), 'Case 11a: the switch is on the list');
assert_true(in_array($state_option, DataPurge::option_names(), true), 'Case 11b: the state is owned');
assert_true(in_array('sfx_security_header_busy', DataPurge::option_names(), true), 'Case 11b2: the busy note is owned');

test_reset();
$path = purge_site_with_block();
$GLOBALS['test_options'] = ['sfx_security_header_htaccess' => '1', $state_option => ['url' => 'https://site.test/de/'], 'sfx_security_header_busy' => ['time' => 1, 'trigger' => 'admin']];
$GLOBALS['test_transients_deleted'] = [];
$report = DataPurge::run();
assert_same($wordpress_block, file_get_contents($path), 'Case 11c: the block is removed, the other bytes stay');
assert_same(false, $report['htaccess_busy'], 'Case 11d: not busy');
assert_same('', $report['htaccess_failed'], 'Case 11e: not failed');
assert_same([], array_keys($GLOBALS['test_options']), 'Case 11f: switch, state and busy note deleted after the removal');
assert_same($cron_hooks, array_values(array_intersect($GLOBALS['test_cleared_hooks'], $cron_hooks)), 'Case 11g: both cron events cleared');
assert_same(['sfx_security_header_reconcile_throttle'], $GLOBALS['test_transients_deleted'], 'Case 11h: the throttle transient is deleted by name, nothing else through that API');

test_reset();
$path = purge_site_with_block();
$before = file_get_contents($path);
$GLOBALS['test_options'] = ['sfx_general_options' => ['a' => 1], $state_option => ['url' => 'https://site.test/']];
$release = purge_hold_lock();
$report = DataPurge::run();
$release();
assert_same(true, $report['htaccess_busy'], 'Case 11i: a held lock is reported busy');
assert_same($before, file_get_contents($path), 'Case 11j: busy leaves the file alone');
assert_same([$state_option], array_keys($GLOBALS['test_options']), 'Case 11k: busy keeps the state, the rest of the purge goes on');
assert_same([], array_values(array_intersect($GLOBALS['test_cleared_hooks'], $cron_hooks)), 'Case 11l: busy keeps the cron events for the retry');

test_reset();
$path = purge_site_with_block();
$before = file_get_contents($path);
$GLOBALS['test_options'] = [$state_option => []];
chmod($path, 0444);
if (!is_writable($path)) {
    $GLOBALS['test_requests'] = 0;
    $report = DataPurge::run();
    assert_same('not_writable', $report['htaccess_failed'], 'Case 11m: a read-only file is reported with its reason');
    assert_same(false, $report['htaccess_busy'], 'Case 11n: and not as busy');
    assert_same(0, $GLOBALS['test_requests'], 'Case 11o: no request for a file that cannot be written');
    assert_true(array_key_exists($state_option, $GLOBALS['test_options']), 'Case 11p: the state is kept');
}
chmod($path, 0644);

test_reset();
$path = purge_site_with_block();
$before = file_get_contents($path);
$GLOBALS['test_multisite'] = true;
$report = DataPurge::run();
$GLOBALS['test_multisite'] = false;
assert_same('multisite', $report['htaccess_failed'], 'Case 11q: multisite reports the block as left');
assert_same($before, file_get_contents($path), 'Case 11r: multisite never touches the file');

// Risk pass gbhc8m3q: no block in the file and the lock held by a running reconcile → its state stays.
test_reset();
$path = purge_site_with_block();
file_put_contents($path, "# BEGIN WordPress\n# END WordPress\n");
$GLOBALS['test_options'] = [$state_option => ['paused' => ['time' => 1, 'reason' => 'interrupted']]];
$release = purge_hold_lock();
$report = DataPurge::run();
$release();
assert_same(true, $report['htaccess_busy'], 'Case 11s: no block, lock held → busy');
assert_true(array_key_exists($state_option, $GLOBALS['test_options']), 'Case 11t: the lock holder\'s state is not deleted under it');

// Risk pass gbhc8m3q: a file that cannot be read is no proof the block is gone.
test_reset();
$path = purge_site_with_block();
$GLOBALS['test_options'] = [$state_option => []];
chmod($path, 0200);
if (!is_readable($path)) {
    $report = DataPurge::run();
    assert_same('not_readable', $report['htaccess_failed'], 'Case 11u: an unreadable file is reported with its reason');
    assert_true(array_key_exists($state_option, $GLOBALS['test_options']), 'Case 11v: the state and retry are kept');
}
chmod($path, 0644);

// Gate B pass 6: a name the stat cannot reach is no proof of absence either.
test_reset();
$path = purge_site_with_block();
unlink($path);
symlink($path . '-gone', $path); // a dangling link: is_file() is false, the entry is there
$GLOBALS['test_options'] = [$state_option => []];
$report = DataPurge::run();
assert_same('not_readable', $report['htaccess_failed'], 'Case 11w: a dangling link is not read as no block');
assert_true(array_key_exists($state_option, $GLOBALS['test_options']), 'Case 11x: the state and retry are kept');
assert_true(is_link($path) && !file_exists($path . '-gone'), 'Case 11y: nothing is written through the link');
unlink($path);
$path = purge_site_with_block();
chmod(dirname($path), 0600); // listable, but the file inside cannot be reached
if (!is_file($path)) {
    $GLOBALS['test_options'] = [$state_option => []];
    $report = DataPurge::run();
    assert_same('not_readable', $report['htaccess_failed'], 'Case 11z: an unreachable file is not read as no block');
    assert_true(array_key_exists($state_option, $GLOBALS['test_options']), 'Case 11aa: the state and retry are kept');
}
chmod(dirname($path), 0755);

// ----------------- Case 12: the theme preview image's files go with its option
//
// Spec 2026-12-14 D11 (owner ruling): purge deletes the uploaded preview image
// and the Image Optimizer's copies, only that upload's family, only in uploads.

$preview_dir = $GLOBALS['test_uploads_root'] . '/2026/12';
mkdir($preview_dir, 0777, true);
$preview_files = ['theme-screenshot-1-abcdEF12.webp', 'theme-screenshot-1-abcdEF12-300.webp', 'theme-screenshot-1-abcdEF12-150x150.webp'];
$kept_files = ['theme-screenshot-2-zzzzzzzz.webp', 'dashboard-logo-1-abcdEF12.webp'];
foreach (array_merge($preview_files, $kept_files) as $f) {
    file_put_contents($preview_dir . '/' . $f, 'x');
}
test_reset();
$GLOBALS['test_options'] = [\SFX\ThemePreviewImage::OPTION => 'https://site.example/wp-content/uploads/2026/12/theme-screenshot-1-abcdEF12.webp'];
DataPurge::run();
assert_true(!array_key_exists(\SFX\ThemePreviewImage::OPTION, $GLOBALS['test_options']), 'Case 12a: the preview image option is deleted');
foreach ($preview_files as $f) {
    assert_true(!file_exists($preview_dir . '/' . $f), "Case 12b: {$f} is deleted");
}
foreach ($kept_files as $f) {
    assert_true(file_exists($preview_dir . '/' . $f), "Case 12c: {$f} stays");
}

// ----------------- Case 13: the theme name option goes (spec 2026-12-14-theme-name-design.md AC-5)

test_reset();
$GLOBALS['test_options'] = ['sfx_general_theme_name' => 'Client Theme'];
DataPurge::run();
assert_true(!array_key_exists('sfx_general_theme_name', $GLOBALS['test_options']), 'Case 13: the theme name option is deleted');

// ----------------- Case 14: the theme author options go (spec 2026-12-14-theme-author-design.md AC-7)

test_reset();
$GLOBALS['test_options'] = ['sfx_general_theme_author' => 'Agentur', 'sfx_general_theme_author_uri' => 'https://agentur.example/'];
DataPurge::run();
assert_true(!array_key_exists('sfx_general_theme_author', $GLOBALS['test_options']), 'Case 14: the theme author option is deleted');
assert_true(!array_key_exists('sfx_general_theme_author_uri', $GLOBALS['test_options']), 'Case 14: the author link option is deleted');

// ------------------------------------------------------------- epilogue

global $failures;

if ($failures > 0) {
    echo "Tests failed: {$failures}\n";
    exit(1);
}

echo "PASS: all data-purge tests\n";
exit(0);
