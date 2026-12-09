<?php

declare(strict_types=1);

/**
 * SecurityHeader ServerSync and Origin against a simulated site whose
 * answers follow the real .htaccess in a temporary directory: origin proof,
 * strict write with after-check and rollback (AC-4), reconcile intent from the
 * options rows, canonical URL rules, outdated reasons (AC-6), the delivery
 * check (AC-9). One teardown removes the temporary directory.
 */

require __DIR__ . '/support/security-header-sync-stubs.php';

use SFX\HtaccessBlock;
use SFX\SecurityHeader\Origin;
use SFX\SecurityHeader\ServerRules;
use SFX\SecurityHeader\ServerSync;

$htaccess = $GLOBALS['root'] . '/.htaccess';
$foreign = "# BEGIN WordPress\nRewriteEngine On\n# END WordPress\n";

// ---------------------------------------------------------------- origin echo
reset_state($foreign);
$token = Origin::issue();
$_GET = ['sfx-hc' => $token];
check(Origin::echo_value() === $token, 'issued token is echoed');
foreach (['wrong' => 'abcdef0123456789', 'crafted' => '<script>alert(1)</script>', 'empty' => '', 'array' => [$token]] as $case => $given) {
    $_GET = ['sfx-hc' => $given];
    check(Origin::echo_value() === null, "no echo for {$case}");
}
$GLOBALS['opts'][ServerSync::STATE]['tokens'][$token] = time() - 1;
$_GET = ['sfx-hc' => $token];
check(Origin::echo_value() === null, 'expired token is not echoed');
for ($i = 0; $i < 7; $i++) {
    $last = Origin::issue();
}
check(count($GLOBALS['opts'][ServerSync::STATE]['tokens']) === 5 && isset($GLOBALS['opts'][ServerSync::STATE]['tokens'][$last]), 'at most five tokens, the newest kept');

// ---------------------------------------------------------------- strict write, green
reset_state($foreign);
enable();
$GLOBALS['site'] = site();
$state = ServerSync::reconcile('test');
check(($state['last']['result'] ?? '') === 'written', 'written: ' . json_encode($state['last'] ?? null));
$read = HtaccessBlock::read($htaccess, ServerSync::MARKER);
check($read['block'] === ServerRules::apache(\SFX\SecurityHeader\HeaderSet::visitor())['lines'], 'the block equals the rules');
check(substr(file_get_contents($htaccess), -strlen($foreign)) === $foreign, 'foreign bytes kept');
check($state['last']['file']['x-frame-options']['result'] === 'ok' && $state['last']['server_may_not_apply'] === false, 'after-write: file carries the headers');
check(ServerSync::outdated() === null, 'nothing outdated after a good write');
$n = count($GLOBALS['requests']);
$state = ServerSync::reconcile('test');
check($state['last']['result'] === 'written' && count($GLOBALS['requests']) === $n, 'equal block → no write, no request, the write\'s record kept');

// ---------------------------------------------------------------- after-write classification
reset_state($foreign);
enable();
$GLOBALS['site'] = site(['drop' => ['x-frame-options']]);
$state = ServerSync::reconcile('test');
check($state['last']['result'] === 'written' && $state['last']['file']['x-frame-options']['result'] === 'missing' && $state['last']['server_may_not_apply'] === false, 'partial delivery shown as such, no rollback');
reset_state($foreign);
enable();
$GLOBALS['site'] = site(['drop' => array_keys(ServerSync::expected())]);
$state = ServerSync::reconcile('test');
check($state['last']['result'] === 'written' && $state['last']['server_may_not_apply'] === true, 'none arrived → server may not apply the block');

// ---------------------------------------------------------------- baseline refusals
reset_state($foreign);
enable();
$GLOBALS['site'] = site(['cdn' => true]);
$state = ServerSync::reconcile('test');
check($state['last']['result'] === 'refused' && $state['last']['reason'] === 'cannot_check' && file_get_contents($htaccess) === $foreign, 'no origin echo → nothing written');
$first = $state['last']['since'];
sleep(1);
$state = ServerSync::reconcile('test');
check($state['last']['since'] === $first && $state['last']['time'] > $first, 'same failure stored once (since kept)');
check(ServerSync::outdated() === 'cannot_check', 'outdated names the reason');

