<?php

declare(strict_types=1);

/**
 * Shared by the Security Header sync tests: WordPress stubs, a temporary
 * site root with its one teardown, and a simulated site whose answers follow
 * the real .htaccess there (see site()).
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
    if (in_array($name, $GLOBALS['frozen'] ?? [], true)) {
        return false; // a write the database refused
    }
    $GLOBALS['opts'][$name] = $value;

    return true;
}

function esc_url_raw($url)
{
    return $url;
}

if (!function_exists('__')) {
    function __($text, $domain = 'default')
    {
        return $text;
    }
}

if (!function_exists('wp_cache_delete')) {
    function wp_cache_delete($key, $group = ''): bool
    {
        $GLOBALS['cache_deleted'][] = $group . ':' . $key;
        return true;
    }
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
    $GLOBALS['request_limits'][] = $args['limit_response_size'] ?? null;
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
    /** Fail only the next read. */
    public bool $fail_once = false;

    public function prepare(string $q, ...$args): string
    {
        return (string) $args[0];
    }

    public function get_var(string $name)
    {
        if ($this->fail_once) {
            $this->fail_once = false;
            $this->last_error = 'gone away';
            return null;
        }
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
    require_once __DIR__ . "/../../inc/{$c}.php";
}
foreach (['Settings', 'HeaderSet', 'ServerRules', 'Origin', 'StatusPanel', 'ServerSync'] as $c) {
    require_once __DIR__ . "/../../inc/SecurityHeader/{$c}.php";
}

use SFX\HtaccessBlock;
use SFX\SecurityHeader\Origin;
use SFX\SecurityHeader\ServerRules;
use SFX\SecurityHeader\ServerSync;

$GLOBALS['root'] = sys_get_temp_dir() . '/sfx-sync-test-' . bin2hex(random_bytes(6));
register_shutdown_function(static function (): void {
    @unlink($GLOBALS['root'] . '/.htaccess');
    @unlink($GLOBALS['root'] . '/hold-lock.php');
    @rmdir($GLOBALS['root']);
});
if (!mkdir($GLOBALS['root']) || !is_dir($GLOBALS['root'])) {
    fwrite(STDERR, "FAIL: temp dir\n");
    exit(1);
}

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
        if ((!empty($o['broken']) && $has_block) || (!empty($o['broken_without']) && !$has_block)) {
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
        if (isset($q['sfx-hc']) && !empty($o['reference_status']) && substr($path, -10) !== '/style.css') {
            return [(int) $o['reference_status'], ['content-type' => 'text/html', 'x-sfx-origin-check' => (string) $q['sfx-hc']], 'Service Unavailable'];
        }
        if (substr($path, -10) === '/style.css' && !empty($o['css_status'])) {
            return [(int) $o['css_status'], ['content-type' => 'text/html'], 'Service Unavailable'];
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
        if ($echo !== null && empty($o['cdn']) && !(!empty($o['cdn_with_block']) && $has_block)) {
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
