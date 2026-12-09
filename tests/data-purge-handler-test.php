<?php

declare(strict_types=1);

/**
 * The destructive handler's gate chain.
 *
 * Nothing here checks that the purge works — that is data-purge-test.php. This
 * file checks the opposite: that a request which fails ANY gate never reaches
 * DataPurge::run(). Each case removes exactly one gate's precondition and
 * asserts nothing was deleted. The last cases follow the Redirects table
 * count and lock flag from the handler's redirect to the screen's notice.
 */

require __DIR__ . '/support/data-purge-handler-stubs.php';
require dirname(__DIR__) . '/inc/DataPurge.php';
require dirname(__DIR__) . '/inc/GeneralThemeOptions/AdminPage.php';
require dirname(__DIR__) . '/inc/GeneralThemeOptions/Controller.php';

use SFX\GeneralThemeOptions\AdminPage;

/**
 * Run the handler and report where it stopped.
 *
 * @return array{stopped:string, deleted:int}
 */
function run_handler(): array
{
    global $test_deleted_options;

    $test_deleted_options = 0;

    try {
        AdminPage::handle_purge();
    } catch (Stopped $e) {
        return ['stopped' => $e->getMessage(), 'deleted' => $test_deleted_options];
    }

    return ['stopped' => 'nothing', 'deleted' => $test_deleted_options];
}

// ------------------------------------------- the happy path, as a baseline
//
// Without this the cases below prove nothing: a handler that always dies would
// pass every one of them.

test_gates_reset();
$result = run_handler();

assert_same('redirect', $result['stopped'], 'Case 1a: a fully valid request reaches the redirect');
assert_true($result['deleted'] > 0, 'Case 1b: and it actually deleted something');

// ------------------------------------------------------- one gate at a time

test_gates_reset();
$GLOBALS['test_nonce_valid'] = false;
$result = run_handler();

assert_same('nonce', $result['stopped'], 'Case 2a: an invalid nonce stops the handler');
assert_same(0, $result['deleted'], 'Case 2b: and nothing was deleted');

test_gates_reset();
$GLOBALS['test_theme_access'] = false;
$result = run_handler();

assert_same('theme-access', $result['stopped'], 'Case 3a: failing the theme access gate stops the handler');
assert_same(0, $result['deleted'], 'Case 3b: and nothing was deleted');

test_gates_reset();
$GLOBALS['test_can_manage_options'] = false;
$result = run_handler();

assert_same('capability', $result['stopped'], 'Case 4a: a user without manage_options is stopped');
assert_same(0, $result['deleted'], 'Case 4b: and nothing was deleted');

test_gates_reset();
$_POST['sfx_purge_confirmation'] = 'sfx-bricks';
$result = run_handler();

assert_same('phrase', $result['stopped'], 'Case 5a: a wrong confirmation phrase stops the handler');
assert_same(0, $result['deleted'], 'Case 5b: and nothing was deleted');

test_gates_reset();
unset($_POST['sfx_purge_confirmation']);
$result = run_handler();

assert_same('phrase', $result['stopped'], 'Case 6a: an absent confirmation field stops the handler');
assert_same(0, $result['deleted'], 'Case 6b: and nothing was deleted');

// An array where a string is expected: the handler type-checks before trusting
// $_POST, so this must be rejected rather than crash.
test_gates_reset();
$_POST['sfx_purge_confirmation'] = ['sfx-bricks-child'];
$result = run_handler();

assert_same('phrase', $result['stopped'], 'Case 7a: an array in the confirmation field is rejected, not unwrapped');
assert_same(0, $result['deleted'], 'Case 7b: and nothing was deleted');

// ------------------- the Media Credits opt-in travels through the handler

test_gates_reset();
$result = run_handler();

assert_same(
    count(\SFX\DataPurge::SCHEMA_META_KEYS) + count(\SFX\DataPurge::MARKDOWN_META_KEYS),
    $GLOBALS['test_deleted_meta'],
    'Case 8a: without the checkbox only the schema and Markdown meta go, the attachment meta is not touched'
);

test_gates_reset();
$_POST['sfx_purge_media_credits'] = '1';
$result = run_handler();

assert_same('redirect', $result['stopped'], 'Case 8b: the opt-in request still completes');
assert_true($GLOBALS['test_deleted_meta'] > count(\SFX\DataPurge::SCHEMA_META_KEYS) + count(\SFX\DataPurge::MARKDOWN_META_KEYS), 'Case 8c: and with the checkbox the meta is deleted');