reset_state($foreign);
enable();
$GLOBALS['site'] = site(['catch_all' => true]);
$state = ServerSync::reconcile('test');
check($state['last']['reason'] === 'cannot_check' && strpos($state['last']['seen'], 'every address') !== false && file_get_contents($htaccess) === $foreign, 'maintenance site answering everything → refused');
reset_state($foreign);
enable();
$GLOBALS['site'] = site(['catch_all_css' => true]);
$state = ServerSync::reconcile('test');
check($state['last']['reason'] === 'cannot_check' && strpos($state['last']['seen'], 'style.css did not answer with a stylesheet') !== false, 'html answer for style.css → refused, reason in words');

// ---------------------------------------------------------------- rollback keeps a foreign change made meanwhile
reset_state($foreign);
enable();
$appended = false;
$GLOBALS['site'] = site(['broken' => true, 'hook' => static function () use ($htaccess, &$appended): void {
    if (!$appended && HtaccessBlock::read($htaccess, ServerSync::MARKER)['block'] !== null) {
        $appended = true;
        file_put_contents($htaccess, "# cache plugin line\n", FILE_APPEND);
    }
}]);
$state = ServerSync::reconcile('test');
check($state['last']['result'] === 'rolled_back' && $state['last']['reason'] === 'site_failed', 'broken site → rolled back');
check(file_get_contents($htaccess) === $foreign . "# cache plugin line\n", 'rollback removes only the block, the foreign line survives');

