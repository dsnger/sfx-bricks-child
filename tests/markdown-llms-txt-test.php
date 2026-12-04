<?php

declare(strict_types=1);

set_error_handler(static function (int $no, string $msg, string $file, int $line): bool {
    fwrite(STDERR, "FAIL: PHP error {$no}: {$msg} at {$file}:{$line}\n");
    exit(1);
});

// --- WordPress stubs ---
$S = [];
final class WP_Post
{
    public function __construct(public int $ID, public string $post_title, public string $post_date, public string $post_type = 'post') {}
}
function reset_state(): void
{
    global $S;
    $S = [
        'options' => ['page_for_posts' => '7', 'sfx_markdown_options' => ['post_types' => ['page', 'post']]],
        'name' => 'A *B* &amp; Co', 'description' => 'Tag &#8211; line', 'posts' => ['page' => [], 'post' => []], 'calls' => [],
    ];
}
function get_option($name, $default = false) { global $S; return array_key_exists($name, $S['options']) ? $S['options'][$name] : $default; }
function get_post_types($args = [], $output = 'names')
{
    $out = [];
    foreach (['page' => 'Pages', 'post' => 'Posts', 'job' => 'Jobs'] as $n => $l) {
        $l = $GLOBALS['labels'][$n] ?? $l;
        $out[$n] = (object) ['name' => $n, 'label' => $l, 'labels' => (object) ['name' => $l]];
    }
    return $output === 'objects' ? $out : array_keys($out);
}
function get_bloginfo($k) { global $S; return $S[$k]; }
function get_the_title($p) { return $p->post_title; }
function get_permalink($p) { return 'https://ex.test/p' . $p->ID . '/'; }
function add_query_arg($key, $value, $url) { return $url . (strpos($url, '?') === false ? '?' : '&') . $key . '=' . $value; }
// Filters like WP_Query would: by the stub language map ('lang' => '' means all) and by the stub meta map on NOT EXISTS.
function get_posts($args)
{
    global $S;
    $S['calls'][] = $args;
    $posts = array_filter($S['posts'][$args['post_type']] ?? [], static function ($p) use ($S, $args): bool {
        if (($args['lang'] ?? '') !== '' && ($S['post_lang'][$p->ID] ?? null) !== $args['lang']) {
            return false;
        }
        return !(($args['meta_query'][0]['compare'] ?? '') === 'NOT EXISTS' && isset($S['meta'][$p->ID][$args['meta_query'][0]['key']]));
    });
    return array_slice(array_values($posts), 0, $args['numberposts']);
}
function wp_parse_url($u, $c = -1) { return parse_url($u, $c); }
// Polylang returns the language home for home_url() called from theme files (conrizon, 2026-12-03).
function home_url($path = '') { return 'https://ex.test/de' . $path; }
function __($s, $d = 'default') { global $S; return $S['translation'] ?? $s; }

require_once __DIR__ . '/support/html-api.php';
require_once __DIR__ . '/../inc/Markdown/Settings.php';
require_once __DIR__ . '/../inc/Markdown/Escape.php';
require_once __DIR__ . '/../inc/Markdown/ExcludeField.php';
require_once __DIR__ . '/../inc/Markdown/LlmsTxt.php';

use SFX\Markdown\LlmsTxt;

function assert_same($expected, $actual, string $message): void
{
    if ($expected !== $actual) {
        fwrite(STDERR, "FAIL: {$message}\nexpected: " . var_export($expected, true) . "\nactual:   " . var_export($actual, true) . "\n");
        exit(1);
    }
}

