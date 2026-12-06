<?php

declare(strict_types=1);

// The updater page and the rejection notice: the token form never prints a token, the
// SFX_GITHUB_TOKEN hint never reads the constant, result messages come only from known
// query values, the notice shows only for a blocking rejection of the current token, and
// multisite routes the form and the notice to the main site.
//
// A constant can be defined once per process, so the cases with SFX_GITHUB_TOKEN defined
// run in child processes of this file (argv[1] = const-empty | const-set).

namespace SFX {
    function error_log(string $message): bool { return true; }
}

namespace {
    define('ABSPATH', dirname(__DIR__) . '/');

    $t_mode = $argv[1] ?? 'main';
    $A = 'github_pat_11ABCDEFG0aBcDeFgHiJkLmNoPqRsTuVwXyZ0123456789';
    $B = 'github_pat_22ZYXWVUT9zYxWvUtSrQpOnMlKjIhGfEdCbA9876543210';
    if ($t_mode === 'const-empty') {
        define('SFX_GITHUB_TOKEN', '');
    } elseif ($t_mode === 'const-set') {
        define('SFX_GITHUB_TOKEN', $B);
    }

    require __DIR__ . '/support/updater-http-stub.php';

    $failures = 0;
    function check(bool $ok, string $name): void
    {
        global $failures, $t_mode;
        echo ($ok ? 'PASS: ' : 'FAIL: ') . "[{$t_mode}] {$name}\n";
        $failures += $ok ? 0 : 1;
    }

    $db = $cache = $t_actions = [];
    $t_caps = [];
    $t_multisite = false;
    $t_blog_id = 1;
    $t_network_admin = false;
    $t_main_stylesheet = 'sfx-bricks-child';

    class FakeWpdb
    {
        public $options = 'wp_options';
        public $sitemeta = 'wp_sitemeta';
        public $last_error = '';
        public function prepare(string $sql, ...$args): string { return (string) $args[0]; }
        public function get_var(string $name) { return $GLOBALS['db'][$name] ?? null; }
    }
    $wpdb = new FakeWpdb();