// Paused after a rollback (AC-15): automatic triggers make no attempt, Try again and a settings change do.
$GLOBALS['site'] = site();
$paused_bytes = file_get_contents($htaccess);
foreach (['admin', 'cron', 'check_now'] as $trigger) {
    $state = ServerSync::reconcile($trigger);
    check($state['last']['result'] === 'rolled_back' && file_get_contents($htaccess) === $paused_bytes, "paused: {$trigger} makes no attempt");
}
check(ServerSync::outdated() === 'paused', 'paused shows as outdated with its own reason');
// Risk pass gbhc8m3q: the pause is stored before the file changes, so a rollback whose outcome cannot be
// stored still makes no automatic attempt.
reset_state($foreign);
enable();
$GLOBALS['site'] = site(['broken' => true, 'hook' => static function () use ($htaccess): void {
    if (HtaccessBlock::read($htaccess, ServerSync::MARKER)['block'] !== null) {
        $GLOBALS['frozen'] = [ServerSync::STATE]; // from the broken answer on, nothing is stored
    }
}]);
ServerSync::reconcile('admin');
$GLOBALS['frozen'] = [];
check(file_get_contents($htaccess) === $foreign && ServerSync::paused(), 'rollback whose outcome could not be stored → still paused');
$GLOBALS['site'] = site();
ServerSync::reconcile('cron');
check(file_get_contents($htaccess) === $foreign, 'and the next cron run makes no attempt');
check(ServerSync::outdated() === 'not_checked', 'the unstored outcome shows as not checked');
// A pause that cannot be stored stops the write before the file changes.
reset_state($foreign);
enable();
$GLOBALS['frozen'] = [ServerSync::STATE];
ServerSync::reconcile('admin');
$GLOBALS['frozen'] = [];
check(file_get_contents($htaccess) === $foreign, 'pause cannot be stored → nothing written');
check(ServerSync::reconcile('admin')['last']['result'] === 'written' && !ServerSync::paused(), 'stored again → written, and a good write ends the stored pause');
check(ServerSync::reconcile('retry')['last']['result'] === 'written', 'Try again writes');
reset_state($foreign);
enable();
$GLOBALS['site'] = site(['broken' => true]);
ServerSync::reconcile('admin');
$GLOBALS['site'] = site();
check(ServerSync::reconcile('settings')['last']['result'] === 'written', 'a settings change tries again after a rollback');
reset_state($foreign);
enable();
$GLOBALS['site'] = site(['broken' => true]);
ServerSync::reconcile('admin');
enable(true, false);
ServerSync::reconcile('settings');
check(!ServerSync::paused() && ServerSync::outdated() === null, 'paused, then switched off with no block left → no longer paused');
// A removal the site fails after is put back, but pauses nothing: our block is not the cause (D23).
reset_state($foreign);
enable();
$GLOBALS['site'] = site();
ServerSync::reconcile('settings');
enable(true, false);
$GLOBALS['site'] = site(['broken_without' => true]);
$state = ServerSync::reconcile('settings');
check($state['last']['result'] === 'rolled_back' && !ServerSync::paused(), 'removal undone → not paused');
// A write whose undo fails is paused too, with its own reason.
reset_state($foreign);
enable();
$GLOBALS['site'] = site(['broken' => true]);
HtaccessBlock::$writer = static function ($fh, string $bytes, bool $restore = false) {
    static $n = 0;
    return ++$n === 2 ? false : fwrite($fh, $bytes);
};
ServerSync::reconcile('admin');
HtaccessBlock::$writer = null;
check(ServerSync::paused() && ServerSync::outdated() === 'paused_rollback_failed', 'failed undo after a write → paused, reason says the undo failed');
// PR #134 review: no check request keeps more than the 64 KB the checks read (memory only; the transfer is not cut).
check(($GLOBALS['request_limits'] ?? []) !== [] && !in_array(null, $GLOBALS['request_limits'], true) && max($GLOBALS['request_limits']) <= 65536, 'check requests keep at most 64 KB');
$stuck = file_get_contents($htaccess);
// Gate B pass 6: Try again keeps the pause it started with until it succeeds, so an outcome that cannot be stored
// leaves no automatic attempt behind.
$GLOBALS['site'] = site(['broken' => true, 'hook' => static function (): void {
    $GLOBALS['frozen'] = [ServerSync::STATE]; // from the first request on, nothing is stored
}]);
ServerSync::reconcile('retry');
$GLOBALS['frozen'] = [];
check(ServerSync::paused() && file_get_contents($htaccess) === $foreign, 'Try again whose outcome cannot be stored → block out, still paused');
$GLOBALS['site'] = site();
ServerSync::reconcile('cron');
check(file_get_contents($htaccess) === $foreign, 'and the next cron run makes no attempt');
// Try again whose write fails leaves the file as it was and keeps the pause.
HtaccessBlock::$writer = static function ($fh, string $bytes, bool $restore = false) {
    return $restore ? fwrite($fh, $bytes) : false;
};
$state = ServerSync::reconcile('retry');
HtaccessBlock::$writer = null;
check($state['last']['result'] === 'failed' && ServerSync::paused() && file_get_contents($htaccess) === $foreign, 'Try again whose write fails → still paused: ' . json_encode($state['last']));
file_put_contents($htaccess, $stuck);
$GLOBALS['site'] = site(['broken' => true]);
// Try again with the failed block still in place checks the site again; still failing → the block goes, paused again.
$state = ServerSync::reconcile('retry');
check($state['last']['result'] === 'rolled_back' && ServerSync::paused() && file_get_contents($htaccess) === $foreign, 'Try again on a still failing site: checked, block taken out, paused again');
check(($state['last']['seen_after_rollback'] ?? null) !== null && ($state['paused']['reason'] ?? '') === 'site_failed', 'the removal is checked after, and a 500 is named a server error');
file_put_contents($htaccess, $stuck);
$GLOBALS['site'] = site();
check(ServerSync::reconcile('retry')['last']['result'] === 'current' && !ServerSync::paused() && ServerSync::outdated() === null, 'Try again on a recovered site: checked, block current');
// A failed check that is no server error (PHP's proof missing) pauses with a reason that does not blame the lines.
reset_state($foreign);
enable();
$GLOBALS['site'] = site(['cdn_with_block' => true]);
ServerSync::reconcile('admin');
check(ServerSync::paused() && ServerSync::outdated() === 'paused_check_failed', 'proof missing after the write → paused, check_failed: ' . json_encode(ServerSync::state()['last']));
check(ServerSync::state()['last']['reason'] === 'check_failed', 'the last record says check_failed too, not site_failed');
// Fail closed: with the state unreadable, Check now while paused writes nothing into the state.
$paused_state = $GLOBALS['opts'][ServerSync::STATE];
$GLOBALS['wpdb']->fail = true;
ServerSync::reconcile_and_check();
$GLOBALS['wpdb']->fail = false;
check($GLOBALS['opts'][ServerSync::STATE] === $paused_state, 'state unreadable → no state write (the pause cannot be lost to a stale copy)');
// An unchecked write stays "not checked" even when a busy note comes after it.
$state = ServerSync::state();
$state['last']['result'] = 'write_started';
$state['last']['time'] = 100;
unset($state['paused']);
$GLOBALS['opts'][ServerSync::STATE] = $state;
$GLOBALS['opts'][ServerSync::BUSY] = ['time' => 200, 'trigger' => 'admin'];
check(ServerSync::outdated() === 'not_checked', 'a later busy note does not hide an unchecked write');
unset($GLOBALS['opts'][ServerSync::BUSY]);
$GLOBALS['opts'][ServerSync::STATE] = $paused_state;
$GLOBALS['site'] = site();
file_put_contents($htaccess, $foreign);
ServerSync::reconcile('cron');
check(ServerSync::paused(), 'still paused for cron');
check(file_get_contents($htaccess) === $foreign, 'paused: cron wrote nothing');
// Records written by others keep the pause: only Try again or a settings change end it.
$state = ServerSync::state();
check(!empty($state['paused']), 'pause is its own state entry');
// A later reconcile keeps what the write recorded: "written" with its file rows, and "write_started" (never checked).
reset_state($foreign);
enable();
$GLOBALS['site'] = site();
$written = ServerSync::reconcile('settings')['last'];
check(ServerSync::reconcile('admin')['last'] === $written, 'block current → the write\'s record stays');
$state = ServerSync::state();
$state['last']['result'] = 'write_started';
$GLOBALS['opts'][ServerSync::STATE] = $state;
check(ServerSync::reconcile('admin')['last']['result'] === 'write_started' && ServerSync::outdated() === 'not_checked', 'written but never checked stays "not checked"');
// Settings changed while the site was being checked: publish what is wanted now, or nothing.
reset_state($foreign);
enable();
$flipped = false;
$GLOBALS['site'] = site(['hook' => static function (string $url) use (&$flipped): void {
    if (!$flipped && strpos($url, 'sfx-hc=') !== false) {
        $flipped = true;
        enable(true, false); // switched off by another request during the baseline
    }
}]);
ServerSync::reconcile('settings');
check(file_get_contents($htaccess) === $foreign, 'switched off during the baseline → nothing published');
reset_state($foreign);
enable();
$changed = false;
$GLOBALS['site'] = site(['hook' => static function (string $url) use (&$changed): void {
    if (!$changed && strpos($url, 'sfx-hc=') !== false) {
        $changed = true;
        $GLOBALS['opts']['sfx_csp'] = "default-src 'self'";
    }
}]);
ServerSync::reconcile('settings');
check(strpos(file_get_contents($htaccess), "default-src 'self'") !== false, 'CSP changed during the baseline → the new value is published');
unset($GLOBALS['opts']['sfx_csp']);
// A published but unchecked write is completed by a successful Check now.
reset_state($foreign);
enable();
$GLOBALS['site'] = site();
ServerSync::reconcile('settings');
$state = ServerSync::state();
$state['last']['result'] = 'write_started';
$GLOBALS['opts'][ServerSync::STATE] = $state;
$GLOBALS['site'] = site(['reference_status' => 503]);
check(ServerSync::reconcile_and_check()['last']['result'] === 'write_started', 'unchecked write + Check now whose PHP answer is 503 (proof present) → still not checked');
// The same, with one failed database read while "not checked" is stored: an older good check must not count.
$state = ServerSync::state();
$state['check'] = ['time' => 1, 'url' => 'https://site.test/', 'result' => 'checked', 'reason' => '', 'rows' => []];
$GLOBALS['opts'][ServerSync::STATE] = $state;
$GLOBALS['site'] = site(['reference_status' => 503, 'hook' => static function (string $url): void {
    if (strpos($url, '/style.css') === false && strpos($url, 'sfx-hc=') !== false) {
        $GLOBALS['wpdb']->fail_once = true; // the next read is the one that stores "not checked"
    }
}]);
check(ServerSync::reconcile_and_check()['last']['result'] === 'write_started', 'one failed read while storing the check → an older good check does not complete the write');
$GLOBALS['wpdb']->fail_once = false;
$GLOBALS['site'] = site(['css_status' => 503]);
check(ServerSync::reconcile_and_check()['last']['result'] === 'write_started', 'unchecked write + Check now that could not read style.css → still not checked');
$GLOBALS['site'] = site();
check(ServerSync::reconcile_and_check()['last']['result'] === 'written' && ServerSync::outdated() === null, 'unchecked write + successful Check now → written');
// A failure without an outage keeps the automatic retry.
reset_state($foreign);
enable();
$GLOBALS['site'] = site();
chmod($htaccess, 0444);
check(ServerSync::reconcile('admin')['last']['reason'] === 'not_writable', 'read-only → refused');
chmod($htaccess, 0644);
check(ServerSync::reconcile('admin')['last']['result'] === 'written', 'read-only fixed → the next admin reconcile writes');

