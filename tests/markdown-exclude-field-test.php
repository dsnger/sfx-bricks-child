<?php

declare(strict_types=1);

// llms.txt exclusion checkbox (spec § 1): save gates, meta box, overview query.

final class WP_Post
{
    public int $ID;
    public string $post_type;
    public function __construct(int $id, string $type) { $this->ID = $id; $this->post_type = $type; }
}

const ROLES = [
    'administrator' => ['manage_options', 'edit_post'],
    'no_manage'     => ['edit_post'],
    'no_edit_post'  => ['manage_options'],
];
$test_role = 'administrator';
$test_meta = [];
$test_hooks = [];
$test_boxes = [];
$test_get_posts = [];
$tr = []; // translations, to show a translated string is escaped

function current_user_can(string $cap, ...$args): bool { return in_array($cap, ROLES[$GLOBALS['test_role']], true); }
function wp_verify_nonce($nonce, $action) { return $nonce === 'good' && $action === 'sfx_markdown_llms_exclude_save' ? 1 : false; }
function wp_unslash($v) { return is_string($v) ? stripslashes($v) : $v; }
function update_post_meta($id, $key, $value) { $GLOBALS['test_meta'][$id][$key] = $value; return true; }
function delete_post_meta($id, $key) { unset($GLOBALS['test_meta'][$id][$key]); return true; }
function get_post_meta($id, $key, $single = false) { return $GLOBALS['test_meta'][$id][$key] ?? ''; }
function wp_is_post_autosave($id) { return $GLOBALS['test_autosave'] ?? false; }
function wp_is_post_revision($id) { return $GLOBALS['test_revision'] ?? false; }
function add_action($hook, $cb, $priority = 10, $args = 1) { $GLOBALS['test_hooks'][] = [$hook, $cb, $priority, $args]; return true; }
function add_meta_box($id, $title, $cb, $screen = null, $context = 'advanced', $priority = 'default') { $GLOBALS['test_boxes'][$id] = [$title, $cb, $screen, $context, $priority]; }
function wp_nonce_field($action, $name) { echo '<input type="hidden" name="' . $name . '" value="nonce-for:' . $action . '" />'; }
function __($t, $d = null) { return $GLOBALS['tr'][$t] ?? $t; }
function esc_html($t) { return htmlspecialchars((string) $t); }
function esc_attr($t) { return htmlspecialchars((string) $t, ENT_QUOTES); }
function esc_html__($t, $d = null) { return esc_html(__($t)); }
function esc_html_e($t, $d = null) { echo esc_html(__($t)); }
function checked($c) { echo $c ? ' checked="checked"' : ''; }
function get_option($n, $d = false) { return $GLOBALS['test_options'][$n] ?? $d; }
function get_post_types($args = [], $out = 'names')
{
    $o = [];
    foreach (['page' => 'Pages', 'post' => 'Posts', 'attachment' => 'Media'] as $n => $l) {
        $o[$n] = (object) ['name' => $n, 'label' => $l, 'labels' => (object) ['name' => $l]];
    }
    return $o;
}
function get_posts($args) { $GLOBALS['test_get_posts'][] = $args; return ['result']; }

require_once __DIR__ . '/../inc/Markdown/Settings.php';
require_once __DIR__ . '/../inc/Markdown/LlmsTxt.php';
require_once __DIR__ . '/../inc/Markdown/ExcludeField.php';

use SFX\Markdown\ExcludeField;

function assert_same($expected, $actual, string $m): void
{
    if ($expected !== $actual) {
        fwrite(STDERR, "FAIL: {$m}\nexpected: " . var_export($expected, true) . "\nactual:   " . var_export($actual, true) . "\n");
        exit(1);
    }
}
function contains(string $hay, string $needle, string $m): void { assert_same(true, str_contains($hay, $needle), $m . " (missing: {$needle})"); }

const META = '_sfx_markdown_llms_exclude';

/** Simulates the edit form for post 5; null leaves a key out. */
function submit(?string $checked, $nonce = 'good', string $post_id = '5'): void
{
    $_POST = ['post_ID' => $post_id];
    if ($checked !== null) {
        $_POST['sfx_markdown_llms_exclude'] = $checked;
    }
    if ($nonce !== null) {
        $_POST['sfx_markdown_llms_exclude_nonce'] = $nonce;
    }
    ExcludeField::save(5);
}
function flag(): ?string { return $GLOBALS['test_meta'][5][META] ?? null; }

assert_same(META, ExcludeField::META, '0: meta key');

// 1. register(): meta box and save hooks, no meta registration.
ExcludeField::register();
assert_same(
    [['add_meta_boxes', [ExcludeField::class, 'add_meta_box'], 10, 2], ['save_post', [ExcludeField::class, 'save'], 10, 1]],
    $test_hooks,
    '1: hooks'
);

// 2. Save: checked stores '1', unchecked deletes.
submit('1');
assert_same('1', flag(), '2: checked stores 1');
submit(null);
assert_same(null, flag(), '2: unchecked deletes');

