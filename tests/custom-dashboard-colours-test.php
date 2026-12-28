<?php

declare(strict_types=1);

/**
 * Custom Dashboard colours: text is readable on the surface it stands on
 * (spec docs/superpowers/specs/2026-12-28-dashboard-colours-design.md).
 * Runs the real AssetManager with stubbed WordPress functions and reads the
 * CSS variables it delivers. The contrast is computed here on its own, so a
 * wrong formula in ColorUtils cannot confirm itself.
 *
 * Run: php tests/custom-dashboard-colours-test.php
 */

define('HOUR_IN_SECONDS', 3600);
$stub = ['option' => [], 'transients' => [], 'css' => []];

function __($text, $domain = null) { return $text; }
function absint($v): int { return abs((int) $v); }
function get_option($name, $default = false) { return $GLOBALS['stub']['option']; }
function get_transient($key) { return $GLOBALS['stub']['transients'][$key] ?? false; }
function set_transient($key, $value, $ttl): bool { $GLOBALS['stub']['transients'][$key] = $value; return true; }
function wp_add_inline_style($handle, $css): bool { $GLOBALS['stub']['css'][$handle] = $css; return true; }

require __DIR__ . '/../inc/CustomDashboard/ColorUtils.php';
require __DIR__ . '/../inc/CustomDashboard/Settings.php';
require __DIR__ . '/../inc/CustomDashboard/AssetManager.php';

use SFX\CustomDashboard\AssetManager;
use SFX\CustomDashboard\Settings;

$failures = 0;
function check(bool $ok, string $label): void
{
    if (!$ok) {
        $GLOBALS['failures']++;
        echo "FAIL: {$label}\n";
    }
}

/** Runs a private static AssetManager method. */
function call(string $method): void
{
    $m = new ReflectionMethod(AssetManager::class, $method);
    if (PHP_VERSION_ID < 80100) {
        $m->setAccessible(true);
    }
    $m->invoke(null);
}

/** The CSS delivered for these options, without a cached copy. */
function brand_css(array $options): string
{
    $GLOBALS['stub']['option'] = $options;
    $GLOBALS['stub']['transients'] = [];
    call('inject_brand_styles');
    return $GLOBALS['stub']['css']['sfx-custom-dashboard'];
}

/** @return array<string, string> variable name => value, for one mode */
function vars(string $css, string $mode): array
{
    $start = strpos($css, $mode === 'light' ? '/* Light Mode' : '/* Dark Mode');
    $block = substr($css, $start, strpos($css, '}', $start) - $start);
    preg_match_all('/--([a-z0-9-]+): ([^;]+);/', $block, $m);
    return array_combine($m[1], $m[2]);
}

/** @return array{0: float, 1: float, 2: float} RGB 0-1 of a hex value, a bare "H S% L%" or hsl(var(--x)) */
function rgb(string $value, array $vars): array
{
    if (preg_match('/^(?:hsl\()?var\(--([a-z-]+)\)\)?$/', $value, $m)) {
        return rgb($vars[$m[1]], $vars);
    }
    if ($value[0] === '#') {
        return array_map(static fn($c) => hexdec($c) / 255, str_split(substr($value, 1), 2));
    }
    [$h, $s, $l] = array_map('floatval', explode(' ', $value));
    $s /= 100;
    $l /= 100;
    $f = static function (int $n) use ($h, $s, $l): float {
        $k = fmod($n + $h / 30, 12);
        return $l - $s * min($l, 1 - $l) * max(-1, min($k - 3, 9 - $k, 1));
    };
    return [$f(0), $f(8), $f(4)];
}

function tint(array $color, array $base, float $alpha): array
{
    return array_map(static fn($c, $b) => $c * $alpha + $b * (1 - $alpha), $color, $base);
}

