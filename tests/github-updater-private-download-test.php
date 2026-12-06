<?php

declare(strict_types=1);

// GitHubThemeUpdater against a private repository: token from the option only, release check
// without redirects, validated releases, stale-result guard, package choice, and the two-step
// asset download that never forwards the token and never leaks it into a log, record or error.

namespace SFX {
    // The updater and UpdaterStatus call error_log() unqualified; this captures it.
    function error_log(string $message): bool
    {
        $GLOBALS['t_logged'][] = $message;
        return true;
    }
}

namespace {
    define('ABSPATH', dirname(__DIR__) . '/');

    require __DIR__ . '/support/updater-http-stub.php';

    $failures = 0;
    function check(bool $ok, string $name): void
    {
        global $failures;
        echo ($ok ? 'PASS: ' : 'FAIL: ') . $name . "\n";
        $failures += $ok ? 0 : 1;
    }

    $t_warnings = $t_all_warnings = [];
    set_error_handler(static function (int $no, string $msg, string $file, int $line): bool {
        $GLOBALS['t_warnings'][] = $GLOBALS['t_all_warnings'][] = "{$msg} at " . basename($file) . ":{$line}";
        return true;
    });

    // $db is the "database" the wpdb stub reads; $cache is what get_site_option/get_option see.
    $db = [];
    $cache = [];
    $t_logged = [];
    $t_fail_read = false;
    $t_can_manage = true;

    class FakeWpdb
    {
        public $options = 'wp_options';
        public $sitemeta = 'wp_sitemeta';
        public $last_error = '';
        public function prepare(string $sql, ...$args): string { return (string) $args[0]; }
        public function get_var(string $name)
        {
            $this->last_error = $GLOBALS['t_fail_read'] ? 'gone away' : '';
            return $GLOBALS['t_fail_read'] ? null : ($GLOBALS['db'][$name] ?? null);
        }
    }
    $wpdb = new FakeWpdb();

    class WP_Theme
    {
        public function get(string $key): string { return $key === 'Version' ? '1.0.0' : 'SFX Bricks Child'; }
    }
    function wp_get_theme($slug = null): WP_Theme { return new WP_Theme(); }
    function get_stylesheet(): string { return 'sfx-bricks-child'; }
    function get_stylesheet_directory(): string { return sys_get_temp_dir() . '/sfx-updater-test-no-theme'; }
    function current_user_can(string $cap): bool { return $GLOBALS['t_can_manage']; }
    function is_admin(): bool { return false; }
    $t_multisite = false;
    function is_multisite(): bool { return $GLOBALS['t_multisite']; }
    /** On multisite a blog option is a different row from the network option of the same name. */
    function blog_key(string $k): string { return $GLOBALS['t_multisite'] ? 'blog:' . $k : $k; }
    function current_time(string $type): string { return '2026-12-05 00:00:00'; }
    function get_bloginfo(string $k): string { return '6.7'; }
    function __(string $text, string $domain = 'default'): string { return $text; }
    function wp_salt(string $scheme = 'auth'): string { return 'test-auth-salt'; }
    require __DIR__ . '/support/updater-envelope.php';
    function add_action(string $hook, $callback, $priority = 10, $accepted_args = 1): bool { return true; }
    function maybe_unserialize($v) { return @unserialize($v); }
    function get_site_option(string $k, $default = false)
    {
        // An evicted key is read from the database once more, as core does after wp_cache_delete().
        if (!array_key_exists($k, $GLOBALS['cache']) && isset($GLOBALS['t_evicted'][$k], $GLOBALS['db'][$k])) {
            $GLOBALS['cache'][$k] = unserialize($GLOBALS['db'][$k]);
        }
        return array_key_exists($k, $GLOBALS['cache']) ? $GLOBALS['cache'][$k] : $default;
    }
    function wp_cache_delete($key, $group = ''): bool
    {
        $k = preg_replace('/^\d+:/', '', (string) $key);
        unset($GLOBALS['cache'][$k]);
        $GLOBALS['t_evicted'][$k] = true;
        return true;
    }
    function wp_cache_get($key, $group = '') { return false; }
    function wp_cache_set($key, $data, $group = '', $expire = 0): bool { return true; }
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

