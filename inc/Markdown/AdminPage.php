<?php

declare(strict_types=1);

namespace SFX\Markdown;

class AdminPage
{
    public static $menu_slug = 'sfx-markdown';

    /** add_submenu_page()'s hook suffix, so the combobox loads on this page only. */
    private static string $hook_suffix = '';

    public static function register(): void
    {
        add_action('admin_menu', [self::class, 'add_submenu_page']);
        add_action('admin_enqueue_scripts', [self::class, 'enqueue_assets']);
    }

    /** The combobox of "Leave a page out" (spec § 1a). */
    public static function enqueue_assets($hook_suffix): void
    {
        if (self::$hook_suffix === '' || $hook_suffix !== self::$hook_suffix) {
            return;
        }
        $dir = '/inc/Markdown/assets/';
        $version = static fn(string $f): string => (string) filemtime(get_stylesheet_directory() . $dir . $f);
        wp_enqueue_style('sfx-markdown-llms-exclude', get_stylesheet_directory_uri() . $dir . 'llms-exclude.css', [], $version('llms-exclude.css'));
        wp_enqueue_script('sfx-markdown-llms-exclude', get_stylesheet_directory_uri() . $dir . 'llms-exclude.js', ['wp-a11y'], $version('llms-exclude.js'), true);
        wp_localize_script('sfx-markdown-llms-exclude', 'sfxLlmsExclude', [
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'action' => ExcludeField::FIND,
            'nonce' => wp_create_nonce(ExcludeField::FIND),
            'i18n' => [
                /* translators: %d: number of pages found */
                'found' => array_map(static fn(int $n): string => sprintf(_n('%d page found.', '%d pages found.', $n, 'sfxtheme'), $n), range(0, 20)),
                'none' => __('No page found.', 'sfxtheme'),
                'more' => __('More pages match; press Enter to see all.', 'sfxtheme'),
                'error' => __('The suggestions could not be loaded. Press Enter to search, or reload the page.', 'sfxtheme'),
                'leftOut' => __('already left out', 'sfxtheme'),
            ],
        ]);
    }

    public static function add_submenu_page(): void
    {
        if (!\SFX\AccessControl::can_access_theme_settings()) {
            return;
        }

        self::$hook_suffix = (string) add_submenu_page(
            'sfx-theme-settings',
            __('Markdown for AI agents', 'sfxtheme'),
            __('Markdown', 'sfxtheme'),
            'manage_options',
            self::$menu_slug,
            [self::class, 'render_page']
        );
    }

