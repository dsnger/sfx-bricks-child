<?php

declare(strict_types=1);

namespace SFX {
    class AccessControl
    {
        public static int $died = 0;
        public static function can_access_theme_settings(): bool { return true; }
        public static function die_if_unauthorized_theme(): void { self::$died++; }
    }
    class SFXBricksChildTheme
    {
        public static bool $on = true;
        public static function is_general_option_enabled(string $k): bool { return $k === 'enable_markdown' && self::$on; }
    }
}

namespace {
    class WP_Error
    {
        public function get_error_message() { return 'boom'; }
    }
    $test_options = [];
    $queue = [];
    $requests = [];
    $newest = 'https://site.test/a-post/';
    $submenu = [];

    function get_option($n, $d = false) { global $test_options; return array_key_exists($n, $test_options) ? $test_options[$n] : ($n === 'home' ? 'https://site.test' : $d); }
    function add_action($h, $cb, $p = 10, $a = 1) { return true; }
    function register_setting($g, $n, $a = []) { return true; }
    function add_submenu_page(...$a) { global $submenu; $submenu = $a; return 'theme-settings_page_sfx-markdown'; }
    $enqueued = [];
    function get_stylesheet_directory() { return dirname(__DIR__); }
    function get_stylesheet_directory_uri() { return 'https://site.test/wp-content/themes/t'; }
    function wp_enqueue_style($h, $src, $deps = [], $ver = false) { $GLOBALS['enqueued'][] = [$h, $src, $deps]; }
    function wp_enqueue_script($h, $src, $deps = [], $ver = false, $f = false) { $GLOBALS['enqueued'][] = [$h, $src, $deps]; }
    function wp_localize_script($h, $name, $data) { $GLOBALS['enqueued'][] = [$h, $name, $data]; }
    function wp_create_nonce($a) { return 'nonce:' . $a; }
    function _n($one, $many, $n, $d = null) { return $n === 1 ? $one : $many; }
    function get_post_types($args = [], $out = 'names')
    {
        $all = ['page' => 'Pages', 'post' => 'Posts <b>', 'job' => 'Jobs'];
        $o = [];
        foreach ($all as $n => $l) {
            $o[$n] = (object) ['name' => $n, 'label' => $l, 'labels' => (object) ['name' => $l]];
        }
        return $o;
    }
    function add_query_arg(...$a)
    {
        if (is_array($a[0])) {
            return $a[1] . '?' . implode('&', array_map(static fn($k, $v): string => $k . '=' . $v, array_keys($a[0]), $a[0]));
        }
        return $a[2] . '?' . $a[0] . '=' . $a[1];
    }
    final class WP_Post
    {
        public function __construct(public int $ID, public string $post_title, public string $post_type = 'page', public string $post_status = 'publish') {}
    }
    final class WP_Query
    {
        public array $posts;
        public int $max_num_pages;
        public function __construct(array $args)
        {
            $GLOBALS['queries'][] = $args;
            [$this->posts, $this->max_num_pages] = isset($args['s']) ? $GLOBALS['found']
                : [$GLOBALS['excluded_by_page'][$args['paged']] ?? $GLOBALS['excluded'], $GLOBALS['excluded_pages']];
            if (isset($GLOBALS['excluded_by_page'][$args['paged']]) && $this->posts === []) {
                $this->max_num_pages = 0; // like WordPress: an empty page counts no pages
            }
        }
    }
    $queries = [];
    $found = [[], 0];
    $excluded_pages = 1;
    $meta = [];
    $cannot = [];
    function get_post_meta($id, $k, $single = false) { return $GLOBALS['meta'][$id] ?? ''; }
    function current_user_can($cap, ...$a) { return !in_array($a[0] ?? null, $GLOBALS['cannot'], true); }
    function get_permalink($p) { return 'https://site.test/' . $p->post_title . '/'; }
    function wp_make_link_relative($u) { return preg_replace('#^https?://[^/]+#', '', $u); }
    function get_post_status_object($s) { return (object) ['label' => ucfirst($s) . ' <x>']; }
    // Polylang returns the language home for home_url() called from theme files; the llms.txt link must not use it.
    function home_url($p = '') { return 'https://site.test/de' . $p; }
    function untrailingslashit($s) { return rtrim($s, '/\\'); }
    $test_ssl = true;
    function is_ssl() { return $GLOBALS['test_ssl']; }
    function set_url_scheme($url, $scheme = null) { return preg_replace('#^\w+://#', ($scheme ?? (is_ssl() ? 'https' : 'http')) . '://', $url); }
    function apply_filters($h, $v, ...$a) { return $v; }
    function is_wp_error($t) { return $t instanceof WP_Error; }
    function wp_remote_retrieve_response_code($r) { return is_array($r) ? ($r['response']['code'] ?? '') : ''; }
    function wp_remote_retrieve_header($r, $h) { return $r['headers'][strtolower($h)] ?? ''; }
    function wp_remote_get($url, $args = []) { global $requests, $queue; $requests[] = $url; return array_shift($queue); }
    $tr = []; // Translations, to show a translated string is escaped.
    function __($t, $d = null) { return $GLOBALS['tr'][$t] ?? $t; }
    function esc_html__($t, $d = null) { return htmlspecialchars(__($t), ENT_QUOTES); }
    function esc_html_x($t, $c, $d = null) { return htmlspecialchars(__($t), ENT_QUOTES); }
    function esc_html_e($t, $d = null) { echo htmlspecialchars(__($t), ENT_QUOTES); }
    function esc_attr_e($t, $d = null) { echo htmlspecialchars(__($t), ENT_QUOTES); }
    function admin_url($p = '') { return 'https://site.test/wp-admin/' . $p; }
    function wp_nonce_field($action = -1, $name = '_wpnonce', $referer = true, $display = true) { echo '<input type="hidden" name="' . $name . '" value="nonce-for:' . $action . '" />'; }
    function wp_verify_nonce($nonce, $action = -1) { return $nonce === 'good' && $action === 'sfx_markdown_check' ? 1 : false; }
    function wp_unslash($v) { return $v; }
    function sanitize_text_field($v) { return trim(strip_tags((string) $v)); }
    function esc_html($t) { return htmlspecialchars((string) $t, ENT_QUOTES); } // WordPress escapes quotes; PHP 8.0's default flags do not
    function esc_attr($t) { return htmlspecialchars((string) $t, ENT_QUOTES); }
    function esc_url($t) { return htmlspecialchars((string) $t, ENT_QUOTES); }
    function settings_fields($g) { echo '<!--fields:' . $g . '-->'; }
    function submit_button() { echo '<button>save</button>'; }
    function checked($c) { echo $c ? ' checked' : ''; }
    function esc_textarea($t) { return htmlspecialchars((string) $t, ENT_QUOTES); }
    $excluded = [];
    function get_edit_post_link($p) { return 'https://site.test/wp-admin/post.php?post=' . $p->ID . '&action=edit'; }
    function get_the_title($p) { return $p->post_title; }
    function get_settings_errors($setting = '', $sanitize = false) { return $GLOBALS['settings_errors'][$setting] ?? []; }