    require dirname(__DIR__) . '/inc/UpdaterStatus.php';
    require dirname(__DIR__) . '/inc/UpdaterToken.php';
    require dirname(__DIR__) . '/inc/GitHubThemeUpdater.php';

    use SFX\GitHubThemeUpdater;
    use SFX\UpdaterStatus as S;
    use SFX\UpdaterToken as T;

    const REPO_API = 'https://api.github.com/repos/dsnger/sfx-bricks-child';
    const LATEST = REPO_API . '/releases/latest';
    const ASSET = REPO_API . '/releases/assets/123';
    const BROWSER = 'https://github.com/dsnger/sfx-bricks-child/releases/download/v1.2.3/sfx-bricks-child.zip';
    const ZIPBALL = REPO_API . '/zipball/v1.2.3';
    const SIGNED = 'https://objects.githubusercontent.com/github-production-release-asset/1?X-Amz-Signature=abc';

    $A = 'github_pat_11ABCDEFG0aBcDeFgHiJkLmNoPqRsTuVwXyZ0123456789';
    $B = 'github_pat_22ZYXWVUT9zYxWvUtSrQpOnMlKjIhGfEdCbA9876543210';

    function reset_state(): void
    {
        global $db, $cache, $t_logged, $t_fail_read, $t_warnings, $http_log, $http_responder, $http_filters, $t_can_manage, $t_evicted;
        $db = $cache = $t_logged = $t_warnings = $http_log = $http_filters = $t_evicted = [];
        $http_responder = null;
        $t_fail_read = $GLOBALS['t_multisite'] = false;
        $t_can_manage = true;
        $_GET = [];
    }
    function store_token(string $token, string $revision): void
    {
        update_site_option(T::OPTION, t_envelope($token, $revision));
    }
    /** A save by another process: the database changes, this request's cache does not. */
    function concurrent_store(string $token, string $revision): void
    {
        $GLOBALS['db'][T::OPTION] = serialize(t_envelope($token, $revision));
    }
    function updater(bool $debug = false, ?string $github_url = null): GitHubThemeUpdater
    {
        $_GET = $debug ? ['debug_updater' => '1'] : [];
        $ref = new ReflectionClass(GitHubThemeUpdater::class);
        $u = $ref->newInstanceWithoutConstructor();
        if ($github_url !== null) {
            $p = $ref->getProperty('github_url');
            if (PHP_VERSION_ID < 80100) {
                $p->setAccessible(true);
            }
            $p->setValue($u, $github_url);
        }
        $ref->getConstructor()->invoke($u);
        $_GET = [];
        return $u;
    }
    function release_json(array $overrides = []): string
    {
        return json_encode(array_merge([
            'tag_name' => 'v1.2.3',
            'published_at' => '2026-12-01T10:00:00Z',
            'body' => 'Notes',
            'zipball_url' => ZIPBALL,
            'assets' => [['name' => 'sfx-bricks-child.zip', 'url' => ASSET, 'browser_download_url' => BROWSER]],
        ], $overrides));
    }
    function respond_with($response): void
    {
        $GLOBALS['http_responder'] = is_callable($response) ? $response : static fn() => $response;
    }
    function header_of(array $entry, string $name): ?string
    {
        foreach ($entry['args']['headers'] as $k => $v) {
            if (strtolower((string) $k) === strtolower($name)) {
                return $v;
            }
        }
        return null;
    }
    function category(): ?string { return S::last_failure()['category'] ?? null; }
    function transient(): object
    {
        $t = new stdClass();
        $t->checked = ['sfx-bricks-child' => '1.0.0'];
        return $t;
    }
    /** Every 8-character substring of the token's secret part (without the public github_pat_ prefix). */
    function leaks(string $haystack, string $token): bool
    {
        $secret = substr($token, strlen('github_pat_'));
        for ($i = 0; $i + 8 <= strlen($secret); $i++) {
            $piece = substr($secret, $i, 8);
            if (strpos($haystack, $piece) !== false || stripos($haystack, rawurlencode($piece)) !== false) {
                return true;
            }
        }
        return false;
    }

