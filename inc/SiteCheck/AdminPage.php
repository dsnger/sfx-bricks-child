<?php

declare(strict_types=1);

namespace SFX\SiteCheck;

/**
 * Tools → Sicherheits-Check. Registered only for users Access::allowed()
 * lets in; the page and the save handler check it again, and the handler
 * checks the nonce Access::NONCE.
 *
 * The page (spec "Page layout and guidance") is a verdict panel and three
 * tabs. PHP renders the two panels that need the server — the .htaccess
 * template and the settings form — inside `#sfx-sc-app`; assets/site-check.js
 * builds the verdict panel, the tab bar and the Ergebnis tab around them
 * from script_data().
 */
final class AdminPage
{
    public static $menu_slug = 'sfx-site-check';

    private const ACTION = 'sfx_site_check_save';
    private const NOTICES = ['saved', 'busy', 'failed'];

    /** The theme settings page, where a module is switched on (its slug; no class of that module is named). */
    private const THEME_SETTINGS = 'sfx-general-theme-options';

    /**
     * WordPress' internal types, never offered in the sitemap allow list
     * (spec "Sitemap allow list"); attachments are offered as `attachments`.
     */
    private const INTERNAL_TYPES = [
        'post_type:attachment', 'post_type:revision', 'post_type:nav_menu_item', 'post_type:custom_css',
        'post_type:customize_changeset', 'post_type:oembed_cache', 'post_type:user_request', 'post_type:wp_block',
        'post_type:wp_template', 'post_type:wp_template_part', 'post_type:wp_global_styles', 'post_type:wp_navigation',
        'post_type:wp_font_family', 'post_type:wp_font_face',
        'taxonomy:nav_menu', 'taxonomy:wp_theme', 'taxonomy:wp_template_part_area', 'taxonomy:wp_pattern_category',
    ];

    /** @var array|null Probe::cleanup() of this page load (spec lifecycle step 4) */
    private static ?array $cleanup = null;

    public static function register(): void
    {
        add_action('admin_menu', [self::class, 'add_menu']);
        add_action('admin_post_' . self::ACTION, [self::class, 'handle_save']);
        add_action('admin_enqueue_scripts', [self::class, 'enqueue_assets']);
    }

    /** The browser fetcher, on this page only, for allowed users only. */
    public static function enqueue_assets($hook_suffix): void
    {
        if ($hook_suffix !== 'tools_page_' . self::$menu_slug || !Access::allowed()) {
            return;
        }
        $file = '/inc/SiteCheck/assets/site-check.js';
        wp_enqueue_script(
            'sfx-site-check',
            get_stylesheet_directory_uri() . $file,
            [],
            (string) filemtime(get_stylesheet_directory() . $file),
            true
        );
        $css = '/inc/SiteCheck/assets/site-check.css';
        wp_enqueue_style('sfx-site-check', get_stylesheet_directory_uri() . $css, ['dashicons'], (string) filemtime(get_stylesheet_directory() . $css));
        wp_localize_script('sfx-site-check', 'sfxSiteCheck', self::script_data());
    }