// ----------- the Redirects table count and the lock reach the screen
//
// The counts travel from run() through the redirect's query args to the
// notice. Asserted at both ends: a count the handler drops, or one the screen
// never reads, would each report less than was deleted.

/**
 * Render the Danger Zone with the given query args and return its notice.
 *
 * @return array{message:string, type:string}
 */
function render_notice(array $get): array
{
    global $test_notices;

    $_GET         = $get;
    $test_notices = [];

    $render = new ReflectionMethod(AdminPage::class, 'render_danger_zone');
    if (PHP_VERSION_ID < 80100) {
        $render->setAccessible(true); // PHP 8.0 (CI's floor); deprecated from 8.5
    }
    ob_start();
    $render->invoke(null);
    ob_end_clean();

    return $test_notices[0] ?? ['message' => '', 'type' => ''];
}

test_gates_reset();
run_handler();

assert_same(2, $GLOBALS['test_redirect_args']['sfx-tables'] ?? null, 'Case 9a: both dropped tables are counted in the redirect');
assert_same(0, $GLOBALS['test_redirect_args']['sfx-tables-locked'] ?? null, 'Case 9b: a free lock is not reported as held');

$notice = render_notice(array_map('strval', $GLOBALS['test_redirect_args']));

assert_true(strpos($notice['message'], 'Redirect tables deleted: 2.') !== false, 'Case 9c: the notice reports the table count');
assert_true(strpos($notice['message'], 'another redirect change was in progress') === false, 'Case 9d: and no lock message');
assert_same('success', $notice['type'], 'Case 9e: a full purge is a success');

test_gates_reset();
$GLOBALS['test_lock_free'] = false;
run_handler();

assert_same(0, $GLOBALS['test_redirect_args']['sfx-tables'] ?? null, 'Case 10a: without the lock no table is counted');
assert_same(1, $GLOBALS['test_redirect_args']['sfx-tables-locked'] ?? null, 'Case 10b: the held lock travels in the redirect');

$notice = render_notice(array_map('strval', $GLOBALS['test_redirect_args']));

assert_true(
    strpos($notice['message'], 'Redirect tables not deleted: another redirect change was in progress.') !== false,
    'Case 10c: the notice says why the tables are still there'
);
assert_same('warning', $notice['type'], 'Case 10d: a purge that left the tables is a partial result, styled as one');

// The Danger Zone says the rules go before the phrase is typed, not after.
$_GET = [];
ob_start();
$render = new ReflectionMethod(AdminPage::class, 'render_danger_zone');
if (PHP_VERSION_ID < 80100) {
    $render->setAccessible(true); // PHP 8.0 (CI's floor); deprecated from 8.5
}
$render->invoke(null);
$screen = (string) ob_get_clean();

assert_true(strpos($screen, 'every redirect rule and the 404 log') !== false, 'Case 11: the warning names the redirect rules and the 404 log');

// ------------- SiteCheck's purge segment: partial and busy reach the screen
//
// The segment itself (probe kept, option kept, busy deletes nothing, a retry
// deletes and counts the probes option) is tested against real files in
// site-check-probe-test.php; here its report travels to the notice.

// A probe the purge could not delete: a partial purge, said so.
test_gates_reset();
\SFX\SiteCheck\Purge::$report = ['options' => 6, 'probes_failed' => ['/up/sfx-site-check/a.php'], 'busy' => false];
run_handler();

assert_same(1, $GLOBALS['test_redirect_args']['sfx-probes-failed'] ?? null, 'Case 12a: the undeletable probe travels in the redirect');
assert_same(0, $GLOBALS['test_redirect_args']['sfx-purge-busy'] ?? null, 'Case 12b: not busy');

$notice = render_notice(array_map('strval', $GLOBALS['test_redirect_args']));

assert_true(strpos($notice['message'], '1 Sicherheits-Check test file(s) in the uploads folder could not be deleted') !== false, 'Case 12c: the notice says a test file was left');
assert_same('warning', $notice['type'], 'Case 12d: a purge that left a probe is partial, styled as one');

// Busy: nothing was deleted, and the notice must not claim otherwise.
test_gates_reset();
\SFX\SiteCheck\Purge::$report = ['options' => 0, 'probes_failed' => [], 'busy' => true];
$result = run_handler();

