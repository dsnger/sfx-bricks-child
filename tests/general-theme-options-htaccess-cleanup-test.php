<?php

declare(strict_types=1);

/**
 * Removing the Security Header block while that module is disabled (plan
 * Task 7, AC-12): General Theme Options removes it on an administrator's
 * admin request and by its own daily cron, which re-reads intent inside the
 * lock; a failure is shown with the reason and the lines to delete, only to
 * users allowed on theme settings; multisite is never touched.
 */

require __DIR__ . '/support/security-header-admin-stubs.php';
require_once __DIR__ . '/../inc/DataPurge.php';
require_once __DIR__ . '/../inc/GeneralThemeOptions/Controller.php';

use SFX\GeneralThemeOptions\Controller as General;
use SFX\HtaccessBlock;
use SFX\SecurityHeader\ServerSync;

$htaccess = $GLOBALS['root'] . '/.htaccess';
$foreign = "# BEGIN WordPress\nRewriteEngine On\n# END WordPress\n";

/** A site whose module wrote its block, then got disabled in General Theme Options. */
function disabled_with_block(): void
{
    global $foreign;
    reset_state($foreign);
    $GLOBALS['user'] = ['caps' => ['manage_options'], 'roles' => ['sfx_owner']];
    $GLOBALS['admin'] = true;
    $GLOBALS['cron'] = false;
    $GLOBALS['multisite'] = false;
    $GLOBALS['events'] = [];
    $GLOBALS['wpdb']->fail = false;
    enable();
    $GLOBALS['site'] = site();
    ServerSync::reconcile('test');
    check(HtaccessBlock::read($GLOBALS['root'] . '/.htaccess', ServerSync::MARKER)['block'] !== null, 'fixture: block written');
    enable(false, true);
    $GLOBALS['events'][General::HTACCESS_CLEANUP] = time();
    $GLOBALS['events'][Controller_CRON] = time();
    reset_left();
}

const Controller_CRON = 'sfx_security_header_reconcile_daily';

function reset_left(): void
{
    $p = new ReflectionProperty(General::class, 'htaccess_left');
    if (PHP_VERSION_ID < 80100) {
        $p->setAccessible(true); // required on 8.0 (CI's floor), deprecated from 8.5
    }
    $p->setValue(null, null);
}

function admin_request(): void
{
    $general = (new ReflectionClass(General::class))->newInstanceWithoutConstructor();
    $general->handle_security_header();
}

function notice(): string
{
    ob_start();
    General::htaccess_notice();

    return (string) ob_get_clean();
}

// ---------------------------------------------------------------- admin request
disabled_with_block();
$GLOBALS['admin'] = false;
admin_request();
check(HtaccessBlock::read($htaccess, ServerSync::MARKER)['block'] !== null, 'frontend request → nothing removed');
$GLOBALS['admin'] = true;
$GLOBALS['user']['caps'] = [];
admin_request();
check(HtaccessBlock::read($htaccess, ServerSync::MARKER)['block'] !== null, 'admin request without manage_options → nothing removed');
$GLOBALS['user']['caps'] = ['manage_options'];
admin_request();
check(file_get_contents($htaccess) === $foreign, 'module disabled, block present → removed on the admin request, other bytes kept');
check(!isset($GLOBALS['opts'][ServerSync::STATE]) && $GLOBALS['events'] === [], 'state deleted, both cron events cleared after the removal');
check(!isset($GLOBALS['opts'][ServerSync::SWITCH]), 'the switch is deleted with the module options');
check(notice() === '', 'no notice after a removal');

// ---------------------------------------------------------------- failure on disable
disabled_with_block();
unset($GLOBALS['events'][General::HTACCESS_CLEANUP]);
chmod($htaccess, 0444);
if (!is_writable($htaccess)) {
    $n = count($GLOBALS['requests']);
    admin_request();
    check(HtaccessBlock::read($htaccess, ServerSync::MARKER)['block'] !== null && count($GLOBALS['requests']) === $n, 'read-only → nothing removed, no request');
    check(isset($GLOBALS['events'][General::HTACCESS_CLEANUP]), 'failure schedules the daily cleanup');
    check(isset($GLOBALS['opts'][ServerSync::STATE]), 'failure keeps the state');
    $out = notice();
    check(strpos($out, 'could not be removed: the .htaccess is not writable') !== false, 'notice gives the reason');
    check(strpos($out, '# BEGIN SFX Security Headers') !== false && strpos($out, 'Header always set X-Frame-Options &quot;SAMEORIGIN&quot;') !== false, 'notice lists the lines to delete, escaped');
    $GLOBALS['user']['roles'] = ['administrator'];
    check(notice() === '', 'manage_options user excluded by SFX_THEME_ADMINS sees no notice');
}
chmod($htaccess, 0644);

// ---------------------------------------------------------------- cron
disabled_with_block();
$GLOBALS['admin'] = false;
$GLOBALS['cron'] = true;
General::cleanup_htaccess_by_cron();
check(file_get_contents($htaccess) === $foreign && $GLOBALS['events'] === [], 'cron-only request, module disabled → removed, events cleared');

disabled_with_block();
enable(true, true);                                           // enabled again before the cron ran
$with_block = file_get_contents($htaccess);
General::cleanup_htaccess_by_cron();
check(file_get_contents($htaccess) === $with_block && !isset($GLOBALS['events'][General::HTACCESS_CLEANUP]), 're-enabled with the switch on → nothing removed, cleanup unscheduled');

disabled_with_block();
$GLOBALS['stale']['sfx_general_options'] = ['enable_security_header' => 1];   // cache says enabled, row says disabled
$GLOBALS['stale'][ServerSync::SWITCH] = '1';
General::cleanup_htaccess_by_cron();
check(file_get_contents($htaccess) === $foreign, 'intent read from the rows, not a stale cache');

disabled_with_block();
$with_block = file_get_contents($htaccess);
$GLOBALS['wpdb']->fail = true;
General::cleanup_htaccess_by_cron();
$GLOBALS['wpdb']->fail = false;
check(file_get_contents($htaccess) === $with_block && isset($GLOBALS['events'][General::HTACCESS_CLEANUP]), 'failed intent read → nothing removed, event kept');

disabled_with_block();
$release = hold_lock_elsewhere();
General::cleanup_htaccess_by_cron();
$release();
check(file_get_contents($htaccess) === $with_block && isset($GLOBALS['events'][General::HTACCESS_CLEANUP]), 'lock held elsewhere → nothing removed, event kept');

// ---------------------------------------------------------------- multisite
disabled_with_block();
unset($GLOBALS['events'][General::HTACCESS_CLEANUP]);
$GLOBALS['multisite'] = true;
admin_request();
check(file_get_contents($htaccess) === $with_block && !isset($GLOBALS['events'][General::HTACCESS_CLEANUP]), 'multisite → file untouched, no cleanup event');
check(strpos(notice(), 'on multisite the theme does not change server files') !== false && strpos(notice(), '# END SFX Security Headers') !== false, 'multisite → notice with the lines to delete');
$GLOBALS['multisite'] = false;

echo "PASS: general-theme-options-htaccess-cleanup-test\n";