// Update that breaks: the previous block comes back byte for byte.
reset_state($foreign);
enable();
$GLOBALS['site'] = site();
ServerSync::reconcile('test');
$good = file_get_contents($htaccess);
$GLOBALS['opts']['sfx_csp'] = "default-src 'none'";
$GLOBALS['site'] = site(['broken' => true]);
$GLOBALS['site'] = (static function () use ($htaccess, $good) {
    return static function (string $url) use ($htaccess, $good) {
        return file_get_contents($htaccess) === $good ? site()($url) : [500, [], 'broken'];
    };
})();
$state = ServerSync::reconcile('test');
check($state['last']['result'] === 'rolled_back' && file_get_contents($htaccess) === $good, 'failed update → previous block restored exactly');

// ---------------------------------------------------------------- interrupted after publishing
reset_state($foreign);
enable();
$GLOBALS['site'] = static function (string $url) use ($htaccess) {
    if (HtaccessBlock::read($htaccess, ServerSync::MARKER)['block'] !== null) {
        throw new RuntimeException('process killed');
    }

    return site()($url);
};
try {
    ServerSync::reconcile('test');
    check(false, 'expected the simulated kill');
} catch (RuntimeException $e) {
}
check($GLOBALS['opts'][ServerSync::STATE]['last']['result'] === 'write_started' && ServerSync::outdated() === 'not_checked', 'interrupted write stays write_started → not checked');