    // Stand-ins for the collaborators; the real ones have their own tests.
    require_once __DIR__ . '/../inc/Markdown/Settings.php';
    require_once __DIR__ . '/../inc/Markdown/LoopbackCheck.php';
    require_once __DIR__ . '/../inc/Markdown/AdminPage.php';
    require_once __DIR__ . '/../inc/Markdown/ExcludeField.php';

    final class WP_HTML_Processor
    {
        public static function create_full_parser($h) { return null; }
    }
}

namespace SFX\Markdown {
    // Declared before Request/LlmsTxt load, so these replace them for the page test.
    class LlmsTxt
    {
        public static function newest_listed_url(): ?string { return $GLOBALS['newest']; }
        public static function index_ids(): array { return []; }
    }
    class Request
    {
        public static bool $parser = true;
        public static function parser_available(): bool { return self::$parser; }
    }

    function render(): string
    {
        ob_start();
        AdminPage::render_page();
        return (string) ob_get_clean();
    }
    function assert_true($c, string $m): void
    {
        if (!$c) { fwrite(STDERR, "FAIL: {$m}\n"); exit(1); }
    }
    function has(string $html, string $needle, string $m): void { assert_true(str_contains($html, $needle), $m . " (missing: {$needle})"); }
    function hasnt(string $html, string $needle, string $m): void { assert_true(!str_contains($html, $needle), $m . " (unexpected: {$needle})"); }
    function res(int $code, array $h = []): array { return ['response' => ['code' => $code], 'headers' => array_change_key_case($h)]; }

