<?php

declare(strict_types=1);

/**
 * Security Header wiring (plan Task 6): reconcile at shutdown after a module
 * option changed, never in a frontend request; the 5-minute admin throttle;
 * the daily cron while the switch is on or a block exists; Check now with
 * capability, theme access and nonce, under one lock hold; the outdated
 * notice only for users allowed on the module page; the theme-switch removal.
 */

require __DIR__ . '/support/security-header-admin-stubs.php';

use SFX\HtaccessBlock;
use SFX\SecurityHeader\Controller;
use SFX\SecurityHeader\ServerSync;

$htaccess = $GLOBALS['root'] . '/.htaccess';
$foreign = "# BEGIN WordPress\nRewriteEngine On\n# END WordPress\n";

function admin_user(): void
{
    $GLOBALS['user'] = ['caps' => ['manage_options'], 'roles' => ['sfx_owner']];
    $GLOBALS['admin'] = true;
    $GLOBALS['cron'] = false;
    $GLOBALS['nonce_ok'] = true;
    $GLOBALS['transients'] = [];
    $GLOBALS['events'] = [];
    $GLOBALS['redirect'] = null;
}

function has_block(): bool
{
    return HtaccessBlock::read($GLOBALS['root'] . '/.htaccess', ServerSync::MARKER)['block'] !== null;
}

// ---------------------------------------------------------------- shutdown reconcile
reset_state($foreign);
admin_user();
enable();
$GLOBALS['site'] = site();
Controller::note_option('blogname');
check(!isset($GLOBALS['hooks']['shutdown']), 'a foreign option queues nothing');
Controller::note_option('sfx_general_options', ['enable_security_header' => 1, 'enable_smooth_scroll' => 0], ['enable_security_header' => 1, 'enable_smooth_scroll' => 1]);
check(!isset($GLOBALS['hooks']['shutdown']), 'another module switched in General Theme Options queues nothing (it must not end a pause)');
Controller::note_option('sfx_csp');
Controller::note_option(ServerSync::SWITCH);
check(count($GLOBALS['hooks']['shutdown'] ?? []) === 1, 'a module option queues one shutdown reconcile');

$GLOBALS['admin'] = false;                                   // frontend request
Controller::reconcile_at_shutdown();
check(file_get_contents($htaccess) === $foreign && $GLOBALS['requests'] === [], 'no reconcile in a frontend request');
$GLOBALS['admin'] = true;
$GLOBALS['user']['caps'] = [];                               // admin screen, but not an administrator
Controller::reconcile_at_shutdown();
check(file_get_contents($htaccess) === $foreign, 'no reconcile for a user without manage_options');
admin_user();
Controller::reconcile_at_shutdown();
check(has_block() && ($GLOBALS['opts'][ServerSync::STATE]['last']['trigger'] ?? '') === 'settings', 'administrator saving settings → block written');
check(isset($GLOBALS['events'][Controller::CRON]), 'daily cron scheduled while the switch is on');
$GLOBALS['admin'] = false;
$GLOBALS['cron'] = true;
$GLOBALS['opts']['sfx_csp'] = "default-src 'self'";
Controller::reconcile_at_shutdown();
check(strpos(file_get_contents($htaccess), "default-src 'self'") !== false, 'cron request may write');

// ---------------------------------------------------------------- throttle
reset_state($foreign);
admin_user();
enable();
$GLOBALS['site'] = site();
$GLOBALS['transients'][Controller::THROTTLE] = 1;
Controller::reconcile_in_admin();
check(file_get_contents($htaccess) === $foreign, 'throttle set → no reconcile');
unset($GLOBALS['transients'][Controller::THROTTLE]);
$GLOBALS['user']['caps'] = [];
Controller::reconcile_in_admin();
check(file_get_contents($htaccess) === $foreign && !isset($GLOBALS['transients'][Controller::THROTTLE]), 'not an administrator → no reconcile');
admin_user();
Controller::reconcile_in_admin();
check(has_block() && isset($GLOBALS['transients'][Controller::THROTTLE]), 'throttle free → reconcile, throttle set');
file_put_contents($htaccess, $foreign);                       // drift: block deleted by hand
Controller::reconcile_in_admin();
check(file_get_contents($htaccess) === $foreign, 'within 5 minutes → not again');

// ---------------------------------------------------------------- cron lifecycle
reset_state($foreign);
admin_user();
enable(true, false);
$GLOBALS['events'][Controller::CRON] = time();
Controller::sync_cron();
check(!isset($GLOBALS['events'][Controller::CRON]), 'switch off, no block → cron cleared');
enable();
$GLOBALS['site'] = site();
ServerSync::reconcile('test');
enable(true, false);
chmod($htaccess, 0444);
if (!is_writable($htaccess)) {
    Controller::reconcile_by_cron();
    check(has_block() && isset($GLOBALS['events'][Controller::CRON]), 'switch off, block left (read-only) → cron kept for the retry');
}
chmod($htaccess, 0644);
Controller::reconcile_by_cron();
check(!has_block() && !isset($GLOBALS['events'][Controller::CRON]), 'block removed → cron cleared');
$GLOBALS['multisite'] = true;
enable();
Controller::sync_cron();
check(!isset($GLOBALS['events'][Controller::CRON]), 'multisite → no cron');
$GLOBALS['multisite'] = false;