// 1. matches (D13).
$cases = [
    ['/llms.txt', '/', 404, null, false, true, 'plain 404'],
    ['/llms.txt?robots=1', '/', 404, null, false, false, 'query robots'],
    ['/llms.txt?', '/', 404, null, false, false, 'empty query'],
    ['/llms.txt?feed=rss2', '/', 404, null, false, false, 'query feed'],
    ['/llms.txt/', '/', 404, null, false, false, 'trailing slash'],
    ['/LLMS.txt', '/', 404, null, false, false, 'case'],
    ['/llms.txt', '/', 410, null, false, false, '410'],
    ['/llms.txt', '/', 503, null, false, false, '503'],
    ['/llms.txt', '/', 302, null, false, false, '302'],
    ['/llms.txt', '/', 200, '^llms\.txt$', false, true, 'Rank Math rule'],
    ['/llms.txt', '/', 200, '^other$', false, false, '200 other rule'],
    ['/llms.txt', '/', 200, null, false, false, '200 no rule'],
    ['/llms.txt', '/', 404, null, true, false, 'maintenance 404'],
    ['/llms.txt', '/', 200, '^llms\.txt$', true, false, 'maintenance rank math'],
    ['/sub/llms.txt', '/sub/', 404, null, false, true, 'subdir'],
    ['/llms.txt', '/sub/', 404, null, false, false, 'subdir wrong path'],
];
foreach ($cases as [$uri, $home, $status, $rule, $maint, $want, $label]) {
    assert_same($want, LlmsTxt::matches($uri, $home, $status, $rule, $maint, 'GET', false, false), "matches: {$label}");
}
assert_same(true, LlmsTxt::matches('/llms.txt', '/', 404, null, false, 'HEAD', false, false), 'matches: HEAD');
assert_same(false, LlmsTxt::matches('/llms.txt', '/', 200, '^llms\.txt$', false, 'POST', false, false), 'matches: POST');
assert_same(false, LlmsTxt::matches('/llms.txt', '/', 200, '^llms\.txt$', false, 'GET', true, false), 'matches: feed');
assert_same(false, LlmsTxt::matches('/llms.txt', '/', 200, '^llms\.txt$', false, 'GET', false, true), 'matches: robots');

// 1b. The site path comes from the home option, not from a language-filtered home_url().
reset_state();
$S['options']['home'] = 'https://ex.test';
assert_same('/', LlmsTxt::home_path(), 'home_path: root despite Polylang /de/');
assert_same(true, LlmsTxt::matches('/llms.txt', LlmsTxt::home_path(), 404, null, false, 'GET', false, false), 'matches: root with Polylang');
$S['options']['home'] = 'https://ex.test/sub/';
assert_same('/sub/', LlmsTxt::home_path(), 'home_path: subdir');

// 2. headers.
assert_same(
    ['Content-Type' => 'text/plain; charset=UTF-8', 'X-Robots-Tag' => 'noindex', 'Cache-Control' => 'private, no-store, max-age=0', 'X-SFX-Llms-Txt' => '1'],
    LlmsTxt::headers(),
    'headers'
);

// 3. render.
reset_state();
assert_same(null, LlmsTxt::newest_listed_url(), 'nothing listable -> null');
assert_same("# A \\*B\\* \\& Co\n\n> Tag – line\n", LlmsTxt::render(), 'empty site');
assert_same('page', $S['calls'][0]['post_type'], 'queries pages first');

reset_state();
$S['posts']['page'] = [new WP_Post(1, 'About', '2026-01-01 00:00:00', 'page')];
$S['posts']['post'] = [new WP_Post(2, 'Hello [x] &amp; more', '2026-03-01 00:00:00'), new WP_Post(3, 'Old', '2026-02-01 00:00:00')];
$out = LlmsTxt::render();
assert_same(
    "# A \\*B\\* \\& Co\n\n> Tag – line\n\n## Pages\n\n- [About](<https://ex.test/p1/?markdown=1>)\n\n## Posts\n\n"
    . "- [Hello \\[x\\] \\& more](<https://ex.test/p2/?markdown=1>)\n- [Old](<https://ex.test/p3/?markdown=1>)\n",
    $out,
    'render sections and escaped lines'
);
$page = $S['calls'][0];
$post = $S['calls'][1];
assert_same('publish', $page['post_status'], 'status');
assert_same(false, $page['has_password'], 'has_password');
assert_same(501, $page['numberposts'], 'numberposts');
assert_same([7], $page['post__not_in'], 'posts index excluded');
assert_same(['menu_order' => 'ASC', 'title' => 'ASC'], $page['orderby'], 'pages order');
assert_same('date', $post['orderby'], 'posts order');
assert_same('DESC', $post['order'], 'posts direction');
assert_same('https://ex.test/p2/', LlmsTxt::newest_listed_url(), 'newest listed url');