function contrast(array $a, array $b): float
{
    $lum = static function (array $c): float {
        $c = array_map(static fn($v) => $v <= 0.04045 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4, $c);
        return 0.2126 * $c[0] + 0.7152 * $c[1] + 0.0722 * $c[2];
    };
    [$x, $y] = [$lum($a), $lum($b)];
    return (max($x, $y) + 0.05) / (min($x, $y) + 0.05);
}

const BLACK = [0.0, 0.0, 0.0];
const WHITE = [1.0, 1.0, 1.0];
$defaults = Settings::get_default_brand_colors();

// AC-1, AC-2: text on the default colours, both modes.
$css = brand_css($defaults);
foreach (['light', 'dark'] as $mode) {
    $v = vars($css, $mode);
    $expected = ['warning' => BLACK, 'success' => BLACK, 'destructive' => BLACK, 'primary' => BLACK, 'secondary' => WHITE];
    // Dark mode turns the accent into a dark surface, so its text is white there.
    $expected['accent'] = $mode === 'light' ? BLACK : WHITE;
    foreach ($expected as $name => $text) {
        check(rgb($v["$name-foreground"], $v) == $text, "$mode: text on $name is " . ($text === BLACK ? 'black' : 'white'));
    }
    foreach (['success', 'warning', 'destructive', 'error', 'info'] as $name) {
        $ratio = contrast(rgb($v["$name-foreground"], $v), rgb($v[$name], $v));
        check($ratio >= 4.5, sprintf('%s: text on %s reaches 4.5:1, is %.2f', $mode, $name, $ratio));
    }
}

// D1: on a brand colour white stays from 3:1 and gives way below; a status colour changes below 4.5:1.
foreach (['#ea580c' => WHITE, '#f97316' => BLACK] as $hex => $text) { // white on them: 3.56 and 2.80
    $v = vars(brand_css(['brand_primary_color' => $hex]), 'light');
    check(rgb($v['primary-foreground'], $v) == $text, "text on primary $hex");
}
$v = vars(brand_css(['brand_warning_color' => '#ea580c']), 'light');
check(rgb($v['warning-foreground'], $v) == BLACK, 'text on warning #ea580c is black (white: 3.56)');

// AC-5: the text variants and the muted text, over colours from black to white, on every surface they stand on.
$hexes = ['#000000', '#ffffff', '#808080', '#00dbd0', '#138680', '#f59e0b', '#22c55e', '#ef4444', '#1e3a8a', '#fde047', '#ec4899', '#0000ff'];
foreach ($hexes as $i => $hex) {
    // The other status colours are the next ones in the list, so that boxes and badges mix.
    $css = brand_css(['brand_primary_color' => $hex, 'brand_success_color' => $hexes[($i + 5) % 12], 'brand_warning_color' => $hex, 'brand_error_color' => $hexes[($i + 7) % 12]]);
    foreach (['light', 'dark'] as $mode) {
        $v = vars($css, $mode);
        [$card, $muted, $primary] = [rgb($v['card'], $v), rgb($v['muted'], $v), rgb($v['primary'], $v)];
        foreach (['primary', 'success', 'warning', 'destructive'] as $name) {
            $color = rgb($v[$name], $v);
            $text = rgb($v["$name-text"] ?? $v[$name], $v);
            $surfaces = ['card' => $card, 'muted' => $muted, 'tint on muted' => tint($color, $muted, 0.10)];
            // A badge (at most a 25 % tint, on hover) stands in a 10 % box of its own or of another status colour.
            foreach ([$name, 'success', 'warning', 'destructive'] as $box) {
                $surfaces["badge in the $box box"] = tint($color, tint(rgb($v[$box], $v), $card, 0.10), 0.25);
            }
            foreach ($surfaces as $where => $surface) {
                $ratio = contrast($text, $surface);
                check($ratio >= 4.5, sprintf('%s: %s-text (list colour %s) on %s is %.2f', $mode, $name, $hex, $where, $ratio));
            }
        }
        foreach (['card' => $card, 'muted' => $muted, 'primary tint' => tint($primary, $card, 0.10)] as $where => $surface) {
            $ratio = contrast(rgb($v['muted-foreground'], $v), $surface);
            check($ratio >= 4.5, sprintf('%s: muted text with primary %s on %s is %.2f', $mode, $hex, $where, $ratio));
        }
    }
}