    /** Everything the page script needs. Rendered with textContent only. */
    private static function script_data(): array
    {
        $last = Runs::last();
        if ($last !== null) {
            $last = [
                'results' => $last['results'],
                'date_display' => Runs::date_display($last['date']),
                'user' => self::user_name($last['user']),
                'profile' => $last['profile'],
            ];
        }
        $done = Runs::items();
        $items = [];
        foreach (self::item_labels() as $id => $label) {
            $items[] = [
                'id' => $id,
                'label' => $label,
                'done' => isset($done[$id]),
                'meta' => isset($done[$id]) ? self::item_meta($done[$id]['user'], $done[$id]['date']) : '',
            ];
        }

        return [
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce(Access::NONCE),
            'catalogue' => self::catalogue_data(),
            'tabs' => [
                ['id' => 'ergebnis', 'title' => __('Result', 'sfxtheme')],
                ['id' => 'htaccess', 'title' => __('.htaccess template', 'sfxtheme')],
                ['id' => 'einstellungen', 'title' => __('Settings', 'sfxtheme')],
            ],
            'sections' => [
                ['id' => Catalogue::SECURITY, 'title' => __('Security', 'sfxtheme')],
                ['id' => Catalogue::GOLIVE, 'title' => __('Go-live', 'sfxtheme')],
                ['id' => Catalogue::CLEANUP, 'title' => __('Clean-up', 'sfxtheme')],
            ],
            'profiles' => self::profiles(),
            'settingsProfile' => Settings::get()['profile'],
            'last' => $last,
            'items' => $items,
            'currentUser' => self::user_name(get_current_user_id()),
            'strings' => [
                'status' => Status::labels() + [
                    'pending' => __('Not checked yet', 'sfxtheme'),
                    'checking' => __('Being checked', 'sfxtheme'),
                ],
                'perspective' => [
                    'server' => __('Server', 'sfxtheme'),
                    'browser' => __('Browser', 'sfxtheme'),
                    'loopback' => __('Loopback', 'sfxtheme'),
                ],
                'tag' => [
                    'running' => __('in progress', 'sfxtheme'),
                    'unsaved' => __('not saved', 'sfxtheme'),
                    'unknown' => __('save status unknown', 'sfxtheme'),
                ],
                /* translators: %1$s: number of findings */
                'findingOne' => _n('%1$s finding', '%1$s findings', 1, 'sfxtheme'),
                /* translators: %1$s: number of findings */
                'findingMany' => _n('%1$s finding', '%1$s findings', 2, 'sfxtheme'),
                'why' => __('Why', 'sfxtheme'),
                'recommendation' => __('Recommendation', 'sfxtheme'),
                'steps' => __('How to', 'sfxtheme'),
                'noAction' => __('Nothing to do: this is the good state.', 'sfxtheme'),
                'groupAct' => __('To act on', 'sfxtheme'),
                'groupActIntro' => __('Open a point to see what was found, why it matters and how to fix it.', 'sfxtheme'),
                'filterLabel' => __('Show area', 'sfxtheme'),
                'filterAll' => __('All', 'sfxtheme'),
                'emptyResult' => __('No results yet. Start the check with "Check now".', 'sfxtheme'),
                'findingsTitle' => __('Findings', 'sfxtheme'),
                'findingKind' => [
                    'red' => __('Problem:', 'sfxtheme'),
                    'yellow' => __('Problem:', 'sfxtheme'),
                    'unknown' => __('Unclear:', 'sfxtheme'),
                    'hint' => __('Info:', 'sfxtheme'),
                    'green' => __('In order:', 'sfxtheme'),
                ],
                'verdictRunning' => __('Checking …', 'sfxtheme'),
                /* translators: %1$s: number of checks */
                'verdictActOne' => __('%1$s point to fix', 'sfxtheme'),
                /* translators: %1$s: number of checks */
                'verdictActMany' => __('%1$s points to fix', 'sfxtheme'),
                /* translators: %1$s: number of checks */
                'verdictSelfOne' => __('Nothing to fix — %1$s point to check yourself', 'sfxtheme'),
                /* translators: %1$s: number of checks */
                'verdictSelfMany' => __('Nothing to fix — %1$s points to check yourself', 'sfxtheme'),
                'verdictOk' => __('All in order', 'sfxtheme'),
                'verdictFine' => __('in order', 'sfxtheme'),
                'groupSelf' => __('Check yourself', 'sfxtheme'),
                'groupSelfIntro' => __('The check got no reliable answer here, for example because the host or a firewall answered instead of the site. A quick look by hand settles it.', 'sfxtheme'),
                'groupFine' => __('In order', 'sfxtheme'),
                'selfCaveat' => __('A "checking your browser" page or an error page from the host settles nothing: try again later or ask the host.', 'sfxtheme'),
                // By check where the general text would not settle it, else by perspective.
                // A Hinweis that means "probably fine": replaces the recommendation and steps, so nobody copies a block the server already has.
                'hintGuidance' => [
                    'php_in_uploads' => __('Probably already blocked. For certainty, run the check with the uploads test ticked.', 'sfxtheme'),
                    'version_leaks' => __('WordPress\' own version was not found in what was read. What is left is named in the findings above; a version in the Server or X-Powered-By header comes from the host.', 'sfxtheme'),
                    'usernames_public' => __('No login name was found publicly. A user whose display name equals the login would show it once they publish: give them a nickname under Users and choose it as the public name.', 'sfxtheme'),
                ],
                'selfStep' => [
                    'server' => __('By hand: look at the setting named above in wp-admin, or ask the host.', 'sfxtheme'),
                    'browser' => __('By hand: open the address named above in a private browser window. "Not found" or "forbidden" means it is closed; if you see the file\'s content, it is open.', 'sfxtheme'),
                    'loopback' => __('By hand: open the address named above in a private browser window and compare it with what the check expects (see "Why" below).', 'sfxtheme'),
                    'security_headers' => __('By hand: open the home page, press F12, choose Network, reload, click the first request and read its Response Headers: Strict-Transport-Security with a max-age above 0; X-Content-Type-Options: nosniff; X-Frame-Options: DENY or SAMEORIGIN, or a Content-Security-Policy with frame-ancestors \'none\' or \'self\'; Referrer-Policy: no-referrer, same-origin, strict-origin or strict-origin-when-cross-origin; and whether Content-Security-Policy and Permissions-Policy are present.', 'sfxtheme'),
                    'robots_txt' => __('By hand: open /robots.txt in a browser. "Disallow: /" under "User-agent: *" blocks the site, except where an "Allow:" line in the same group opens a part again; "not found" means there is none.', 'sfxtheme'),
                    'version_leaks' => __('By hand: open the home page, view its source (Ctrl+U or Cmd+Option+U) and search for "generator"; then do the same for /feed/.', 'sfxtheme'),
                    'sitemap' => __('By hand: open /wp-sitemap.xml, or the sitemap address your SEO plugin names, in a browser.', 'sfxtheme'),
                    'sitemap_entries' => __('By hand: open the sitemap in a browser and look through its sub-sitemaps for types that should not be found (templates, attachments, author pages).', 'sfxtheme'),
                    'usernames_public' => __('By hand: in a private window open /wp-json/wp/v2/users and /?author=1, then compare the names and slugs shown with the login names under Users. Only an exact match is a visible login name.', 'sfxtheme'),
                ],
                'notChecked' => __('Not checked yet.', 'sfxtheme'),
                'intro' => __('The check looks for exposed files, risky settings and launch mistakes, and shows what to fix first.', 'sfxtheme'),
                'noActionTab' => __('Nothing to fix.', 'sfxtheme'),
                /* translators: 1: date, 2: user, 3: site profile */
                'meta' => __('Last check: %1$s by %2$s, profile %3$s.', 'sfxtheme'),
                /* translators: %1$s: site profile */
                'nextProfile' => __('The next check uses the profile %1$s.', 'sfxtheme'),
                'change' => __('Change', 'sfxtheme'),
                'check' => __('Check now', 'sfxtheme'),
                'probe' => __('Include the uploads test (briefly creates a test file)', 'sfxtheme'),
                'cacheHint' => __('Clear the page cache and the server cache before "Check now". Otherwise the check may see old pages and old headers.', 'sfxtheme'),
                'running' => __('Checking … keep this tab open until the results are saved.', 'sfxtheme'),
                /* translators: 1: checks done, 2: checks in this run */
                'progress' => __('%1$s of %2$s checks done', 'sfxtheme'),
                'saving' => __('Saving the results …', 'sfxtheme'),
                'saved' => __('Done. The results are saved.', 'sfxtheme'),
                /* translators: %1$s: error message */
                'startFailed' => __('The check could not start: %1$s', 'sfxtheme'),
                /* translators: %1$s: error message */
                'notSaved' => __('Not saved: %1$s The last saved check still counts; the results below are not saved.', 'sfxtheme'),
                'unknownSave' => __('Save status unknown: no answer arrived. Reload the page to see what was stored.', 'sfxtheme'),
                'statusStartFailed' => __('The check could not start.', 'sfxtheme'),
                'statusNotSaved' => __('Not saved.', 'sfxtheme'),
                'statusUnknown' => __('Save status unknown.', 'sfxtheme'),
                'retry' => __('Save again', 'sfxtheme'),
                'recheck' => __('Check again', 'sfxtheme'),
                'reload' => __('Reload page', 'sfxtheme'),
                'requestFailed' => __('Request failed.', 'sfxtheme'),
                'timeout' => __('No answer within 60 seconds.', 'sfxtheme'),
                'itemsTitle' => __('Checked by hand', 'sfxtheme'),
                /* translators: 1: user, 2: date */
                'itemDone' => __('done by %1$s on %2$s', 'sfxtheme'),
                'reset' => __('Reset results', 'sfxtheme'),
                'resetConfirm' => __('Delete all check results and the ticks under "Checked by hand"? The settings stay.', 'sfxtheme'),
                'resetDone' => __('Results reset. The site counts as not checked.', 'sfxtheme'),
                /* translators: %1$s: error message */
                'resetFailed' => __('Could not reset: %1$s', 'sfxtheme'),
                'resetUnknown' => __('No answer to the reset: the results may already be deleted. Reload the page to see what is stored.', 'sfxtheme'),
                'copy' => __('Copy', 'sfxtheme'),
                'templateStale' => __('The results changed: reload the page to update this template.', 'sfxtheme'),
                'copied' => __('Copied', 'sfxtheme'),
                'copyFailed' => __('Copying is not possible here – the text is selected, copy it with Ctrl+C or Cmd+C.', 'sfxtheme'),
                'settingsDirty' => __('not saved', 'sfxtheme'),
                'tablist' => __('Areas of the security check', 'sfxtheme'),
            ],
        ];
    }