    // latest_sends_bearer_no_redirect
    reset_state();
    store_token($A, 'rev1');
    respond_with(http_stub_response(200, release_json()));
    $release = updater()->fetch_release();
    $req = $http_log[0] ?? ['url' => '', 'args' => ['headers' => []]];
    check(is_object($release) && count($http_log) === 1 && $req['url'] === LATEST, 'latest: one request to releases/latest');
    check(header_of($req, 'Authorization') === 'Bearer ' . $A, 'latest: Authorization Bearer <token>');
    check(header_of($req, 'X-GitHub-Api-Version') === '2022-11-28' && header_of($req, 'Accept') === 'application/vnd.github+json', 'latest: API version and Accept headers');
    check(($req['args']['redirection'] ?? null) === 0, 'latest: redirection 0');
    reset_state();
    respond_with(http_stub_response(200, release_json()));
    updater()->fetch_release();
    check(count($http_log) === 1 && header_of($http_log[0], 'Authorization') === null, 'latest without token: no Authorization');

    // latest_redirect_is_failure
    foreach (['https://api.github.com/repos/other/repo/releases/latest', 'https://evil.example/releases/latest'] as $location) {
        reset_state();
        store_token($A, 'rev1');
        respond_with(http_stub_response(302, '', ['Location' => $location]));
        check(updater()->fetch_release() === null && category() === 'unexpected' && count($http_log) === 1, "latest 302 to {$location}: null, unexpected, one request");
        check(!in_array($location, array_column($http_log, 'url'), true), "latest 302 to {$location}: Location never requested");
    }
    // The adapter itself follows a redirect while redirection > 0, re-sending the headers (as Requests does).
    reset_state();
    respond_with(static fn($url) => $url === LATEST ? http_stub_response(302, '', ['Location' => 'https://evil.example/x']) : http_stub_response(200, 'x'));
    wp_remote_get(LATEST, ['redirection' => 1, 'headers' => ['Authorization' => 'Bearer t']]);
    check(count($http_log) === 2 && $http_log[1]['url'] === 'https://evil.example/x' && header_of($http_log[1], 'Authorization') === 'Bearer t', 'adapter follows a redirect when redirection > 0 (self-check)');

    // release_validation
    $bad = [
        '{}' => '{}',
        'json array' => '[]',
        'not json' => 'not json',
        'json null' => 'null',
        'non-version tag' => '{"tag_name":"latest"}',
        'numeric tag' => '{"tag_name":123,"zipball_url":"' . ZIPBALL . '"}',
        'empty tag' => '{"tag_name":"","zipball_url":"' . ZIPBALL . '"}',
        'no assets, no zipball' => '{"tag_name":"v1.2.3"}',
        'asset name is an array' => '{"tag_name":"v1.2.3","assets":[{"name":["x.zip"],"url":"' . ASSET . '","browser_download_url":"' . BROWSER . '"}]}',
        'assets a string' => '{"tag_name":"v1.2.3","assets":"x.zip"}',
        'assets of scalars' => '{"tag_name":"v1.2.3","assets":[1,"x.zip",null,[]]}',
        'zipball not a string' => '{"tag_name":"v1.2.3","zipball_url":{"a":1}}',
    ];
    foreach ($bad as $label => $body) {
        reset_state();
        respond_with(http_stub_response(200, $body));
        $r = updater()->fetch_release();
        check($r === null && category() === 'invalid_response' && $t_warnings === [], "release_validation: {$label} → null, invalid_response, no warning" . ($t_warnings ? ' [' . implode('; ', $t_warnings) . ']' : ''));
    }
    reset_state();
    respond_with(http_stub_response(200, '{"tag_name":"1.2.3-rc.1","zipball_url":"' . ZIPBALL . '","published_at":["x"]}'));
    $r = updater()->fetch_release();
    check(is_object($r) && $r->published_at === '' && $r->body === '' && $t_warnings === [], 'release_validation: missing/non-string published_at and body default to empty');

    // success_clears_status
    reset_state();
    store_token($A, 'rev1');
    S::record('auth', 401, 'rev1');
    S::record('transport', 0, 'rev1');
    respond_with(http_stub_response(200, release_json()));
    updater()->fetch_release();
    check(S::last_failure() === null && get_site_option(S::REJECTION_OPTION, false) === false, 'success clears failure and rejection');

