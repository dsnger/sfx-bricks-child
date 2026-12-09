<?php

declare(strict_types=1);

/**
 * WordPress admin stubs for the Security Header hooks and page tests, on top
 * of security-header-sync-stubs.php. The current user is $GLOBALS['user']:
 * caps and roles; SFX_THEME_ADMINS names the role that may open theme settings.
 * wp_die() and wp_safe_redirect() throw, so a test sees where a request stops.
 */

require_once __DIR__ . '/security-header-sync-stubs.php';

define('SFX_THEME_ADMINS', 'sfx_owner');
const MINUTE_IN_SECONDS = 60;
const DAY_IN_SECONDS = 86400;

$GLOBALS['user'] = ['caps' => ['manage_options'], 'roles' => ['sfx_owner']];
$GLOBALS['admin'] = true;
$GLOBALS['cron'] = false;
$GLOBALS['nonce_ok'] = true;
$GLOBALS['hooks'] = [];
$GLOBALS['transients'] = [];
$GLOBALS['events'] = [];
$GLOBALS['redirect'] = null;

final class Stopped extends RuntimeException
{
}

final class TestUser
{
    public array $roles;

    public function __construct(array $roles)
    {
        $this->roles = $roles;
    }

    public function exists(): bool
    {
        return true;
    }
}

function add_action($hook, $callback, $priority = 10, $args = 1): void
{
    $GLOBALS['hooks'][$hook][] = $callback;
}
function is_admin(): bool
{
    return $GLOBALS['admin'];
}
function wp_doing_cron(): bool
{
    return $GLOBALS['cron'];
}
function is_user_logged_in(): bool
{
    return true;
}
function wp_get_current_user()
{
    return new TestUser($GLOBALS['user']['roles']);
}
function current_user_can($cap, ...$args): bool
{
    return in_array($cap, $GLOBALS['user']['caps'], true);
}
function get_transient($name)
{
    return $GLOBALS['transients'][$name] ?? false;
}
function set_transient($name, $value, $ttl = 0): bool
{
    $GLOBALS['transients'][$name] = $value;

    return true;
}
function wp_next_scheduled($hook)
{
    return $GLOBALS['events'][$hook] ?? false;
}
function wp_schedule_event($time, $recurrence, $hook): bool
{
    $GLOBALS['events'][$hook] = $time;

    return true;
}
function wp_clear_scheduled_hook($hook): int
{
    unset($GLOBALS['events'][$hook]);

    return 1;
}
function delete_option($name): bool
{
    unset($GLOBALS['opts'][$name]);

    return true;
}
function check_admin_referer($action = -1, $arg = '_wpnonce')
{
    if (!$GLOBALS['nonce_ok']) {
        throw new Stopped('nonce');
    }

    return 1;
}
function wp_die($message = '', $title = '', $args = [])
{
    throw new Stopped('die');
}
function wp_safe_redirect($location, $status = 302)
{
    $GLOBALS['redirect'] = (string) $location;
    throw new Stopped('redirect');
}
function admin_url($path = ''): string
{
    return 'https://site.test/wp-admin/' . $path;
}
function __($text, $domain = 'default')
{
    return $text;
}
function esc_html($text): string
{
    return htmlspecialchars((string) $text, ENT_QUOTES);
}
function esc_attr($text): string
{
    return htmlspecialchars((string) $text, ENT_QUOTES);
}
function esc_url($url): string
{
    return htmlspecialchars((string) $url, ENT_QUOTES);
}
function esc_textarea($text): string
{
    return htmlspecialchars((string) $text, ENT_QUOTES);
}
function esc_html__($text, $domain = 'default'): string
{
    return esc_html($text);
}
function esc_html_e($text, $domain = 'default'): void
{
    echo esc_html($text);
}
function wp_date($format, $time = null): string
{
    return gmdate($format, (int) $time);
}
function wp_nonce_field($action = -1, $name = '_wpnonce'): void
{
    echo '<input type="hidden" name="' . esc_attr($name) . '" value="nonce">';
}
function submit_button($text = null, $type = 'primary', $name = 'submit', $wrap = true): void
{
    echo '<button type="submit">' . esc_html($text ?? 'Save Changes') . '</button>';
}
function checked($a, $b = true, $echo = true): string
{
    $r = (string) $a === (string) $b ? ' checked="checked"' : '';
    if ($echo) {
        echo $r;
    }

    return $r;
}
function selected($a, $b = true, $echo = true): string
{
    $r = (string) $a === (string) $b ? ' selected="selected"' : '';
    if ($echo) {
        echo $r;
    }

    return $r;
}
function disabled($disabled, $current = true, $echo = true): string
{
    $r = (string) $disabled === (string) $current ? ' disabled="disabled"' : '';
    if ($echo) {
        echo $r;
    }

    return $r;
}
function settings_fields($group): void
{
}
function do_settings_sections($page): void
{
}
function get_stylesheet_directory(): string
{
    return dirname(__DIR__, 2);
}

require_once __DIR__ . '/../../inc/AccessControl.php';
foreach (['Settings', 'AdminPage', 'StatusPanel', 'Controller'] as $c) {
    require_once __DIR__ . "/../../inc/SecurityHeader/{$c}.php";
}

/** Runs $fn and returns where it stopped ('die', 'nonce', 'redirect') or '' when it returned. */
function stops(callable $fn): string
{
    try {
        $fn();
    } catch (Stopped $e) {
        return $e->getMessage();
    }

    return '';
}

/** A second process holds the theme's .htaccess lock until the returned function is called. */
function hold_lock_elsewhere(): callable
{
    $script = $GLOBALS['root'] . '/hold-lock.php';
    file_put_contents($script, '<?php $h = fopen(' . var_export(realpath(__DIR__ . '/../../inc/HtaccessBlock.php'), true) . ', "r"); flock($h, LOCK_EX); echo "held\n"; fflush(STDOUT); fgets(STDIN);');
    $proc = proc_open([PHP_BINARY, $script], [0 => ['pipe', 'r'], 1 => ['pipe', 'w']], $pipes);
    if (!is_resource($proc) || trim((string) fgets($pipes[1])) !== 'held') {
        fwrite(STDERR, "FAIL: could not hold the lock in a second process\n");
        exit(1);
    }

    return static function () use ($proc, $pipes, $script): void {
        fwrite($pipes[0], "\n");
        fclose($pipes[0]);
        fclose($pipes[1]);
        proc_close($proc);
        unlink($script);
    };
}
