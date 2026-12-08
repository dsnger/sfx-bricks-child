<?php

declare(strict_types=1);

/**
 * SecurityHeader ServerSync and Origin against a simulated site whose
 * answers follow the real .htaccess in a temporary directory: origin proof,
 * strict write with after-check and rollback (AC-4), reconcile intent from the
 * options rows, canonical URL rules, outdated reasons (AC-6), the delivery
 * check (AC-9). One teardown removes the temporary directory.
 */

$GLOBALS['opts'] = [];
$GLOBALS['stale'] = [];        // get_option() answers from a cache that is older than the row
$GLOBALS['is_apache'] = true;
$GLOBALS['is_nginx'] = false;
$GLOBALS['multisite'] = false;
$GLOBALS['site'] = null;       // fn(string $url): array{0: int, 1: array, 2: string}
$GLOBALS['requests'] = [];

function get_option($name, $default = false)
{
    if (array_key_exists($name, $GLOBALS['stale'])) {
        return $GLOBALS['stale'][$name];
    }

    return array_key_exists($name, $GLOBALS['opts']) ? $GLOBALS['opts'][$name] : $default;
}

function update_option($name, $value, $autoload = null): bool
{
    $GLOBALS['opts'][$name] = $value;

    return true;
}

function esc_url_raw($url)
{
    return $url;
}

function is_multisite(): bool
{
    return $GLOBALS['multisite'];
}

function apply_filters($hook, $value)
{
    return $value;
}

function home_url($path = '')
{
    return 'https://site.test' . $path;
}

function get_stylesheet_uri()
{
    return 'https://site.test/wp-content/themes/sfx-bricks-child/style.css';
}

function get_home_path()
{
    return $GLOBALS['root'] . '/';
}

function maybe_unserialize($value)
{
    return is_string($value) && ($u = @unserialize($value)) !== false ? $u : $value;
}

final class WP_Error
{
    public function __construct(private string $message)
    {
    }

    public function get_error_message(): string
    {
        return $this->message;
    }
}

function is_wp_error($thing): bool
{
    return $thing instanceof WP_Error;
}

function wp_remote_get($url, $args = [])
{
    $GLOBALS['requests'][] = $url;
    $answer = ($GLOBALS['site'])($url);
    if ($answer instanceof WP_Error) {
        return $answer;
    }
    [$status, $headers, $body] = $answer;

    return ['response' => ['code' => $status], 'headers' => $headers, 'body' => $body];
}

function wp_remote_retrieve_headers($r)
{
    return $r['headers'];
}

function wp_remote_retrieve_response_code($r)
{
    return $r['response']['code'];
}

function wp_remote_retrieve_body($r)
{
    return $r['body'];
}

final class TestWpdb
{
    public string $options = 'wp_options';
    public string $last_error = '';
    public bool $fail = false;

    public function prepare(string $q, ...$args): string
    {
        return (string) $args[0];
    }

    public function get_var(string $name)
    {
        $this->last_error = $this->fail ? 'gone away' : '';
        if ($this->fail || !array_key_exists($name, $GLOBALS['opts'])) {
            return null;
        }
        $v = $GLOBALS['opts'][$name];

        return is_array($v) ? serialize($v) : (string) $v;
    }
}
$GLOBALS['wpdb'] = new TestWpdb();

foreach (['Challenge', 'HtaccessBlock', 'HeaderDelivery', 'PageCache'] as $c) {
    require_once __DIR__ . "/../inc/{$c}.php";
}
foreach (['HeaderSet', 'ServerRules', 'Origin', 'ServerSync'] as $c) {
    require_once __DIR__ . "/../inc/SecurityHeader/{$c}.php";
}

use SFX\HtaccessBlock;
use SFX\SecurityHeader\Origin;
use SFX\SecurityHeader\ServerRules;
use SFX\SecurityHeader\ServerSync;

$GLOBALS['root'] = sys_get_temp_dir() . '/sfx-sync-test-' . bin2hex(random_bytes(6));
register_shutdown_function(static function (): void {
    @unlink($GLOBALS['root'] . '/.htaccess');
    @rmdir($GLOBALS['root']);
});
if (!mkdir($GLOBALS['root']) || !is_dir($GLOBALS['root'])) {
    fwrite(STDERR, "FAIL: temp dir\n");
    exit(1);
}
$htaccess = $GLOBALS['root'] . '/.htaccess';
$foreign = "# BEGIN WordPress\nRewriteEngine On\n# END WordPress\n";

