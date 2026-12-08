<?php

declare(strict_types=1);

/**
 * The part of the purge that removes the Security Header block from the
 * root .htaccess: WordPress doubles for HtaccessBlock and a temporary site
 * root. Without purge_site_with_block() the root does not exist, so a purge
 * finds no block and sends no request. One teardown removes the root.
 */

require_once dirname(__DIR__, 2) . '/inc/HtaccessBlock.php';

$GLOBALS['test_site_root'] = sys_get_temp_dir() . '/sfx-purge-site-' . bin2hex(random_bytes(6));
$GLOBALS['test_transients_deleted'] = [];
$GLOBALS['test_site_status'] = 200;
$GLOBALS['test_requests'] = 0;

register_shutdown_function(static function (): void {
    $root = $GLOBALS['test_site_root'];
    if (is_dir($root)) {
        @chmod($root . '/.htaccess', 0644);
        @unlink($root . '/.htaccess');
        @unlink($root . '/hold-lock.php');
        @rmdir($root);
    }
});

function get_home_path(): string
{
    return $GLOBALS['test_site_root'] . '/';
}
function home_url($path = ''): string
{
    return 'https://site.test' . $path;
}
function get_stylesheet_uri(): string
{
    return 'https://site.test/wp-content/themes/sfx-bricks-child/style.css';
}
function delete_transient($name): bool
{
    $GLOBALS['test_transients_deleted'][] = $name;

    return true;
}
function apply_filters($hook, $value)
{
    return $value;
}
function is_wp_error($thing): bool
{
    return false;
}
function wp_remote_get($url, $args = []): array
{
    $GLOBALS['test_requests']++;

    return ['response' => ['code' => $GLOBALS['test_site_status']]];
}
function wp_remote_retrieve_response_code($r): int
{
    return $r['response']['code'];
}
function sanitize_key($key): string
{
    return strtolower(preg_replace('/[^a-z0-9_\-]/i', '', (string) $key));
}

/** The site root with a .htaccess holding the theme's block before a WordPress block. */
function purge_site_with_block(): string
{
    $root = $GLOBALS['test_site_root'];
    if (!is_dir($root) && !mkdir($root)) {
        echo "FAIL: temp site root\n";
        exit(1);
    }
    $path = $root . '/.htaccess';
    @chmod($path, 0644);
    file_put_contents($path, "# BEGIN SFX Security Headers\nHeader always set X-Frame-Options \"SAMEORIGIN\"\n# END SFX Security Headers\n# BEGIN WordPress\nRewriteEngine On\n# END WordPress\n");

    return $path;
}

/** A second process holds the theme's .htaccess lock until the returned function is called. */
function purge_hold_lock(): callable
{
    $script = $GLOBALS['test_site_root'] . '/hold-lock.php';
    file_put_contents($script, '<?php $h = fopen(' . var_export(realpath(dirname(__DIR__, 2) . '/inc/HtaccessBlock.php'), true) . ', "r"); flock($h, LOCK_EX); echo "held\n"; fflush(STDOUT); fgets(STDIN);');
    $proc = proc_open([PHP_BINARY, $script], [0 => ['pipe', 'r'], 1 => ['pipe', 'w']], $pipes);
    if (!is_resource($proc) || trim((string) fgets($pipes[1])) !== 'held') {
        echo "FAIL: could not hold the lock in a second process\n";
        exit(1);
    }

    return static function () use ($proc, $pipes): void {
        fwrite($pipes[0], "\n");
        fclose($pipes[0]);
        fclose($pipes[1]);
        proc_close($proc);
    };
}