reset_state();
$S['options']['page_for_posts'] = '0';
LlmsTxt::render();
assert_same(true, !isset($S['calls'][0]['post__not_in']), 'no exclusion without posts page');

reset_state();
$S['description'] = '';
$S['options']['sfx_markdown_options'] = ['post_types' => []];
assert_same("# A \\*B\\* \\& Co\n", LlmsTxt::render(), 'no tagline, no types');

// Gate B pass 4: a trailing # in the site name is heading text, not a closing sequence.
reset_state();
$S['name'] = 'Studio #';
$S['description'] = '';
$S['options']['sfx_markdown_options'] = ['post_types' => []];
assert_same("# Studio \\#\n", LlmsTxt::render(), 'site name with trailing #');

// A trailing # followed by spaces or a tab is still heading text, in the site name and in a type label.
reset_state();
$S['name'] = "Studio # \t";
$S['description'] = '';
assert_same("# Studio \\#\n", LlmsTxt::render(), 'site name with trailing # and whitespace');
$S['posts']['post'] = [new WP_Post(2, 'Hi', '2026-03-01 00:00:00')];
$S['options']['sfx_markdown_options'] = ['post_types' => ['post']];
$GLOBALS['labels'] = ['post' => 'Posts # '];
assert_same(true, strpos(LlmsTxt::render(), "\n## Posts \\#\n") !== false, 'type label with trailing # and space');
unset($GLOBALS['labels']);

// An untitled post is labelled with its plain permalink, not listed as [](url).
reset_state();
$S['posts']['post'] = [new WP_Post(4, '', '2026-01-01 00:00:00'), new WP_Post(5, " &nbsp; ", '2026-01-02 00:00:00')];
$out = LlmsTxt::render();
assert_same(true, strpos($out, "- [https://ex.test/p4/](<https://ex.test/p4/?markdown=1>)\n") !== false, 'empty title -> permalink label');
assert_same(true, strpos($out, "- [https://ex.test/p5/](<https://ex.test/p5/?markdown=1>)\n") !== false, 'whitespace-only title -> permalink label');

// Entities from wptexturize are decoded, not shown literally.
reset_state();
$S['posts']['post'] = [new WP_Post(9, 'Don&#8217;t &#8211; &amp;', '2026-01-01 00:00:00')];
$out = LlmsTxt::render();
assert_same(true, strpos($out, '&#') === false, 'no numeric entity left');
assert_same(true, strpos($out, '- [Don’t – \\&](') !== false, 'decoded title');

// Translated notice is escaped.
reset_state();
$S['translation'] = '*More* [here]';
for ($i = 1; $i <= 501; $i++) {
    $S['posts']['post'][] = new WP_Post($i, "T{$i}", '2026-01-01 00:00:00');
}
assert_same(true, in_array('\\*More\\* \\[here\\]', explode("\n", LlmsTxt::render()), true), 'notice escaped');

// 501 found -> 500 lines and one notice.
reset_state();
for ($i = 1; $i <= 501; $i++) {
    $S['posts']['post'][] = new WP_Post($i, "T{$i}", '2026-01-01 00:00:00');
}
$lines = explode("\n", LlmsTxt::render());
$items = array_filter($lines, static fn($l) => str_starts_with($l, '- ['));
assert_same(500, count($items), '500 lines');
assert_same(true, in_array('More entries exist than are listed here.', $lines, true), 'more line');