function check($condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
}

/** The headers the theme's block would add, read from the file as Apache would. */
function block_headers(): array
{
    $read = HtaccessBlock::read($GLOBALS['root'] . '/.htaccess', ServerSync::MARKER);
    $out = [];
    foreach ($read['block'] ?? [] as $line) {
        if (preg_match('/^Header always set (\S+) "(.*)"$/', $line, $m) === 1) {
            $out[strtolower($m[1])] = stripcslashes(str_replace('%%', '%', $m[2]));
        }
    }

    return $out;
}

/**
 * A site: PHP answers with the module's headers (+ origin echo); a cached
 * page and style.css are files that get only the block's headers.
 * Options: cdn (page answers come from a cache, no echo), broken (block
 * present → 500), catch_all (every path 200), drop (header names the server
 * does not apply), hit (plain page is a cache hit), redirects.
 */
function site(array $o = []): callable
{
    return static function (string $url) use ($o) {
        if (isset($o['hook'])) {
            ($o['hook'])($url);
        }
        $p = parse_url($url);
        parse_str($p['query'] ?? '', $q);
        $path = $p['path'] ?? '/';
        $host = $p['scheme'] . '://' . $p['host'] . (isset($p['port']) ? ':' . $p['port'] : '');
        $has_block = HtaccessBlock::read($GLOBALS['root'] . '/.htaccess', ServerSync::MARKER)['block'] !== null;
        if (!empty($o['broken']) && $has_block) {
            return [500, [], 'Internal Server Error'];
        }
        foreach ($o['redirects'] ?? [] as $from => $to) {
            if ($host . $path === $from) {
                return [301, ['location' => $to], ''];
            }
        }
        $file = array_diff_key(block_headers(), array_flip($o['drop'] ?? []));
        if (strpos($path, 'sfx-security-header-missing-') !== false) {
            return !empty($o['catch_all']) ? [200, ['content-type' => 'text/html'], '<html>maintenance</html>'] : [404, ['content-type' => 'text/html'], 'not found'];
        }
        if (substr($path, -10) === '/style.css') {
            return !empty($o['catch_all_css']) ? [200, ['content-type' => 'text/html'], '<html>maintenance</html>'] : [200, $file + ['content-type' => 'text/css'], 'body{}'];
        }
        if (!isset($q['sfx-hc']) && !isset($q['sfx-rc']) && !empty($o['hit'])) {
            return [200, $file + ['cf-cache-status' => 'HIT', 'content-type' => 'text/html'], '<html>cached</html>'];
        }
        $headers = ['content-type' => 'text/html'];
        foreach (\SFX\SecurityHeader\HeaderSet::visitor() as $n => $v) {
            $headers[strtolower($n)] = $v;
        }
        $_GET = $q;
        $echo = Origin::echo_value();
        if ($echo !== null && empty($o['cdn'])) {
            $headers['x-sfx-origin-check'] = $echo;
        }

        return [200, $headers, '<html>php</html>'];
    };
}

function enable(bool $module = true, bool $switch = true): void
{
    $GLOBALS['opts']['sfx_general_options'] = ['enable_security_header' => $module ? 1 : 0];
    $GLOBALS['opts'][ServerSync::SWITCH] = $switch ? '1' : '';
}

function reset_state(string $content): void
{
    file_put_contents($GLOBALS['root'] . '/.htaccess', $content);
    $GLOBALS['opts'] = [];
    $GLOBALS['stale'] = [];
    $GLOBALS['requests'] = [];
}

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
check($state['last']['result'] === 'current' && count($GLOBALS['requests']) === $n, 'equal block → no write, no request');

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
check($state['last']['reason'] === 'cannot_check' && strpos($state['last']['seen'], 'not_css') !== false, 'html answer for style.css → refused');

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
$GLOBALS['wpdb']->fail = true;
$state = ServerSync::reconcile('test');
$GLOBALS['wpdb']->fail = false;
check($state['last']['reason'] === 'intent_unreadable' && file_get_contents($htaccess) === $with_block, 'failed intent read → nothing touched');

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
$GLOBALS['multisite'] = false;
$GLOBALS['is_apache'] = false;
$GLOBALS['is_nginx'] = true;
check(ServerSync::outdated() === null && ServerSync::reconcile('test')['last']['reason'] === 'server', 'nginx → no write, no outdated notice');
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