// ---------------------------------------------------------------- Check now
reset_state($foreign);
admin_user();
enable();
$GLOBALS['site'] = site(['hit' => true]);
ServerSync::reconcile('test');
$drifted = str_replace('SAMEORIGIN', 'DENY', file_get_contents($htaccess));
file_put_contents($htaccess, $drifted);

$GLOBALS['user']['caps'] = [];
check(stops([Controller::class, 'handle_check']) === 'die', 'no manage_options → refused');
$GLOBALS['user'] = ['caps' => ['manage_options'], 'roles' => ['administrator']];
check(stops([Controller::class, 'handle_check']) === 'die', 'manage_options but excluded by SFX_THEME_ADMINS → refused');
admin_user();
$GLOBALS['nonce_ok'] = false;
check(stops([Controller::class, 'handle_check']) === 'nonce', 'no nonce → refused');
check(file_get_contents($htaccess) === $drifted && !isset($GLOBALS['opts'][ServerSync::STATE]['check']), 'refused requests changed nothing');

admin_user();
$release = hold_lock_elsewhere();
check(stops([Controller::class, 'handle_check']) === 'redirect', 'busy Check now still redirects back');
$release();
check(ServerSync::busy() !== null && ServerSync::outdated() === 'busy' && file_get_contents($htaccess) === $drifted, 'second process holds the lock → busy, nothing written');

check(stops([Controller::class, 'handle_check']) === 'redirect', 'authorised Check now redirects back');
$state = $GLOBALS['opts'][ServerSync::STATE];
check($state['last']['result'] === 'written' && $state['last']['trigger'] === 'check_now', 'drifted block rewritten: ' . json_encode($state['last']));
check($state['check']['result'] === 'checked' && $state['check']['rows']['x-frame-options']['page']['result'] === 'ok', 'and checked in the same lock hold');
check(strpos((string) $GLOBALS['redirect'], 'page=sfx-security-header') !== false, 'back to the module page');

// ---------------------------------------------------------------- outdated notice
reset_state($foreign);
admin_user();
enable();                                                    // switch on, no block → outdated
ob_start();
Controller::outdated_notice();
$out = ob_get_clean();
check(strpos($out, 'Server headers outdated') !== false && strpos($out, 'page=sfx-security-header') !== false, 'permitted user sees the notice with the link');
$GLOBALS['user'] = ['caps' => ['manage_options'], 'roles' => ['administrator']];
ob_start();
Controller::outdated_notice();
check(ob_get_clean() === '', 'manage_options user excluded by SFX_THEME_ADMINS sees no notice');

// Paused after a rollback: red notice with Try again; the action checks capability, access and nonce.
reset_state($foreign);
admin_user();
enable();
$GLOBALS['site'] = site(['broken' => true]);
ServerSync::reconcile('admin');
ob_start();
Controller::outdated_notice();
$out = ob_get_clean();
check(strpos($out, 'notice-error') !== false && strpos($out, Controller::RETRY_ACTION) !== false && strpos($out, 'Try again') !== false, 'paused → red notice with Try again: ' . $out);
check(strpos($out, 'Open Security Header') !== false, 'the paused notice links to the module page');
$GLOBALS['site'] = site();
$GLOBALS['user']['caps'] = [];
check(stops([Controller::class, 'handle_retry']) === 'die', 'Try again without manage_options → refused');
admin_user();
$GLOBALS['nonce_ok'] = false;
check(stops([Controller::class, 'handle_retry']) === 'nonce', 'Try again without nonce → refused');
check(!has_block(), 'refused Try again wrote nothing');
$before_busy = $GLOBALS['opts'][ServerSync::STATE];
$release = hold_lock_elsewhere();
ServerSync::reconcile('admin');
ServerSync::reconcile_and_check();
ServerSync::remove('theme_switch');
$release();
check($GLOBALS['opts'][ServerSync::STATE] === $before_busy && ServerSync::busy() !== null, 'busy goes to its own option: the state is not written at all');
check(ServerSync::paused(), 'a busy lock (reconcile, Check now, theme switch) does not end the pause');
ServerSync::reconcile_and_check();
check(ServerSync::paused() && !has_block() && isset(ServerSync::state()['check']['time']), 'Check now while paused measures, writes nothing');
admin_user();
check(stops([Controller::class, 'handle_retry']) === 'redirect' && has_block(), 'authorised Try again writes and redirects back');

// ---------------------------------------------------------------- theme switch
reset_state($foreign);
admin_user();
enable();
$GLOBALS['site'] = site();
ServerSync::reconcile('test');
$GLOBALS['events'][Controller::CRON] = time();
Controller::remove_on_theme_switch();
check(file_get_contents($htaccess) === $foreign && !isset($GLOBALS['events'][Controller::CRON]), 'theme switch → block removed, foreign bytes kept, cron cleared');

echo "PASS: security-header-hooks-test\n";