// 4. Exclusion (spec § 1): every query filters the flag; the limit counts listed posts only.
$no_flag = [['key' => '_sfx_markdown_llms_exclude', 'compare' => 'NOT EXISTS']];
reset_state();
$S['posts']['page'] = [new WP_Post(1, 'About', '2026-01-01 00:00:00', 'page'), new WP_Post(2, 'Hidden', '2026-05-01 00:00:00', 'page')];
$S['meta'][2]['_sfx_markdown_llms_exclude'] = '1';
$out = LlmsTxt::render();
assert_same(false, strpos($out, 'Hidden'), 'excluded post absent');
assert_same(true, strpos($out, '- [About](') !== false, 'listed post present');
assert_same([$no_flag, $no_flag], array_column($S['calls'], 'meta_query'), 'every query carries the exclusion meta_query');
assert_same('https://ex.test/p1/', LlmsTxt::newest_listed_url(), 'newest url skips the excluded post');
$S['calls'] = [];
LlmsTxt::sections(false);
assert_same([], array_column($S['calls'], 'meta_query'), 'sections(false) does not filter the flag');

reset_state();
for ($i = 1; $i <= 501; $i++) {
    $S['posts']['post'][] = new WP_Post($i, "T{$i}", '2026-01-01 00:00:00');
}
$S['meta'][3]['_sfx_markdown_llms_exclude'] = '1';
$lines = explode("\n", LlmsTxt::render());
assert_same(500, count(array_filter($lines, static fn($l) => str_starts_with($l, '- ['))), '500 listed + 1 excluded -> 500 lines');
assert_same(false, in_array('More entries exist than are listed here.', $lines, true), '500 listed + 1 excluded -> no more line');

// 5. Intro (spec § 2): after the tagline block, before the first section.
reset_state();
$S['options']['sfx_markdown_llms_intro'] = "Line 1\n\n- [a](https://x)";
$S['posts']['page'] = [new WP_Post(1, 'About', '2026-01-01 00:00:00', 'page')];
assert_same(
    "# A \\*B\\* \\& Co\n\n> Tag – line\n\nLine 1\n\n- [a](https://x)\n\n## Pages\n\n- [About](<https://ex.test/p1/?markdown=1>)\n",
    LlmsTxt::render(),
    'intro after tagline, before sections'
);
$S['description'] = '';
assert_same(0, strpos(LlmsTxt::render(), "# A \\*B\\* \\& Co\n\nLine 1\n"), 'intro right after the H1 without tagline');

// 6. Without Polylang no query has a lang key, and sections carry lang null.
reset_state();
$S['posts']['page'] = [new WP_Post(1, 'About', '2026-01-01 00:00:00', 'page')];
$sections = LlmsTxt::sections();
assert_same([['lang' => null, 'slug' => null, 'type' => 'page', 'posts' => $S['posts']['page']]], $sections, 'sections without Polylang');
assert_same([false, false], array_map(static fn($a) => array_key_exists('lang', $a), $S['calls']), 'no lang key without Polylang');
assert_same([7], LlmsTxt::index_ids(), 'index ids without Polylang');