    // malformed_row_proceeds_without_token: a present row the normal read cannot use (e.g. `wp option update`)
    foreach (['string' => 'plain-string', 'array without revision' => ['token' => $A], 'v0.44.0 plain record' => ['token' => $A, 'revision' => 'r'], 'wrong key' => t_envelope($A, 'r', 'other-salt')] as $label => $raw) {
        reset_state();
        update_site_option(T::OPTION, $raw);
        respond_with(http_stub_response(200, release_json()));
        $release = updater()->fetch_release();
        check(is_object($release) && header_of($http_log[0] ?? ['args' => ['headers' => []]], 'Authorization') === null, "malformed row ({$label}): check proceeds without a token");
    }

    // stale_revision_discards
    foreach ([200 => release_json(), 401 => '{"message":"Bad credentials"}'] as $code => $body) {
        reset_state();
        store_token($A, 'rev1');
        respond_with(static function () use ($B, $code, $body) {
            concurrent_store($B, 'rev2');
            return http_stub_response($code, $body);
        });
        check(updater()->fetch_release() === null && !isset($db[S::FAILURE_OPTION]) && !isset($db[S::REJECTION_OPTION]), "stale revision ({$code}): null, nothing recorded");
    }
    reset_state();
    store_token($A, 'rev1');
    S::record('auth', 401, 'rev0');
    $kept = $db[S::FAILURE_OPTION];
    respond_with(static function () {
        unset($GLOBALS['db'][T::OPTION]);
        return http_stub_response(200, release_json(['tag_name' => 'v9.0.0']));
    });
    $t = updater()->modify_transient(transient());
    check(!isset($t->response) && $db[S::FAILURE_OPTION] === $kept, 'stale after delete: no package, existing record untouched');
    reset_state();
    store_token($A, 'rev1');
    respond_with(static function () {
        $GLOBALS['t_fail_read'] = true;
        return http_stub_response(401, '{}');
    });
    $u = updater();
    $r = $u->fetch_release();
    check($r === null && !isset($db[S::FAILURE_OPTION]) && !isset($db[S::REJECTION_OPTION]), 'revision_fresh null (query error): null, no record');
    respond_with(static function () {
        $GLOBALS['t_fail_read'] = true;
        return http_stub_response(200, release_json(['tag_name' => 'v9.0.0']));
    });
    check(!isset(updater()->modify_transient(transient())->response), 'revision_fresh null on success: no package');

    // stale_cache_recovers: a cache left on the old token by a concurrent save is dropped on the mismatch,
    // so the next check uses the token in the database instead of discarding every result.
    reset_state();
    store_token($A, 'rev1');
    concurrent_store($B, 'rev2');
    respond_with(http_stub_response(200, release_json()));
    check(updater()->fetch_release() === null, 'stale cache: first check discarded');
    check(is_object(updater()->fetch_release()) && header_of(end($http_log), 'Authorization') === 'Bearer ' . $B, 'stale cache: next check uses the saved token');
    reset_state();
    store_token($A, 'rev1');
    respond_with(static function () {
        $GLOBALS['t_fail_read'] = true;
        return http_stub_response(200, release_json());
    });
    updater()->fetch_release();
    check(T::get() === $A && $t_evicted === [], 'failed read: cache kept');

    // cached_result_rechecks_revision: a result held from earlier in the request is not reused after another request's save
    reset_state();
    store_token($A, 'rev1');
    respond_with(http_stub_response(200, release_json(['tag_name' => 'v9.0.0'])));
    $u = updater();
    check(is_object($u->fetch_release()), 'cached: first check succeeds');
    concurrent_store($B, 'rev2');
    check(!isset($u->modify_transient(transient())->response), 'cached: no package after a concurrent save');

    // only_200_is_success
    reset_state();
    store_token($A, 'rev1');
    S::record('auth', 401, 'rev1');
    respond_with(http_stub_response(206, release_json()));
    check(updater()->fetch_release() === null && S::blocking_rejection('rev1') !== null, 'HTTP 206 with a valid body: failure, rejection kept');