// 3. No-op without a valid string nonce.
$test_meta[5][META] = '1';
submit(null, null);
assert_same('1', flag(), '3: missing nonce leaves the flag');
submit(null, ['good']);
assert_same('1', flag(), '3: array nonce leaves the flag');
submit(null, 'bad');
assert_same('1', flag(), '3: invalid nonce leaves the flag');

// 4. Another post saved in the same request (review focus 5), or no post_ID.
submit(null, 'good', '9');
assert_same('1', flag(), '4: post_ID mismatch leaves the flag');
$_POST = ['sfx_markdown_llms_exclude_nonce' => 'good'];
ExcludeField::save(5);
assert_same('1', flag(), '4: no post_ID leaves the flag');

// 5. Autosave and revision.
$test_autosave = 6;
submit(null);
assert_same('1', flag(), '5: autosave leaves the flag');
$test_autosave = false;
$test_revision = 4;
submit(null);
assert_same('1', flag(), '5: revision leaves the flag');
$test_revision = false;

// 6. Capability: manage_options AND edit_post.
foreach (['no_manage', 'no_edit_post'] as $role) {
    $test_role = $role;
    assert_same(false, ExcludeField::can_edit(5), "6: {$role} cannot edit");
    submit(null);
    assert_same('1', flag(), "6: {$role} cannot delete");
    unset($test_meta[5][META]);
    submit('1');
    assert_same(null, flag(), "6: {$role} cannot store");
    $test_meta[5][META] = '1';
}
$test_role = 'administrator';
assert_same(true, ExcludeField::can_edit(5), '6: administrator can edit');

// 7. Meta box: offered types and capable users only.
$page = new WP_Post(5, 'page');
ExcludeField::add_meta_box('page', $page);
assert_same(['llms.txt', [ExcludeField::class, 'render_meta_box'], 'page', 'side', 'low'], $test_boxes['sfx_markdown_llms_exclude'] ?? null, '7: box on a page');
$test_boxes = [];
ExcludeField::add_meta_box('attachment', new WP_Post(5, 'attachment'));
assert_same([], $test_boxes, '7: no box on attachments');
ExcludeField::add_meta_box('sfx_contact_info', $page);
assert_same([], $test_boxes, '7: no box on a type that is not offered');
ExcludeField::add_meta_box('page', null);
assert_same([], $test_boxes, '7: no box without a post');
foreach (['no_manage', 'no_edit_post'] as $role) {
    $test_role = $role;
    ExcludeField::add_meta_box('page', $page);
    assert_same([], $test_boxes, "7: no box for {$role}");
    ob_start();
    ExcludeField::render_meta_box($page);
    assert_same('', ob_get_clean(), "7: nothing rendered for {$role}");
}
$test_role = 'administrator';

// 8. Render: nonce, checkbox, checked state, escaped text.
$tr = ['Leave out of llms.txt' => 'Leave <out>'];
ob_start();
ExcludeField::render_meta_box($page);
$html = (string) ob_get_clean();
contains($html, 'name="sfx_markdown_llms_exclude_nonce" value="nonce-for:sfx_markdown_llms_exclude_save"', '8: nonce field');
contains($html, 'type="checkbox" name="sfx_markdown_llms_exclude" value="1" checked="checked"', '8: checked when the flag is 1');
contains($html, 'Leave &lt;out&gt;', '8: label escaped');
assert_same(false, str_contains($html, 'Leave <out>'), '8: label not raw');
contains($html, 'The Markdown version of this page stays available.', '8: note');
unset($test_meta[5][META]);
ob_start();
ExcludeField::render_meta_box($page);
$html = (string) ob_get_clean();
contains($html, 'name="sfx_markdown_llms_exclude" value="1" />', '8: unchecked without the flag');
$tr = [];

// 9. Overview query: offered types, any status (trash and auto-draft omitted by 'any'), newest first, 501.
$test_options = ['page_for_posts' => 12];
assert_same(['result'], ExcludeField::excluded_posts(), '9: returns get_posts');
assert_same([
    'post_type' => ['page', 'post'],
    'post_status' => 'any',
    'numberposts' => 501,
    'orderby' => 'date',
    'order' => 'DESC',
    'meta_query' => [['key' => META, 'compare' => 'EXISTS']],
    'post__not_in' => [12],
], $test_get_posts[0], '9: query without Polylang');

// 10. Polylang: 'lang' => '' so the admin language filter hides nothing (review focus 2); index translations out.
// eval: a top-level declaration would be hoisted and make case 9 run with Polylang.
eval('function pll_languages_list($args = []) { return ["de", "en"]; } function pll_get_post_translations($id) { return ["de" => 12, "en" => 13]; }');
$test_get_posts = [];
ExcludeField::excluded_posts();
assert_same('', $test_get_posts[0]['lang'] ?? null, '10: lang empty with Polylang');
assert_same([12, 13], $test_get_posts[0]['post__not_in'], '10: every translation of the posts index left out');

echo "markdown-exclude-field-test: OK\n";
