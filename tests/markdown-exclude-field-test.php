<?php

declare(strict_types=1);

// llms.txt exclusion checkbox (spec § 1): save gates, meta box, overview query.

final class WP_Post
{
    public int $ID;
    public string $post_type;
    public string $post_status = 'publish';
    public string $title = '';
    public function __construct(int $id, string $type) { $this->ID = $id; $this->post_type = $type; }
}
final class WP_Query
{
    public array $posts = ['result'];
    public int $max_num_pages = 3;
    public function __construct(array $args)
    {
        $GLOBALS['test_get_posts'][] = $args;
        if (isset($GLOBALS['test_query'])) {
            [$this->posts, $this->max_num_pages] = $GLOBALS['test_query'];
        }
    }
}
final class Died extends Exception {}
final class Redirected extends Exception {}
final class Json extends Exception { public function __construct(public bool $ok, public $data, public ?int $status) { parent::__construct('json'); } }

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

function current_user_can(string $cap, ...$args): bool { return in_array($cap, ROLES[$GLOBALS['test_role']], true) && !($cap === 'edit_post' && in_array($args[0] ?? null, $GLOBALS['test_cannot_edit'] ?? [], true)); }
$test_nonce_action = 'sfx_markdown_llms_exclude_save';
function wp_verify_nonce($nonce, $action) { return $nonce === 'good' && $action === $GLOBALS['test_nonce_action'] ? 1 : false; }
function wp_unslash($v) { return is_string($v) ? stripslashes($v) : $v; }
// Like WordPress: false for a failure, and also for an unchanged value or a key that is not there.
function update_post_meta($id, $key, $value) { if (($GLOBALS['test_fail_write'] ?? false) || ($GLOBALS['test_meta'][$id][$key] ?? null) === $value) { return false; } $GLOBALS['test_meta'][$id][$key] = $value; return true; }
function delete_post_meta($id, $key) { if (($GLOBALS['test_fail_write'] ?? false) || !isset($GLOBALS['test_meta'][$id][$key])) { return false; } unset($GLOBALS['test_meta'][$id][$key]); return true; }
function get_post_meta($id, $key, $single = false) { return $GLOBALS['test_meta'][$id][$key] ?? ''; }
// The read-back in ExcludeField::set(): reads test_meta, or fails like wpdb (empty result, last_error set).
$wpdb = new class {
    public string $postmeta = 'wp_postmeta';
    public string $last_error = '';
    public function prepare($q, ...$a) { return [$q, $a]; }
    public function get_col($q) {
        $this->last_error = ($GLOBALS['test_fail_read'] ?? false) ? 'read failed' : '';
        [$id, $key] = $q[1];
        return $this->last_error === '' && isset($GLOBALS['test_meta'][$id][$key]) ? [$GLOBALS['test_meta'][$id][$key]] : [];
    }
};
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
function sanitize_text_field($v) { return trim(strip_tags((string) $v)); }
$test_died = [];
$test_redirect = null;
$test_posts = [5 => new WP_Post(5, 'page'), 6 => new WP_Post(6, 'attachment')];
$test_fail_write = false;
function check_ajax_referer($action) { if (($_GET['_ajax_nonce'] ?? null) !== 'good' || $action !== 'sfx_markdown_llms_find') { throw new Died('-1'); } return 1; }
function wp_send_json_success($data = null, $status = null) { throw new Json(true, $data, $status); }
function wp_send_json_error($data = null, $status = null) { throw new Json(false, $data, $status); }
function wp_create_nonce($action) { return 'nonce:' . $action; }
function wp_strip_all_tags($s) { return strip_tags($s); }
function get_the_title($p) { return $p->title ?? ''; }
function get_permalink($p) { return 'https://site.test/p' . $p->ID . '/'; }
function wp_make_link_relative($u) { return preg_replace('#^https?://[^/]+#', '', $u); }
function get_post_status_object($s) { return (object) ['label' => ucfirst($s)]; }
function get_post($id) { return $GLOBALS['test_posts'][$id] ?? null; }
function wp_die($msg = '', $title = '', $args = []) { $GLOBALS['test_died'][] = [$msg, $args['response'] ?? null]; throw new Died((string) $msg); }
function wp_safe_redirect($url) { $GLOBALS['test_redirect'] = $url; throw new Redirected($url); }
function admin_url($p = '') { return 'https://site.test/wp-admin/' . $p; }
function add_query_arg($args, $url) { return $url . '?' . implode('&', array_map(static fn($k, $v): string => $k . '=' . $v, array_keys($args), $args)); }