// 7. Polylang (spec § 3). Functions cannot be undefined, so they are declared only from here on.
if (!function_exists('pll_languages_list')) {
    function pll_languages_list($args = []) { global $S; return array_column($S['pll_langs'] ?? [], $args['fields'] ?? 'slug'); }
    function pll_is_translated_post_type($type) { return in_array($type, ['page', 'post'], true); }
    function pll_get_post_translations($id) { global $S; return $S['pll_translations'][$id] ?? []; }
}
function polylang_state(): void
{
    global $S;
    reset_state();
    $S['options']['sfx_markdown_options'] = ['post_types' => ['page', 'post', 'job']];
    $S['pll_langs'] = [['slug' => 'de', 'name' => 'Deutsch'], ['slug' => 'fr', 'name' => 'Français'], ['slug' => 'en', 'name' => 'English']];
    $S['posts']['page'] = [new WP_Post(1, 'Über', '2026-01-01 00:00:00', 'page'), new WP_Post(2, 'About', '2026-01-02 00:00:00', 'page')];
    $S['posts']['post'] = [new WP_Post(3, 'Hallo', '2026-03-01 00:00:00'), new WP_Post(6, 'Ohne Sprache', '2026-04-01 00:00:00')];
    $S['posts']['job'] = [new WP_Post(4, 'Dev', '2026-02-01 00:00:00', 'job')];
    $S['post_lang'] = [1 => 'de', 2 => 'en', 3 => 'de'];
    $S['pll_translations'] = [7 => ['de' => 7, 'en' => 8]];
}
polylang_state();
assert_same(
    "# A \\*B\\* \\& Co\n\n> Tag – line\n\n## Deutsch\n\n### Pages\n\n- [Über](<https://ex.test/p1/?markdown=1>)\n\n### Posts\n\n- [Hallo](<https://ex.test/p3/?markdown=1>)\n"
    . "\n## English\n\n### Pages\n\n- [About](<https://ex.test/p2/?markdown=1>)\n\n## Jobs\n\n- [Dev](<https://ex.test/p4/?markdown=1>)\n",
    LlmsTxt::render(),
    'language sections, empty language and unassigned post left out, untranslated type last'
);
assert_same(
    [['page', 'de'], ['post', 'de'], ['page', 'fr'], ['post', 'fr'], ['page', 'en'], ['post', 'en'], ['job', '']],
    array_map(static fn($a) => [$a['post_type'], $a['lang']], $S['calls']),
    'queries per language, untranslated type with lang empty'
);
foreach ($S['calls'] as $call) {
    assert_same([7, 8], $call['post__not_in'], 'every query excludes the posts index and its translations');
    assert_same($no_flag, $call['meta_query'], 'every Polylang query carries the exclusion meta_query');
}
assert_same([7, 8], LlmsTxt::index_ids(), 'index ids with translations');
assert_same('Deutsch', LlmsTxt::sections()[0]['lang'], 'section lang is the language name');
assert_same('https://ex.test/p3/', LlmsTxt::newest_listed_url(), 'newest url across language sections');

polylang_state();
$S['pll_langs'] = [['slug' => 'de', 'name' => 'Deutsch']];
$S['options']['sfx_markdown_options'] = ['post_types' => ['page']];
assert_same(true, strpos(LlmsTxt::render(), "\n## Deutsch\n\n### Pages\n\n- [Über](") !== false, 'one language still grouped');

// Gate B pass 1: two languages may share a name; each still gets its own section.
polylang_state();
$S['pll_langs'] = [['slug' => 'en', 'name' => 'English'], ['slug' => 'gb', 'name' => 'English']];
$S['options']['sfx_markdown_options'] = ['post_types' => ['page']];
$S['post_lang'] = [1 => 'gb', 2 => 'en'];
assert_same(
    "# A \\*B\\* \\& Co\n\n> Tag – line\n\n## English\n\n### Pages\n\n- [About](<https://ex.test/p2/?markdown=1>)\n"
    . "\n## English\n\n### Pages\n\n- [Über](<https://ex.test/p1/?markdown=1>)\n",
    LlmsTxt::render(),
    'same-named languages keep separate sections'
);

polylang_state();
$S['pll_langs'] = [];
$S['options']['sfx_markdown_options'] = ['post_types' => ['page']];
$S['post_lang'] = [];
LlmsTxt::render();
assert_same(false, array_key_exists('lang', $S['calls'][0]), 'no languages configured -> ungrouped, no lang key');

echo "PASS\n";
