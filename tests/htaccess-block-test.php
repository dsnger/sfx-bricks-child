<?php

declare(strict_types=1);

/**
 * SFX\HtaccessBlock: only the theme's own marked block changes (AC-14),
 * writes are in place under flock with an identity re-check, damaged markers
 * refuse, the D7 lock is re-entrant in one request and exclusive across
 * processes, intent reads come from the options row, and the status-only
 * removal check puts the block back when the site broke (AC-4, D22).
 * Works in temporary directories only; one teardown removes them.
 */

$GLOBALS['test_multisite'] = false;
$GLOBALS['test_http'] = [];      // queue of status codes for wp_remote_get
$GLOBALS['test_http_urls'] = [];

function is_multisite(): bool
{
    return $GLOBALS['test_multisite'];
}

function apply_filters($hook, $value)
{
    return $value;
}

function wp_remote_get($url, $args = [])
{
    $GLOBALS['test_http_urls'][] = $url;
    $status = array_shift($GLOBALS['test_http']);
    if ($status === null) {
        throw new RuntimeException('unexpected request ' . $url);
    }

    return ['response' => ['code' => $status]];
}

function is_wp_error($thing): bool
{
    return false;
}

function wp_remote_retrieve_response_code($response)
{
    return $response['response']['code'];
}

function maybe_unserialize($value)
{
    $u = @unserialize($value);

    return $u === false && $value !== 'b:0;' ? $value : $u;
}

final class TestWpdb
{
    public string $options = 'wp_options';
    public string $last_error = '';
    public array $rows = [];
    public bool $fail = false;

    public function prepare(string $query, ...$args): string
    {
        return json_encode([$query, $args]);
    }

    public function get_var(string $prepared)
    {
        [, $args] = json_decode($prepared, true);
        $this->last_error = $this->fail ? 'Lost connection' : '';
        if ($this->fail) {
            return null;
        }

        return $this->rows[$args[0]] ?? null;
    }
}

$GLOBALS['wpdb'] = new TestWpdb();

require_once __DIR__ . '/../inc/HtaccessBlock.php';

use SFX\HtaccessBlock;

$tmp = sys_get_temp_dir() . '/sfx-htaccess-test-' . bin2hex(random_bytes(6));
register_shutdown_function(static function () use ($tmp): void {
    foreach (glob($tmp . '/{,.}*', GLOB_BRACE) ?: [] as $f) {
        if (is_file($f) || is_link($f)) {
            unlink($f);
        }
    }
    if (is_dir($tmp)) {
        @chmod($tmp, 0755);
        rmdir($tmp);
    }
});
if (!mkdir($tmp, 0755) || !is_dir($tmp)) {
    fwrite(STDERR, "FAIL: cannot create temp dir\n");
    exit(1);
}

function check($condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
}

const M = 'SFX Security Headers';
$lines = ['<IfModule mod_headers.c>', 'Header always set X-Test "1"', '</IfModule>'];

$wp = "# BEGIN WordPress\r\n<IfModule mod_rewrite.c>\r\nRewriteEngine On\r\n</IfModule>\r\n# END WordPress\r\n";
$wpfc = "# BEGIN WpFastestCache\r\nRewriteRule ^(.*) /wp-content/cache/all/$1/index.html [L]\r\n# END WpFastestCache\r\n";
$hand = "Header always set X-Frame-Options DENY\r\n# hand line without final newline";
$fixture = $wpfc . $wp . $hand;

$path = $tmp . '/.htaccess';

// ---------------------------------------------------------------- create, update, remove: outside bytes identical
file_put_contents($path, $fixture);
$ino = fileinode($path);
$mode = fileperms($path);
$r = HtaccessBlock::put($path, M, $lines);
check($r['ok'] && $r['reason'] === '' && $r['created'] === false, 'put on existing file');
$after = file_get_contents($path);
$block = "# BEGIN SFX Security Headers\r\n" . implode("\r\n", $lines) . "\r\n# END SFX Security Headers\r\n";
check($after === $block . $fixture, 'new block prepended with the file\'s CRLF, foreign bytes identical');
clearstatcache();
check(fileinode($path) === $ino && fileperms($path) === $mode, 'inode and mode unchanged (in-place write)');