require_once __DIR__ . '/../inc/Markdown/Settings.php';
require_once __DIR__ . '/../inc/Markdown/AdminPage.php';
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
    [['add_meta_boxes', [ExcludeField::class, 'add_meta_box'], 10, 2], ['save_post', [ExcludeField::class, 'save'], 10, 1], ['admin_post_sfx_markdown_llms_exclude', [ExcludeField::class, 'handle_toggle'], 10, 1], ['wp_ajax_sfx_markdown_llms_find', [ExcludeField::class, 'handle_find'], 10, 1]],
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

// 9. Overview query: offered types, any status (trash and auto-draft omitted by 'any'), newest first, paged by 100.
$test_options = ['page_for_posts' => 12];
assert_same([['result'], 3], ExcludeField::excluded_posts(2), '9: posts and page count');
assert_same([
    'post_type' => ['page', 'post'],
    'meta_query' => [['key' => META, 'compare' => 'EXISTS']],
    'orderby' => ['date' => 'DESC', 'ID' => 'DESC'],
    'posts_per_page' => 100,
    'post_status' => 'any',
    'paged' => 2,
    'ignore_sticky_posts' => true,
    'post__not_in' => [12],
], $test_get_posts[0], '9: query without Polylang');

// 9b. Picker list: one listed type, by title, at most 200; a term searches titles only, both states (no meta filter).
$test_get_posts = [];
$test_options['sfx_markdown_options'] = ['post_types' => ['page', 'post']];
assert_same([['result'], true], ExcludeField::search('page'), '9b: posts, and more when cut');
assert_same([
    'post_type' => ['page'],
    'orderby' => ['title' => 'ASC', 'ID' => 'ASC'],
    'posts_per_page' => 200,
    'post_status' => 'any',
    'paged' => 1,
    'ignore_sticky_posts' => true,
    'post__not_in' => [12],
], $test_get_posts[0], '9b: list query');
ExcludeField::search('post', 'Kontakt');
assert_same(['Kontakt', ['post_title'], ['post']], [$test_get_posts[1]['s'], $test_get_posts[1]['search_columns'], $test_get_posts[1]['post_type']], '9b: search query');
$test_get_posts = [];
assert_same([[], false], ExcludeField::search('attachment'), '9b: a type not listed, no query');
$test_options['sfx_markdown_options'] = ['_present' => '1', 'post_types' => []];
assert_same([[], false], ExcludeField::search('page', 'Kontakt'), '9b: no listed type, no query');
assert_same([], $test_get_posts, '9b: nothing queried');
unset($test_options['sfx_markdown_options']);

// 9c. Term and page number normalisation.
assert_same('R&D C++ #1 it\'s', ExcludeField::search_term('R&D C++ #1 it\\\'s'), '9c: term unslashed, delimiters kept');
assert_same('bold', ExcludeField::search_term('<b>bold</b>'), '9c: tags stripped');
assert_same('', ExcludeField::search_term(['x']), '9c: array is no term');
assert_same(100, mb_strlen(ExcludeField::search_term(str_repeat('ä', 150))), '9c: cut to 100 characters');
assert_same(1, ExcludeField::page_number('0'), '9c: page 0 -> 1');
assert_same(1, ExcludeField::page_number('-2'), '9c: negative -> 1');
assert_same(1, ExcludeField::page_number(['2']), '9c: array -> 1');
assert_same(4, ExcludeField::page_number('4'), '9c: page 4');

// 11. The settings-page buttons (spec § 3).
eval('namespace SFX; class AccessControl { public static bool $ok = true; public static function can_access_theme_settings(): bool { return self::$ok; } }');
/** Posts one button; returns 'redirect:<url>' or 'died:<code>'. */
function toggle(array $post): string
{
    $_POST = $post;
    try {
        ExcludeField::handle_toggle();
    } catch (Redirected $e) {
        return 'redirect:' . $e->getMessage();
    } catch (Died $e) {
        return 'died:' . end($GLOBALS['test_died'])[1];
    }
    return 'fell through';
}
$base = 'redirect:https://site.test/wp-admin/admin.php?page=sfx-markdown';
unset($test_meta[5][META]);
$test_nonce_action = 'sfx_markdown_llms_exclude_1_5';
assert_same($base . '&sfx_llms_done=excluded&sfx_llms_out_page=1', toggle(['post_id' => '5', 'exclude' => '1', '_wpnonce' => 'good']), '11: leave out');
assert_same('1', flag(), '11: flag stored');
assert_same($base . '&sfx_llms_done=excluded&sfx_llms_out_page=1', toggle(['post_id' => '5', 'exclude' => '1', '_wpnonce' => 'good']), '11: repeat leave out still succeeds');
assert_same('1', flag(), '11: flag still stored');
$test_nonce_action = 'sfx_markdown_llms_exclude_0_5';
assert_same(
    $base . '&sfx_llms_done=included&sfx_llms_out_page=3',
    toggle(['post_id' => '5', 'exclude' => '0', '_wpnonce' => 'good', 'sfx_llms_find' => 'x', 'sfx_llms_out_page' => '3']),
    '11: include again keeps the list page, no search state'
);
assert_same(null, flag(), '11: flag deleted');
assert_same($base . '&sfx_llms_done=included&sfx_llms_out_page=1', toggle(['post_id' => '5', 'exclude' => '0', '_wpnonce' => 'good']), '11: repeat include still succeeds (delete returns false)');
assert_same(null, flag(), '11: flag still absent');

