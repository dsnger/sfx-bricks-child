<?php

declare(strict_types=1);

/**
 * \SFX\ThemePreviewImage (spec docs/superpowers/specs/2026-12-14-dashboard-footer-design.md,
 * Part 2 as amended, AC-8, AC-9): the themes filter touches only this theme's
 * entry and only for our own upload; the saving table (D12); upload checks
 * (D9) including the unfiltered_upload case; deletion after the write (D10)
 * of the old upload's family only, inside uploads. Purge: tests/data-purge-test.php Case 12.
 *
 * Run: php tests/theme-preview-image-test.php
 */

define('ABSPATH', dirname(__DIR__) . '/../../../../');

$tmp = sys_get_temp_dir() . '/sfx-preview-test-' . getmypid() . '-' . bin2hex(random_bytes(4));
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

$stub = ['option' => '', 'errors' => [], 'handled' => 0];
$failures = 0;

function __($text, $domain = null) { return $text; }
function esc_html__($text, $domain = null) { return $text; }
function esc_attr($text): string { return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8'); }
function esc_attr__($text, $domain = null): string { return esc_attr($text); }
function esc_html($text): string { return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8'); }
function esc_html_e($text, $domain = null): void { echo esc_html($text); }
function get_stylesheet_directory(): string { return dirname(__DIR__); }
function get_stylesheet_directory_uri(): string { return 'https://site.example/wp-content/themes/x'; }
function wp_enqueue_script(...$a): void { $GLOBALS['stub']['scripts'][] = $a[0]; }
function esc_url($url): string { return htmlspecialchars((string) $url, ENT_QUOTES, 'UTF-8'); }
function add_action(...$a): bool { return true; }
function add_filter(...$a): bool { return true; }
function get_option($name, $default = false) { return $GLOBALS['stub']['option']; }
function get_stylesheet(): string { return 'sfx-bricks-child-live'; }
function add_settings_error($setting, $code, $message): void { $GLOBALS['stub']['errors'][] = $code; }
function wp_upload_dir(): array
{
    return ['baseurl' => 'https://site.example/wp-content/uploads', 'basedir' => $GLOBALS['tmp'] . '/uploads', 'error' => false];
}
function wp_getimagesize($file) { $i = @getimagesize($file); return $i ?: false; }
function wp_generate_password($n, $special = true): string { return substr(str_repeat('aB3', 4), 0, $n); }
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

require dirname(__DIR__) . '/inc/ThemePreviewImage.php';

use SFX\ThemePreviewImage;

function assert_true(bool $condition, string $message): void
{
    global $failures;
    if (!$condition) {
        echo "FAIL: {$message}\n";
        $failures++;
    }
}

/** A fresh request: the double-sanitize memo is per request. */
function new_request(): void
{
    $p = new ReflectionProperty(ThemePreviewImage::class, 'saved');
    if (PHP_VERSION_ID < 80100) {
        $p->setAccessible(true);
    }
    $p->setValue(null, null);
    $_FILES = [];
    $GLOBALS['stub']['errors'] = [];
    $GLOBALS['stub']['handled'] = 0;
}

// A stylesheet slug that differs from this checkout's folder name (symlinked installs).
$slug = 'sfx-bricks-child-live';
$up = 'https://site.example/wp-content/uploads';
$a = $up . '/2026/12/theme-screenshot-100-aaaaaaaa.png';
$b = $up . '/2026/12/theme-screenshot-200-bbbbbbbb.webp';
$themes = [
    $slug => ['id' => $slug, 'screenshot' => ['https://site.example/wp-content/themes/' . $slug . '/screenshot.png']],
    'bricks' => ['id' => 'bricks', 'screenshot' => ['https://site.example/wp-content/themes/bricks/screenshot.png']],
];

// AC-8: nothing (or nothing of ours) saved → unchanged.
foreach (['', false, ['x'], 'javascript:alert(1)', 'https://evil.example/wp-content/uploads/2026/12/theme-screenshot-100-aaaaaaaa.png', $up . '/2026/12/other.png', $up . '/2026/12/theme-screenshot-x.png'] as $v) {
    $GLOBALS['stub']['option'] = $v;
    assert_true(ThemePreviewImage::replace_theme_screenshot($themes) === $themes, 'AC-8: unchanged for stored ' . json_encode($v));
}
// AC-8: our upload → only our entry.
$GLOBALS['stub']['option'] = $b;
$out = ThemePreviewImage::replace_theme_screenshot($themes);
assert_true($out[$slug]['screenshot'] === [$b], 'AC-8: our theme shows the upload');
assert_true($out['bricks'] === $themes['bricks'], 'AC-8: another theme is untouched');
assert_true(ThemePreviewImage::replace_theme_screenshot('x') === 'x', 'non-array filter input passes through');

// D12: saving without a file.
$GLOBALS['stub']['option'] = $b;
$cases = [
    [['was' => $b, 'remove' => '1'], '', 'Remove from the field as rendered clears it'],
    [['was' => $a, 'remove' => '1'], $b, 'Remove with a stale was keeps the image'],
    [['was' => $b], $b, 'unticked keeps the image'],
    [null, $b, 'absent keeps the image'],
    ['https://other.example/x.png', $b, 'a string (import, update_option) keeps the image'],
    [['was' => ['x'], 'remove' => '1'], $b, 'malformed was keeps the image'],
];
foreach ($cases as [$in, $want, $msg]) {
    new_request();
    assert_true(ThemePreviewImage::sanitize($in) === $want, "D12: {$msg}");
}
new_request();
$GLOBALS['stub']['option'] = '';
assert_true(ThemePreviewImage::sanitize('https://other.example/x.png') === '', 'D12: a string cannot set the image');

// D9 and D12: uploads.
$png = $tmp . '/shot.png';
file_put_contents($png, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII='));
$svg = $tmp . '/shot.svg';
file_put_contents($svg, '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
$upload = static function (string $name, string $path, $was, int $size = 100, int $error = UPLOAD_ERR_OK): string {
    new_request();
    $_FILES = ['sfx_general_theme_preview_image_file' => ['name' => $name, 'tmp_name' => $path, 'size' => $size, 'error' => $error, 'type' => 'image/png']];
    return ThemePreviewImage::sanitize(['was' => $was]);
};
$GLOBALS['stub']['option'] = $b;
$url = $upload('Kunde Vorschau.png', $png, $b);
assert_true((bool) preg_match('#^' . preg_quote($up, '#') . '/2026/12/theme-screenshot-\d+-[A-Za-z0-9]{8}\.png$#', $url), 'D9: PNG stored under a generated name, got ' . $url);
assert_true(ThemePreviewImage::sanitize($url) === $url && $GLOBALS['stub']['handled'] === 1, 'D12: the second sanitize of a new option returns the first result, no second upload');
assert_true($upload('shot.png', $png, $a) === $b && $GLOBALS['stub']['handled'] === 0 && in_array('changed', $GLOBALS['stub']['errors'], true), 'D12: upload with a stale was keeps the image, uploads nothing');
assert_true($upload('shot.svg', $svg, $b) === $b && $GLOBALS['stub']['handled'] === 0 && in_array('invalid_type', $GLOBALS['stub']['errors'], true), 'D9: SVG refused before wp_handle_upload');
assert_true($upload('shot.png', $svg, $b) === $b && $GLOBALS['stub']['handled'] === 0, 'D9: SVG named .png refused');
assert_true($upload('shot.gif', $png, $b) === $b && $GLOBALS['stub']['handled'] === 0, 'D9: wrong extension refused');
assert_true($upload('shot.png', $png, $b, ThemePreviewImage::MAX_BYTES + 1) === $b && in_array('file_too_large', $GLOBALS['stub']['errors'], true), 'D9: over 2 MB refused');
assert_true($upload('shot.png', $png, $b, ThemePreviewImage::MAX_BYTES) !== $b, 'D9: exactly 2 MB accepted');
assert_true($upload('shot.png', '', $b, 0, UPLOAD_ERR_INI_SIZE) === $b && in_array('upload_failed', $GLOBALS['stub']['errors'], true), 'D12: PHP upload error keeps the image and reports it');

// D10: deletion after the write.
$dir = $tmp . '/uploads/2026/12';
$family = ['theme-screenshot-100-aaaaaaaa.png', 'theme-screenshot-100-aaaaaaaa.webp', 'theme-screenshot-100-aaaaaaaa-300.webp', 'theme-screenshot-100-aaaaaaaa-150x150.webp'];
$keep = ['theme-screenshot-100-aaaaaaaab.webp', 'theme-screenshot-100-aaaaaaaa-x.webp', 'theme-screenshot-200-bbbbbbbb.webp', 'dashboard-logo-100-aaaaaaaa.png'];
$make = static function (array $names) use ($dir): void {
    foreach ($names as $f) {
        file_put_contents($dir . '/' . $f, 'x');
    }
};
$make(array_merge($family, $keep));
file_put_contents($tmp . '/outside/theme-screenshot-100-aaaaaaaa.png', 'x');
file_put_contents($tmp . '/uploads-extra/theme-screenshot-100-aaaaaaaa.png', 'x');

ThemePreviewImage::after_update($a, $a);
ThemePreviewImage::after_update($up . '/../outside/theme-screenshot-100-aaaaaaaa.png', '');
ThemePreviewImage::after_update($up . '/2026/12/../../../outside/theme-screenshot-100-aaaaaaaa.png', '');
ThemePreviewImage::after_update('https://site.example/wp-content/uploads-extra/theme-screenshot-100-aaaaaaaa.png', '');
ThemePreviewImage::after_update('https://elsewhere.example/wp-content/uploads/2026/12/theme-screenshot-100-aaaaaaaa.png', '');
ThemePreviewImage::after_update($up . '/2026/12/theme-screenshot-*.png', '');
ThemePreviewImage::after_update(['x'], '');
assert_true(file_exists($dir . '/' . $family[0]) && file_exists($tmp . '/outside/theme-screenshot-100-aaaaaaaa.png') && file_exists($tmp . '/uploads-extra/theme-screenshot-100-aaaaaaaa.png'), 'AC-9: unchanged value, traversal, sibling dir, other host, glob and malformed values delete nothing');
// The Image Optimizer may store the new value with the old stem's other extension: never delete the committed family.
ThemePreviewImage::after_update($a, $up . '/2026/12/theme-screenshot-100-aaaaaaaa.webp');
assert_true(file_exists($dir . '/' . $family[1]), 'D10: a family the new value still uses is kept');
ThemePreviewImage::after_update($a, $b);
foreach ($family as $f) {
    assert_true(!file_exists($dir . '/' . $f), "AC-9: replaced: {$f} deleted");
}
foreach ($keep as $f) {
    assert_true(file_exists($dir . '/' . $f), "AC-9: replaced: {$f} kept");
}
$make($family);
ThemePreviewImage::after_update($a, '');
assert_true(!file_exists($dir . '/' . $family[0]), 'AC-9: removed: file deleted');

// The field: escaped, Remove only for an image of ours.
$GLOBALS['stub']['option'] = $b;
ob_start();
ThemePreviewImage::render_field(['description' => 'Desc <b>']);
$html = (string) ob_get_clean();
assert_true(strpos($html, 'name="sfx_general_theme_preview_image[was]" value="' . $b . '"') !== false && strpos($html, '[remove]') !== false && strpos($html, 'name="sfx_general_theme_preview_image_file"') !== false, 'field posts was, remove and the file');
assert_true(in_array('sfx-logo-upload', $GLOBALS['stub']['scripts'] ?? [], true), 'D17: the shared logo upload script is enqueued');
assert_true((bool) preg_match('/class="sfx-logo-upload"\s+data-max-size="2097152"/', $html) && strpos($html, 'data-msg-type="Invalid file type. Please use PNG, JPG or WebP."') !== false, 'D17: logo markup with the preview limit and messages');
assert_true(strpos($html, 'accept="image/png,image/jpeg,image/webp"') !== false && strpos($html, 'svg') === false, 'D17: no SVG in the browser either');
assert_true((bool) preg_match('/sfx-upload-logo-button" data-sfx-js style="display: none;"/', $html) && (bool) preg_match('/sfx-remove-logo-button" data-sfx-js style="display: none;"/', $html), 'D17: buttons hidden until the script runs');
assert_true((bool) preg_match('/class="sfx-logo-file-input sfx-logo-nojs"/', $html) && (bool) preg_match('/<label class="sfx-logo-nojs"[^>]*>\s*<input type="checkbox" class="sfx-logo-remove"/', $html), 'D17: without JS the native input and the remove checkbox remain');
assert_true(strpos($html, '<p class="description">Desc &lt;b&gt;</p>') !== false, 'D17: description below the field, escaped');
$GLOBALS['stub']['option'] = '"><script>x</script>';
ob_start();
ThemePreviewImage::render_field();
$html = (string) ob_get_clean();
assert_true(strpos($html, '<script>') === false && strpos($html, '[remove]') === false && strpos($html, '<img') === false, 'field escapes a foreign stored value and offers no preview or Remove for it');

if ($failures > 0) {
    echo "{$failures} failure(s)\n";
    exit(1);
}
echo "PASS: theme-preview-image\n";