assert_same('redirect', $result['stopped'], 'Case 13a: a busy purge still returns to the screen');
assert_same(0, $result['deleted'], 'Case 13b: busy → no option deleted');
assert_same(['wp_sfx_redirects', 'wp_sfx_redirects_404'], $GLOBALS['test_tables'], 'Case 13c: busy → no table dropped');
assert_same(1, $GLOBALS['test_redirect_args']['sfx-purge-busy'] ?? null, 'Case 13d: busy travels in the redirect');

$notice = render_notice(array_map('strval', $GLOBALS['test_redirect_args']));

assert_true(strpos($notice['message'], 'Nothing was deleted') !== false, 'Case 13e: the notice says nothing was deleted');
assert_true(strpos($notice['message'], 'Theme data deleted') === false, 'Case 13f: and does not report a purge');
assert_same('warning', $notice['type'], 'Case 13g: busy is a warning');

// The retry: the probe is gone now and the segment counts the probes option.
test_gates_reset();
\SFX\SiteCheck\Purge::$report = ['options' => 1, 'probes_failed' => [], 'busy' => false];
$GLOBALS['test_tables'] = [];
run_handler();

$counted = $GLOBALS['test_deleted_options'];
assert_same($counted + 1, $GLOBALS['test_redirect_args']['sfx-options'] ?? null, 'Case 14a: the segment\'s deleted option is added to the count');
assert_same(0, $GLOBALS['test_redirect_args']['sfx-probes-failed'] ?? null, 'Case 14b: nothing left behind');

$notice = render_notice(array_map('strval', $GLOBALS['test_redirect_args']));

assert_true(strpos($notice['message'], 'Theme data deleted: ' . ($counted + 1) . ' settings') !== false, 'Case 14c: the notice counts the probes option');
assert_true(strpos($notice['message'], 'could not be deleted') === false, 'Case 14d: and reports no leftover');
assert_same('success', $notice['type'], 'Case 14e: a complete retry is a success');

// Gate B pass 1 (spec-9, quality-2): a refused SiteCheck delete and kept
// unregistered test files are a partial purge, said so.
test_gates_reset();
\SFX\SiteCheck\Purge::$report = ['options' => 1, 'probes_failed' => [], 'probes_unregistered' => ['/up/sfx-site-check/u.php'], 'refused' => ['sfx_site_check_manual', 'sfx_site_check_settings'], 'busy' => false];
run_handler();

assert_same(2, $GLOBALS['test_redirect_args']['sfx-sc-refused'] ?? null, 'Case 15a: the refused deletes travel in the redirect');
assert_same(1, $GLOBALS['test_redirect_args']['sfx-probes-unregistered'] ?? null, 'Case 15b: the unregistered files travel in the redirect');

$notice = render_notice(array_map('strval', $GLOBALS['test_redirect_args']));

assert_true(strpos($notice['message'], '2 Sicherheits-Check setting(s) could not be deleted') !== false, 'Case 15c: the notice names the refused deletes');
assert_true(strpos($notice['message'], '1 file(s) in the Sicherheits-Check test folder') !== false, 'Case 15d: the notice names the unregistered files');
assert_same('warning', $notice['type'], 'Case 15e: partial → warning');

test_gates_reset();
\SFX\SiteCheck\Purge::$report = ['options' => 1, 'probes_failed' => [], 'refused' => [], 'hooks_failed' => ['sfx_site_check_probe_cleanup'], 'busy' => false];
run_handler();
assert_same(1, $GLOBALS['test_redirect_args']['sfx-sc-hooks-failed'] ?? null, 'Case 16a: the failed cron hook travels in the redirect');
$notice = render_notice(array_map('strval', $GLOBALS['test_redirect_args']));
assert_true(strpos($notice['message'], 'scheduled task') !== false, 'Case 16b: the notice names the scheduled task left behind');
assert_same('warning', $notice['type'], 'Case 16c: partial → warning');

// ------------------------------- the network-token sentence in the confirmation

$network_sentence = 'This also deletes the GitHub access token for theme updates for all sites of the network.';
$single_sentence = 'This also deletes the GitHub access token for theme updates.';