    assert_true(AdminPage::$menu_slug === 'sfx-markdown', '0: menu slug');

    // Gate B pass 1: a rejected intro's settings error is shown on this page, escaped.
    $GLOBALS['test_options'] = ['sfx_markdown_options' => ['post_types' => ['page']]];
    $_GET = [];
    $GLOBALS['settings_errors'] = ['sfx_markdown_llms_intro' => [['setting' => 'sfx_markdown_llms_intro', 'code' => 'invalid_utf8', 'message' => 'Not <saved>', 'type' => 'error']]];
    $html = render();
    has($html, '<div class="notice notice-error inline"><p>Not &lt;saved&gt;</p></div>', '0: intro error shown and escaped');
    $GLOBALS['settings_errors'] = [];
    hasnt(render(), 'notice-error', '0: no error notice without an error');
    \SFX\AccessControl::$died = 0; // the two renders above are not part of 0c's count
    AdminPage::add_submenu_page();
    assert_true(($GLOBALS['submenu'][0] ?? '') === 'sfx-theme-settings' && ($GLOBALS['submenu'][4] ?? '') === 'sfx-markdown' && ($GLOBALS['submenu'][3] ?? '') === 'manage_options', '0: submenu registered under theme settings');

    // 0b. Without the request parameter: button and explanation, no loopback request.
    $GLOBALS['test_options'] = ['sfx_markdown_options' => ['post_types' => ['page']]];
    $_GET = [];
    $GLOBALS['tr'] = ['Run checks' => 'Run <checks>'];
    $html = render();
    assert_true($GLOBALS['requests'] === [], '0b: no request without the parameter');
    has($html, 'method="get" action="https://site.test/wp-admin/admin.php"', '0b: check form is a GET to admin.php');
    has($html, 'name="page" value="sfx-markdown"', '0b: form stays on the page');
    has($html, 'name="sfx_markdown_check" value="1"', '0b: form sends the parameter');
    has($html, 'value="nonce-for:sfx_markdown_check"', '0b: form carries the nonce');
    has($html, 'Run &lt;checks&gt;', '0b: button label escaped');
    hasnt($html, 'Run <checks>', '0b: button label not raw');
    has($html, 'The checks ask this site for', '0b: one line explaining the checks');
    has($html, 'https://site.test/llms.txt', '0b: examples kept');
    has($html, 'CDN', '0b: CDN limit sentence kept');
    hasnt($html, 'did not run', '0b: no bad-nonce notice');
    $GLOBALS['tr'] = [];

    // 0c. Parameter with a bad, missing or array-valued nonce: no request, a short notice, no warning.
    set_error_handler(static function (int $no, string $msg): bool {
        throw new \ErrorException($msg, 0, $no); // e.g. "Array to string conversion" fails the test
    });
    foreach ([['sfx_markdown_check' => '1', '_wpnonce' => 'bad'], ['sfx_markdown_check' => '1'], ['sfx_markdown_check' => '1', '_wpnonce' => ['good']]] as $get) {
        $_GET = $get;
        $html = render();
        assert_true($GLOBALS['requests'] === [], '0c: no request with a bad nonce');
        has($html, 'The checks did not run', '0c: bad-nonce notice');
    }
    restore_error_handler();
    assert_true(\SFX\AccessControl::$died === 4, '0c: capability gate called on every load');
    \SFX\AccessControl::$died = 0;

    // From here on the admin clicked the button: valid nonce.
    $_GET = ['sfx_markdown_check' => '1', '_wpnonce' => 'good'];