    /**
     * The catalogue as the script gets it: guidance per check, links
     * resolved to admin URLs (tab fragments stay fragments). A theme
     * module's link goes to the theme settings page while the module is off.
     *
     * @return list<array{id:string, section:string, how:string, perspective:string, title:string, why:string, recommendation:string, steps:list<string|array{text:string, code:string}>, links:list<array{label:string, url:string}>}>
     */
    public static function catalogue_data(): array
    {
        $data = [];
        foreach (Catalogue::all() as $id => $row) {
            $data[] = [
                'id' => $id,
                'section' => $row['section'],
                'how' => $row['how'],
                'perspective' => Catalogue::perspective_for($id, $row['how']),
                'title' => $row['title'],
                'why' => $row['why'],
                'recommendation' => $row['recommendation'],
                'steps' => $row['steps'],
                'links' => array_map([self::class, 'resolve_link'], $row['links']),
            ];
        }

        return $data;
    }

    /** @return array{label:string, url:string} */
    private static function resolve_link(array $link): array
    {
        $label = (string) $link['label'];
        $url = (string) $link['url'];
        if (isset($link['module']) && !\SFX\SFXBricksChildTheme::is_general_option_enabled((string) $link['module'])) {
            $label = (string) $link['fallback_label'];
            $url = 'admin.php?page=' . self::THEME_SETTINGS;
        }

        return ['label' => $label, 'url' => $url[0] === '#' ? $url : admin_url($url)];
    }

