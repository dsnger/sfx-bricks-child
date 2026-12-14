<?php

declare(strict_types=1);

/**
 * Theme preview image (spec docs/superpowers/specs/2026-12-14-dashboard-footer-design.md,
 * Part 2, AC-8, AC-9): the wp_prepare_themes_for_js filter touches only this
 * theme's entry; the saved value changes only by upload or by removal from
 * the rendered field; the old file is deleted after the save only when it
 * is our own upload inside uploads; a non-raster file is refused even when
 * wp_handle_upload() would let it through (unfiltered_upload).
 *
 * Run: php tests/custom-dashboard-theme-screenshot-test.php
 */

define('ABSPATH', dirname(__DIR__) . '/../../../../');

$tmp = sys_get_temp_dir() . '/sfx-screenshot-test-' . getmypid() . '-' . bin2hex(random_bytes(4));
// One teardown for every fixture, declared before the first one (AGENTS.md Don'ts).
register_shutdown_function(static function () use ($tmp): void {
    if (is_dir($tmp)) {
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($tmp, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($it as $f) {
            $f->isDir() ? rmdir($f->getPathname()) : unlink($f->getPathname());
        }
        rmdir($tmp);
    }
});
if (!mkdir($tmp . '/uploads/2026/12', 0777, true) || !mkdir($tmp . '/outside', 0777, true) || !mkdir($tmp . '/uploads-extra', 0777, true)) {
    fwrite(STDERR, "cannot create fixtures\n");
    exit(1);
}

$stub = ['option' => [], 'errors' => [], 'handled' => 0];
$failures = 0;

function __($text, $domain = null) { return $text; }
function esc_html($text): string { return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8'); }
function esc_attr($text): string { return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8'); }
function add_action(...$a): bool { return true; }
function add_filter(...$a): bool { return true; }
function apply_filters($hook, $value, ...$args) { return $value; }
function get_option($name, $default = false) { return $GLOBALS['stub']['option']; }
function sanitize_text_field($v): string { return trim((string) $v); }
function sanitize_key($v): string { return strtolower((string) $v); }
function sanitize_hex_color($v) { return $v; }
function sanitize_email($v): string { return (string) $v; }
function sanitize_textarea_field($v) { return $v; }
function wp_kses_post($v) { return $v; }
function absint($v): int { return abs((int) $v); }
function wp_parse_url($url, $component = -1) { return parse_url($url, $component); }
function esc_url_raw($url, $protocols = null): string
{
    $url = trim((string) $url);
    if (preg_match('/^([a-z][a-z0-9+.-]*):/i', $url, $m) && !in_array(strtolower($m[1]), $protocols ?? ['http', 'https'], true)) {
        return '';
    }
    return $url;
}
function add_settings_error($setting, $code, $message): void { $GLOBALS['stub']['errors'][] = $code; }
function wp_upload_dir(): array
{
    return ['baseurl' => 'https://site.example/wp-content/uploads', 'basedir' => $GLOBALS['tmp'] . '/uploads', 'error' => false];
}
function wp_getimagesize($file) { $i = @getimagesize($file); return $i ?: false; }
function wp_generate_password($n, $special = true): string { return str_repeat('a', $n); }
function wp_handle_upload($file, $overrides): array
{
    // As core does for a user with unfiltered_upload: no type check here.
    $GLOBALS['stub']['handled']++;
    $name = $overrides['unique_filename_callback']('', $file['name'], '.' . pathinfo($file['name'], PATHINFO_EXTENSION));
    return ['url' => 'https://site.example/wp-content/uploads/2026/12/' . $name];
}
// Core's implementation (wp-admin/includes/file.php), minus stream wrappers.
function wp_delete_file_from_directory($file, $directory): bool
{
    $real_file = realpath($file);
    $real_dir = realpath($directory);
    if ($real_file === false || $real_dir === false || strpos($real_file, rtrim($real_dir, '/') . '/') !== 0) {
        return false;
    }
    return unlink($file);
}
class StubWpdb { public $options = 'wp_options'; public function query($q) { return 0; } public function prepare($q, ...$a) { return $q; } public function esc_like($s) { return $s; } }
$GLOBALS['wpdb'] = new StubWpdb();

require dirname(__DIR__) . '/inc/CustomDashboard/Settings.php';
require dirname(__DIR__) . '/inc/CustomDashboard/Controller.php';

use SFX\CustomDashboard\Controller;
use SFX\CustomDashboard\Settings;

function assert_true(bool $condition, string $message): void
{
    global $failures;
    if (!$condition) {
        echo "FAIL: {$message}\n";
        $failures++;
    }
}

$slug = basename(dirname(__DIR__));
$uploads = 'https://site.example/wp-content/uploads';
$themes = [
    $slug => ['id' => $slug, 'screenshot' => ['https://site.example/wp-content/themes/' . $slug . '/screenshot.png']],
    'bricks' => ['id' => 'bricks', 'screenshot' => ['https://site.example/wp-content/themes/bricks/screenshot.png']],
];

// AC-8: no image saved → unchanged.
foreach ([[], false, ['brand_theme_screenshot' => ''], ['brand_theme_screenshot' => ['x']], ['brand_theme_screenshot' => 'javascript:alert(1)']] as $opt) {
    $GLOBALS['stub']['option'] = $opt;
    assert_true(Controller::replace_theme_screenshot($themes) === $themes, 'AC-8: unchanged for stored ' . json_encode($opt));
}
// AC-8: saved image → only our entry.
$GLOBALS['stub']['option'] = ['brand_theme_screenshot' => $uploads . '/2026/12/theme-screenshot-1.png'];
$out = Controller::replace_theme_screenshot($themes);
assert_true($out[$slug]['screenshot'] === [$uploads . '/2026/12/theme-screenshot-1.png'], 'AC-8: our theme shows the uploaded image');
assert_true($out['bricks'] === $themes['bricks'], 'AC-8: another theme is untouched');
assert_true(Controller::replace_theme_screenshot(['bricks' => $themes['bricks']]) === ['bricks' => $themes['bricks']], 'AC-8: list without our theme is untouched');
assert_true(Controller::replace_theme_screenshot('x') === 'x', 'non-array filter input passes through');

// Field placement (spec Part 2 Field).
assert_true(in_array('brand_theme_screenshot', Settings::get_brand_subtab_fields()['header'], true), 'field in Welcome Header sub-tab map');
assert_true(in_array('brand_theme_screenshot', Settings::get_tab_fields_map()['brand'], true), 'field in Brand tab map');
assert_true(!array_key_exists('brand_theme_screenshot', Settings::get_default_header_settings()), 'field not in header reset defaults');

// D12: saving.
$a = $uploads . '/2026/12/theme-screenshot-a.png';
$b = $uploads . '/2026/12/theme-screenshot-b.png';
$GLOBALS['stub']['option'] = ['brand_theme_screenshot' => $b];
$_FILES = [];
$save = static fn(array $in) => Settings::sanitize_options($in)['brand_theme_screenshot'];
assert_true($save(['brand_theme_screenshot' => '', 'brand_theme_screenshot_was' => $b]) === '', 'D12: Remove from the rendered field clears it');
assert_true($save(['brand_theme_screenshot' => '', 'brand_theme_screenshot_was' => $a]) === $b, 'D12: Remove from a stale field keeps the stored image');
assert_true($save(['brand_theme_screenshot' => '']) === $b, 'D12: empty hidden copy (other tab) keeps the stored image');
assert_true($save(['brand_theme_screenshot' => $a]) === $b, 'D12: stale URL keeps the stored image');
assert_true($save(['brand_theme_screenshot' => $b]) === $b, 'D12: same URL keeps it');
assert_true($save(['brand_theme_screenshot' => ['x']]) === $b, 'D12: non-string keeps the stored image');
assert_true($save([]) === $b, 'D12: absent (import) keeps the stored image');
$GLOBALS['stub']['option'] = [];
assert_true($save(['brand_theme_screenshot' => 'https://other.example/x.png']) === '', 'D12: import cannot set it');

// D9: upload validation.
$png = $tmp . '/shot.png';
file_put_contents($png, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII='));
$svg = $tmp . '/shot.svg';
file_put_contents($svg, '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
$GLOBALS['stub']['option'] = ['brand_theme_screenshot' => $b];
$upload = static function (string $name, string $path, int $size = 100, int $error = UPLOAD_ERR_OK) {
    $_FILES = ['brand_theme_screenshot_file' => ['name' => $name, 'tmp_name' => $path, 'size' => $size, 'error' => $error, 'type' => 'image/png']];
    $GLOBALS['stub']['errors'] = [];
    $GLOBALS['stub']['handled'] = 0;
    $r = Settings::sanitize_options(['brand_theme_screenshot' => '', 'brand_theme_screenshot_was' => $GLOBALS['stub']['option']['brand_theme_screenshot']])['brand_theme_screenshot'];
    $_FILES = [];
    return $r;
};
$url = $upload('shot.png', $png);
assert_true(strpos($url, $uploads . '/2026/12/theme-screenshot-') === 0 && substr($url, -4) === '.png', 'D9: PNG uploads with the theme-screenshot- prefix');
assert_true($upload('shot.svg', $svg) === $b && $GLOBALS['stub']['handled'] === 0 && in_array('invalid_type', $GLOBALS['stub']['errors'], true), 'D9: SVG refused before wp_handle_upload, stored image kept');
assert_true($upload('shot.png', $svg) === $b && $GLOBALS['stub']['handled'] === 0, 'D9: SVG renamed .png refused');
assert_true($upload('shot.gif', $png) === $b && $GLOBALS['stub']['handled'] === 0, 'D9: wrong extension refused');
assert_true($upload('shot.png', $png, Settings::THEME_SCREENSHOT_MAX_BYTES + 1) === $b && in_array('file_too_large', $GLOBALS['stub']['errors'], true), 'D9: over 2 MB refused, stored image kept');
assert_true($upload('shot.png', $png, Settings::THEME_SCREENSHOT_MAX_BYTES) !== $b, 'D9: exactly 2 MB accepted');
assert_true($upload('shot.png', '', 0, UPLOAD_ERR_INI_SIZE) === $b && in_array('upload_failed', $GLOBALS['stub']['errors'], true), 'D12: PHP upload error keeps the stored image and reports it');

// D10: deletion after the save.
$ours = $tmp . '/uploads/2026/12/theme-screenshot-old.png';
$logo = $tmp . '/uploads/2026/12/dashboard-logo-x.png';
$outside = $tmp . '/outside/theme-screenshot-evil.png';
$sibling = $tmp . '/uploads-extra/theme-screenshot-sib.png';
foreach ([$ours, $logo, $outside, $sibling] as $f) {
    file_put_contents($f, 'x');
}
$del = static fn(string $old, string $new = '') => Settings::delete_replaced_theme_screenshot(['brand_theme_screenshot' => $old], ['brand_theme_screenshot' => $new]);
$del($uploads . '/2026/12/dashboard-logo-x.png');
assert_true(file_exists($logo), 'AC-9: a logo file is never deleted');
$del($uploads . '/../outside/theme-screenshot-evil.png');
$del($uploads . '/2026/12/../../../outside/theme-screenshot-evil.png');
assert_true(file_exists($outside), 'AC-9: traversal outside uploads is not deleted');
$del('https://site.example/wp-content/uploads-extra/theme-screenshot-sib.png');
assert_true(file_exists($sibling), 'AC-9: sibling-prefix directory is not deleted');
$del('https://elsewhere.example/wp-content/uploads/2026/12/theme-screenshot-old.png');
$del($uploads . '/2026/12/theme-screenshot-old.png', $uploads . '/2026/12/theme-screenshot-old.png');
Settings::delete_replaced_theme_screenshot('x', null);
assert_true(file_exists($ours), 'AC-9: other host, unchanged value and malformed options delete nothing');
$del($uploads . '/2026/12/theme-screenshot-old.png', $uploads . '/2026/12/theme-screenshot-new.png');
assert_true(!file_exists($ours), 'AC-9: replaced image file is deleted');
file_put_contents($ours, 'x');
$del($uploads . '/2026/12/theme-screenshot-old.png', '');
assert_true(!file_exists($ours), 'AC-9: removed image file is deleted');

// D10: the Image Optimizer's converted file and size copies go with it; other uploads stay.
$family = ['theme-screenshot-f1.webp', 'theme-screenshot-f1-300.webp', 'theme-screenshot-f1-150x150.webp', 'theme-screenshot-f1.png'];
$keep = ['theme-screenshot-f12.webp', 'theme-screenshot-f1-other.webp', 'dashboard-logo-f1.webp'];
foreach (array_merge($family, $keep) as $f) {
    file_put_contents($tmp . '/uploads/2026/12/' . $f, 'x');
}
$del($uploads . '/2026/12/theme-screenshot-f1.webp', '');
foreach ($family as $f) {
    assert_true(!file_exists($tmp . '/uploads/2026/12/' . $f), "D10: {$f} deleted with its image");
}
foreach ($keep as $f) {
    assert_true(file_exists($tmp . '/uploads/2026/12/' . $f), "D10: {$f} kept");
}
$del($uploads . '/2026/12/theme-screenshot-*.webp', '');
assert_true(file_exists($tmp . '/uploads/2026/12/theme-screenshot-f12.webp'), 'D10: a glob character in the URL deletes nothing');

// D11 (owner ruling 2026-12-14): purge deletes the option, then the preview file.
file_put_contents($ours, 'x');
$GLOBALS['stub']['option'] = ['brand_theme_screenshot' => $uploads . '/2026/12/theme-screenshot-old.png'];
Settings::remember_theme_screenshot_before_delete('some_other_option');
Settings::delete_theme_screenshot_after_delete();
assert_true(file_exists($ours), 'D11: deleting another option deletes nothing');
Settings::remember_theme_screenshot_before_delete('sfx_custom_dashboard');
assert_true(file_exists($ours), 'D11: nothing deleted before the option is gone');
Settings::delete_theme_screenshot_after_delete();
assert_true(!file_exists($ours), 'D11: purge deletes the preview file after the option');
file_put_contents($logo, 'x');
$GLOBALS['stub']['option'] = ['brand_theme_screenshot' => $uploads . '/2026/12/dashboard-logo-x.png'];
Settings::remember_theme_screenshot_before_delete('sfx_custom_dashboard');
Settings::delete_theme_screenshot_after_delete();
assert_true(file_exists($logo), 'D11: purge keeps the same guards (logo file stays)');

if ($failures > 0) {
    echo "{$failures} failure(s)\n";
    exit(1);
}
echo "PASS: custom-dashboard-theme-screenshot\n";