    // 1. Module on, everything available: form, checkboxes, examples, checks.
    $GLOBALS['queue'] = [
        res(200, ['X-SFX-Llms-Txt' => '1', 'Content-Type' => 'text/plain']),
        res(200, ['Content-Type' => 'text/markdown']), res(200, ['Content-Type' => 'text/html']), res(200, ['Content-Type' => 'text/markdown']),
    ];
    $html = render();
    assert_true(\SFX\AccessControl::$died === 1, '1: capability gate called');
    has($html, 'action="options.php"', '1: form posts to options.php');
    has($html, '<!--fields:sfx_markdown_options-->', '1: settings_fields');
    has($html, 'name="sfx_markdown_options[_present]" value="1"', '1: hidden presence field');
    has($html, 'name="sfx_markdown_options[post_types][]" value="page"  checked', '1: page checked');
    has($html, 'name="sfx_markdown_options[post_types][]" value="post"', '1: post offered');
    hasnt($html, 'value="post"  checked', '1: post not checked');
    has($html, 'Posts &lt;b&gt;', '1: label escaped');
    hasnt($html, 'Posts <b>', '1: label not raw');
    has($html, 'https://site.test/a-post/?markdown=1', '1: ?markdown=1 example');
    has($html, 'Accept: text/markdown', '1: Accept example');
    has($html, 'https://site.test/llms.txt', '1: llms.txt example');
    has($html, 'CDN', '1: CDN limit sentence');
    has($html, 'A page with a password is served only to visitors who have entered it, and is never listed in llms.txt.', '1: password sentence matches Request::is_eligible');
    has($html, 'The theme serves /llms.txt.', '1: llms outcome theme');
    has($html, 'No page cache problem found', '1: cache clean');
    assert_true($GLOBALS['requests'] === ['https://site.test/llms.txt', 'https://site.test/a-post/?markdown=1', 'https://site.test/a-post/', 'https://site.test/a-post/'], '1: request sequence');

    // 2. Foreign llms.txt shows guidance, escaped Location for redirects.
    $GLOBALS['requests'] = [];
    $GLOBALS['queue'] = [res(200, ['Content-Type' => 'text/plain']), res(200, ['Content-Type' => 'text/markdown']), res(200, ['Content-Type' => 'text/html']), res(200, ['Content-Type' => 'text/html'])];
    $html = render();
    has($html, 'If a file llms.txt stays in the site root, remove it there.', '2: foreign guidance');
    has($html, 'answers Markdown requests by', '2: cache_html message');
    $GLOBALS['queue'] = [res(302, ['Location' => '/login?a=1&b="2"']), res(500)];
    $html = render();
    has($html, '/login?a=1&amp;b=&quot;2&quot;', '2: Location escaped');
    hasnt($html, 'remove it there', '2: redirect gives no guidance');
    has($html, 'Could not check', '2: cache check failed');

    // 3. Module off or parser missing: no loopback request at all.
    $GLOBALS['requests'] = [];
    \SFX\SFXBricksChildTheme::$on = false;
    $html = render();
    assert_true($GLOBALS['requests'] === [], '3: module off, no requests');
    hasnt($html, 'name="sfx_markdown_check"', '3: module off, no check button');
    has($html, 'action="options.php"', '3: form still shown');
    \SFX\SFXBricksChildTheme::$on = true;
    Request::$parser = false;
    $html = render();
    assert_true($GLOBALS['requests'] === [], '3: parser missing, no requests');
    hasnt($html, 'name="sfx_markdown_check"', '3: parser missing, no check button');
    has($html, 'WordPress 6.7', '3: WP 6.7 notice');
    Request::$parser = true;

    // 4. Nothing listed: "no page to check", llms check still runs.
    $GLOBALS['newest'] = null;
    $GLOBALS['queue'] = [res(404)];
    $html = render();
    has($html, 'No page to check', '4: no page');
    assert_true($GLOBALS['requests'] === ['https://site.test/llms.txt'], '4: only llms request');
    has($html, 'No llms.txt is served', '4: none outcome');

    // 5. Control not converting.
    $GLOBALS['newest'] = 'https://site.test/a-post/';
    $GLOBALS['queue'] = [res(404), res(200, ['Content-Type' => 'text/html'])];
    $html = render();
    has($html, 'does not convert', '5: no_convert message');

    // 6. Intro text: a textarea in the settings form, its stored value escaped.
    $_GET = [];
    $GLOBALS['test_options']['sfx_markdown_llms_intro'] = "Hi </textarea><b>x</b>\n- [a](https://a.test)";
    $html = render();
    has($html, 'name="sfx_markdown_llms_intro"', '6: intro textarea');
    has($html, 'Hi &lt;/textarea&gt;&lt;b&gt;x&lt;/b&gt;', '6: intro escaped with esc_textarea');
    hasnt($html, '</textarea><b>', '6: intro not raw');
    has($html, 'Intro text', '6: intro label');
    has($html, 'Appears in llms.txt above the lists. Markdown is allowed, e.g. links and lists; close every code block you open. Leave empty for no intro.', '6: intro description');
    assert_true(strpos($html, 'name="sfx_markdown_llms_intro"') < strpos($html, '</form>'), '6: intro inside the settings form');