    public static function render_page(): void
    {
        \SFX\AccessControl::die_if_unauthorized_theme();

        $o = Settings::get();
        $name = Settings::OPTION_NAME;
        $parser = Request::parser_available();
        $on = \SFX\SFXBricksChildTheme::is_general_option_enabled('enable_markdown');
        // The checks make up to four loopback requests: only on the admin's request (nonce-checked).
        $asked = isset($_GET['sfx_markdown_check']);
        $nonce = $_GET['_wpnonce'] ?? ''; // Only a string is a nonce: ?_wpnonce[]= is an array.
        $valid = $asked && is_string($nonce) && wp_verify_nonce(sanitize_text_field(wp_unslash($nonce)), 'sfx_markdown_check');
        $run = $on && $parser && $valid;
        $newest = LlmsTxt::newest_listed_url();
        // Not home_url(): see LlmsTxt::home_path(). Like home_url(): HTTPS on an HTTPS request, else the stored scheme.
        $llms_url = untrailingslashit((string) get_option('home')) . '/llms.txt';
        if (is_ssl()) {
            $llms_url = set_url_scheme($llms_url, 'https');
        }
        // The view's state, carried through paging links and the one-post buttons.
        $view = ['sfx_llms_find' => ExcludeField::search_term($_GET['sfx_llms_find'] ?? null)];
        $view['sfx_llms_find_page'] = ExcludeField::page_number($_GET['sfx_llms_find_page'] ?? null);
        $view['sfx_llms_out_page'] = ExcludeField::page_number($_GET['sfx_llms_out_page'] ?? null);
        [$found, $found_pages] = ExcludeField::search($view['sfx_llms_find'], $view['sfx_llms_find_page']);
        [$excluded, $excluded_pages] = ExcludeField::excluded_posts($view['sfx_llms_out_page']);
        if ($excluded === [] && $view['sfx_llms_out_page'] > 1) {
            // Past the end, e.g. the last row of this page was just included again: show the last page with rows.
            // WordPress counts no pages for an empty page, so the count comes from page 1.
            [$excluded, $excluded_pages] = ExcludeField::excluded_posts(1);
            $view['sfx_llms_out_page'] = 1;
            if ($excluded_pages > 1) {
                [$last, $last_pages] = ExcludeField::excluded_posts($excluded_pages);
                if ($last !== []) { // empty when the list shrank between the two reads: page 1 stays
                    $view['sfx_llms_out_page'] = $excluded_pages;
                    [$excluded, $excluded_pages] = [$last, $last_pages];
                }
            }
        }
        $done = $_GET['sfx_llms_done'] ?? '';
        ?>
        <div class="wrap sfx-markdown" style="padding: 0; font-size: 14px;">
            <div class="sfx-flex">
                <div class="sfx-col" style="width: 50%;">
                    <div class="sfx-card">
                        <h1 class="sfx-title"><?php esc_html_e('Markdown for AI agents', 'sfxtheme'); ?></h1>

                        <?php if (!$parser) : ?>
                            <div class="notice notice-warning inline"><p><?php esc_html_e('The Markdown front end needs WordPress 6.7 or newer. It stays off until then.', 'sfxtheme'); ?></p></div>
                        <?php endif; ?>
                        <?php if (!$on) : ?>
                            <div class="notice notice-info inline"><p><?php esc_html_e('The module is switched off in the general theme options. The checks run once it is on.', 'sfxtheme'); ?></p></div>
                        <?php endif; ?>

                        <?php // options.php redirects back here; WordPress prints settings errors itself only under the Settings menu.
                        foreach (get_settings_errors(Settings::INTRO_OPTION) as $error) : ?>
                            <div class="notice notice-error inline"><p><?php echo esc_html((string) $error['message']); ?></p></div>
                        <?php endforeach; ?>
                        <form method="post" action="options.php">
                            <?php settings_fields(Settings::OPTION_GROUP); ?>
                            <?php // Always send a field, so an empty selection saves [] instead of null (which sanitizes to the defaults). ?>
                            <input type="hidden" name="<?php echo esc_attr($name); ?>[_present]" value="1" />
                            <table class="form-table" role="presentation">
                                <tr>
                                    <th scope="row"><?php esc_html_e('Included post types', 'sfxtheme'); ?></th>
                                    <td>
                                        <fieldset>
                                            <?php foreach (Settings::offered_post_types() as $type => $label) : ?>
                                                <label style="display: block;"><input type="checkbox" name="<?php echo esc_attr($name); ?>[post_types][]" value="<?php echo esc_attr($type); ?>" <?php checked(in_array($type, $o['post_types'], true)); ?> /> <?php echo esc_html($label); ?></label>
                                            <?php endforeach; ?>
                                        </fieldset>
                                        <p class="description"><?php esc_html_e('Only published pages are served. A page with a password is served only to visitors who have entered it, and is never listed in llms.txt.', 'sfxtheme'); ?></p>
                                    </td>
                                </tr>
                                <tr>
                                    <th scope="row"><label for="sfx-markdown-llms-intro"><?php esc_html_e('Intro text', 'sfxtheme'); ?></label></th>
                                    <td>
                                        <textarea id="sfx-markdown-llms-intro" name="<?php echo esc_attr(Settings::INTRO_OPTION); ?>" rows="6" class="large-text"><?php echo esc_textarea(Settings::intro()); ?></textarea>
                                        <p class="description"><?php esc_html_e('Appears in llms.txt above the lists. Markdown is allowed, e.g. links and lists; close every code block you open. Leave empty for no intro.', 'sfxtheme'); ?></p>
                                    </td>
                                </tr>
                            </table>
                            <?php submit_button(); ?>
                        </form>

                        <?php if ($done === 'excluded') : ?>
                            <div class="notice notice-success inline"><p><?php esc_html_e('The page is left out of llms.txt.', 'sfxtheme'); ?></p></div>
                        <?php elseif ($done === 'included') : ?>
                            <div class="notice notice-success inline"><p><?php esc_html_e('The page is no longer left out of llms.txt.', 'sfxtheme'); ?></p></div>
                        <?php elseif ($done === 'failed') : ?>
                            <div class="notice notice-error inline"><p><?php esc_html_e('The change could not be saved. Please try again.', 'sfxtheme'); ?></p></div>
                        <?php endif; ?>

                        <h2 class="sfx-section-title" id="sfx-llms-find"><?php esc_html_e('Leave a page out', 'sfxtheme'); ?></h2>
                        <form method="get" action="<?php echo esc_url(admin_url('admin.php')); ?>">
                            <input type="hidden" name="page" value="<?php echo esc_attr(self::$menu_slug); ?>" />
                            <p>
                                <label id="sfx-llms-find-label" for="sfx-llms-find-term"><?php esc_html_e('Page title', 'sfxtheme'); ?></label>
                                <input type="search" id="sfx-llms-find-term" name="sfx_llms_find" value="<?php echo esc_attr($view['sfx_llms_find']); ?>" maxlength="100" autocomplete="off" />
                                <button type="submit" class="button"><?php esc_html_e('Search', 'sfxtheme'); ?></button>
                            </p>
                        </form>
                        <?php // The combobox submits a pick here: the same one-post write path as the buttons (spec § 1a). ?>
                        <form id="sfx-llms-pick" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" hidden>
                            <input type="hidden" name="action" value="<?php echo esc_attr(ExcludeField::TOGGLE); ?>" />
                            <input type="hidden" name="exclude" value="1" />
                            <input type="hidden" name="post_id" value="" />
                            <input type="hidden" name="_wpnonce" value="" />
                            <input type="hidden" name="sfx_llms_find" value="" />
                            <input type="hidden" name="sfx_llms_find_page" value="1" />
                            <input type="hidden" name="sfx_llms_out_page" value="<?php echo esc_attr((string) $view['sfx_llms_out_page']); ?>" />
                        </form>
                        <?php if ($view['sfx_llms_find'] !== '') : ?>
                            <?php if ($o['post_types'] === []) : ?>
                                <p><?php esc_html_e('No post type is listed in llms.txt.', 'sfxtheme'); ?></p>
                            <?php elseif ($found === []) : ?>
                                <p><?php esc_html_e('No page found.', 'sfxtheme'); ?></p>
                            <?php else : ?>
                                <ul class="sfx-tips-list">
                                    <?php foreach ($found as $p) {
                                        self::row($p, get_post_meta($p->ID, ExcludeField::META, true) !== '', true, $view);
                                    } ?>
                                </ul>
                            <?php endif; ?>
                            <?php if ($o['post_types'] !== []) {
                                self::pager($view, 'sfx_llms_find_page', $found_pages); // also past the last page, for the way back
                            } ?>
                        <?php endif; ?>

                        <h2 class="sfx-section-title"><?php esc_html_e('Left out of llms.txt', 'sfxtheme'); ?></h2>
                        <p class="description"><?php esc_html_e('Leave a page out here or with the checkbox on its edit screen. Its Markdown version stays available.', 'sfxtheme'); ?></p>
                        <?php if ($excluded === []) : ?>
                            <p><?php esc_html_e('No page is left out.', 'sfxtheme'); ?></p>
                        <?php else : ?>
                            <ul class="sfx-tips-list">
                                <?php foreach ($excluded as $p) {
                                    self::row($p, true, false, $view);
                                } ?>
                            </ul>
                        <?php endif; ?>
                        <?php self::pager($view, 'sfx_llms_out_page', $excluded_pages); ?>

                        <h2 class="sfx-section-title"><?php esc_html_e('Addresses for this site', 'sfxtheme'); ?></h2>
                        <ul class="sfx-tips-list">
                            <?php if ($newest !== null) : ?>
                                <li><?php esc_html_e('Markdown of a page, by address:', 'sfxtheme'); ?> <code><?php echo esc_url(add_query_arg('markdown', '1', $newest)); ?></code></li>
                            <?php endif; ?>
                            <li><?php esc_html_e('Markdown of any page, by request header:', 'sfxtheme'); ?> <code>Accept: text/markdown</code></li>
                            <li><?php esc_html_e('Index of all pages:', 'sfxtheme'); ?> <code><?php echo esc_url($llms_url); ?></code></li>
                        </ul>
                        <?php if (function_exists('pll_languages_list') && pll_languages_list() !== []) : ?>
                            <p class="description"><?php esc_html_e('llms.txt lists each language in its own section.', 'sfxtheme'); ?></p>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="sfx-col" style="width: 50%;">
                    <div class="sfx-card">
                        <?php if ($on && $parser) : ?>
                            <p><?php esc_html_e('The checks ask this site for /llms.txt and for its newest listed page, to see whether the theme answers and whether a page cache gets in the way. They can take up to 20 seconds.', 'sfxtheme'); ?></p>
                            <?php if ($asked && !$valid) : ?>
                                <div class="notice notice-warning inline"><p><?php esc_html_e('The checks did not run because the link is no longer valid. Please click "Run checks" again.', 'sfxtheme'); ?></p></div>
                            <?php endif; ?>
                            <form method="get" action="<?php echo esc_url(admin_url('admin.php')); ?>">
                                <input type="hidden" name="page" value="<?php echo esc_attr(self::$menu_slug); ?>" />
                                <input type="hidden" name="sfx_markdown_check" value="1" />
                                <?php wp_nonce_field('sfx_markdown_check', '_wpnonce', false); ?>
                                <p><button type="submit" class="button"><?php esc_html_e('Run checks', 'sfxtheme'); ?></button></p>
                            </form>
                        <?php endif; ?>

                        <?php if ($run) : ?>
                            <h2 class="sfx-section-title"><?php esc_html_e('Check: /llms.txt', 'sfxtheme'); ?></h2>
                            <?php self::print_llms(LoopbackCheck::run_llms($llms_url)); ?>

                            <h2 class="sfx-section-title"><?php esc_html_e('Check: page cache', 'sfxtheme'); ?></h2>
                            <?php if ($newest === null) : ?>
                                <p><?php esc_html_e('No page to check.', 'sfxtheme'); ?></p>
                            <?php else : self::print_cache(LoopbackCheck::run_cache($newest)); endif; ?>
                        <?php endif; ?>
                        <p class="description"><?php esc_html_e('A CDN in front of the site often never sees a loopback request, so a clean result proves nothing about the CDN.', 'sfxtheme'); ?></p>
                    </div>
                </div>
            </div>
        </div>
        <?php
    }