$read = HtaccessBlock::read($path, M);
check($read['markers'] === 'valid' && $read['block'] === $lines && $read['eol'] === "\r\n", 'read finds the block');

$lines2 = ['<IfModule mod_headers.c>', 'Header always set X-Test "2"', '</IfModule>'];
$r = HtaccessBlock::put($path, M, $lines2);
check($r['ok'] && $r['previous'] === $lines, 'update reports the previous block');
check(file_get_contents($path) === str_replace('"1"', '"2"', $block) . $fixture, 'update in place, foreign bytes identical');

$r = HtaccessBlock::remove($path, M, false);
check($r['ok'] && file_get_contents($path) === $fixture, 'remove restores the exact original bytes');

// Block in the middle of the file (moved there by someone else) is replaced where it is.
file_put_contents($path, $wp . $block . $hand);
HtaccessBlock::put($path, M, $lines2);
check(file_get_contents($path) === $wp . str_replace('"1"', '"2"', $block) . $hand, 'block replaced where it is');
HtaccessBlock::remove($path, M, false);
check(file_get_contents($path) === $wp . $hand, 'mid-file block removed, neighbours identical');

// END line as the last line without a line break.
file_put_contents($path, $wp . "# BEGIN SFX Security Headers\r\nold\r\n# END SFX Security Headers");
HtaccessBlock::remove($path, M, false);
check(file_get_contents($path) === $wp, 'END without final break removed');

// ---------------------------------------------------------------- LF file and BOM
file_put_contents($path, "\xEF\xBB\xBF# BEGIN WordPress\n# END WordPress\n");
HtaccessBlock::put($path, M, $lines);
$bytes = file_get_contents($path);
check(strpos($bytes, "\xEF\xBB\xBF# BEGIN SFX Security Headers\n") === 0, 'BOM stays first, block right after it, LF kept');
check(substr($bytes, -strlen("# BEGIN WordPress\n# END WordPress\n")) === "# BEGIN WordPress\n# END WordPress\n", 'LF foreign bytes identical');
HtaccessBlock::remove($path, M, false);
check(file_get_contents($path) === "\xEF\xBB\xBF# BEGIN WordPress\n# END WordPress\n", 'BOM file restored exactly');

// ---------------------------------------------------------------- damaged markers
$damaged = [
    'lone BEGIN'     => ["# BEGIN WordPress\n# BEGIN SFX Security Headers\nx\n", [2]],
    'lone END'       => ["x\n# END SFX Security Headers\n", [2]],
    'two ENDs'       => ["# BEGIN SFX Security Headers\n# END SFX Security Headers\n# END SFX Security Headers\n", [1, 2, 3]],
    'END before BEGIN' => ["# END SFX Security Headers\n# BEGIN SFX Security Headers\n", [1, 2]],
];
foreach ($damaged as $name => [$content, $numbers]) {
    file_put_contents($path, $content);
    $read = HtaccessBlock::read($path, M);
    check($read['markers'] === 'damaged' && $read['damaged_lines'] === $numbers, "damaged markers detected: {$name}");
    $r = HtaccessBlock::put($path, M, $lines);
    check(!$r['ok'] && $r['reason'] === 'markers_damaged', "put refuses: {$name}");
    $r = HtaccessBlock::remove($path, M, false);
    check(!$r['ok'] && $r['reason'] === 'markers_damaged', "remove refuses: {$name}");
    check(file_get_contents($path) === $content, "file unchanged: {$name}");
}
// A marker inside a longer line is no marker.
file_put_contents($path, "# BEGIN SFX Security Headers old copy\n");
check(HtaccessBlock::read($path, M)['markers'] === 'none', 'marker must be the whole line');