// ---------------------------------------------------------------- intent from the rows
reset_state($foreign);
enable(true, false);
$GLOBALS['stale'][ServerSync::SWITCH] = '1';                       // cache says on, row says off
$GLOBALS['site'] = site();
ServerSync::reconcile('test');
check(file_get_contents($htaccess) === $foreign, 'row says off → no write despite a stale cache');

reset_state($foreign);
enable();
$GLOBALS['site'] = site();
ServerSync::reconcile('test');
enable(false, true);                                               // module disabled in the row
$GLOBALS['stale']['sfx_general_options'] = ['enable_security_header' => 1];
$state = ServerSync::reconcile('test');
check($state['last']['result'] === 'removed' && file_get_contents($htaccess) === $foreign, 'intent off → block removed, checked');

reset_state($foreign);
enable();
ServerSync::reconcile('test');
$with_block = file_get_contents($htaccess);
$kept = $GLOBALS['opts'][ServerSync::STATE];
$GLOBALS['wpdb']->fail = true;
ServerSync::reconcile('test');
$GLOBALS['wpdb']->fail = false;
check($GLOBALS['opts'][ServerSync::STATE] === $kept && file_get_contents($htaccess) === $with_block, 'failed reads → nothing touched, not even the state (fail closed)');

// switch off with a read-only file → outdated
enable(true, false);
chmod($htaccess, 0444);
if (!is_writable($htaccess)) {
    $state = ServerSync::reconcile('test');
    check($state['last']['result'] === 'failed' && ServerSync::outdated() === 'not_writable', 'switch off, read-only file → outdated with reason');
}
chmod($htaccess, 0644);