    class WP_Theme
    {
        public function get(string $key): string { return $key === 'Version' ? '1.0.0' : 'SFX Bricks Child'; }
    }
    function wp_get_theme($slug = null): WP_Theme { return new WP_Theme(); }
    function get_stylesheet(): string { return 'sfx-bricks-child'; }
    function get_stylesheet_directory(): string { return sys_get_temp_dir() . '/sfx-updater-test-no-theme'; }
    function current_user_can(string $cap): bool { return $GLOBALS['t_caps'][$cap] ?? false; }
    function is_admin(): bool { return true; }
    function is_multisite(): bool { return $GLOBALS['t_multisite']; }
    function is_main_site(): bool { return $GLOBALS['t_blog_id'] === 1; }
    function is_network_admin(): bool { return $GLOBALS['t_network_admin']; }
    function get_main_site_id(): int { return 1; }
    function get_current_network_id(): int { return 1; }
    function get_blog_option(int $id, string $k, $default = false) { return $id === 1 && $k === 'stylesheet' ? $GLOBALS['t_main_stylesheet'] : $default; }
    function current_time(string $type): string { return '2026-12-05 00:00:00'; }
    function get_bloginfo(string $k): string { return '6.7'; }
    function __(string $text, string $domain = 'default'): string { return $text; }
    function wp_salt(string $scheme = 'auth'): string { return 'test-auth-salt'; }
    require __DIR__ . '/support/updater-envelope.php';
    function esc_html(string $s): string { return htmlspecialchars($s, ENT_QUOTES); }
    function esc_attr(string $s): string { return htmlspecialchars($s, ENT_QUOTES); }
    function esc_url(string $s): string { return htmlspecialchars($s, ENT_QUOTES); }
    function esc_html__(string $text, string $domain = 'default'): string { return esc_html($text); }
    function esc_js(string $s): string { return addslashes($s); }
    function admin_url(string $p = ''): string { return 'https://site.test/wp-admin/' . $p; }
    function get_admin_url(int $id, string $p = ''): string { return 'https://main.test/wp-admin/' . $p; }
    /** The current request's URL, as add_query_arg/remove_query_arg see it without an explicit URL. */
    function request_url(): string
    {
        $query = http_build_query(array_merge(['page' => 'theme-updater-debug'], $_GET));
        return 'https://site.test/wp-admin/themes.php?' . $query;
    }
    function remove_query_arg(string $key, $url = null): string
    {
        $url = $url ?? request_url();
        return (string) preg_replace('/([?&])' . preg_quote($key, '/') . '=[^&]*(&|$)/', '$1', $url);
    }
    function add_query_arg(...$a): string
    {
        $url = $a[2] ?? request_url();
        return $url . (strpos($url, '?') === false ? '?' : '&') . $a[0] . '=' . rawurlencode((string) $a[1]);
    }
    function wp_nonce_url(string $url, string $action): string { return $url . '&_wpnonce=nonce'; }
    function wp_nonce_field(string $action): void { echo '<input type="hidden" name="_wpnonce" value="nonce:' . esc_attr($action) . '">'; }
    function add_action(string $hook, $callback, $priority = 10, $accepted_args = 1): bool
    {
        $GLOBALS['t_actions'][$hook][] = $callback;
        return true;
    }
    function maybe_unserialize($v) { return @unserialize($v); }
    function blog_key(string $k): string { return $GLOBALS['t_multisite'] ? 'blog:' . $k : $k; }
    function get_site_option(string $k, $default = false) { return array_key_exists($k, $GLOBALS['cache']) ? $GLOBALS['cache'][$k] : $default; }
    function update_site_option(string $k, $v): bool
    {
        $GLOBALS['db'][$k] = serialize($v);
        $GLOBALS['cache'][$k] = $v;
        return true;
    }
    function delete_site_option(string $k): bool
    {
        unset($GLOBALS['db'][$k], $GLOBALS['cache'][$k]);
        return true;
    }
    function get_option(string $k, $default = false) { return get_site_option(blog_key($k), $default); }
    function update_option(string $k, $v): bool { return update_site_option(blog_key($k), $v); }
    function delete_option(string $k): bool { return delete_site_option(blog_key($k)); }
    function delete_site_transient(string $k): bool { return true; }
    function get_site_transient(string $k) { return false; }

    require dirname(__DIR__) . '/inc/UpdaterStatus.php';
    require dirname(__DIR__) . '/inc/UpdaterToken.php';
    require dirname(__DIR__) . '/inc/GitHubThemeUpdater.php';

    use SFX\GitHubThemeUpdater;
    use SFX\UpdaterStatus as S;
    use SFX\UpdaterToken as T;

    function reset_state(bool $multisite = false): void
    {
        global $db, $cache, $t_actions, $http_log, $http_filters, $t_caps, $t_multisite, $t_blog_id, $t_network_admin, $t_main_stylesheet;
        $db = $cache = $t_actions = $http_log = $http_filters = [];
        $t_multisite = $multisite;
        $t_blog_id = 1;
        $t_network_admin = false;
        $t_main_stylesheet = 'sfx-bricks-child';
        $t_caps = $multisite ? ['manage_network_options' => true, 'manage_options' => true] : ['manage_options' => true];
        $_GET = [];
        respond_with(http_stub_response(200, json_encode([
            'tag_name' => 'v1.2.3',
            'published_at' => '2026-12-01T10:00:00Z',
            'assets' => [['name' => 'sfx-bricks-child.zip', 'url' => 'https://api.github.com/repos/dsnger/sfx-bricks-child/releases/assets/1', 'browser_download_url' => 'https://github.com/x.zip']],
        ])));
    }
    function respond_with($response): void { $GLOBALS['http_responder'] = static fn() => $response; }
    function store_token(string $token, string $revision): void { update_site_option(T::OPTION, t_envelope($token, $revision)); }
    function rejection(string $category, string $revision): void
    {
        update_site_option(S::REJECTION_OPTION, ['code' => 401, 'category' => $category, 'revision' => $revision, 'time' => 1]);
    }
    function page(): string
    {
        ob_start();
        (new GitHubThemeUpdater())->debug_page();
        return (string) ob_get_clean();
    }
    function notice(): string
    {
        ob_start();
        (new GitHubThemeUpdater())->rejection_notice();
        return (string) ob_get_clean();
    }
    /** Every 8-character substring of the token's secret part (without the public github_pat_ prefix). */
    function leaks(string $haystack, string $token): bool
    {
        $secret = substr($token, strlen('github_pat_'));
        for ($i = 0; $i + 8 <= strlen($secret); $i++) {
            if (strpos($haystack, substr($secret, $i, 8)) !== false) {
                return true;
            }
        }
        return false;
    }
    function token_input(string $html): string
    {
        return preg_match('/<input[^>]*name="sfx_github_updater_token_input"[^>]*>/', $html, $m) === 1 ? $m[0] : '';
    }

