<?php

declare(strict_types=1);

/**
 * Custom Dashboard footer line: switch, own text, own link (spec
 * docs/superpowers/specs/2026-12-14-dashboard-footer-design.md, AC-1 to AC-5).
 * Renders through the real constructor (default filling) and sanitizes
 * through the real Settings::sanitize_options().
 *
 * The esc_url / esc_url_raw stubs follow WordPress for what this test needs:
 * a scheme outside the protocols list gives '', a value without scheme that
 * does not start with / # ? gets http://.
 *
 * Run: php tests/custom-dashboard-footer-test.php
 */

define('ABSPATH', dirname(__DIR__) . '/../../../../');

$stub = ['option' => false];
$failures = 0;

function __($text, $domain = null) { return $text; }
function esc_html($text): string { return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8'); }
function esc_attr($text): string { return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8'); }
function esc_html_e($text, $domain = null): void { echo esc_html($text); }
function add_action(...$a): bool { return true; }
function add_filter(...$a): bool { return true; }
function apply_filters($hook, $value, ...$args) { return $value; }
function get_option($name, $default = false) { return $GLOBALS['stub']['option'] === false ? $default : $GLOBALS['stub']['option']; }
function sanitize_text_field($v): string { return trim(strip_tags((string) $v)); }
function sanitize_email($v): string { return (string) $v; }
function sanitize_key($v): string { return strtolower((string) $v); }
function sanitize_hex_color($v) { return $v; }
function absint($v): int { return abs((int) $v); }
function wp_kses_post($v) { return $v; }
function sanitize_textarea_field($v) { return $v; }
function wp_parse_url($url, $component = -1) { return parse_url($url, $component); }
function checked($a, $b = true): void { if ((string) $a === (string) $b) { echo ' checked="checked"'; } }
function stub_url($url, $protocols): string
{
    $url = trim((string) $url);
    if ($url === '') {
        return '';
    }
    if (preg_match('/^([a-z][a-z0-9+.-]*):/i', $url, $m)) {
        $allowed = $protocols ?? ['http', 'https', 'mailto', 'ftp', 'tel'];
        return in_array(strtolower($m[1]), $allowed, true) ? $url : '';
    }
    if (!in_array($url[0], ['/', '#', '?'], true)) {
        return 'http://' . $url;
    }
    return $url;
}
function esc_url_raw($url, $protocols = null): string { return stub_url($url, $protocols); }
function esc_url($url, $protocols = null): string { return htmlspecialchars(stub_url($url, $protocols), ENT_QUOTES, 'UTF-8'); }
class StubWpdb { public $options = 'wp_options'; public function query($q) { return 0; } public function prepare($q, ...$a) { return $q; } public function esc_like($s) { return $s; } }
$GLOBALS['wpdb'] = new StubWpdb();

require dirname(__DIR__) . '/inc/CustomDashboard/Settings.php';
require dirname(__DIR__) . '/inc/CustomDashboard/DashboardRenderer.php';

use SFX\CustomDashboard\DashboardRenderer;
use SFX\CustomDashboard\Settings;

function assert_true(bool $condition, string $message): void
{
    global $failures;
    if (!$condition) {
        echo "FAIL: {$message}\n";
        $failures++;
    }
}

/** Footer HTML for a stored option (false = option missing). */
function footer_for($option): string
{
    $GLOBALS['stub']['option'] = $option;
    $renderer = new DashboardRenderer();
    $m = new ReflectionMethod(DashboardRenderer::class, 'render_footer');
    if (PHP_VERSION_ID < 80100) {
        $m->setAccessible(true);
    }
    ob_start();
    $m->invoke($renderer);
    return (string) ob_get_clean();
}

function squash(string $html): string
{
    return trim((string) preg_replace('/\s+/', ' ', $html));
}

// The footer markup before this change, whitespace-normalised.
$heart = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor" width="14" height="14"><path d="M11.645 20.91l-.007-.003-.022-.012a15.247 15.247 0 01-.383-.218 25.18 25.18 0 01-4.244-3.17C4.688 15.36 2.25 12.174 2.25 8.25 2.25 5.322 4.714 3 7.688 3A5.5 5.5 0 0112 5.052 5.5 5.5 0 0116.313 3c2.973 0 5.437 2.322 5.437 5.25 0 3.925-2.438 7.111-4.739 9.256a25.175 25.175 0 01-4.244 3.17 15.247 15.247 0 01-.383.219l-.022.012-.007.004-.003.001a.752.752 0 01-.704 0l-.003-.001z" /></svg>';
$today = squash('<footer class="sfx-dashboard-footer"> <a href="https://smilefx.io" target="_blank" rel="noopener noreferrer"> ' . $heart . ' Made by smilefx.io </a> </footer>');

// AC-1: option missing, and option saved before this change (no footer keys).
assert_true(squash(footer_for(false)) === $today, 'AC-1: option missing renders today\'s footer');
assert_true(squash(footer_for(['enable_custom_dashboard' => 1])) === $today, 'AC-1: option without footer keys renders today\'s footer');
assert_true(squash(footer_for(['footer_enabled' => 1, 'footer_text' => '', 'footer_url' => ''])) === $today, 'AC-1: saved empty values render today\'s footer');

// AC-2: switched off.
assert_true(strpos(footer_for(['footer_enabled' => 0]), 'sfx-dashboard-footer') === false, 'AC-2: footer_enabled 0 prints no footer');

// AC-3: own text and link, escaped.
$html = footer_for(['footer_enabled' => 1, 'footer_text' => 'Agentur <b>"X"</b> & Co', 'footer_url' => 'https://client.example/?a=1&b=2']);
assert_true(strpos($html, 'Agentur &lt;b&gt;&quot;X&quot;&lt;/b&gt; &amp; Co') !== false, 'AC-3: own text printed HTML-escaped');
assert_true(strpos($html, 'href="https://client.example/?a=1&amp;b=2" target="_blank" rel="noopener noreferrer"') !== false, 'AC-3: own link printed escaped with target and rel');
assert_true(strpos($html, 'smilefx') === false, 'AC-3: no smilefx text or link left');
assert_true(strpos($html, '<svg') !== false, 'AC-3: heart stays');

// Own link, default text.
$html = footer_for(['footer_enabled' => 1, 'footer_text' => '', 'footer_url' => 'https://client.example']);
assert_true(strpos($html, 'href="https://client.example"') !== false && strpos($html, 'Made by smilefx.io') !== false, 'default text links to own URL');

// AC-4: stored javascript:, relative, protocol-relative and non-string links are not printed.
foreach (['javascript:alert(1)', 'JaVaScRiPt:alert(1)', '/contact', '#top', '//evil.example', ['https://x.example']] as $bad) {
    $html = footer_for(['footer_enabled' => 1, 'footer_text' => 'Agentur', 'footer_url' => $bad]);
    assert_true(strpos($html, '<a ') === false && strpos($html, '<span>') !== false && strpos($html, 'Agentur') !== false, 'AC-4/AC-5: bad stored link ' . json_encode($bad) . ' prints text without link');
    $html = footer_for(['footer_enabled' => 1, 'footer_text' => '', 'footer_url' => $bad]);
    assert_true(squash($html) === $today, 'AC-4: bad stored link ' . json_encode($bad) . ' with default text falls back to today\'s footer');
}

// AC-5: own text, empty link.
$html = footer_for(['footer_enabled' => 1, 'footer_text' => 'Agentur', 'footer_url' => '']);
assert_true(strpos($html, '<a ') === false && strpos($html, '<span>') !== false && strpos($html, 'Agentur') !== false, 'AC-5: own text without link');

// Sanitize: URL contract (D3) and absent footer_enabled (D6).
$GLOBALS['stub']['option'] = false;
$out = Settings::sanitize_options(['footer_url' => 'javascript:alert(1)', 'footer_text' => '<b>Hi</b>', 'footer_enabled' => '1']);
assert_true($out['footer_url'] === '', 'AC-4: javascript: link is not saved');
assert_true($out['footer_text'] === 'Hi', 'footer_text saved as plain text');
assert_true($out['footer_enabled'] === 1, 'footer_enabled 1 saved');
foreach (['/contact', '#top', '?x=1', '//evil.example', 'ftp://x.example', ['https://x.example']] as $bad) {
    $out = Settings::sanitize_options(['footer_url' => $bad]);
    assert_true($out['footer_url'] === '', 'D3: ' . json_encode($bad) . ' saves as empty');
}
$out = Settings::sanitize_options(['footer_url' => 'client.example']);
assert_true($out['footer_url'] === 'http://client.example', 'D3: bare host gets http://');
$out = Settings::sanitize_options(['footer_url' => 'https://client.example/x']);
assert_true($out['footer_url'] === 'https://client.example/x', 'D3: https URL kept');

$out = Settings::sanitize_options(['enable_custom_dashboard' => '1']);
assert_true($out['footer_enabled'] === 1, 'D6: absent footer_enabled keeps default on');
assert_true($out['show_updates_section'] === 0, 'D6: other absent checkboxes still save 0');
$out = Settings::sanitize_options(['footer_enabled' => '0']);
assert_true($out['footer_enabled'] === 0, 'D6: posted 0 switches the footer off');

// Hidden-field preservation: the three ids belong to the General tab map.
$general = Settings::get_tab_fields_map()['general'];
foreach (['footer_enabled', 'footer_text', 'footer_url'] as $id) {
    assert_true(in_array($id, $general, true), "{$id} is in the General tab map");
}

// The General tab's checkbox posts an explicit 0 when unticked.
ob_start();
Settings::render_field(['id' => 'footer_enabled', 'type' => 'checkbox', 'default' => 1, 'description' => 'd']);
$field = (string) ob_get_clean();
assert_true(
    (bool) preg_match('/type="hidden"[^>]*name="sfx_custom_dashboard\[footer_enabled\]"[^>]*value="0".*type="checkbox"/s', $field),
    'D6: hidden 0 precedes the footer_enabled checkbox'
);

if ($failures > 0) {
    echo "{$failures} failure(s)\n";
    exit(1);
}
echo "PASS: custom-dashboard-footer\n";