    // 7. Left out of llms.txt: none; the picker above it.
    $html = render();
    has($html, 'Left out of llms.txt', '7: section title');
    has($html, 'No page is left out.', '7: none text');
    has($html, 'Leave a page out here or with the checkbox on its edit screen. Its Markdown version stays available.', '7: note');
    assert_true(strpos($html, 'Left out of llms.txt') > strpos($html, '</form>'), '7: section below the form');
    has($html, 'Leave a page out</h2>', '7: picker section');
    has($html, '<tr class="no-items"><td colspan="3">No page is left out.</td></tr>', '7: none text inside the table');
    hasnt($html, 'Page 1 of', '7: no pager for one page');
    hasnt($html, 'notice-success', '7: no notice');

    // 8. Listed exclusions: linked, escaped, path and type, an "Include again" button per row.
    $post = static fn(int $id, string $title, string $status = 'publish'): \WP_Post => new \WP_Post($id, $title, 'page', $status);
    $GLOBALS['excluded'] = [$post(3, 'Imprint <i>'), $post(4, '', 'draft')];
    $GLOBALS['tr'] = ['(no title)' => '(no <title>)'];
    $html = render();
    has($html, '<table class="wp-list-table widefat fixed striped table-view-list sfx-llms-out">', '8: a list table');
    has($html, '<td class="column-title has-row-actions"><strong><a class="row-title" href="https://site.test/wp-admin/post.php?post=3&amp;action=edit">Imprint &lt;i&gt;</a></strong>', '8: title linked, path and type in their columns, escaped');
    has($html, '(no &lt;title&gt;)', '8: untitled post, translated and escaped');
    has($html, '<td class="column-type">Pages · Draft &lt;x&gt;</td>', '8: status when not published, escaped');
    has($html, 'name="action" value="sfx_markdown_llms_exclude"', '8: posts to the action');
    has($html, 'name="post_id" value="3" /><input type="hidden" name="exclude" value="0" />', '8: include again for post 3');
    has($html, 'value="nonce-for:sfx_markdown_llms_exclude_0_3"', '8: nonce bound to direction and post');
    has($html, '<button type="submit" class="button-link" aria-label="Include again: Imprint &lt;i&gt;">Include again</button></form></div></td><td class="column-address"><code>/Imprint &lt;i&gt;/</code></td><td class="column-type">Pages</td>', '8: row action under the title, labelled with it; path and type in their columns');
    has($html, '<div class="row-actions"><form method="post"', '8: include again is a row action');
    hasnt($html, 'No page is left out', '8: no none text');
    $GLOBALS['cannot'] = [3];
    $html = render();
    hasnt($html, 'name="post_id" value="3"', '8: no button where the user may not edit');
    has($html, 'name="post_id" value="4"', '8: other rows keep theirs');
    $GLOBALS['cannot'] = [];
    $GLOBALS['tr'] = [];

    // 9. Paging of the left-out list.
    $GLOBALS['excluded_pages'] = 3;
    $_GET = ['sfx_llms_out_page' => '2', 'sfx_llms_find' => 'R&D <b>'];
    $html = render();
    has($html, 'Page 2 of 3', '9: page of pages');
    has($html, 'href="https://site.test/wp-admin/admin.php?page=sfx-markdown&amp;sfx_llms_out_page=1">Previous', '9: previous');
    has($html, 'sfx_llms_out_page=3', '9: next');
    hasnt($html, 'sfx_llms_find', '9: no search state is carried any more');
    assert_true(($GLOBALS['queries'][count($GLOBALS['queries']) - 1]['paged'] ?? 0) === 2, '9: list asked for page 2');
    $GLOBALS['excluded'] = [];
    $GLOBALS['excluded_pages'] = 1;

