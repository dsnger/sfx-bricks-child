<?php

declare(strict_types=1);

$test_options = [];

function get_option($name, $default = false)
{
    global $test_options;
    return array_key_exists($name, $test_options) ? $test_options[$name] : $default;
}
function add_action($hook, $callback, $priority = 10, $args = 1) { return true; }
$test_registered = [];
function register_setting($group, $name, $args = []) { $GLOBALS['test_registered'][$name] = [$group, $args]; return true; }
$test_errors = [];
function add_settings_error($setting, $code, $message, $type = 'error') { global $test_errors; $test_errors[] = [$setting, $code, $message]; }
function __($s, $d = 'default') { return $s; }
function get_post_types($args = [], $output = 'names')
{
    $all = [
        'page' => ['Pages', false],
        'post' => ['Posts', true],
        'attachment' => ['Media', true],
        'bricks_template' => ['Templates', true],
        'cpt_public' => ['Jobs', true],
        'cpt_private' => ['Secrets', false],
    ];
    $out = [];
    foreach ($all as $name => [$label, $queryable]) {
        if (isset($args['name']) ? $args['name'] !== $name : (!empty($args['publicly_queryable']) && !$queryable)) {
            continue;
        }
        $out[$name] = (object) ['name' => $name, 'label' => $label, 'labels' => (object) ['name' => $label]];
    }
    return $output === 'objects' ? $out : array_keys($out);
}

require_once __DIR__ . '/../inc/Markdown/Settings.php';

use SFX\Markdown\Settings;

function assert_same($expected, $actual, string $message): void
{
    if ($expected !== $actual) {
        fwrite(STDERR, "FAIL: {$message}\nexpected: " . var_export($expected, true) . "\nactual:   " . var_export($actual, true) . "\n");
        exit(1);
    }
}

assert_same('sfx_markdown_options', Settings::OPTION_NAME, '1: option name');
assert_same('sfx_markdown_options', Settings::OPTION_GROUP, '1: option group');
$d = Settings::defaults();
assert_same(['post_types' => ['page', 'post']], $d, '1: defaults');

assert_same($d, Settings::sanitize('garbage'), '2: string -> defaults');
assert_same($d, Settings::sanitize(null), '2: null -> defaults');

assert_same(
    ['page', 'cpt_public'],
    Settings::sanitize(['post_types' => ['page', 'attachment', 'bricks_template', 'cpt_public', 'cpt_private', 'ghost', 'page', 3]])['post_types'],
    '3: post types filtered to the offered set'
);
assert_same([], Settings::sanitize(['post_types' => 'page'])['post_types'], '4: string post_types -> []');
assert_same(['post_types' => []], Settings::sanitize(['_present' => '1']), '4b: presence field only -> empty selection, nothing else stored');
assert_same($d, Settings::sanitize([]), '4c: neither post_types nor _present (an exported never-saved option) -> defaults');
assert_same($d, Settings::sanitize(['other' => 'x']), '4c: unrelated keys only -> defaults');
assert_same(['post_types' => []], Settings::sanitize(['post_types' => []]), '4d: saved empty selection stays empty');

$test_options['sfx_markdown_options'] = ['post_types' => ['ghost', 'cpt_public']];
assert_same(['post_types' => ['cpt_public']], Settings::get(), '5: get() re-sanitizes stored junk');
$test_options['sfx_markdown_options'] = 'junk';
assert_same($d, Settings::get(), '5: get() of non-array -> defaults');

assert_same(['post' => 'Posts', 'cpt_public' => 'Jobs', 'page' => 'Pages'], Settings::offered_post_types(), '6: offered post types, name => plural label');

// 7. Intro text (spec § 2).
assert_same('sfx_markdown_llms_intro', Settings::INTRO_OPTION, '7: intro option name');
assert_same('', Settings::intro(), '7: no stored intro -> empty');
assert_same("a\nb\nc\td", Settings::sanitize_intro("  a\r\nb\rc\td\x00\x07\x7F\u{85}\n  "), '7: CRLF/CR -> LF, controls removed (TAB/LF kept), trimmed');
assert_same('', Settings::sanitize_intro(['x']), '7: array -> empty');
assert_same('', Settings::sanitize_intro(null), '7: null -> empty');
assert_same([], $test_errors, '7: valid input raises no settings error');
$test_options['sfx_markdown_llms_intro'] = "Kept\r\nintro";
assert_same("Kept\nintro", Settings::intro(), '7: stored intro re-sanitized on read');
assert_same("Kept\nintro", Settings::sanitize_intro("a\xC0b"), '7: invalid UTF-8 -> previous intro kept');
assert_same([['sfx_markdown_llms_intro', 'invalid_utf8', 'The intro text was not saved: it is not valid UTF-8. The previous text was kept.']], $test_errors, '7: invalid UTF-8 -> settings error');
$test_options['sfx_markdown_llms_intro'] = "bad\xC0";
assert_same('', Settings::intro(), '7: stored invalid UTF-8 reads as empty');
$test_options['sfx_markdown_llms_intro'] = ['junk'];
assert_same('', Settings::intro(), '7: stored non-string reads as empty');

// 8. The intro is registered in the existing group, so the settings form saves it through options.php.
Settings::register_settings();
assert_same(
    ['sfx_markdown_options', ['type' => 'string', 'sanitize_callback' => [Settings::class, 'sanitize_intro'], 'default' => '']],
    $test_registered['sfx_markdown_llms_intro'] ?? null,
    '8: intro option registered in the group with its sanitize callback'
);

echo "markdown-settings-test: PASS\n";