    /** Runs the probe cleanup when the page loads, so render_page() can report it. */
    public static function on_load(): void
    {
        self::$cleanup = Probe::cleanup();
    }

    public static function add_menu(): void
    {
        if (!Access::allowed()) {
            return;
        }
        add_submenu_page(
            'tools.php',
            __('Sicherheits-Check', 'sfxtheme'),
            __('Sicherheits-Check', 'sfxtheme'),
            'manage_options',
            self::$menu_slug,
            [self::class, 'render_page']
        );
    }

    /** @param array $post unslashed request fields */
    public static function collect(array $post): array
    {
        $changes = [];
        if (isset($post['profile']) && is_string($post['profile'])) {
            $changes['profile'] = $post['profile'];
        }
        // An unchecked box is a value, not an absent field.
        $changes['sitemap_allow'] = isset($post['sitemap_allow']) && is_array($post['sitemap_allow']) ? $post['sitemap_allow'] : [];
        if (isset($post['fallback_theme']) && is_string($post['fallback_theme'])) {
            $changes['fallback_theme'] = $post['fallback_theme'];
        }

        return $changes;
    }

    public static function handle_save(): void
    {
        check_admin_referer(Access::NONCE);
        if (!Access::allowed()) {
            wp_die(esc_html__('You are not allowed to do this.', 'sfxtheme'), '', ['response' => 403]);
        }
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            wp_die(esc_html__('This action requires a form submission.', 'sfxtheme'), '', ['response' => 405]);
        }

        $status = Settings::save_status(self::collect(wp_unslash($_POST)));