    // 9a2. A list page past the end (its last row just included again) shows the last page with rows (risk 3):
    // 201 -> 200 left out, page 3 emptied, page 2 is the last page with rows.
    $_GET = ['sfx_llms_out_page' => '3', 'sfx_llms_done' => 'included'];
    $GLOBALS['excluded_pages'] = 2;
    $GLOBALS['excluded_by_page'] = [3 => [], 1 => [$post(3, 'Imprint')], 2 => [$post(4, 'Privacy')]];
    $html = render();
    has($html, 'Privacy', '9a2: last page with rows shown');
    assert_true(!str_contains($html, 'Imprint') && !str_contains($html, 'No page is left out.'), '9a2: not page 1, no claim that nothing is left out');
    has($html, 'name="sfx_llms_out_page" value="2" />', '9a2: buttons carry the shown page');
    has($html, 'Page 2 of 2', '9a2: pager names the shown page');
    // Every row gone: page 1, nothing left out.
    $_GET = ['sfx_llms_out_page' => '2'];
    $GLOBALS['excluded_pages'] = 1;
    $GLOBALS['excluded_by_page'] = [2 => [], 1 => []];
    $html = render();
    has($html, 'No page is left out.', '9a2: empty list said once');
    assert_true(!str_contains($html, 'sfx_llms_out_page=1"'), '9a2: no pager on an empty list');
    // The list shrinks between the count on page 1 and the read of the last page (risk pass 3, Gate B llexfu4k8m):
    // page 1's rows stay instead of "nothing left out".
    $_GET = ['sfx_llms_out_page' => '3'];
    $GLOBALS['excluded_pages'] = 2;
    $GLOBALS['excluded_by_page'] = [3 => [], 1 => [$post(3, 'Imprint')], 2 => []];
    $html = render();
    has($html, 'Imprint', '9a2 race: page 1 rows kept');
    hasnt($html, 'No page is left out.', '9a2 race: no claim that nothing is left out');
    has($html, 'name="sfx_llms_out_page" value="1" />', '9a2 race: buttons carry page 1');
    $GLOBALS['excluded_by_page'] = [];

    // 9b. No listed type: no picker, a plain note.
    $GLOBALS['test_options']['sfx_markdown_options'] = ['_present' => '1', 'post_types' => []];
    $html = render();
    has($html, 'No post type is listed in llms.txt.', '9b: no listed type');
    hasnt($html, 'id="sfx-llms-pick"', '9b: no picker');
    $GLOBALS['test_options']['sfx_markdown_options'] = ['post_types' => ['page']];

    // 9c. Notices: fixed texts, nothing for other values.
    foreach (['excluded' => 'The page is left out of llms.txt.', 'included' => 'The page is no longer left out of llms.txt.', 'failed' => 'The change could not be saved. Please try again.'] as $done => $text) {
        $_GET = ['sfx_llms_done' => $done];
        has(render(), $text, "9c: {$done} notice");
    }
    $_GET = ['sfx_llms_done' => '<script>'];
    $html = render();
    hasnt($html, 'notice-success', '9c: unknown value, no notice');
    hasnt($html, '<script>', '9c: value never echoed');
    $_GET = ['sfx_markdown_check' => '1', '_wpnonce' => 'good'];