function danger_zone_html(): string
{
    $render = new ReflectionMethod(AdminPage::class, 'render_danger_zone');
    if (PHP_VERSION_ID < 80100) {
        $render->setAccessible(true);
    }
    $_GET = [];
    ob_start();
    $render->invoke(null);

    return (string) ob_get_clean();
}

// [multisite, main site, network cap, network sentence shown, single-site sentence shown]
foreach ([
    'Case 17a: main site, super admin' => [true, true, true, true, false],
    'Case 17b: subsite, super admin' => [true, false, true, false, false],
    'Case 17c: main site, no network capability' => [true, true, false, false, false],
    'Case 17d: single site' => [false, true, true, false, true],
] as $label => [$multisite, $main, $cap, $expected, $expected_single]) {
    test_gates_reset();
    $GLOBALS['test_multisite']   = $multisite;
    $GLOBALS['test_main_site']   = $main;
    $GLOBALS['test_network_cap'] = $cap;
    $html = danger_zone_html();
    assert_same($expected, strpos($html, $network_sentence) !== false, "{$label}: the network-token sentence " . ($expected ? 'is shown' : 'is absent'));
    assert_same($expected_single, strpos($html, $single_sentence) !== false, "{$label}: the single-site token sentence " . ($expected_single ? 'is shown' : 'is absent'));
}

// ------- Case 18: the Security Header block's removal travels to its own notice

test_gates_reset();
$path = purge_site_with_block();
$release = purge_hold_lock();
run_handler();
$release();
assert_same(1, $GLOBALS['test_redirect_args']['sfx-htaccess-busy'] ?? null, 'Case 18a: a held .htaccess lock travels in the redirect');
render_notice(array_map('strval', $GLOBALS['test_redirect_args']));
$texts = implode("\n", array_column($GLOBALS['test_notices'], 'message'));
assert_true(strpos($texts, 'the .htaccess was being changed at that moment. Run the purge again.') !== false, 'Case 18b: the notice names the .htaccess');
assert_true(strpos($texts, 'Sicherheits-Check was busy') === false, 'Case 18c: not the Sicherheits-Check busy text');

test_gates_reset();
$path = purge_site_with_block();
chmod($path, 0444);
if (!is_writable($path)) {
    run_handler();
    assert_same('not_writable', $GLOBALS['test_redirect_args']['sfx-htaccess-failed'] ?? null, 'Case 18d: the failure reason travels in the redirect');
    render_notice(array_map('strval', $GLOBALS['test_redirect_args']));
    $texts = implode("\n", array_column($GLOBALS['test_notices'], 'message'));
    assert_true(strpos($texts, 'could not be removed: the .htaccess is not writable. Delete these lines by hand:') !== false, 'Case 18e: the notice gives the reason');
    assert_true(strpos($texts, '# BEGIN SFX Security Headers') !== false && strpos($texts, 'X-Frame-Options "SAMEORIGIN"') !== false, 'Case 18f: and the lines to delete');
}
chmod($path, 0644);
file_put_contents($path, "# BEGIN WordPress\n# END WordPress\n");
$GLOBALS['test_notices'] = [];
render_notice(['sfx-purged' => '1', 'sfx-htaccess-failed' => 'not_writable']);
assert_true(strpos(implode("\n", array_column($GLOBALS['test_notices'], 'message')), 'could not be removed') === false, 'Case 18h: reloaded after the block is gone → no failure notice with an empty line list');
$GLOBALS['test_notices'] = [];
render_notice(['sfx-purged' => '1', 'sfx-htaccess-failed' => 'rollback_failed']);
assert_true(strpos(implode("\n", array_column($GLOBALS['test_notices'], 'message')), 'putting them back failed') !== false, 'Case 18i: block gone but put-back failed → said, even with no lines left');
file_put_contents($path, "# BEGIN SFX Security Headers\nx\n# END SFX Security Headers\n");
render_notice(['sfx-purged' => '1', 'sfx-htaccess-failed' => '<script>x</script>']);
$texts = implode("\n", array_column($GLOBALS['test_notices'], 'message'));
assert_true(strpos($texts, '<script>') === false, 'Case 18g: a crafted reason is reduced to a key before it is shown');

// ------------------------------------------------------------- epilogue

global $failures;

if ($failures > 0) {
    echo "Tests failed: {$failures}\n";
    exit(1);
}

echo "PASS: all data-purge handler tests\n";
exit(0);