        wp_safe_redirect(add_query_arg('sfx_sc', $status, admin_url('tools.php?page=' . self::$menu_slug)) . '#einstellungen');
        exit;
    }

    public static function render_page(): void
    {
        if (!Access::allowed()) {
            wp_die(esc_html__('You are not allowed to do this.', 'sfxtheme'), '', ['response' => 403]);
        }

        $notice = isset($_GET['sfx_sc']) && is_string($_GET['sfx_sc']) ? sanitize_key(wp_unslash($_GET['sfx_sc'])) : '';

        echo '<div class="wrap"><h1>' . esc_html__('Sicherheits-Check', 'sfxtheme') . '</h1>';
        if (in_array($notice, self::NOTICES, true)) {
            $messages = [
                'saved' => [__('Settings saved.', 'sfxtheme'), 'success'],
                'busy' => [__('Busy, please try again.', 'sfxtheme'), 'warning'],
                'failed' => [__('The settings could not be saved. Nothing was changed.', 'sfxtheme'), 'error'],
            ];
            printf(
                '<div class="notice notice-%s"><p>%s</p></div>',
                esc_attr($messages[$notice][1]),
                esc_html($messages[$notice][0])
            );
        }

        self::render_cleanup(self::$cleanup);
        $nginx = Template::looks_like_nginx();
        self::render_panels(
            Template::blocks(Locations::current(), $nginx),
            $nginx,
            Settings::get(),
            self::entry_types(get_post_types([], 'objects'), get_taxonomies([], 'objects'), Runs::last()),
            self::themes(),
            Runs::last()
        );
        echo '</div>';
    }

    /**
     * The app container with the two server-rendered panels; the script
     * adds the verdict panel, the tab bar and the Ergebnis tab around them.
     *
     * @param array<string,string> $offered stylesheet => name
     * @param array<string,string> $themes  stylesheet => name
     */
    public static function render_panels(array $blocks, bool $nginx, array $settings, array $offered, array $themes, ?array $last = null): void
    {
        echo '<div id="sfx-sc-app" class="sfx-sc-app">';
        echo '<div id="sfx-sc-panel-htaccess" class="sfx-sc-panel">';
        self::render_template($blocks, $nginx, $last);
        echo '</div>';
        echo '<div id="sfx-sc-panel-einstellungen" class="sfx-sc-panel">';
        echo '<h2>' . esc_html__('Settings', 'sfxtheme') . '</h2>';
        self::render_form($settings, $offered, $themes);
        echo '</div>';
        echo '</div>';
    }

    /** Probe files the page-load cleanup kept or found unregistered (paths escaped here), and a registry it could not rewrite. */
    public static function render_cleanup(?array $cleanup): void
    {
        if (!empty($cleanup['busy'])) {
            echo '<div class="notice notice-warning"><p>' . esc_html__('The test files of the uploads probe could not be checked: the security check is busy right now. Reload the page to try again.', 'sfxtheme') . '</p></div>';
            return;
        }
        if (!empty($cleanup['store_failed'])) {
            echo '<div class="notice notice-warning"><p>' . esc_html__('The record of the uploads probe\'s test files could not be updated; the cleanup tries again on the next page load.', 'sfxtheme') . '</p></div>';
        }
        $kept = $cleanup['kept'] ?? [];
        $unregistered = $cleanup['unregistered'] ?? [];
        if ($kept === [] && $unregistered === []) {
            return;
        }
        echo '<div class="notice notice-warning"><p>' . esc_html__('Test files of the uploads probe need a look. They were not deleted:', 'sfxtheme') . '</p><ul>';
        foreach ($kept as $path) {
            echo '<li>' . esc_html(sprintf(
                /* translators: %s: server path */
                __('%s — content differs from the test file or could not be deleted', 'sfxtheme'),
                (string) $path
            )) . '</li>';
        }
        foreach ($unregistered as $path) {
            echo '<li>' . esc_html(sprintf(
                /* translators: %s: server path */
                __('%s — not created by a recorded test run', 'sfxtheme'),
                (string) $path
            )) . '</li>';
        }
        echo '</ul></div>';
    }

    /**
     * The .htaccess template (spec, amended 2026-12-08): one group per target
     * file, headed by its path; a block is offered (text and copy button) only
     * when the last saved run found a problem it answers, otherwise folded
     * into a closed disclosure with the reason. The uploads block's text is
     * always inside a closed disclosure whose summary names its file, so a
     * select-and-copy of the page never takes it into the root .htaccess.
     *
     * @param list<array{id:string, title:string, file:?string, note:string, text:string, group?:string, checks?:list<string>, withheld?:string}> $blocks
     * @param array{date:int, results:array}|null $last Runs::last()
     */
    public static function render_template(array $blocks, bool $nginx, ?array $last = null): void
    {
        echo '<h2>' . esc_html__('Template for .htaccess', 'sfxtheme') . '</h2>';
        echo '<p id="sfx-sc-template-stale" class="notice notice-warning sfx-sc-template-stale" hidden></p>';
        echo '<p>' . esc_html__('The security check never writes these files. To use a block:', 'sfxtheme') . '</p><ol>';
        foreach ([
            __('Download the current .htaccess of that folder (file manager or SFTP) and keep it as a backup, or note that none exists.', 'sfxtheme'),
            __('Root folder blocks: insert them above # BEGIN WordPress, or at the top of the file when that line is missing. The uploads block: insert it at the top of the .htaccess in the uploads folder; create that file if it does not exist.', 'sfxtheme'),
            __('Run the check again.', 'sfxtheme'),
            __('If the site shows a 500 error, put the backup back, or delete the file if you created it.', 'sfxtheme'),
        ] as $step) {
            echo '<li>' . esc_html($step) . '</li>';
        }
        echo '</ol>';
        echo '<p>' . esc_html__('Add one block at a time, and only into the file named above its group. A host can forbid some directives (AllowOverride), which shows as a 500 error. Conflicts with other rules cannot be ruled out.', 'sfxtheme') . '</p>';
        if ($nginx) {
            echo '<p><strong>' . esc_html__('This server looks like nginx. An Apache rule does nothing for files nginx serves itself; give the nginx text to the host.', 'sfxtheme') . '</strong></p>';
        }
        echo '<p>' . ($last === null
            ? esc_html__('No check saved yet. Blocks are offered once a saved check finds a problem they answer.', 'sfxtheme')
            : esc_html(sprintf(
                /* translators: %s: date and time of the saved check */
                __('Based on the check of %s. Blocks are offered only for problems that check found (red or yellow); the others are folded away.', 'sfxtheme'),
                Runs::date_display((int) $last['date'])
            ))) . '</p>';

        $groups = ['root' => [], 'uploads' => [], 'nginx' => []];
        foreach ($blocks as $block) {
            $groups[$block['group'] ?? 'root'][] = $block;
        }
        foreach ($groups as $group => $members) {
            if ($members === []) {
                continue;
            }
            $file = $members[0]['file'];
            echo '<section class="sfx-sc-tgroup sfx-sc-tgroup-' . esc_attr($group) . '">';
            if ($group === 'nginx') {
                echo '<h3 class="sfx-sc-tgroup-file">' . esc_html__('nginx server configuration (for the host)', 'sfxtheme') . '</h3>';
            } elseif ($file === null) {
                echo '<h3 class="sfx-sc-tgroup-file">' . esc_html($group === 'uploads' ? __('File: .htaccess in the uploads folder', 'sfxtheme') : __('File: .htaccess in the root folder', 'sfxtheme')) . '</h3>';
                echo '<p>' . esc_html__('File: the folder this file belongs in could not be determined on this site; ask the host where it is.', 'sfxtheme') . '</p>';
            } else {
                echo '<h3 class="sfx-sc-tgroup-file">' . esc_html__('File:', 'sfxtheme') . ' <code>' . esc_html($file) . '</code></h3>';
            }
            if ($group !== 'nginx') {
                echo '<p class="sfx-sc-tgroup-only"><strong>' . esc_html__('Only into this file.', 'sfxtheme') . '</strong> '
                    . esc_html($group === 'uploads'
                        ? __('Where: at the top of this folder\'s own .htaccess; create the file if it does not exist.', 'sfxtheme')
                        : __('Where: above # BEGIN WordPress, or at the top of the file when that line is missing.', 'sfxtheme'))
                    . '</p>';
            }
            foreach ($members as $block) {
                self::render_block($block, $group, $last);
            }
            echo '</section>';
        }
    }

    /** One block of a group: offered, folded or withheld. */
    private static function render_block(array $block, string $group, ?array $last): void
    {
        $id = 'sfx-sc-tpl-' . $block['id'];
        echo '<h4>' . esc_html($block['title']) . '</h4>';
        if (($block['note'] ?? '') !== '') {
            echo '<p>' . esc_html($block['note']) . '</p>';
        }
        if (($block['withheld'] ?? '') !== '') {
            echo '<p>' . esc_html($block['withheld']) . '</p>';
            return;
        }
        $state = Template::state($block + ['group' => $group, 'checks' => []], $last);
        if (!$state['offered']) {
            echo '<p class="sfx-sc-folded">' . esc_html($state['reason']) . '</p>';
        }
        $code = static function () use ($id, $block): void {
            echo '<pre id="' . esc_attr($id) . '" class="sfx-sc-template">' . esc_html($block['text']) . '</pre>';
            echo '<p><button type="button" class="button sfx-sc-copy" data-target="' . esc_attr($id) . '">' . esc_html__('Copy', 'sfxtheme') . '</button></p>';
        };
        if ($group === 'uploads') {
            $summary = $block['file'] === null
                ? __('Only into the .htaccess of the uploads folder. In the root .htaccess this block takes the whole site down. Open to show it.', 'sfxtheme')
                : sprintf(
                    /* translators: %s: server path of the uploads folder's .htaccess */
                    __('Only into %s. In the root .htaccess this block takes the whole site down. Open to show it.', 'sfxtheme'),
                    (string) $block['file']
                );
            echo '<details class="sfx-sc-tpl-more sfx-sc-tpl-danger"><summary>' . esc_html($summary) . '</summary>';
            $code();
            echo '</details>';
        } elseif ($state['offered']) {
            $code();
        } else {
            echo '<details class="sfx-sc-tpl-more"><summary>' . esc_html__('Show the block anyway', 'sfxtheme') . '</summary>';
            $code();
            echo '</details>';
        }
    }

    /**
     * The settings form. Entries stored in the allow list but no longer
     * offered get their own list, still ticked: they keep silencing their
     * type until the admin unticks them and saves.
     *
     * @param array<string,string> $offered id => label offered as checkboxes
     * @param array<string,string> $themes  stylesheet => name
     */
    public static function render_form(array $settings, array $offered, array $themes): void
    {
        $stale = array_values(array_diff($settings['sitemap_allow'], array_keys($offered)));
        $profiles = self::profiles();

        echo '<form id="sfx-sc-settings" method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        echo '<input type="hidden" name="action" value="' . esc_attr(self::ACTION) . '">';
        wp_nonce_field(Access::NONCE);
        echo '<p class="description">' . esc_html__('A check always uses the saved settings.', 'sfxtheme') . '</p>';
        echo '<table class="form-table" role="presentation"><tbody>';

        echo '<tr><th scope="row"><label for="sfx-sc-profile">' . esc_html__('Site profile', 'sfxtheme') . '</label></th><td>';
        echo '<select id="sfx-sc-profile" name="profile">';
        foreach ($profiles as $value => $label) {
            echo '<option value="' . esc_attr($value) . '"' . ($settings['profile'] === $value ? ' selected' : '') . '>' . esc_html($label) . '</option>';
        }
        echo '</select></td></tr>';

        echo '<tr><th scope="row">' . esc_html__('Sitemap entries that are intended', 'sfxtheme') . '</th><td><fieldset>';
        foreach ($offered as $id => $label) {
            echo '<label><input type="checkbox" name="sitemap_allow[]" value="' . esc_attr($id) . '"'
                . (in_array($id, $settings['sitemap_allow'], true) ? ' checked' : '') . '> ' . esc_html($label) . '</label><br>';
        }
        echo '</fieldset>';
        if ($stale !== []) {
            echo '<p><strong>' . esc_html__('Stored, currently not offered', 'sfxtheme') . '</strong></p>';
            echo '<p class="description">' . esc_html__('These entries still silence their type. Untick and save to remove them.', 'sfxtheme') . '</p><fieldset>';
            foreach ($stale as $id) {
                echo '<label><input type="checkbox" name="sitemap_allow[]" value="' . esc_attr($id) . '" checked> ' . esc_html($id) . '</label><br>';
            }
            echo '</fieldset>';
        }
        echo '</td></tr>';

        echo '<tr><th scope="row"><label for="sfx-sc-fallback">' . esc_html__('Fallback theme', 'sfxtheme') . '</label></th><td>';
        echo '<select id="sfx-sc-fallback" name="fallback_theme"><option value="">' . esc_html__('None', 'sfxtheme') . '</option>';
        foreach ($themes as $stylesheet => $name) {
            echo '<option value="' . esc_attr($stylesheet) . '"' . ($settings['fallback_theme'] === (string) $stylesheet ? ' selected' : '') . '>' . esc_html($name) . '</option>';
        }
        echo '</select></td></tr>';

        echo '</tbody></table>';
        echo '<p class="submit"><button type="submit" id="sfx-sc-settings-save" class="button button-primary">' . esc_html__('Save settings', 'sfxtheme') . '</button>'
            . ' <span id="sfx-sc-settings-dirty" class="sfx-sc-dirty" aria-live="polite"></span></p>';
        echo '</form>';
    }

    /** @return array<string,string> */
    public static function profiles(): array
    {
        return [
            'live' => __('Live', 'sfxtheme'),
            'staging' => __('Staging', 'sfxtheme'),
            'private' => __('Private', 'sfxtheme'),
        ];
    }

    /** @return array<string,string> the four manual items (spec "Manual items") */
    private static function item_labels(): array
    {
        return [
            'contact_form' => __('Contact form sent as a guest, and the e-mail arrived.', 'sfxtheme'),
            'offsite_backup' => __('A backup exists outside the server, and a restore has been tested.', 'sfxtheme'),
            'two_factor' => __('All administrators use two-factor sign-in.', 'sfxtheme'),
            'accounts_handover' => __('Unused accounts and test accounts removed.', 'sfxtheme'),
        ];
    }

    private static function item_meta(int $user, int $date): string
    {
        /* translators: 1: user, 2: date */
        return sprintf(__('done by %1$s on %2$s', 'sfxtheme'), self::user_name($user), Runs::date_display($date));
    }

    private static function user_name(int $id): string
    {
        $user = $id > 0 ? get_userdata($id) : false;
        return $user ? (string) $user->display_name : '#' . $id;
    }

    /**
     * The sitemap allow list's offer (spec "Sitemap allow list"):
     * attachments, the author sitemap, every post type and taxonomy that is
     * public or publicly queryable, and every type the last saved
     * sitemap_entries result reported — never WordPress' internal types.
     *
     * @param array<string,object> $post_types slug => post type object
     * @param array<string,object> $taxonomies slug => taxonomy object
     * @param array|null           $last       Runs::last()
     * @return array<string,string> id => label
     */
    public static function entry_types(array $post_types, array $taxonomies, ?array $last): array
    {
        $reported = [];
        foreach ((array) ($last['results']['sitemap_entries']['findings'] ?? []) as $finding) {
            $id = substr((string) ($finding['id'] ?? ''), strlen('sitemap_entries:'));
            if (Settings::is_entry_type($id)) {
                $reported[$id] = true;
            }
        }

        $types = [
            'attachments' => __('Attachment pages', 'sfxtheme'),
            'authors' => __('Author sitemap', 'sfxtheme'),
        ];
        $add = static function (string $id, $object, string $label) use (&$types, $reported): void {
            $eligible = !empty($object->public) || !empty($object->publicly_queryable) || isset($reported[$id]);
            if ($eligible && !in_array($id, self::INTERNAL_TYPES, true) && Settings::is_entry_type($id)) {
                $types[$id] = $label;
            }
        };
        foreach ($post_types as $slug => $object) {
            /* translators: %s: post type name */
            $add('post_type:' . $slug, $object, sprintf(__('Post type: %s', 'sfxtheme'), ($object->label ?? '') ?: $slug));
        }
        foreach ($taxonomies as $slug => $object) {
            /* translators: %s: taxonomy name */
            $add('taxonomy:' . $slug, $object, sprintf(__('Taxonomy: %s', 'sfxtheme'), ($object->label ?? '') ?: $slug));
        }
        foreach (array_keys($reported) as $id) {
            if (!isset($types[$id]) && !in_array($id, self::INTERNAL_TYPES, true)) {
                $types[$id] = $id;
            }
        }

        return $types;
    }

    /** @return array<string,string> */
    private static function themes(): array
    {
        $themes = [];
        foreach (wp_get_themes() as $stylesheet => $theme) {
            $themes[(string) $stylesheet] = (string) $theme->get('Name');
        }

        return $themes;
    }
}
