<?php

declare(strict_types=1);

// After a bulk update on update-core.php WordPress rebuilds the update_themes transient in the
// request that replaced the theme, while the updater still holds the version it read at the start
// of that request. The offer must be judged against the version on disk, an offer of the installed
// version must go, and the notice shows only an offer newer than the installed version.

namespace {
    define('ABSPATH', dirname(__DIR__) . '/');

    $failures = 0;
    $dir = sys_get_temp_dir() . '/sfx-updater-stale-' . getmypid();
    $disk_version = '0.45.2';
    $site_transient = false;
    $can_manage = true;
    register_shutdown_function(static function () use ($dir): void {
        @unlink($dir . '/style.css');
        @rmdir($dir);
    });
    if (!is_dir($dir) && !mkdir($dir) && !is_dir($dir)) {
        fwrite(STDERR, "cannot create {$dir}\n");
        exit(1);
    }

    function check(bool $ok, string $name): void
    {
        global $failures;
        if (!$ok) {
            $failures++;
            echo "FAIL: {$name}\n";
        }
    }
    function write_version(string $v): void
    {
        global $dir, $disk_version;
        $disk_version = $v;
        file_put_contents($dir . '/style.css', "/*\nTheme Name: SFX Bricks Child\nVersion: {$v}\n*/\n");
    }

    class WP_Theme
    {
        public function get(string $key): string { global $disk_version; return $key === 'Version' ? $disk_version : 'Smilefx Bricks Child Theme'; }
        public function cache_delete(): void {}
    }
    function wp_get_theme($slug = null): WP_Theme { return new WP_Theme(); }
    function get_stylesheet(): string { return 'sfx-bricks-child'; }
    function get_stylesheet_directory(): string { global $dir; return $dir; }
    function current_user_can(string $cap): bool { global $can_manage; return $can_manage; }
    function is_admin(): bool { return true; }
    function is_multisite(): bool { return false; }
    function get_site_option(string $k, $default = false) { return $default; }
    function get_option(string $k, $default = false) { return $default; }
    function get_site_transient(string $k) { global $site_transient; return $site_transient; }
    function add_action(...$a): bool { return true; }
    function add_filter(...$a): bool { return true; }
    function __(string $text, string $domain = 'default'): string { return $domain === 'sfxtheme' ? '[de]' . $text : $text; }
    function esc_html__(string $text, string $domain = 'default'): string { return __($text, $domain); }
    function esc_html(string $s): string { return htmlspecialchars($s, ENT_QUOTES); }
    function esc_url(string $s): string { return $s; }
    function self_admin_url(string $p): string { return 'https://example.test/wp-admin/' . $p; }
    function wp_nonce_url(string $u, string $a): string { return $u . '&_wpnonce=x'; }

    require dirname(__DIR__) . '/inc/UpdaterToken.php';
    require dirname(__DIR__) . '/inc/GitHubThemeUpdater.php';

    // The release check itself is covered by github-updater-private-download-test.php.
    class StubUpdater extends \SFX\GitHubThemeUpdater
    {
        public ?object $release = null;
        public function fetch_release(): ?object { return $this->release; }
    }
    function release(string $tag): object
    {
        return json_decode(json_encode(['tag_name' => $tag, 'assets' => [['name' => 'sfx.zip', 'url' => 'https://api.github.com/a/1', 'browser_download_url' => 'https://github.com/d/sfx.zip']]]));
    }
    function transient(string $checked, ?string $offered): object
    {
        $t = new stdClass();
        $t->checked = ['sfx-bricks-child' => $checked];
        $t->response = $offered === null ? [] : ['sfx-bricks-child' => ['theme' => 'sfx-bricks-child', 'new_version' => $offered, 'url' => '', 'package' => 'p']];
        return $t;
    }
    function notice(): string
    {
        ob_start();
        (new StubUpdater())->update_admin_notice();
        return (string) ob_get_clean();
    }

    // The upgrade request: the updater is built while 0.45.2 is on disk, then the files are replaced.
    write_version('0.45.2');
    $u = new StubUpdater();
    $u->release = release('v0.45.3');
    write_version('0.45.3');
    $t = $u->modify_transient(transient('0.45.3', null));
    check(!isset($t->response['sfx-bricks-child']), 'rebuild after the update: no offer of the installed version');

    // An offer of the installed version left by such a rebuild goes, even when GitHub cannot be read.
    $u->release = null;
    $t = $u->modify_transient(transient('0.45.3', '0.45.3'));
    check(!isset($t->response['sfx-bricks-child']), 'stale offer dropped when the release check fails');
    $t = $u->modify_transient(transient('0.45.2', '0.45.3'));
    check(!isset($t->response['sfx-bricks-child']), 'stale offer dropped although core still lists the old version');
    $u->release = release('v0.45.3');
    $t = $u->modify_transient(transient('0.45.3', '0.45.3'));
    check(!isset($t->response['sfx-bricks-child']), 'stale offer dropped when the release is the installed one');

    // A real update is still offered.
    $u->release = release('v0.46.0');
    $t = $u->modify_transient(transient('0.45.3', null));
    check(($t->response['sfx-bricks-child']['new_version'] ?? null) === '0.46.0', 'newer release still offered');
    $u->release = null;
    $t = $u->modify_transient(transient('0.45.3', '0.46.0'));
    check(($t->response['sfx-bricks-child']['new_version'] ?? null) === '0.46.0', 'a newer offer survives a failed check');

    // Notice: only an offer newer than the installed version, in the sfxtheme text domain.
    $site_transient = transient('0.45.3', '0.45.3');
    check(notice() === '', 'no notice for an offer of the installed version');
    $site_transient = transient('0.45.3', '0.45.1');
    check(notice() === '', 'no notice for an offer older than the installed version');
    $site_transient = transient('0.45.3', '0.46.0');
    $html = notice();
    check(strpos($html, '0.46.0') !== false && strpos($html, 'Smilefx Bricks Child Theme') !== false, 'notice for a newer offer names theme and version');
    check(strpos($html, '[de]Update now') !== false && strpos($html, '[de]Theme update available:') !== false, 'notice texts use the sfxtheme text domain');
    check(strpos($html, 'Theme Update Available') === false, 'no untranslated notice text');
    $can_manage = false;
    check(notice() === '', 'no notice without manage_options');

    if ($failures > 0) {
        echo "Tests failed: {$failures}\n";
        exit(1);
    }
    echo "github-updater-stale-offer-test: PASS\n";
}