// ---------------------------------------------------------------- concurrent foreign writer
file_put_contents($path, $fixture);
$calls = 0;
HtaccessBlock::$between_read_and_write = static function () use ($path, &$calls): void {
    if (++$calls === 1) {
        file_put_contents($path, "# added by a cache plugin\n", FILE_APPEND);
    }
};
$r = HtaccessBlock::put($path, M, $lines);
check($r['ok'] && $calls === 2, 'changed file makes the writer start over');
check(file_get_contents($path) === $block . $fixture . "# added by a cache plugin\n", 'the foreign change survives');
HtaccessBlock::$between_read_and_write = static function () use ($path): void {
    file_put_contents($path, "#\n", FILE_APPEND);
};
$before = file_get_contents($path);
$r = HtaccessBlock::remove($path, M, false);
check(!$r['ok'] && $r['reason'] === 'busy', 'a file changing on every attempt ends busy');
check(file_get_contents($path) === $before . "#\n#\n#\n", 'busy wrote nothing of its own');
HtaccessBlock::$between_read_and_write = null;

// ---------------------------------------------------------------- short write
file_put_contents($path, $fixture);
HtaccessBlock::$writer = static function ($fh, string $bytes, bool $restore = false) {
    return fwrite($fh, $restore ? $bytes : substr($bytes, 0, intdiv(strlen($bytes), 2)));
};
$r = HtaccessBlock::put($path, M, $lines);
check(!$r['ok'] && $r['reason'] === 'short_write', 'short write reported');
check(file_get_contents($path) === $fixture, 'short write: old bytes written back');
// The write-back fails too: said so, never "written back".
HtaccessBlock::$writer = static fn ($fh, string $bytes) => fwrite($fh, substr($bytes, 0, 5));
$r = HtaccessBlock::put($path, M, $lines);
check(!$r['ok'] && $r['reason'] === 'restore_failed' && $r['before'] === $fixture, 'failed write-back reported with the old bytes');
HtaccessBlock::$writer = null;
file_put_contents($path, $fixture);

// ---------------------------------------------------------------- missing file, created flag, delete_if_empty
unlink($path);
$r = HtaccessBlock::put($path, M, $lines);
check($r['ok'] && $r['created'] === true, 'missing file is created');
check(file_get_contents($path) === "# BEGIN SFX Security Headers\n" . implode("\n", $lines) . "\n# END SFX Security Headers\n", 'new file uses LF');
check((fileperms($path) & 0777) === 0644, 'new file is 0644');
$r = HtaccessBlock::remove($path, M, false);
check($r['ok'] && is_file($path) && file_get_contents($path) === '', 'removal to zero bytes keeps the file without delete_if_empty');
HtaccessBlock::put($path, M, $lines);
$r = HtaccessBlock::remove($path, M, true);
check($r['ok'] && !file_exists($path), 'delete_if_empty deletes an emptied file');
file_put_contents($path, $fixture);
$r = HtaccessBlock::remove($path, M, true);
check($r['ok'] && file_get_contents($path) === $fixture, 'removal without a block changes nothing');

// ---------------------------------------------------------------- not writable, multisite
file_put_contents($path, $fixture);
chmod($path, 0444);
if (!is_writable($path)) { // root can write anyway; then this case is not observable
    $r = HtaccessBlock::put($path, M, $lines);
    check(!$r['ok'] && $r['reason'] === 'not_writable', 'read-only file refused');
}
chmod($path, 0644);
$GLOBALS['test_multisite'] = true;
foreach (['put' => HtaccessBlock::put($path, M, $lines), 'remove' => HtaccessBlock::remove($path, M, false)] as $op => $r) {
    check(!$r['ok'] && $r['reason'] === 'multisite', "multisite refuses {$op}");
}
check(file_get_contents($path) === $fixture, 'multisite touched nothing');
$GLOBALS['test_multisite'] = false;

// ---------------------------------------------------------------- D7 lock: re-entrant here, exclusive across processes
$inner = HtaccessBlock::locked(static function () {
    return HtaccessBlock::locked(static function () {
        return 'inner ran';
    });
});
check($inner === 'inner ran', 'nested locked() runs in the same request');

