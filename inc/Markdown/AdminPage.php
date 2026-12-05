<?php

declare(strict_types=1);

namespace SFX\Markdown;

class AdminPage
{
    public static $menu_slug = 'sfx-markdown';

    public static function register(): void
    {
        add_action('admin_menu', [self::class, 'add_submenu_page']);
    }

    public static function add_submenu_page(): void
    {
        if (!\SFX\AccessControl::can_access_theme_settings()) {
            return;
        }

        add_submenu_page(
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
        $excluded = ExcludeField::excluded_posts();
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

                        <h2 class="sfx-section-title"><?php esc_html_e('Left out of llms.txt', 'sfxtheme'); ?></h2>
                        <p class="description"><?php esc_html_e('Leave a page out with the checkbox on its edit screen. Its Markdown version stays available.', 'sfxtheme'); ?></p>
                        <?php if ($excluded === []) : ?>
                            <p><?php esc_html_e('No page is left out. Use the checkbox on a page\'s edit screen.', 'sfxtheme'); ?></p>
                        <?php else : ?>
                            <ul class="sfx-tips-list">
                                <?php foreach (array_slice($excluded, 0, 500) as $p) : $title = get_the_title($p); ?>
                                    <li><a href="<?php echo esc_url((string) get_edit_post_link($p)); ?>"><?php echo esc_html($title !== '' ? $title : __('(no title)', 'sfxtheme')); ?></a></li>
                                <?php endforeach; ?>
                            </ul>
                            <?php if (count($excluded) > 500) : ?>
                                <p><?php esc_html_e('More pages are left out than are listed here.', 'sfxtheme'); ?></p>
                            <?php endif; ?>
                        <?php endif; ?>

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