// AC-4: header and card text follow the surface they stand on; [options, variable, light text, dark text].
$cases = [
    'blue to light grey gradient' => [['brand_header_gradient' => 1, 'brand_primary_color' => '#2271b1', 'brand_secondary_color' => '#e5e7eb'], 'header-text-color', BLACK, null],
    'orange to navy gradient keeps white' => [['brand_header_gradient' => 1, 'brand_primary_color' => '#f97316', 'brand_secondary_color' => '#1e3a8a'], 'header-text-color', WHITE, WHITE],
    'dark mode darkens a near-black primary' => [['brand_primary_color' => '#002d3c'], 'header-text-color', WHITE, WHITE],
    'header on the card colour' => [['brand_header_bg_color' => 'card'], 'header-text-color', BLACK, WHITE],
    'quick action card on the page background' => [['card_background_color' => 'background'], 'card-text-color', BLACK, WHITE],
    'card hover on white' => [['card_hover_background_color' => 'white', 'brand_primary_color' => '#1e3a8a'], 'card-hover-text', BLACK, BLACK],
];
foreach ($cases as $label => [$options, $name, $light, $dark]) {
    $css = brand_css($options + $defaults);
    foreach (['light' => $light, 'dark' => $dark] as $mode => $text) {
        $v = vars($css, $mode);
        check($text === null || rgb($v[$name], $v) == $text, "$label, $mode: $name is {$v[$name]}");
    }
}
$v = vars(brand_css(['brand_header_text_color' => 'gray', 'card_text_color' => 'white', 'card_background_color' => 'white']), 'light');
check($v['header-text-color'] === '#94a3b8' && $v['card-text-color'] === '#ffffff', 'a picked text colour is not changed');

// AC-6: CSS cached by an earlier version (its key: '__v' => 2 plus the raw options) is not delivered.
$cache_keys = ['brand_primary_color', 'brand_secondary_color', 'brand_accent_color', 'brand_success_color', 'brand_warning_color', 'brand_error_color', 'brand_border_radius', 'brand_border_width', 'brand_shadow_enabled', 'brand_shadow_intensity', 'brand_header_gradient', 'brand_header_gradient_start', 'brand_header_gradient_end', 'brand_header_bg_color', 'brand_header_text_color', 'brand_border_color', 'card_border_width', 'card_border_radius', 'card_shadow_enabled', 'card_background_color', 'card_text_color', 'card_border_color', 'card_hover_background_color', 'card_hover_text_color', 'card_hover_border_color', 'dashboard_gap', 'stats_columns', 'quicklinks_columns', 'widgets_columns'];
$saved = $defaults + Settings::get_default_header_settings() + Settings::get_default_card_settings() + Settings::get_default_layout_settings() + ['widgets_columns' => 3];
$old = ['__v' => 2];
foreach ($cache_keys as $key) {
    $old[$key] = $saved[$key] ?? '';
}
$stub['option'] = $saved;
$stub['transients'] = ['sfx_brand_css_' . md5(serialize($old)) => 'OLD CSS'];
call('inject_brand_styles');
check($stub['css']['sfx-custom-dashboard'] !== 'OLD CSS', 'the CSS cached by the previous version is not delivered');
check(count($stub['transients']) === 2, 'the new CSS is cached under its own key');

// A colour without "#" (written past the settings page) must not break the dashboard.
check(vars(brand_css(['brand_primary_color' => '1e3a8a']), 'light')['header-text-color'] === '#ffffff', 'a colour without # is read');