    // package_choice
    reset_state();
    $u = updater();
    $rel = json_decode(release_json());
    store_token($A, 'rev1');
    check($u->package_for($rel) === ASSET, 'package: token + zip asset → asset API url');
    delete_site_option(T::OPTION);
    check($u->package_for($rel) === BROWSER, 'package: no token + zip asset → browser_download_url');
    check($u->package_for(json_decode(release_json(['assets' => []]))) === ZIPBALL, 'package: no zip asset → zipball_url');
    check($u->package_for(json_decode(release_json(['assets' => [['name' => 'notes.txt', 'url' => REPO_API . '/releases/assets/1', 'browser_download_url' => 'x']]]))) === ZIPBALL, 'package: non-zip asset ignored');
    store_token($A, 'rev1');
    check($u->package_for(json_decode(release_json(['assets' => [['name' => 'SFX.ZIP', 'url' => ASSET, 'browser_download_url' => BROWSER]]]))) === ASSET, 'zip_asset_name_case_insensitive (SFX.ZIP)');
    check($u->package_for(json_decode('{"tag_name":"v1.2.3"}')) === '', 'package: nothing usable → empty');
    respond_with(http_stub_response(200, release_json(['tag_name' => 'v9.0.0'])));
    $t = updater()->modify_transient(transient());
    check(($t->response['sfx-bricks-child']['package'] ?? null) === ASSET && $t->response['sfx-bricks-child']['new_version'] === '9.0.0', 'modify_transient offers the asset API url with a token');

    // download_two_step
    reset_state();
    store_token($A, 'rev1');
    respond_with(static fn($url) => $url === ASSET ? http_stub_response(302, '', ['Location' => SIGNED]) : http_stub_response(200, 'ZIPDATA'));
    $file = updater()->download_package(false, ASSET, null, []);
    check(is_string($file) && is_file($file) && file_get_contents($file) === 'ZIPDATA', 'two-step: returns temp file with the CDN body');
    $s1 = $http_log[0] ?? ['args' => ['headers' => []], 'url' => ''];
    $s2 = $http_log[1] ?? ['args' => ['headers' => []], 'url' => ''];
    check(count($http_log) === 2 && $s1['url'] === ASSET && $s2['url'] === SIGNED, 'two-step: asset URL then the signed location');
    check(header_of($s1, 'Authorization') === 'Bearer ' . $A && header_of($s1, 'Accept') === 'application/octet-stream' && $s1['args']['redirection'] === 0, 'two-step step 1: Bearer, octet-stream, redirection 0');
    check(array_filter($http_log, static fn($e) => $e['url'] === SIGNED && header_of($e, 'Authorization') !== null) === [], 'two-step: step 1 redirect not followed with the token');
    check(header_of($s2, 'Authorization') === null && strpos(serialize($s2['args']), substr($A, 11, 8)) === false, 'two-step step 2: no Authorization after filters');
    check(($http_filters['http_request_args'] ?? []) === [], 'no http_request_args filter registered');

    reset_state();
    store_token($A, 'rev1');
    respond_with(http_stub_response(200, 'DIRECTBYTES'));
    $file = updater()->download_package(false, ASSET, null, []);
    check(is_string($file) && file_get_contents($file) === 'DIRECTBYTES' && count($http_log) === 1, 'two-step: 200 on step 1 → temp file with that body');
    check($http_log[0]['args']['stream'] === true && $http_log[0]['args']['filename'] === $file, 'two-step: step 1 streams into the returned temp file');

    $error_cases = [
        'missing Location' => static fn($url) => http_stub_response(302, ''),
        'empty body' => static fn($url) => http_stub_response(200, ''),
        '404' => static fn($url) => http_stub_response(404, '{"message":"Not Found"}'),
        'step 1 WP_Error' => static fn($url) => new WP_Error('http_request_failed', 'cURL error 28'),
        'step 2 WP_Error' => static fn($url) => $url === ASSET ? http_stub_response(302, '', ['Location' => SIGNED]) : new WP_Error('http_request_failed', 'cURL error 6'),
        'step 2 HTTP 403' => static fn($url) => $url === ASSET ? http_stub_response(302, '', ['Location' => SIGNED]) : http_stub_response(403, 'AccessDenied'),
    ];
    foreach ($error_cases as $label => $responder) {
        reset_state();
        store_token($A, 'rev1');
        respond_with($responder);
        $files_before = count($http_temp_files);
        $res = updater()->download_package(false, ASSET, null, []);
        $left = array_filter(array_slice($http_temp_files, $files_before), 'is_file');
        check($left === [], "two-step {$label}: no temp file left behind");
        $own = $res instanceof WP_Error && strpos($res->get_error_code(), 'sfx_') === 0 && $res->get_error_data() === null
            && strpos($res->get_error_message(), 'cURL') === false && $res->get_error_message() !== '';
        check($own && $t_warnings === [], "two-step {$label} → updater's own WP_Error");
    }