    /** The settings page's address with these query values, each encoded once (add_query_arg expects encoded values). */
    public static function url(array $args): string
    {
        $args = ['page' => self::$menu_slug] + $args;

        return add_query_arg(array_map(static fn($v): string => rawurlencode((string) $v), $args), admin_url('admin.php'));
    }

    /**
     * One post with what tells same-titled posts apart (spec § 2a) and, for a user who may change
     * it, the button for the other state.
     */
    private static function row(\WP_Post $p, bool $left_out, bool $show_state, array $view): void
    {
        $title = get_the_title($p);
        $title = $title !== '' ? $title : __('(no title)', 'sfxtheme');
        echo '<li><a href="' . esc_url((string) get_edit_post_link($p)) . '">' . esc_html($title) . '</a> <span class="description">' . esc_html(ExcludeField::details($p)) . '</span>';
        if ($show_state && $left_out) {
            echo ' <strong>' . esc_html__('Left out', 'sfxtheme') . '</strong>';
        }
        if (ExcludeField::can_edit($p->ID)) {
            $exclude = !$left_out;
            /* translators: %s: page title */
            $label = sprintf($exclude ? __('Leave out: %s', 'sfxtheme') : __('Include again: %s', 'sfxtheme'), $title);
            echo ' <form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" style="display: inline;">';
            echo '<input type="hidden" name="action" value="' . esc_attr(ExcludeField::TOGGLE) . '" />';
            echo '<input type="hidden" name="post_id" value="' . esc_attr((string) $p->ID) . '" />';
            echo '<input type="hidden" name="exclude" value="' . ($exclude ? '1' : '0') . '" />';
            foreach ($view as $key => $value) {
                echo '<input type="hidden" name="' . esc_attr($key) . '" value="' . esc_attr((string) $value) . '" />';
            }
            wp_nonce_field(ExcludeField::toggle_action($p->ID, $exclude), '_wpnonce', false);
            echo '<button type="submit" class="button button-small" aria-label="' . esc_attr($label) . '">'
                . ($exclude ? esc_html_x('Leave out', 'llms.txt button', 'sfxtheme') : esc_html__('Include again', 'sfxtheme')) . '</button></form>';
        }
        echo '</li>';
    }