// AC-7: settings never saved (or saved empty) look like the defaults the settings page shows; no gradient.
$never = brand_css(['enable_custom_dashboard' => 1]);
check(strlen($never) > 1000, 'CSS is delivered');
check($never === brand_css($saved), 'never-saved settings give the CSS of the saved defaults');
check($never === brand_css(['brand_primary_color' => '', 'brand_secondary_color' => null]), 'empty colour values fall back to the defaults');
check(vars($never, 'light')['sfx-header-bg'] === '#00DBD0', 'default header is the solid primary colour');
foreach (Settings::get_fields() as $field) {
    $shown = Settings::get_default_header_settings() + Settings::get_default_card_settings() + Settings::get_default_layout_settings() + $defaults;
    check(!isset($shown[$field['id']]) || $shown[$field['id']] == $field['default'], "field default of {$field['id']} equals its reset default");
}

// AC-8: every "Border Color" pick reaches the border variable.
$v = vars(brand_css(['brand_border_color' => 'muted-foreground']), 'dark');
check($v['border'] === $v['muted-foreground'] && $v['input'] === $v['muted-foreground'], 'an automatic colour works as border colour');

// AC-8: an automatic text pick is previewed on the settings page as the dashboard shows it.
foreach ([
    'brand_header_text_color' => [['brand_header_bg_color' => 'black'], 'header-text-color'],
    'card_text_color' => [['card_background_color' => 'white'], 'card-text-color'],
    'card_hover_text_color' => [['card_hover_background_color' => 'black'], 'card-hover-text'],
] as $field => [$options, $name]) {
    $v = vars(brand_css($options + $defaults), 'light');
    $m = new ReflectionMethod(AssetManager::class, 'get_preview_css');
    if (PHP_VERSION_ID < 80100) {
        $m->setAccessible(true);
    }
    $found = preg_match("/:has\\(#{$field}\\) \\{ --primary-foreground: ([^;]+); --secondary-foreground: ([^;]+);/", $m->invoke(null), $preview);
    check($found === 1 && rgb($preview[1], []) == rgb($v[$name], $v) && $preview[1] === $preview[2], "preview of $field shows the dashboard's text colour");
}

// Guard: a raw brand or status colour is a surface or icon colour; as text colour it needs its -text variant.
// A muted button keeps its own text colour on focus too, and no filter changes a status button's contrast.
$rules = [];
foreach (['dashboard-style.css', 'pell.min.css'] as $file) {
    $sheet = preg_replace('#/\*.*?\*/#s', '', file_get_contents(__DIR__ . "/../inc/CustomDashboard/assets/$file"));
    preg_match_all('/([^{}]+)\{([^{}]*)\}/', $sheet, $found, PREG_SET_ORDER);
    check(count($found) > 20, "$file was read");
    $rules = array_merge($rules, $found);
}
$focus = [];
foreach ($rules as [, $selector, $body]) {
    $selector = trim(preg_replace('/\s+/', ' ', $selector));
    if (preg_match('/(?<![-\w])color:\s*hsl\(var\(--(primary|success|warning|destructive|ring|accent)\b(?!-)/', $body) && !str_contains($selector, 'icon')) {
        check(false, "raw brand or status colour as text colour: $selector");
    }
    check(!str_contains($selector, 'sfx-health-action') || !preg_match('/filter|opacity/', $body), "contrast changed on a status button: $selector");
    if (str_contains($body, 'color: hsl(var(--foreground))')) {
        array_push($focus, ...explode(', ', $selector));
    }
}
foreach (['.sfx-health-action-muted:focus', '.sfx-updates-action-muted:focus'] as $selector) {
    check(in_array($selector, $focus, true), "$selector keeps the muted button's text colour");
}

echo $failures === 0 ? "PASS: custom dashboard colours\n" : "{$failures} check(s) failed\n";
exit($failures === 0 ? 0 : 1);
