<?php

declare(strict_types=1);

/**
 * \SFX\ThemeAuthor (spec docs/superpowers/specs/2026-12-14-theme-author-design.md):
 * saving (AC-6), the themes filter (AC-1..AC-5) and the two fields. Purge: tests/data-purge-test.php Case 14.
 *
 * Run: php tests/theme-author-test.php
 */

$stub = ['sfx_general_theme_author' => '', 'sfx_general_theme_author_uri' => ''];
$failures = 0;

function add_filter(...$a): bool { return true; }
function get_option($name, $default = false) { return $GLOBALS['stub'][$name] ?? $default; }
function get_stylesheet(): string { return 'sfx-bricks-child-live'; }
function esc_attr($text): string { return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8', false); }
function esc_html($text): string { return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8', false); }
function wp_get_theme()
{
    return new class {
        public function get($k) { return ['Author' => 'Daniel Sänger (smilefx.io)', 'AuthorURI' => 'https://smilefx.io/'][$k] ?? ''; }
    };
}
// Core's sanitize_text_field() steps that matter here: a lone "<" becomes &lt;, tags go, whitespace collapses, trim.
function sanitize_text_field($str): string
{
    $s = (string) $str;
    $s = (string) preg_replace('/<(?![a-zA-Z\/!?])/', '&lt;', $s);
    $s = strip_tags($s);
    $s = (string) preg_replace('/[\r\n\t ]+/', ' ', $s);
    return trim($s);
}
// Core's esc_url() steps that matter here: a disallowed scheme gives '', display context encodes & and '.
function esc_url($url, $protocols = null, $context = 'display'): string
{
    $url = trim((string) $url);
    if ($url === '') {
        return '';
    }
    if (preg_match('/^([a-z][a-z0-9+.-]*):/i', $url, $m) && !in_array(strtolower($m[1]), (array) $protocols, true)) {
        return '';
    }
    if (!str_contains($url, ':') && !in_array($url[0], ['/', '#', '?'], true)) {
        $url = 'http://' . $url; // 6.1 behaviour: the theme must not rely on core's https
    }
    if ($context === 'display') {
        $url = str_replace(['&amp;', '&', "'"], ['&#038;', '&#038;', '&#039;'], $url);
    }
    return $url;
}
function esc_url_raw($url, $protocols = null): string { return esc_url($url, $protocols, 'db'); }

require dirname(__DIR__) . '/inc/ThemeName.php';
require dirname(__DIR__) . '/inc/ThemeAuthor.php';

use SFX\ThemeAuthor;

function assert_true(bool $condition, string $message): void
{
    global $failures;
    if (!$condition) {
        echo "FAIL: {$message}\n";
        $failures++;
    }
}

function set_author($name, $uri): void
{
    $GLOBALS['stub']['sfx_general_theme_author'] = $name;
    $GLOBALS['stub']['sfx_general_theme_author_uri'] = $uri;
}

// ---- AC-6 saving the link
$cases = [
    ['javascript:alert(1)', '', 'javascript: refused'],
    ['data:text/html,x', '', 'data: refused'],
    ['mailto:a@b.c', '', 'mailto: refused'],
    ['ftp://x', '', 'ftp: refused'],
    ['/about', '', 'relative path refused'],
    ['?x', '', 'query-only refused'],
    ['smilefx.io', 'https://smilefx.io', 'schemeless gets https://'],
    [' https://a.example/x?y=1&z=2 ', 'https://a.example/x?y=1&z=2', 'trimmed, & raw'],
    ['HTTP://A.example', 'HTTP://A.example', 'upper-case scheme kept'],
    ['', '', 'empty'],
    [['x'], '', 'non-string'],
    [null, '', 'null'],
];
foreach ($cases as [$in, $want, $msg]) {
    $got = ThemeAuthor::sanitize_uri($in);
    assert_true($got === $want, "AC-6: {$msg} (got " . json_encode($got) . ')');
    assert_true(ThemeAuthor::sanitize_uri($got) === $got, "AC-6: idempotent for {$msg}");
}
// Saving the name: the theme name's rule.
assert_true(ThemeAuthor::sanitize_name(' <b>Agentur</b> ' . str_repeat('x', 120)) === mb_substr('Agentur ' . str_repeat('x', 120), 0, 100), 'AC-6: name tags stripped, cut to 100');
assert_true(ThemeAuthor::sanitize_name(['x']) === '', 'AC-6: non-string name saves empty');

// ---- AC-1..AC-5 themes filter
$themes = [
    'bricks' => ['id' => 'bricks', 'author' => 'Bricks', 'authorAndUri' => '<a href="https://bricksbuilder.io/">Bricks</a>'],
    'sfx-bricks-child-live' => [
        'id' => 'sfx-bricks-child-live',
        'author' => 'Daniel Sänger (smilefx.io)',
        'authorAndUri' => '<a href="https://smilefx.io/">Daniel Sänger (smilefx.io)</a>',
    ],
];
$own = fn(array $out): array => $out['sfx-bricks-child-live'];

foreach ([['', ''], ['  ', ' '], [['x'], ['y']], ['', 'javascript:alert(1)'], ["\u{00A0}", '/about']] as [$n, $u]) {
    set_author($n, $u);
    assert_true(ThemeAuthor::filter_themes($themes) === $themes, 'AC-1: unchanged for ' . json_encode([$n, $u]));
}

set_author('A & B', '');
$e = $own(ThemeAuthor::filter_themes($themes));
assert_true($e['author'] === 'A &amp; B' && $e['authorAndUri'] === 'A &amp; B', 'AC-2: name only, encoded, no link (got ' . json_encode($e) . ')');
set_author("O'Reilly", '');
$e = $own(ThemeAuthor::filter_themes($themes));
assert_true($e['authorAndUri'] === "O'Reilly" && strpos($e['authorAndUri'], '<a') === false, "AC-2: apostrophe raw, no link");

set_author('Client & Co', 'https://client.example/');
$e = $own(ThemeAuthor::filter_themes($themes));
assert_true($e['author'] === 'Client &amp; Co', 'AC-3: author is the encoded name');
assert_true($e['authorAndUri'] === '<a href="https://client.example/">Client &amp; Co</a>', 'AC-3: linked (got ' . json_encode($e['authorAndUri']) . ')');
set_author('X', "https://c.example/?a=1&b='2'");
$e = $own(ThemeAuthor::filter_themes($themes));
assert_true($e['authorAndUri'] === '<a href="https://c.example/?a=1&#038;b=&#039;2&#039;">X</a>', 'AC-3: link through esc_url (got ' . json_encode($e['authorAndUri']) . ')');

set_author('', 'https://client.example/');
$e = $own(ThemeAuthor::filter_themes($themes));
assert_true($e['author'] === 'Daniel Sänger (smilefx.io)', 'AC-4: link only leaves author');
assert_true($e['authorAndUri'] === '<a href="https://client.example/">Daniel Sänger (smilefx.io)</a>', 'AC-4: header name linked to the new link (got ' . json_encode($e['authorAndUri']) . ')');
$noauthor = ['sfx-bricks-child-live' => ['id' => 'sfx-bricks-child-live']];
assert_true(ThemeAuthor::filter_themes($noauthor) === $noauthor, 'D6: link only without an author key leaves the entry');

set_author('Client', 'https://client.example/');
$out = ThemeAuthor::filter_themes($themes);
assert_true($out['bricks'] === $themes['bricks'], 'AC-5: other theme unchanged');
$other = ['bricks' => $themes['bricks']];
assert_true(ThemeAuthor::filter_themes($other) === $other, 'AC-5: list without this theme unchanged');
assert_true(ThemeAuthor::filter_themes('x') === 'x', 'non-array filter input passes through');
assert_true(ThemeAuthor::filter_themes(['sfx-bricks-child-live' => 'x']) === ['sfx-bricks-child-live' => 'x'], 'non-array entry passes through');

// ---- fields
set_author('a &lt; "b"', 'https://c.example/?a=1&b=2');
ob_start();
ThemeAuthor::render_name_field(['description' => 'Desc <b>']);
$html = (string) ob_get_clean();
assert_true(strpos($html, 'name="sfx_general_theme_author"') !== false && strpos($html, 'maxlength="100"') !== false, 'name field posts the option, maxlength 100');
assert_true(strpos($html, 'value="a &lt; &quot;b&quot;"') !== false, 'name value escaped, not double-encoded');
assert_true(strpos($html, 'placeholder="Daniel Sänger (smilefx.io)"') !== false, 'name placeholder is the header author');
assert_true(strpos($html, 'Desc &lt;b&gt;') !== false, 'description escaped');
ob_start();
ThemeAuthor::render_uri_field(['description' => 'D']);
$html = (string) ob_get_clean();
assert_true(strpos($html, 'name="sfx_general_theme_author_uri"') !== false && strpos($html, 'type="text"') !== false && strpos($html, 'inputmode="url"') !== false, 'link field: text input, inputmode url');
assert_true(strpos($html, 'value="https://c.example/?a=1&amp;b=2"') !== false, 'link value escaped (got ' . $html . ')');
assert_true(strpos($html, 'placeholder="https://smilefx.io/"') !== false, 'link placeholder is the header author URI');

if ($failures > 0) {
    echo "{$failures} failure(s)\n";
    exit(1);
}
echo "PASS: theme-author\n";