    // download_untouched_cases
    reset_state();
    store_token($A, 'rev1');
    $u = updater();
    check($u->download_package('/tmp/x.zip', ASSET, null, []) === '/tmp/x.zip' && $http_log === [], 'reply already set is passed through');
    $untouched = [
        'https://api.github.com/repos/someone-else/plugin/releases/assets/123',
        'https://api.github.com.evil.example/repos/dsnger/sfx-bricks-child/releases/assets/123',
        'http://api.github.com/repos/dsnger/sfx-bricks-child/releases/assets/123',
        'https://api.github.com/repos/dsnger/sfx-bricks-child/releases/assets/%2e%2e/123',
        'https://api.github.com/repos/dsnger/sfx-bricks-child/releases/assets/12a',
        ZIPBALL,
        BROWSER,
    ];
    foreach ($untouched as $package) {
        check($u->download_package(false, $package, null, []) === false && $http_log === [], "untouched: {$package}");
    }

    // rehearsal_repo_override
    reset_state();
    $r = updater(false, 'https://github.com/dsnger/sfx-updater-rehearsal');
    check($r->is_own_asset_url('https://api.github.com/repos/dsnger/sfx-updater-rehearsal/releases/assets/7') === true, 'rehearsal repo: its asset URLs are own');
    check($r->is_own_asset_url(ASSET) === false, 'rehearsal repo: sfx-bricks-child asset URLs are not own');

    // own_asset_without_token
    reset_state();
    $res = updater()->download_package(false, ASSET, null, []);
    check($res instanceof WP_Error && $http_log === [], 'own asset without token → WP_Error, no request');

    // connection_test_uses_saved_token (also: a cached result does not outlive a save)
    reset_state();
    respond_with(http_stub_response(200, release_json()));
    $u = updater();
    $u->fetch_release();
    store_token($A, 'rev1');
    $u->fetch_release();
    check(count($http_log) === 2 && header_of($http_log[1], 'Authorization') === 'Bearer ' . $A, 'connection test after save uses the saved token');

    // reflected_secret_paths
    reset_state();
    store_token($A, 'rev1');
    $reflect = $A . ' ' . rawurlencode($A) . ' ' . json_encode(['token' => $A]);
    $errors = [];
    $u = updater(true);
    respond_with(http_stub_response(401, $reflect));
    $u->fetch_release();
    respond_with(new WP_Error('http_request_failed', 'cURL failed for ' . $reflect));
    $u->fetch_release();
    respond_with(http_stub_response(403, $reflect));
    $u->fetch_release();
    foreach ([
        static fn($url) => http_stub_response(401, $reflect),
        static fn($url) => new WP_Error('http_request_failed', $reflect),
        static fn($url) => $url === ASSET ? http_stub_response(302, '', ['Location' => SIGNED]) : new WP_Error('http_request_failed', $reflect),
        static fn($url) => $url === ASSET ? http_stub_response(302, '', ['Location' => SIGNED]) : http_stub_response(404, $reflect),
    ] as $responder) {
        respond_with($responder);
        $errors[] = $u->download_package(false, ASSET, null, []);
    }
    $haystack = implode("\n", $t_logged) . serialize(get_option('github_theme_updater_debug'))
        . serialize(get_site_option(S::FAILURE_OPTION)) . serialize(get_site_option(S::REJECTION_OPTION));
    foreach ($errors as $e) {
        $haystack .= $e instanceof WP_Error ? $e->get_error_message() . serialize($e->get_error_data()) : 'NOT-AN-ERROR';
    }
    check(!empty($t_logged) && get_option('github_theme_updater_debug') !== false, 'reflected: debug log and error_log were written');
    check(!leaks($haystack, $A), 'reflected: no 8-char secret substring in error_log, debug log, status options or WP_Error');
    check(strpos($haystack, 'NOT-AN-ERROR') === false, 'reflected: every download failure is a WP_Error');