    const HINT = 'SFX_GITHUB_TOKEN constant';

    if ($t_mode !== 'main') {
        // constant_hint_on_defined + page_never_contains_token with a constant
        reset_state();
        store_token($A, 'rev1');
        $html = page();
        check(strpos($html, HINT) !== false, 'constant defined: hint shown');
        check(!leaks($html, $A) && !leaks($html, $B), 'constant defined: neither the stored token nor the constant appears');
        check(strpos($html, "define('SFX_GITHUB_TOKEN'") === false, 'constant defined: no wp-config instructions');
        exit($failures > 0 ? 1 : 0);
    }

    // page_never_contains_token
    reset_state();
    store_token($A, 'rev1');
    $html = page();
    $input = token_input($html);
    check(!leaks($html, $A), 'stored token: no substring of it on the page');
    check($input !== '' && strpos($input, 'type="password"') !== false && strpos($input, 'value=""') !== false && strpos($input, 'autocomplete="off"') !== false, 'password input, empty value, autocomplete off');
    check(strpos($html, 'Token saved.') !== false && strpos($html, 'No token saved.') === false, 'status: Token saved.');
    check(strpos($html, 'name="sfx_github_updater_token_action"') !== false && strpos($html, 'nonce:' . T::nonce_action()) !== false, 'form carries the action field and its nonce');
    check(strpos($html, 'method="post"') !== false, 'form posts');

    // delete_shown_only_when_stored
    check(strpos($html, 'name="sfx_github_updater_token_delete"') !== false, 'delete button shown when a token is stored');
    reset_state();
    $html = page();
    check(strpos($html, 'name="sfx_github_updater_token_delete"') === false, 'no delete button without a token');
    check(strpos($html, 'No token saved.') !== false, 'status: No token saved.');