    // 9d. Picker: the Redirects picker's controls, the pick form, and the shared assets on this page only.
    $_GET = ['sfx_llms_out_page' => '2'];
    $GLOBALS['excluded_by_page'] = [2 => [$post(3, 'Imprint')]];
    $GLOBALS['excluded_pages'] = 2;
    $html = render();
    $GLOBALS['excluded_by_page'] = [];
    $GLOBALS['excluded_pages'] = 1;
    has($html, '<form id="sfx-llms-pick" class="sfx-rf" method="post" action="https://site.test/wp-admin/admin-post.php">', '9d: pick form');
    has($html, 'name="action" value="sfx_markdown_llms_exclude" />', '9d: pick form posts to the one-post action');
    has($html, 'name="sfx_llms_out_page" value="2" />', '9d: pick form keeps the list page');
    has($html, '<label for="sfx-llms-pick-results">Page</label>', '9d: the row label names the result list');
    has($html, '<div id="sfx-llms-pick-controls" class="sfx-rf-inline" hidden>', '9d: controls shown by the script');
    has($html, '<select id="sfx-llms-pick-type" class="sfx-picker-type">', '9d: type select');
    assert_true(strpos($html, 'Leave a page out here or with the checkbox') > strpos($html, 'id="sfx-llms-pick-filter"') && strpos($html, 'Leave a page out here or with the checkbox') < strpos($html, '</td>', strpos($html, 'id="sfx-llms-pick-filter"')), '9d: the note sits under the field, in its cell');
    has($html, '<option value="page">Pages</option>', '9d: a listed type offered');
    hasnt($html, '<option value="post">', '9d: a type not listed is not offered');
    has($html, '<select id="sfx-llms-pick-results" class="sfx-picker-results"></select>', '9d: result select');
    has($html, '<div id="sfx-llms-pick-filter" class="sfx-rf-inline" hidden>', '9d: search box hidden until the list is long');
    has($html, '<div id="sfx-llms-pick-submit" class="sfx-rf-inline" hidden>', '9d: leave out on its own line, shown by the script');
    has($html, '<button type="submit" class="button">Leave out</button>', '9d: leave out button');
    AdminPage::enqueue_assets('toplevel_page_other');
    assert_true($GLOBALS['enqueued'] === [], '9d: nothing on another page');
    AdminPage::enqueue_assets('theme-settings_page_sfx-markdown');
    $handles = array_map(static fn(array $e): array => [$e[0], is_string($e[1]) ? basename($e[1]) : $e[1], $e[2]], array_slice($GLOBALS['enqueued'], 0, 4));
    assert_true($handles === [
        ['sfx-post-picker', 'post-picker.css', []],
        ['sfx-markdown-llms-exclude', 'llms-exclude.css', ['sfx-post-picker']],
        ['sfx-post-picker', 'post-picker.js', []],
        ['sfx-markdown-llms-exclude', 'llms-exclude.js', ['sfx-post-picker']],
    ], '9d: the shared picker assets, then this page\'s');
    $cfg = $GLOBALS['enqueued'][4][2] ?? [];
    assert_true(($cfg['action'] ?? '') === 'sfx_markdown_llms_find' && ($cfg['nonce'] ?? '') === 'nonce:sfx_markdown_llms_find', '9d: endpoint and its nonce');
    assert_true(($cfg['i18n']['choose'] ?? '') === 'Choose a result' && ($cfg['i18n']['leftOut'] ?? '') === 'already left out', '9d: the Redirects picker texts and the left-out mark');
    $_GET = ['sfx_markdown_check' => '1', '_wpnonce' => 'good'];

    // 11. An HTTP home option on an HTTPS admin: the check and the example use HTTPS, as home_url() would.
    $_GET = ['sfx_markdown_check' => '1', '_wpnonce' => 'good'];
    $test_options['home'] = 'http://site.test';
    $GLOBALS['requests'] = [];
    $GLOBALS['queue'] = [res(404)];
    $html = render();
    has($html, '<code>https://site.test/llms.txt</code>', '11: example in the request scheme');
    hasnt($html, 'http://site.test/llms.txt', '11: no HTTP llms.txt address');
    assert_true(($GLOBALS['requests'][0] ?? '') === 'https://site.test/llms.txt', '11: the check asks HTTPS');
    // 11b. An HTTPS home option on an HTTP request keeps HTTPS, as home_url() does.
    $test_options['home'] = 'https://site.test';
    $GLOBALS['test_ssl'] = false;
    $GLOBALS['requests'] = [];
    $GLOBALS['queue'] = [res(404)];
    $html = render();
    has($html, '<code>https://site.test/llms.txt</code>', '11b: stored HTTPS kept');
    assert_true(($GLOBALS['requests'][0] ?? '') === 'https://site.test/llms.txt', '11b: the check asks HTTPS');
    $GLOBALS['test_ssl'] = true;
    $_GET = [];
    unset($test_options['home']);

    // 10. Polylang note only when Polylang reports languages.
    $html = render();
    hasnt($html, 'llms.txt lists each language in its own section.', '10: no Polylang note without Polylang');
    $GLOBALS['langs'] = [];
    eval('function pll_languages_list($a = []) { return $GLOBALS["langs"]; }'); // global namespace, declared only from here on
    $html = render();
    hasnt($html, 'llms.txt lists each language in its own section.', '10: no Polylang note without languages');
    $GLOBALS['langs'] = ['de', 'en'];
    $html = render();
    has($html, 'llms.txt lists each language in its own section.', '10: Polylang note');
    echo "markdown-admin-page-test: OK\n";
}