    // legacy_debug_log_cleared
    reset_state();
    update_option('github_theme_updater_debug', [['time' => 'x', 'message' => 'Response body: ' . $A]]);
    update_option('sfx_theme_version_stored', '0.9.0');
    updater()->check_version_change();
    check(get_option('github_theme_updater_debug') === false, 'legacy debug log deleted on version change');
    reset_state();
    update_option('github_theme_updater_debug', [['time' => 'x', 'message' => 'Response body: ' . $A]]);
    update_option('sfx_theme_version_stored', '0.9.0');
    updater(true)->check_version_change();
    check(!leaks(serialize(get_option('github_theme_updater_debug')), $A), 'legacy debug log deleted on version change (debug on)');

    // theme_popup: download_link is the same package as the update (spec "Package choice")
    reset_state();
    store_token($A, 'rev1');
    respond_with(http_stub_response(200, release_json()));
    $info = updater()->theme_popup(false, 'theme_information', (object) ['slug' => 'sfx-bricks-child']);
    check(is_object($info) && $info->download_link === ASSET, 'popup with token: download_link is the asset API URL');
    reset_state();
    respond_with(http_stub_response(200, release_json()));
    $info = updater()->theme_popup(false, 'theme_information', (object) ['slug' => 'sfx-bricks-child']);
    check(is_object($info) && $info->download_link === BROWSER, 'popup without token: download_link is the public asset URL');

    // legacy_last_error_record_cleared
    $old = ['code' => 401, 'message' => '{"message":"Bad credentials ' . $A . '"}', 'time' => 'x'];
    $new = ['code' => 401, 'category' => 'auth', 'revision' => 'rev1', 'time' => 1];
    reset_state();
    update_option(S::FAILURE_OPTION, $old);
    update_option('sfx_theme_version_stored', '0.9.0');
    updater()->check_version_change();
    check(get_option(S::FAILURE_OPTION) === false, 'single site: old-format last error deleted on version change');
    reset_state();
    update_option(S::FAILURE_OPTION, $new);
    update_option('sfx_theme_version_stored', '0.9.0');
    updater()->check_version_change();
    check(get_option(S::FAILURE_OPTION) === $new, 'single site: current-format last error kept');
    reset_state();
    $t_multisite = true;
    update_option(S::FAILURE_OPTION, $old);
    update_site_option(S::FAILURE_OPTION, $new);
    update_option('sfx_theme_version_stored', '0.9.0');
    updater()->check_version_change();
    check(get_option(S::FAILURE_OPTION) === false && get_site_option(S::FAILURE_OPTION) === $new, 'multisite: blog-option legacy record deleted, network record kept');
    update_option(S::FAILURE_OPTION, $new);
    update_option('sfx_theme_version_stored', '0.9.0');
    updater()->check_version_change();
    check(get_option(S::FAILURE_OPTION) === false && get_site_option(S::FAILURE_OPTION) === $new, 'multisite: any blog-option record is stale (the current one lives in sitemeta) and is deleted');
    $t_multisite = false;

    // constant_ignored (last: a constant cannot be undefined)
    reset_state();
    define('SFX_GITHUB_TOKEN', 'ghp_' . str_repeat('Q', 36));
    respond_with(http_stub_response(200, release_json()));
    updater(true)->fetch_release();
    check(header_of($http_log[0], 'Authorization') === null, 'SFX_GITHUB_TOKEN defined, option empty: no Authorization');
    check(strpos(implode("\n", $t_logged) . serialize(get_option('github_theme_updater_debug')), 'QQQQQQQQ') === false, 'SFX_GITHUB_TOKEN value never logged');

    check($t_all_warnings === [], 'no PHP warnings overall' . ($t_all_warnings ? ' [' . implode('; ', array_unique($t_all_warnings)) . ']' : ''));

    echo $failures === 0 ? "All passed\n" : "{$failures} failed\n";
    exit($failures === 0 ? 0 : 1);
}