    // constant_hint_on_defined (not defined) + no_wpconfig_instructions
    check(strpos($html, HINT) === false, 'constant not defined: no hint');
    check(strpos($html, "define('SFX_GITHUB_TOKEN'") === false && strpos($html, 'define(&#039;SFX_GITHUB_TOKEN') === false, 'no wp-config define instructions');
    foreach (['const-empty', 'const-set'] as $child) {
        $out = [];
        exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . ' ' . $child . ' 2>&1', $out, $status);
        echo implode("\n", $out) . "\n";
        check($status === 0, "child {$child} passed");
    }

    // result_message_from_query_arg
    $results = [
        'saved' => 'The access token was saved.',
        'deleted' => 'The access token was deleted.',
        'unchanged' => 'This token is already saved. Nothing changed.',
        'empty' => 'No token entered. Nothing changed.',
        'invalid' => 'This does not look like a GitHub access token. Nothing was saved.',
        'failed' => 'The change could not be confirmed. Check the token status and try again.',
        'denied' => 'The security check failed. Nothing changed.',
    ];
    foreach ($results as $value => $message) {
        reset_state();
        $_GET['sfx_token_result'] = $value;
        check(strpos(page(), $message) !== false, "result {$value}: its message");
    }
    reset_state();
    $_GET['sfx_token_result'] = 'bogus<script>';
    $html = page();
    $none = true;
    foreach ($results as $message) {
        $none = $none && strpos($html, $message) === false;
    }
    check($none && strpos($html, 'bogus') === false, 'unknown result: no message, value not echoed');

    // result_arg_not_carried: the page's own links drop sfx_token_result, and WordPress may remove it from the address bar
    reset_state();
    $_GET['sfx_token_result'] = 'saved';
    $html = page();
    preg_match_all('/href="([^"]*action=(?:force_check|clear_logs)[^"]*)"/', $html, $m);
    check(count($m[1]) === 2, 'force-check and clear-logs links present');
    check(strpos(implode(' ', $m[1]), 'sfx_token_result') === false, 'self-links do not carry sfx_token_result');
    reset_state();
    (new GitHubThemeUpdater())->initialize();
    $removable = ['other'];
    foreach ($http_filters['removable_query_args'] ?? [] as [$cb]) {
        $removable = $cb($removable);
    }
    check($removable === ['other', 'sfx_token_result'], 'sfx_token_result is a removable query arg');

    // page_reports_category_message
    reset_state();
    respond_with(http_stub_response(200, '{}'));
    $html = page();
    check(strpos($html, S::message('invalid_response')) !== false, 'invalid_response: its category message on the page');
    check(strpos($html, 'Successfully connected') === false, 'invalid_response: no success claim');
    reset_state();
    check(strpos(page(), 'Successfully connected') !== false, 'valid release: success shown');

    // page_keeps_rejection_after_transient_failure: a rejection followed by a timeout or a rate limit stays visible on the page
    foreach ([429 => 'rate_limited', 500 => 'unexpected'] as $code => $category) {
        reset_state();
        store_token($A, 'rev1');
        rejection('auth', 'rev1');
        respond_with(http_stub_response($code, '{}'));
        $html = page();
        check(strpos($html, 'Theme updates are blocked.') !== false && strpos($html, S::message('auth')) !== false && strpos($html, S::message($category)) !== false, "page after auth then {$category}: blocking rejection still shown");
    }
    reset_state();
    store_token($A, 'rev2');
    rejection('auth', 'rev1');
    respond_with(http_stub_response(500, '{}'));
    check(strpos(page(), 'Theme updates are blocked.') === false, 'page: rejection of another revision not shown');

    // notice_cases
    foreach (['auth', 'not_found', 'forbidden'] as $category) {
        reset_state();
        store_token($A, 'rev1');
        rejection($category, 'rev1');
        $html = notice();
        check(strpos($html, S::message($category)) !== false && strpos($html, 'https://site.test/wp-admin/themes.php?page=theme-updater-debug') !== false, "rejection {$category}: notice with link to the updater page");
        check(!leaks($html, $A), "rejection {$category}: notice without the token");
    }
    reset_state();
    rejection('not_found', 'none');
    check(notice() !== '', 'rejection without a token (revision none): notice');
    foreach (['rate_limited', 'transport', 'unexpected', 'invalid_response'] as $category) {
        reset_state();
        store_token($A, 'rev1');
        S::record($category, 500, 'rev1');
        check(notice() === '', "failure {$category} only: no notice");
    }
    reset_state();
    store_token($A, 'rev2');
    rejection('auth', 'rev1');
    check(notice() === '', 'rejection of another revision: no notice');
    reset_state();
    store_token($A, 'rev1');
    rejection('auth', 'rev1');
    $t_caps = [];
    check(notice() === '', 'user without the capability: no notice');
    $t_caps = ['manage_options' => true];
    $_GET = ['page' => 'theme-updater-debug'];
    check(notice() === '', 'updater page itself: no global notice (the page shows its own fresh result)');
    $_GET = ['page' => 'other-page'];
    check(notice() !== '', 'other admin page: notice shown');
    $_GET = [];

    reset_state(true);
    store_token($A, 'rev1');
    rejection('auth', 'rev1');
    (new GitHubThemeUpdater())->initialize();
    $hooked = static fn(string $hook): bool => in_array('rejection_notice', array_map(static fn($cb) => is_array($cb) ? $cb[1] : '', $t_actions[$hook] ?? []), true);
    check($hooked('admin_notices') && $hooked('network_admin_notices'), 'notice hooked on admin_notices and network_admin_notices');
    $t_network_admin = true;
    $html = notice();
    check(strpos($html, 'https://main.test/wp-admin/themes.php?page=theme-updater-debug') !== false, 'multisite network admin: link to the main site updater page');
    $_GET = ['page' => 'theme-updater-debug'];
    check(notice() !== '', 'multisite network admin: the page query arg does not hide the notice there');
    $_GET = [];
    $t_network_admin = false;
    $t_caps = ['manage_options' => true];
    check(notice() === '', 'multisite: site admin without manage_network_options sees no notice');
    $t_caps = ['manage_network_options' => true, 'manage_options' => true];
    $t_blog_id = 2;
    $html = notice();
    check(strpos($html, S::message('auth')) !== false && strpos($html, 'https://main.test/wp-admin/themes.php?page=theme-updater-debug') !== false, 'multisite subsite, super admin: notice linking to the main site updater page');
    $t_caps = ['manage_options' => true];
    check(notice() === '', 'multisite subsite, site admin without manage_network_options: no notice');

    // subsite_note + multisite routing of the form
    reset_state(true);
    $t_blog_id = 2;
    $t_main_stylesheet = 'other-theme';
    $html = page();
    check(strpos($html, 'The main site of this network uses a different theme.') !== false, 'subsite, main site on another theme: note');
    check(token_input($html) === '', 'subsite: no token form');
    $t_main_stylesheet = 'sfx-bricks-child';
    $html = page();
    check(strpos($html, 'The main site of this network uses a different theme.') === false, 'subsite, main site on this theme: no note');
    check(strpos($html, 'https://main.test/wp-admin/themes.php?page=theme-updater-debug') !== false, 'subsite: link to the main site updater page');
    reset_state(true);
    check(token_input(page()) !== '', 'multisite main site, super admin: token form');
    $t_caps = ['manage_options' => true];
    check(page() === '', 'multisite main site, site admin only: nothing rendered');

    // encryption (AC-12, AC-13): unreadable record, sealing failure, keys hint
    $A = 'github_pat_' . str_repeat('c', 40);
    $UNREADABLE = "A token is saved but cannot be read (the site's security keys may have changed). Enter it again.";
    foreach (['v0.44.0 plain record' => ['token' => $A, 'revision' => 'r'], 'wrong key' => t_envelope($A, 'r', 'other-salt')] as $kind => $raw) {
        reset_state();
        update_site_option(T::OPTION, $raw);
        $html = page();
        check(strpos($html, esc_html($UNREADABLE)) !== false && strpos($html, 'Token saved.') === false, "unreadable ({$kind}): status asks for re-entry");
        check(strpos($html, 'name="sfx_github_updater_token_delete"') !== false, "unreadable ({$kind}): delete button shown");
        check(!leaks($html, $A), "unreadable ({$kind}): page holds no slice of the token");
        rejection('not_found', 'none');
        $_GET['page'] = 'other';
        check(strpos(notice(), esc_html($UNREADABLE)) !== false, "unreadable ({$kind}): blocking notice names the cause");
    }
    reset_state();
    rejection('not_found', 'none');
    $_GET['page'] = 'other';
    check(strpos(notice(), 'No GitHub access token is saved.') !== false, 'absent record: notice keeps "no token saved"');
    reset_state();
    $_GET['sfx_token_result'] = 'encrypt_failed';
    check(strpos(page(), 'The token could not be encrypted on this server. Nothing was saved.') !== false, 'encrypt_failed result: error notice');
    reset_state();
    $HINT = 'The security keys AUTH_KEY and AUTH_SALT are not set in wp-config.php';
    check(strpos(page(), $HINT) !== false, 'keys not in wp-config.php: hint on the form');
    define('AUTH_KEY', 'k1');
    define('AUTH_SALT', 's1');
    check(strpos(page(), $HINT) === false, 'keys in wp-config.php: no hint');

    if ($failures > 0) {
        echo "Tests failed: {$failures}\n";
        exit(1);
    }
    echo "github-updater-page-test: PASS\n";
}