// 11b. A write that does not reach the requested state is reported as failed, in both directions.
$test_fail_write = true;
$test_nonce_action = 'sfx_markdown_llms_exclude_1_5';
assert_same($base . '&sfx_llms_done=failed&sfx_llms_out_page=1', toggle(['post_id' => '5', 'exclude' => '1', '_wpnonce' => 'good']), '11b: failed leave out');
assert_same(null, flag(), '11b: nothing stored');
$test_meta[5][META] = '1';
$test_nonce_action = 'sfx_markdown_llms_exclude_0_5';
assert_same($base . '&sfx_llms_done=failed&sfx_llms_out_page=1', toggle(['post_id' => '5', 'exclude' => '0', '_wpnonce' => 'good']), '11b: failed include');
assert_same('1', flag(), '11b: flag kept');
$test_fail_write = false;
unset($test_meta[5][META]);
// A failed delete whose read-back also fails is a failure, not "already absent" (Gate B llexgb7r4t risk 3).
$test_meta[5][META] = '1';
$test_fail_write = $test_fail_read = true;
assert_same($base . '&sfx_llms_done=failed&sfx_llms_out_page=1', toggle(['post_id' => '5', 'exclude' => '0', '_wpnonce' => 'good']), '11b: failed include with failed read-back');
assert_same('1', flag(), '11b: flag kept after failed read-back');
$test_fail_write = false;
assert_same($base . '&sfx_llms_done=failed&sfx_llms_out_page=1', toggle(['post_id' => '5', 'exclude' => '0', '_wpnonce' => 'good']), '11b: include done but unreadable is not reported done');
$test_fail_read = false;
unset($test_meta[5][META]);

// 11c. Nothing written: bad input, nonce, capability, type, missing post.
$cases = [
    'no post id' => [['exclude' => '1', '_wpnonce' => 'good'], 400],
    'post id 0' => [['post_id' => '0', 'exclude' => '1', '_wpnonce' => 'good'], 400],
    'post id not digits' => [['post_id' => '5x', 'exclude' => '1', '_wpnonce' => 'good'], 400],
    'post id array' => [['post_id' => ['5'], 'exclude' => '1', '_wpnonce' => 'good'], 400],
    'exclude other' => [['post_id' => '5', 'exclude' => 'yes', '_wpnonce' => 'good'], 400],
    'no nonce' => [['post_id' => '5', 'exclude' => '1'], 403],
    'array nonce' => [['post_id' => '5', 'exclude' => '1', '_wpnonce' => ['good']], 403],
    'bad nonce' => [['post_id' => '5', 'exclude' => '1', '_wpnonce' => 'bad'], 403],
];
$test_nonce_action = 'sfx_markdown_llms_exclude_1_5';
foreach ($cases as $name => [$post, $code]) {
    assert_same('died:' . $code, toggle($post), "11c: {$name}");
    assert_same(null, flag(), "11c: {$name} wrote nothing");
}
$test_nonce_action = 'sfx_markdown_llms_exclude_0_5';
assert_same('died:403', toggle(['post_id' => '5', 'exclude' => '1', '_wpnonce' => 'good']), '11c: nonce for the other direction');
$test_nonce_action = 'sfx_markdown_llms_exclude_1_7';
assert_same('died:403', toggle(['post_id' => '5', 'exclude' => '1', '_wpnonce' => 'good']), '11c: nonce for another post');
assert_same(null, flag(), '11c: still nothing written');
$test_nonce_action = 'sfx_markdown_llms_exclude_1_5';
\SFX\AccessControl::$ok = false;
assert_same('died:403', toggle(['post_id' => '5', 'exclude' => '1', '_wpnonce' => 'good']), '11c: no theme-settings access');
\SFX\AccessControl::$ok = true;
foreach (['no_manage', 'no_edit_post'] as $role) {
    $test_role = $role;
    assert_same('died:403', toggle(['post_id' => '5', 'exclude' => '1', '_wpnonce' => 'good']), "11c: {$role}");
}
$test_role = 'administrator';
assert_same(null, flag(), '11c: no write without capability');
$test_nonce_action = 'sfx_markdown_llms_exclude_1_6';
assert_same('died:400', toggle(['post_id' => '6', 'exclude' => '1', '_wpnonce' => 'good']), '11c: attachment is not offered');
assert_same(null, $test_meta[6][META] ?? null, '11c: attachment untouched');
$test_nonce_action = 'sfx_markdown_llms_exclude_1_9';
assert_same('died:400', toggle(['post_id' => '9', 'exclude' => '1', '_wpnonce' => 'good']), '11c: missing post');
assert_same(null, $test_meta[9][META] ?? null, '11c: missing post untouched');
$_POST = [];