$script = $tmp . '/hold-lock.php';
file_put_contents($script, '<?php $h = fopen(' . var_export(realpath(__DIR__ . '/../inc/HtaccessBlock.php'), true) . ', "r"); flock($h, LOCK_EX); echo "held\n"; fflush(STDOUT); fgets(STDIN);');
$proc = proc_open([PHP_BINARY, $script], [0 => ['pipe', 'r'], 1 => ['pipe', 'w']], $pipes);
check(is_resource($proc) && trim((string) fgets($pipes[1])) === 'held', 'helper holds the lock');
$r = HtaccessBlock::locked(static function () {
    return 'should not run';
});
check(is_array($r) && $r['ok'] === false && $r['reason'] === 'busy', 'another process holding the lock → busy');
$r = HtaccessBlock::put($path, M, $lines);
check(!$r['ok'] && $r['reason'] === 'busy' && file_get_contents($path) === $fixture, 'put under a foreign lock → busy, nothing written');
fwrite($pipes[0], "go\n");
fclose($pipes[0]);
fclose($pipes[1]);
proc_close($proc);
check(HtaccessBlock::locked(static fn () => 'free') === 'free', 'lock free again');

// ---------------------------------------------------------------- fresh_option
$GLOBALS['wpdb']->rows = ['sfx_security_header_htaccess' => '1', 'sfx_general_options' => serialize(['enable_security_header' => 1])];
check(HtaccessBlock::fresh_option('sfx_security_header_htaccess') === '1', 'fresh_option reads the row');
check(HtaccessBlock::fresh_option('sfx_general_options') === ['enable_security_header' => 1], 'fresh_option unserialises');
check(HtaccessBlock::fresh_option('sfx_absent') === null, 'absent row → null');
$GLOBALS['wpdb']->fail = true;
$threw = false;
try {
    HtaccessBlock::fresh_option('sfx_security_header_htaccess');
} catch (RuntimeException $e) {
    $threw = true;
}
check($threw, 'failed query throws, never reads as absent');
$GLOBALS['wpdb']->fail = false;

// ---------------------------------------------------------------- remove_checked (D22)
$urls = ['https://example.test/', 'https://example.test/wp-content/themes/x/style.css'];
file_put_contents($path, $block . $fixture);
$GLOBALS['test_http'] = [200, 200, 500, 200];
$r = HtaccessBlock::remove_checked($path, M, $urls, false);
check($r['checked'] === true && $r['rolled_back'] === true, 'healthy before, broken after → rolled back');
check(file_get_contents($path) === $block . $fixture, 'rollback puts the exact block back');
foreach ($GLOBALS['test_http_urls'] as $u) {
    check(preg_match('/[?&]sfx-rc=[0-9a-f]{16}$/', $u) === 1, 'check requests carry a random query: ' . $u);
}

// Broken after, and putting the block back fails: reported, never "removed".
file_put_contents($path, $block . $fixture);
$GLOBALS['test_http'] = [200, 200, 500, 200];
HtaccessBlock::$writer = static function ($fh, string $bytes, bool $restore = false) {
    static $n = 0;
    return ++$n === 2 ? false : fwrite($fh, $bytes);
};
$r = HtaccessBlock::remove_checked($path, M, $urls, false);
HtaccessBlock::$writer = null;
check(!$r['ok'] && $r['reason'] === 'rollback_failed' && $r['checked'] && !$r['rolled_back'], 'failed put-back after a removal → rollback_failed');
file_put_contents($path, $block . $fixture);

$GLOBALS['test_http'] = [503, 200];
$r = HtaccessBlock::remove_checked($path, M, $urls, false);
check($r['ok'] && $r['checked'] === false && $r['rolled_back'] === false, 'unhealthy before → removed, not checked');
check(file_get_contents($path) === $fixture, 'removed despite the unreachable site');

file_put_contents($path, $block . $fixture);
$GLOBALS['test_http'] = [200, 200, 200, 200];
$r = HtaccessBlock::remove_checked($path, M, $urls, false);
check($r['ok'] && $r['checked'] && !$r['rolled_back'] && file_get_contents($path) === $fixture, 'healthy before and after → removed, checked');
check($GLOBALS['test_http'] === [], 'every queued answer used');

echo "PASS: htaccess-block-test\n";