    /** Previous/next links for one list; $key is that list's page parameter. */
    private static function pager(array $view, string $key, int $pages): void
    {
        $page = $view[$key];
        if ($pages <= 1 && $page <= 1) {
            return;
        }
        if ($view['sfx_llms_find'] === '') {
            unset($view['sfx_llms_find'], $view['sfx_llms_find_page']);
        }
        echo '<p>';
        if ($page > 1) {
            echo '<a class="button" href="' . esc_url(self::url([$key => $page - 1] + $view)) . '">' . esc_html__('Previous', 'sfxtheme') . '</a> ';
        }
        /* translators: 1: current page, 2: number of pages */
        echo esc_html(sprintf(__('Page %1$d of %2$d', 'sfxtheme'), $page, max($pages, 1)));
        if ($page < $pages) {
            echo ' <a class="button" href="' . esc_url(self::url([$key => $page + 1] + $view)) . '">' . esc_html__('Next', 'sfxtheme') . '</a>';
        }
        echo '</p>';
    }

    /** @param array{outcome:string, detail:string} $r */
    private static function print_llms(array $r): void
    {
        switch ($r['outcome']) {
            case 'theme':
                echo '<p>' . esc_html__('The theme serves /llms.txt.', 'sfxtheme') . '</p>';
                break;
            case 'redirected':
                /* translators: %s: redirect target */
                echo '<p>' . esc_html(sprintf(__('/llms.txt redirects to %s.', 'sfxtheme'), $r['detail'])) . '</p>';
                break;
            case 'none':
                echo '<p>' . esc_html__('No llms.txt is served; check the Redirects rules for /llms.txt.', 'sfxtheme') . '</p>';
                break;
            case 'html':
                echo '<p>' . esc_html__('An HTML page answers at /llms.txt.', 'sfxtheme') . '</p>';
                break;
            case 'foreign':
                echo '<p>' . esc_html__('Another llms.txt answers, not the theme\'s. Switch it off so the theme\'s index can be served:', 'sfxtheme') . '</p><ul class="sfx-tips-list">';
                foreach (LoopbackCheck::guidance() as $line) {
                    echo '<li>' . esc_html($line) . '</li>';
                }
                echo '</ul>';
                break;
            default:
                /* translators: %s: what came back */
                echo '<p>' . esc_html(sprintf(__('Could not check /llms.txt (%s).', 'sfxtheme'), $r['detail'])) . '</p>';
        }
    }

    private static function print_cache(string $outcome): void
    {
        $messages = [
            'clean' => __('No page cache problem found.', 'sfxtheme'),
            'cache_html' => __('Your page cache answers Markdown requests by Accept header with HTML; the ?markdown=1 address still works.', 'sfxtheme'),
            'no_convert' => __('This page does not convert, so the check cannot run.', 'sfxtheme'),
            'failed' => __('Could not check.', 'sfxtheme'),
        ];
        echo '<p>' . esc_html($messages[$outcome] ?? $messages['failed']) . '</p>';
    }
}