// ---------------------------------------------------------------- outdated without a run
reset_state($foreign);
enable();
check(ServerSync::outdated() === 'missing', 'switch on, block missing → outdated');
$GLOBALS['multisite'] = true;
$state = ServerSync::reconcile('test');
check($state['last']['reason'] === 'multisite' && file_get_contents($htaccess) === $foreign, 'multisite → nothing written');
file_put_contents($htaccess, "# BEGIN SFX Security Headers\nHeader set X-Old 1\n# END SFX Security Headers\n" . $foreign);
check(ServerSync::outdated() === 'multisite', 'multisite with a block left from before → shown, to be removed by hand');
file_put_contents($htaccess, $foreign);
$GLOBALS['multisite'] = false;
$GLOBALS['is_apache'] = false;
$GLOBALS['is_nginx'] = true;
check(ServerSync::outdated() === null && ServerSync::reconcile('test')['last']['reason'] === 'server', 'nginx → no write, no outdated notice');
// WP-CLI and system cron carry no SERVER_SOFTWARE: the server is unknowable there, not "not Apache".
reset_state($foreign);
enable();
$GLOBALS['is_nginx'] = false;
unset($_SERVER['SERVER_SOFTWARE']);
$state = ServerSync::reconcile('test');
check(!isset($state['last']) && file_get_contents($htaccess) === $foreign, 'CLI without a server → nothing written, no "server" refusal recorded');
$_SERVER['SERVER_SOFTWARE'] = 'Caddy';
check(ServerSync::reconcile('test')['last']['reason'] === 'server', 'a named non-Apache server is still refused');
unset($_SERVER['SERVER_SOFTWARE']);
$GLOBALS['is_apache'] = true;
$GLOBALS['is_nginx'] = false;

// ---------------------------------------------------------------- canonical URL
reset_state($foreign);
$GLOBALS['site'] = site(['redirects' => ['https://site.test/' => '/de', 'https://site.test/de' => 'https://site.test/de/']]);
check(Origin::canonical_url() === ['url' => 'https://site.test/de/', 'reason' => ''], 'two same-origin hops followed');
$GLOBALS['site'] = site(['redirects' => ['https://site.test/' => '/a', 'https://site.test/a' => '/b', 'https://site.test/b' => '/c']]);
check(Origin::canonical_url()['url'] === null, 'three hops refused');
foreach (['other host' => 'https://cdn.test/', 'scheme change' => 'http://site.test/de/', 'other port' => 'https://site.test:8443/de/'] as $case => $to) {
    $GLOBALS['site'] = site(['redirects' => ['https://site.test/' => $to]]);
    check(Origin::canonical_url() === ['url' => null, 'reason' => 'off_site_redirect'], "{$case} refused");
}

// ---------------------------------------------------------------- the delivery check (Check now)
reset_state($foreign);
enable();
$GLOBALS['site'] = site(['hit' => true]);
$state = ServerSync::reconcile_and_check();
check($state['last']['result'] === 'written' && $state['check']['result'] === 'checked' && $state['check']['cache'] === 'observed', 'check now writes and measures in one lock hold');
check($state['check']['rows']['x-frame-options']['page']['result'] === 'ok' && $state['check']['rows']['x-frame-options']['file']['result'] === 'ok', 'cached page and file green');
enable(true, false);
HtaccessBlock::remove($htaccess, ServerSync::MARKER, false);
enable();
$GLOBALS['opts'][ServerSync::SWITCH] = '';
$state = ServerSync::reconcile_and_check();
check($state['check']['rows']['x-frame-options']['page']['result'] === 'missing', 'switch off: the cached page lacks the headers → missing');
$GLOBALS['site'] = site(['cdn' => true, 'hit' => true]);
check(ServerSync::reconcile_and_check()['check']['reason'] === 'origin', 'no origin echo → check not done');

echo "PASS: security-header-server-sync-test\n";