// 12. Suggestions endpoint (spec § 1a).
function find(array $get): Json|string
{
    $_GET = $get;
    try {
        ExcludeField::handle_find();
    } catch (Json $j) {
        return $j;
    } catch (Died $e) {
        return 'died:' . $e->getMessage();
    }
    return 'fell through';
}
assert_same('died:-1', find(['q' => 'Karten']), '12: no nonce');
assert_same('died:-1', find(['q' => 'Karten', '_ajax_nonce' => 'bad']), '12: bad nonce');
\SFX\AccessControl::$ok = false;
$j = find(['q' => 'Karten', '_ajax_nonce' => 'good']);
assert_same([false, 403], [$j->ok, $j->status], '12: no theme-settings access');
\SFX\AccessControl::$ok = true;
$test_role = 'no_manage';
$j = find(['q' => 'Karten', '_ajax_nonce' => 'good']);
assert_same([false, 403], [$j->ok, $j->status], '12: no manage_options');
$test_role = 'administrator';
$test_get_posts = [];
$test_options['sfx_markdown_options'] = ['post_types' => ['page']];
foreach (['no type' => [], 'type not listed' => ['type' => 'post'], 'type array' => ['type' => ['page']]] as $name => $get) {
    $j = find($get + ['q' => 'Karten', '_ajax_nonce' => 'good']);
    assert_same([false, 400], [$j->ok, $j->status], "12: {$name}");
}
assert_same([], $test_get_posts, '12: bad type, no query');
$test_query = [[], 0];
find(['type' => 'page', 'q' => ' K ', '_ajax_nonce' => 'good']);
assert_same(false, isset(end($test_get_posts)['s']), '12: a short term lists the type');
$a = new WP_Post(21, 'page'); $a->title = 'R&amp;D <b>Lab</b>'; $a->post_status = 'publish';
$b = new WP_Post(22, 'page'); $b->title = ''; $b->post_status = 'draft';
$c = new WP_Post(23, 'page'); $c->title = 'Hidden'; $c->post_status = 'publish';
$test_meta[22][META] = '1';
$test_query = [[$a, $b, $c], 2];
$test_role = 'administrator';
// Post 23 is one the user may not edit.
$GLOBALS['test_cannot_edit'] = [23];
$j = find(['type' => 'page', 'q' => 'La', '_ajax_nonce' => 'good']);
assert_same(true, $j->ok, '12: success');
assert_same([
    ['id' => 21, 'title' => 'R&D Lab', 'details' => '/p21/ · Pages', 'left_out' => false, 'nonce' => 'nonce:sfx_markdown_llms_exclude_1_21'],
    ['id' => 22, 'title' => '(no title)', 'details' => '/p22/ · Pages · Draft', 'left_out' => true],
], $j->data['items'], '12: plain-text items, nonce only for listed posts, uneditable post dropped');
assert_same(true, $j->data['more'], '12: more from the page count');
assert_same('La', end($test_get_posts)['s'], '12: searched the term');
unset($test_query, $test_meta[22], $test_options['sfx_markdown_options']);
$GLOBALS['test_cannot_edit'] = [];
$_GET = [];

// 10. Polylang: 'lang' => '' so the admin language filter hides nothing (review focus 2); index translations out.
// eval: a top-level declaration would be hoisted and make case 9 run with Polylang.
eval('function pll_languages_list($args = []) { return ["de", "en"]; } function pll_get_post_translations($id) { return ["de" => 12, "en" => 13]; }');
$test_get_posts = [];
ExcludeField::excluded_posts();
assert_same('', $test_get_posts[0]['lang'] ?? null, '10: lang empty with Polylang');
assert_same([12, 13], $test_get_posts[0]['post__not_in'], '10: every translation of the posts index left out');
$test_get_posts = [];
$test_options['sfx_markdown_options'] = ['post_types' => ['page']];
ExcludeField::search('page', 'x');
assert_same('', $test_get_posts[0]['lang'] ?? null, '10: search sees every language');

echo "markdown-exclude-field-test: OK\n";
