<?php

declare(strict_types=1);

/**
 * \SFX\ThemeName (spec docs/superpowers/specs/2026-12-14-theme-name-design.md):
 * saving (AC-4), the themes filter (AC-1..AC-3), the Customizer panel title (AC-6)
 * and At a Glance (AC-6a). Purge: tests/data-purge-test.php Case 13.
 *
 * Run: php tests/theme-name-test.php
 */

$stub = ['option' => '', 'can' => true];
$failures = 0;

function __($text, $domain = null) { return $text; }
function esc_attr($text): string { return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8', false); }
function esc_html($text): string { return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8', false); }
function add_action(...$a): bool { return true; }
function add_filter(...$a): bool { return true; }
function get_option($name, $default = false) { return $GLOBALS['stub']['option']; }
function get_stylesheet(): string { return 'sfx-bricks-child-live'; }
function current_user_can($cap): bool { return $GLOBALS['stub']['can']; }
function wp_get_theme() { return new class { public function get($k) { return 'Smilefx Bricks Child Theme'; } }; }
// Core's sanitize_text_field() steps that matter here: a lone "<" becomes &lt;, tags go, whitespace collapses, trim.
function sanitize_text_field($str): string
{
    $s = (string) $str;
    $s = (string) preg_replace('/<(?![a-zA-Z\/!?])/', '&lt;', $s);
    $s = strip_tags($s);
    $s = (string) preg_replace('/[\r\n\t ]+/', ' ', $s);
    return trim($s);
}

require dirname(__DIR__) . '/inc/ThemeName.php';

use SFX\ThemeName;

function assert_true(bool $condition, string $message): void
{
    global $failures;
    if (!$condition) {
        echo "FAIL: {$message}\n";
        $failures++;
    }
}

// ---- AC-4 saving
$cases = [
    ['  My <b>Client</b>  Theme ', 'My Client Theme', 'tags stripped, whitespace trimmed'],
    [str_repeat('a', 120), str_repeat('a', 100), 'cut to 100'],
    [str_repeat('a', 99) . ' b', str_repeat('a', 99), 'trimmed when character 100 is a space'],
    [str_repeat('a', 99) . "\u{1F600}x", str_repeat('a', 99) . "\u{1F600}", 'a supplementary-plane character counts as one'],
    ["\u{00A0}", '', 'a lone U+00A0 is empty'],
    ["\u{00A0}Name\u{00A0}", 'Name', 'U+00A0 trimmed'],
    ['a < b', 'a &lt; b', 'a lone < as core stores it'],
    [['x'], '', 'a non-string saves empty'],
    [null, '', 'null saves empty'],
];
foreach ($cases as [$in, $want, $msg]) {
    $got = ThemeName::sanitize($in);
    assert_true($got === $want, "AC-4: {$msg} (got " . json_encode($got) . ')');
    assert_true(ThemeName::sanitize($got) === $got, "AC-4: idempotent for {$msg}");
}

// ---- AC-1..AC-3 themes filter
$themes = [
    'bricks' => ['id' => 'bricks', 'name' => 'Bricks'],
    'sfx-bricks-child-live' => ['id' => 'sfx-bricks-child-live', 'name' => 'Smilefx Bricks Child Theme'],
];
foreach (['', '   ', "\u{00A0}", ['x'], false] as $v) {
    $stub['option'] = $v;
    assert_true(ThemeName::filter_themes($themes) === $themes, 'AC-1: unchanged for stored ' . json_encode($v));
}
$expect = [
    'A & B > C' => 'A &amp; B &gt; C',
    '<b>X</b>' => 'X',
    "O'Reilly" => "O'Reilly",
    'a &lt; b' => 'a &lt; b',
];
foreach ($expect as $stored => $want) {
    $stub['option'] = $stored;
    $out = ThemeName::filter_themes($themes);
    assert_true($out['sfx-bricks-child-live']['name'] === $want, "AC-2: {$stored} -> {$want} (got " . json_encode($out['sfx-bricks-child-live']['name']) . ')');
    assert_true($out['bricks'] === $themes['bricks'], 'AC-3: other theme unchanged');
}
$stub['option'] = 'Client';
$other = ['bricks' => ['id' => 'bricks', 'name' => 'Bricks']];
assert_true(ThemeName::filter_themes($other) === $other, 'AC-3: list without this theme unchanged');
assert_true(ThemeName::filter_themes('x') === 'x', 'non-array filter input passes through');
assert_true(ThemeName::filter_themes(['sfx-bricks-child-live' => 'x']) === ['sfx-bricks-child-live' => 'x'], 'non-array entry passes through');

// ---- AC-6 Customizer panel title
function manager(bool $active, ?object $panel): object
{
    return new class($active, $panel) {
        public function __construct(private bool $active, private ?object $panel) {}
        public function is_theme_active(): bool { return $this->active; }
        public function get_panel($id) { return $id === 'themes' ? $this->panel : null; }
    };
}
$panel = (object) ['title' => 'Smilefx Bricks Child Theme'];
$stub['option'] = 'A & B';
ThemeName::customize_panel(manager(true, $panel));
assert_true($panel->title === 'A &amp; B', 'AC-6: title replaced, encoded like display()');
$panel->title = 'Orig';
ThemeName::customize_panel(manager(false, $panel));
assert_true($panel->title === 'Orig', 'AC-6: not while previewing (theme not active)');
$stub['option'] = '';
ThemeName::customize_panel(manager(true, $panel));
assert_true($panel->title === 'Orig', 'AC-6: empty name leaves the title');
$stub['option'] = 'Client';
ThemeName::customize_panel(manager(true, null));
assert_true(true, 'AC-6: absent panel is a no-op, no error');

// ---- AC-6a At a Glance
$core = 'WordPress %1$s running %2$s theme.';
$stub['option'] = '100% Pure & <Co>';
$got = ThemeName::at_a_glance($core);
assert_true(sprintf($got, '7.2') === 'WordPress 7.2 running <a href="themes.php">100% Pure &amp;</a> theme.', 'AC-6a: replaced, linked, % survives sprintf (got ' . json_encode(sprintf($got, '7.2')) . ')');
$stub['can'] = false;
assert_true(sprintf(ThemeName::at_a_glance($core), '7.2') === 'WordPress 7.2 running 100% Pure &amp; theme.', 'AC-6a: no link without switch_themes');
$stub['can'] = true;
assert_true(ThemeName::at_a_glance('Custom %1$s and %2$s') === 'Custom %1$s and %2$s', 'AC-6a: another format string unchanged');
$stub['option'] = '';
assert_true(ThemeName::at_a_glance($core) === $core, 'AC-6a: empty name unchanged');

// ---- field
$stub['option'] = 'a &lt; "b"';
ob_start();
ThemeName::render_field(['description' => 'Desc <b>']);
$html = (string) ob_get_clean();
assert_true(strpos($html, 'name="sfx_general_theme_name"') !== false && strpos($html, 'maxlength="100"') !== false, 'field posts the option, maxlength 100');
assert_true(strpos($html, 'value="a &lt; &quot;b&quot;"') !== false, 'field value escaped, not double-encoded');
assert_true(strpos($html, 'Desc &lt;b&gt;') !== false, 'description escaped');
assert_true(strpos($html, 'placeholder="Smilefx Bricks Child Theme"') !== false, 'placeholder shows the header name');

if ($failures > 0) {
    echo "{$failures} failure(s)\n";
    exit(1);
}
echo "PASS: theme-name\n";
