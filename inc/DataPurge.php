<?php

declare(strict_types=1);

namespace SFX;

/**
 * Deletes everything this theme stored — settings, not content, with one
 * named exception: the Redirects module's tables (see TABLE_NAMES).
 *
 * WordPress never executes a theme's uninstall.php, so the only moment this
 * can run is while the theme is still active.
 *
 * The Danger Zone on the General Theme Options screen is therefore the ONLY
 * execution path. There is deliberately no uninstall.php: one existed, called
 * this class behind no gate but ABSPATH, and was deleted rather than kept as
 * future-proofing. Do not reintroduce it — a file WordPress never runs, that
 * would delete everything unconditionally if it ever did, is a liability.
 *
 * ─────────────────────────────────────────────────────────────────────────
 *  ADDING A FEATURE? ADD ITS OPTIONS TO OPTION_NAMES BELOW.
 *
 *  An option this list does not name survives the purge and stays in the
 *  database forever, because nothing else ever deletes it. The list is
 *  hand-written on purpose — see the note on prefixes below — so it can only
 *  stay correct if it is maintained.
 *
 *  tests/data-purge-test.php Case 2 fails when a module declares an
 *  `OPTION_NAME` constant this list does not carry. That catches the module
 *  pattern; an option written as a bare literal is invisible to it, so those
 *  still need adding by hand.
 * ─────────────────────────────────────────────────────────────────────────
 *
 * Why a list and not the `sfx_` prefix: the prefix is not evidence of
 * ownership. This site's own plugins use it too — sfx_animation_options
 * (SFX Animations), sfx_feedback_* (SFX Feedback), sfx_drilldown_style_css*
 * (SFX Drilldown Menu). Deleting by prefix would take their data with ours.
 *
 * Nor is absence from the current tree evidence that an option is foreign: a
 * module this theme REMOVED leaves rows behind that no longer appear anywhere
 * in the code, and reads exactly like a stranger's data. sfx_company_logo_options
 * and sfx_contact_infos_options are ours for that reason, and are on the list.
 * Establish ownership from history, not from a grep.
 *
 * A third case: sfx_mailcatch, sfx_custom_dashboard_svg_migration and
 * sfx_webp_conversion_offset have no owner in this repository's history or in
 * any plugin — the last one is not in ImageOptimizer's legacy key map either.
 * Unknown provenance is a reason to leave something alone, so they are
 * deliberately absent. sfx_webp_conversion_offset was briefly on the list
 * because it looks like the sfx_webp_* family: that is prefix reasoning, the
 * exact thing this file rejects, and it is how the entry got here.
 *
 * Membership of this list is the only ownership claim that holds.
 */
class DataPurge
{
    /** The updater's network-option records; deletion rule in run(). */
    private const UPDATER_NETWORK_OPTIONS = [
        UpdaterToken::OPTION,
        UpdaterStatus::FAILURE_OPTION,
        UpdaterStatus::REJECTION_OPTION,
    ];

    /**
     * Options this theme created before it prefixed them. Every other entry
     * in the purge must carry the `sfx_` prefix; these are the named
     * exceptions, and the test enforces that nothing else joins them.
     *
     * @var list<string>
     */
    public const LEGACY_OPTION_NAMES = [
        'github_theme_updater_debug',
        'webp_conversion_complete',
        'webp_conversion_log',
    ];

    /**
     * Every option this theme owns.
     *
     * `thumbnail_size_w` used to sit in here, in uninstall.php, beside a
     * comment explaining that WordPress core options were being excluded to
     * avoid side effects. It was not excluded. Deleting it would reset the
     * site's thumbnail width — a setting this theme did not create and has no
     * business removing. It is gone, and Case 1 keeps it gone.
     *
     * @var list<string>
     */
    private const OPTION_NAMES = [
        // General Theme Options
        'sfx_general_options',
        'sfx_general_theme_preview_image', // its files go too, see run()
        'sfx_general_theme_name',
        'sfx_general_theme_author',
        'sfx_general_theme_author_uri',

        // Custom Dashboard. The migration key never appears as a literal in
        // the code — Controller.php:455,481 builds it as
        // Settings::$option_name . '_icon_migration_version' — so it is the
        // concrete case the docblock warns about: a grep for the option name
        // finds nothing, and only reading the code proves it is ours.
        'sfx_custom_dashboard',
        'sfx_custom_dashboard_icon_migration_version',

        // Custom Scripts Manager
        'sfx_custom_scripts_manager_options',

        // WP Optimizer
        'sfx_wpoptimizer_options',
        'sfx_wpoptimizer_extra',
        'sfx_wpoptimizer_migrated_disable_version_numbers_off',

        // Text Snippets
        'sfx_text_snippets_options',
        'sfx_text_snippets_removed',

        // HTML Copy Paste
        'sfx_html_copy_paste_options',

        // Removed modules. The code is gone; the rows are not, and nothing
        // else will ever delete them. Ownership established from this repo's
        // history — CompanyLogo removed in 46d83d0, ContactInfos rebuilt onto
        // a CPT in 8ff1193 — not from a grep of the current tree, which shows
        // a removed module's option as if it were foreign.
        'sfx_company_logo_options',
        'sfx_contact_infos_options',

        // Social Media Accounts
        'sfx_social_media_accounts_options',
        'sfx_social_accounts_cache_gen',

        // GitHub Theme Updater
        'github_theme_updater_debug',
        'sfx_theme_version_stored',
        'sfx_github_updater_last_error',

        // Image Optimizer
        'sfx_webp_max_widths',
        'sfx_webp_max_heights',
        'sfx_webp_resize_mode',
        'sfx_webp_quality',
        'sfx_webp_batch_size',
        'sfx_webp_preserve_originals',
        'sfx_webp_disable_auto_conversion',
        'sfx_webp_min_size_kb',
        'sfx_webp_use_avif',
        'sfx_webp_excluded_images',
        'sfx_webp_conversion_log',
        'sfx_webp_migration_complete',
        'sfx_webp_conversion_complete',
        'webp_conversion_complete',
        'webp_conversion_log',

        // Smooth Scroll
        'sfx_smooth_scroll_options',

        // Media Credits
        'sfx_media_credits_options',

        // Security Headers
        'sfx_hsts_max_age',
        'sfx_hsts_include_subdomains',
        'sfx_hsts_preload',
        'sfx_csp',
        'sfx_csp_report_uri',
        'sfx_permissions_policy',
        'sfx_x_frame_options',
        'sfx_x_frame_options_allow_from_url',
        'sfx_disable_hsts_header',
        'sfx_disable_csp_header',
        'sfx_disable_x_content_type_options_header',
        'sfx_disable_x_frame_options_header',
        'sfx_restrict_sensitive_browser_features',
        'sfx_security_header_htaccess',

        // Password Protected
        'sfx_password_protected_options',

        // Redirects
        'sfx_redirects_options',
        'sfx_redirects_db_version',

        // Editor Prose
        'sfx_editor_prose_options',

        // Markdown
        'sfx_markdown_options',
        'sfx_markdown_llms_intro',

        // Contact Infos structured data. Literal: DataPurge does not load the module.
        'sfx_contact_infos_schema',
    ];

    /**
     * The SiteCheck module's options (inc/SiteCheck/Options.php, default
     * prefix). Literal here because this is a root service that must work with
     * the module disabled; tests/data-purge-test.php Case 8 compares the list
     * with the module's own names. option_names() returns them so the
     * ownership rule holds, but run() leaves them to SiteCheck\Purge::run(),
     * which deletes them in the spec's order inside the module's critical
     * section (and keeps the probes option while a probe could not be deleted).
     *
     * @var list<string>
     */
    public const SITE_CHECK_OPTION_NAMES = [
        'sfx_site_check_settings',
        'sfx_site_check_baseline',
        'sfx_site_check_manual',
        'sfx_site_check_items',
        'sfx_site_check_monitor',
        'sfx_site_check_lock',
        'sfx_site_check_probes',
        'sfx_site_check_mutex',
    ];

    /**
     * The Security Header module's block in the root .htaccess, removed here
     * by its marker name through the root HtaccessBlock service, so the purge
     * and General Theme Options need no SecurityHeader class (spec D20).
     * Literals for the same reason; keep them equal to ServerSync's.
     */
    public const SECURITY_HEADER_MARKER = 'SFX Security Headers';

    /** Its state: deleted only once no block of ours is left, so a pending removal stays known. */
    public const SECURITY_HEADER_STATE = 'sfx_security_header_server_state';

    /** Its "busy" note (the .htaccess lock was held), kept apart from the state. */
    public const SECURITY_HEADER_BUSY = 'sfx_security_header_busy';

    /** The module's retry event and General Theme Options' cleanup event. */
    public const SECURITY_HEADER_CRON = ['sfx_security_header_reconcile_daily', 'sfx_general_options_htaccess_cleanup'];

    /**
     * Per-user preferences: the page sizes of the Redirects lists. Kept on
     * multisite, see run().
     *
     * @var list<string>
     */
    public const USER_META_KEYS = [
        'sfx_redirects_per_page',
        'sfx_redirects_404_per_page',
    ];

    /**
     * Tables this theme created, without the site's table prefix.
     *
     * The Redirects module's rules and its 404 log. Unlike everything else
     * here these are not settings: the rules are editor work. The purge still
     * takes them, because nothing else ever would — WordPress knows nothing
     * about a theme's tables — and the Danger Zone says so before the phrase
     * is typed.
     *
     * @var list<string>
     */
    private const TABLE_NAMES = [
        'sfx_redirects',
        'sfx_redirects_404',
    ];

    /**
     * Attachment meta the Media Credits module wrote.
     *
     * NOT deleted by default. These are copyright notices and AI markings an
     * editor typed — content, and potentially content with legal weight. They
     * go only when the form asks for them explicitly, which is why run() takes
     * a flag rather than deciding for the caller.
     *
     * When they do go, all three go together: leaving the IPTC marker behind
     * would make a later reinstall skip the prefill for attachments whose
     * copyright had just been deleted.
     *
     * @var list<string>
     */
    private const META_KEYS = [
        '_sfx_media_copyright',
        '_sfx_media_ai',
        '_sfx_media_iptc_prefilled',
    ];

    /**
     * Contact Infos structured-data meta: the per-page JSON-LD field and the
     * contact marks (area, hours, organization, exclusion).
     *
     * Deleted on every purge, unlike META_KEYS: these are settings of this
     * feature, not copyright content. Existing contact meta and contact posts
     * stay.
     *
     * @var list<string>
     */
    public const SCHEMA_META_KEYS = [
        '_sfx_page_schema',
        '_sfx_contact_schema_area',
        '_sfx_contact_schema_hours',
        '_sfx_contact_schema_org',
        '_sfx_contact_schema_excluded',
    ];

    /**
     * Markdown for AI agents: the per-post "Leave out of llms.txt" flag.
     * Deleted on every purge, like SCHEMA_META_KEYS: a setting, not content.
     *
     * @var list<string>
     */
    public const MARKDOWN_META_KEYS = [
        '_sfx_markdown_llms_exclude',
    ];

    /**
     * What has to be typed to arm the Danger Zone button. Shown on the page,
     * so there is nothing to guess — the point is not secrecy, it is that
     * typing sixteen characters cannot happen by reflex the way clicking can.
     */
    public const CONFIRMATION_PHRASE = 'sfx-bricks-child';

    /**
     * @return list<string>
     */
    public static function option_names(): array
    {
        return array_merge(self::OPTION_NAMES, self::SITE_CHECK_OPTION_NAMES, [self::SECURITY_HEADER_STATE, self::SECURITY_HEADER_BUSY]);
    }

    /**
     * Removes the Security Header block from the root .htaccess (status-only
     * check, D22). Once no block is left, the state and both cron events go;
     * a failed or busy removal keeps them, so the removal is retried. Never
     * touches the file on multisite (D11).
     *
     * @return array{present: bool, ok: bool, reason: string, state_deleted?: bool} present: a block (or a damaged marker) was found
     */
    public static function remove_security_header_block(): array
    {
        // Under the theme's lock from the presence read to the state deletion, so a running
        // reconcile's record or pause is never deleted under it (risk pass gbhc8m3q).
        $r = HtaccessBlock::locked(static fn (): array => self::remove_security_header_block_locked());

        return isset($r['present']) ? $r : ['present' => true, 'ok' => false, 'reason' => 'busy'];
    }

    private static function remove_security_header_block_locked(): array
    {
        $path = HtaccessBlock::path();
        $present = HtaccessBlock::read($path, self::SECURITY_HEADER_MARKER)['markers'] !== 'none';
        if ($present && is_multisite()) {
            return ['present' => true, 'ok' => false, 'reason' => 'multisite'];
        }
        if ($present) {
            $state = (array) get_option(self::SECURITY_HEADER_STATE, []);
            $url = (string) ($state['url'] ?? '') ?: home_url('/');
            $r = HtaccessBlock::remove_checked($path, self::SECURITY_HEADER_MARKER, [$url, get_stylesheet_uri()], !empty($state['created_file']));
            if (!$r['ok'] || !empty($r['rolled_back'])) {
                return ['present' => true, 'ok' => false, 'reason' => $r['ok'] ? 'site_failed' : (string) $r['reason']];
            }
        }
        $deleted = delete_option(self::SECURITY_HEADER_STATE);
        $busy_deleted = delete_option(self::SECURITY_HEADER_BUSY);
        foreach (self::SECURITY_HEADER_CRON as $hook) {
            wp_clear_scheduled_hook($hook);
        }

        return ['present' => $present, 'ok' => true, 'reason' => '', 'state_deleted' => $deleted, 'busy_deleted' => $busy_deleted];
    }

    /**
     * @return list<string>
     */
    public static function table_names(): array
    {
        return self::TABLE_NAMES;
    }

    /**
     * @return list<string>
     */
    public static function meta_keys(): array
    {
        return self::META_KEYS;
    }

    /**
     * Does this input arm the purge?
     *
     * The browser also disables the button until the field matches, but that
     * is convenience: it is gone with JavaScript off and absent from a request
     * someone builds by hand. This check is the one that has to hold, so the
     * handler calls it before deleting anything.
     *
     * Surrounding whitespace is forgiven — a stray space is a typing accident,
     * not a change of intent. Case is not: the phrase is printed on the page.
     */
    public static function confirmed(string $input): bool
    {
        return trim($input) === self::CONFIRMATION_PHRASE;
    }

    /**
     * Whether this purge also removes the updater's network records: on
     * multisite only on the main site, by a user with manage_network_options.
     * The confirmation text asks the same question.
     */
    public static function deletes_network_updater_token(): bool
    {
        return is_multisite() && is_main_site() && current_user_can('manage_network_options');
    }

    /**
     * Delete everything the theme stored.
     *
     * Settings, not content: the Contact Infos, Social Media Accounts and
     * Custom Scripts posts an editor typed are left alone. They survive as
     * ordinary posts and can be read again if the theme comes back.
     */
    /**
     * Delete the theme's settings, and optionally the Media Credits meta.
     *
     * Also drops the Redirects tables — the one exception to "settings, not
     * content", see TABLE_NAMES.
     *
     * Scope note: this is a SINGLE SITE operation. Options, post meta and the
     * transient rows all belong to the current blog's tables, so on multisite
     * it clears this site and no other. That is the intended meaning, not an
     * oversight — a network-wide purge would need super-admin authorisation
     * and a site loop of its own. User meta is shared across a network, so
     * USER_META_KEYS are only deleted on a single-site install. The updater's
     * network records are the one network-wide exception, see run().
     *
     * @param bool $include_media_credits Also delete the attachment copyright
     *                                    and AI markings. Off by default:
     *                                    that is editor-authored content and
     *                                    needs its own confirmation.
     *
     * SiteCheck's part runs first (SiteCheck\Purge::run(): its cron hooks,
     * options and uploads probes). The class is called directly, not through
     * a hook: the probes must go even while that module is disabled and its
     * listeners are not loaded. When its critical section is busy, nothing at
     * all is deleted and `busy` says so — a retry then finds everything in place.
     *
     * @return array{options:int, meta_keys:int, transients:int, tables:int, tables_locked:bool, tables_failed:bool, probes_failed:list<string>, probes_unregistered:list<string>, site_check_refused:list<string>, site_check_hooks_failed:list<string>, htaccess_busy:bool, htaccess_failed:string, busy:bool}
     *         what was actually removed, so the screen can report the real
     *         outcome instead of assuming one. An irreversible operation that
     *         always claims success is worse than one that admits a partial
     *         result. `tables_locked` is true when the redirect tables were
     *         left (all or some) because another redirect change held the lock.
     *         `probes_failed` lists SiteCheck test files that could not be deleted;
     *         `probes_unregistered` files in its test folder no test run
     *         recorded (kept); `site_check_refused` SiteCheck options whose
     *         delete did not go through — a partial purge, to be run again;
     *         `site_check_hooks_failed` SiteCheck cron hooks that could not be unscheduled;
     *         `htaccess_busy` the Security Header block was not removed because
     *         another .htaccess change held the lock; `htaccess_failed` why it
     *         could not be removed ('' when removed or absent). Either keeps the
     *         module's state and cron events, so the removal is retried.
     */
    public static function run(bool $include_media_credits = false): array
    {
        $site_check = \SFX\SiteCheck\Purge::run();
        if ($site_check['busy']) {
            return [
                'options'       => 0,
                'meta_keys'     => 0,
                'transients'    => 0,
                'tables'        => 0,
                'tables_locked' => false,
                'tables_failed' => false,
                'probes_failed' => [],
                'probes_unregistered' => [],
                'site_check_refused'  => [],
                'site_check_hooks_failed' => [],
                'htaccess_busy'   => false,
                'htaccess_failed' => '',
                'busy'          => true,
            ];
        }

        // Before the options: the switch going first must not hide a block still in the file.
        $htaccess = self::remove_security_header_block();

        $options = $site_check['options'] + (!empty($htaccess['state_deleted']) ? 1 : 0) + (!empty($htaccess['busy_deleted']) ? 1 : 0);

        $preview_image = get_option(\SFX\ThemePreviewImage::OPTION, '');
        foreach (self::OPTION_NAMES as $option) {
            if (delete_option($option)) {
                $options++;
                if ($option === \SFX\ThemePreviewImage::OPTION) {
                    \SFX\ThemePreviewImage::delete_files($preview_image);
                }
            }
        }

        // The updater keeps these as network options. A subsite purge is a
        // local action and must not stop updates for every site, so on
        // multisite only the main site's super admin removes them. On a single
        // site the error row is already gone through OPTION_NAMES above.
        if (!is_multisite() || self::deletes_network_updater_token()) {
            foreach (self::UPDATER_NETWORK_OPTIONS as $option) {
                if (delete_site_option($option)) {
                    $options++;
                }
            }
        }

        if (!is_multisite()) {
            foreach (self::USER_META_KEYS as $user_meta_key) {
                delete_metadata('user', 0, $user_meta_key, '', true);
            }
        }

        $meta_keys = 0;

        if ($include_media_credits) {
            // delete_post_meta_by_key() is not scoped to attachments — it
            // removes the key from every post type. Harmless here because the
            // module only ever writes these three keys to attachments, but
            // worth knowing before the keys are reused elsewhere.
            foreach (self::META_KEYS as $meta_key) {
                if (delete_post_meta_by_key($meta_key)) {
                    $meta_keys++;
                }
            }
        }

        // Not counted in `meta_keys`: the screen reports that number as Media Credits meta.
        foreach (array_merge(self::SCHEMA_META_KEYS, self::MARKDOWN_META_KEYS) as $meta_key) {
            delete_post_meta_by_key($meta_key);
        }

        $tables = self::drop_tables();

        // Its callback would find no tables; unscheduled so the event does
        // not linger in the cron array after the theme's data is gone.
        wp_clear_scheduled_hook('sfx_redirects_cleanup');

        // The Security Header reconcile throttle: a single transient, not a prefix of keys.
        delete_transient('sfx_security_header_reconcile_throttle');

        return [
            'options'       => $options,
            'meta_keys'     => $meta_keys,
            'transients'    => self::delete_transients(),
            'tables'        => $tables['dropped'],
            'tables_locked' => $tables['locked'],
            'tables_failed' => $tables['failed'],
            'probes_failed' => $site_check['probes_failed'],
            'probes_unregistered' => $site_check['probes_unregistered'] ?? [],
            'site_check_refused'  => $site_check['refused'] ?? [],
            'site_check_hooks_failed' => $site_check['hooks_failed'] ?? [],
            'htaccess_busy'   => $htaccess['reason'] === 'busy',
            'htaccess_failed' => !$htaccess['ok'] && $htaccess['reason'] !== 'busy' ? $htaccess['reason'] : '',
            'busy'          => false,
        ];
    }

    /**
     * Drop the theme's tables under the Redirects module's write lock.
     *
     * The module serialises every write to its rules table through a MySQL
     * named lock; dropping the table under a save that is half-way through
     * would be one more writer it does not expect. The name is computed here
     * rather than asked of the module's Repository: the purge must work with
     * that module disabled or gone, so it depends on the formula, not the
     * class. Keep the two identical.
     *
     * A table counts only if it existed before and is gone after — DROP TABLE
     * IF EXISTS succeeds on a table that was never there, and a failed drop
     * must not be reported as done.
     *
     * A failed SHOW TABLES read is not "absent", and a failed or ineffective
     * DROP is not "done": both set `failed`, so the screen can say the tables
     * are still there instead of reporting a clean purge.
     *
     * @return array{dropped:int, locked:bool, failed:bool}
     */
    private static function drop_tables(): array
    {
        global $wpdb;

        $lock = 'sfx_redirects_' . md5(DB_NAME . $wpdb->prefix);

        if ((string) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 5)', $lock)) !== '1') {
            return ['dropped' => 0, 'locked' => true, 'failed' => false];
        }

        $dropped = 0;
        $failed  = false;

        try {
            foreach (self::TABLE_NAMES as $name) {
                $table = $wpdb->prefix . $name;

                $before = self::table_exists($table);
                if ($before === null) {
                    $failed = true;
                    continue;
                }
                if ($before === false) {
                    continue;
                }

                // wpdb reconnects silently after "server has gone away", and
                // the lock does not survive that. Checked before every drop,
                // not once, because each drop is its own point of no return.
                if ((string) $wpdb->get_var($wpdb->prepare('SELECT IS_USED_LOCK(%s) = CONNECTION_ID()', $lock)) !== '1') {
                    return ['dropped' => $dropped, 'locked' => true, 'failed' => $failed];
                }

                $result = $wpdb->query("DROP TABLE IF EXISTS `{$table}`");
                $after  = self::table_exists($table);

                if ($result !== false && $after === false) {
                    $dropped++;
                } else {
                    $failed = true;
                }
            }
        } finally {
            $wpdb->query($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock));
        }

        return ['dropped' => $dropped, 'locked' => false, 'failed' => $failed];
    }

    /**
     * `_` in a table prefix is a LIKE wildcard, hence esc_like().
     *
     * @return bool|null  null when the query itself failed — unknown, not absent
     */
    private static function table_exists(string $table): ?bool
    {
        global $wpdb;

        $wpdb->last_error = '';
        $found = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table)));

        if ($wpdb->last_error !== '') {
            return null;
        }

        return $found === $table;
    }

    /**
     * Transients the theme sets, by the prefixes it builds its keys from.
     *
     * NOT a blanket `sfx_` sweep, for the same reason the options are listed
     * rather than matched: plugins on this estate share the prefix. SFX
     * Feedback stores `sfx_feedback_shot_rl_<user>` (an abuse rate limit) and
     * `sfx_feedback_loops_form_<user>` (a half-filled form); a `sfx_%` sweep
     * would delete both. Every prefix here was traced to a set_transient()
     * call inside inc/.
     *
     * @var list<string>
     */
    private const TRANSIENT_PREFIXES = [
        'sfx_dashboard_sys_',
        'sfx_dashboard_stat_',
        'sfx_form_submissions_',
        'sfx_contact_info_',
        'sfx_social_account',
        'sfx_custom_scripts_',
        'sfx_wp_optimizer_',
        'sfx_brand_css_',
        'sfx_css_vars_',
        'sfx_redirects_form_',
        'sfx_redirects_notices_',
        'sfx_page_schema_error_',
        'sfx_contact_hours_errors_',
    ];

    /**
     * Delete the theme's transients.
     *
     * Direct SQL because WordPress offers no delete-by-prefix API. Two
     * consequences worth knowing rather than discovering:
     *
     * - `_` is a single-character wildcard in SQL LIKE, so every prefix goes
     *   through esc_like() or `sfx_contact_info_` would also match
     *   `sfx-contact-infoX`.
     * - With a persistent object cache (Redis, Memcached) WordPress reads
     *   transients from the cache, not from these rows, so a value can outlive
     *   this delete. They are caches with an expiry, so they go on their own;
     *   the options and post meta that matter use the proper APIs.
     */
    private static function delete_transients(): int
    {
        global $wpdb;

        $deleted = 0;

        foreach (self::TRANSIENT_PREFIXES as $prefix) {
            $like = $wpdb->esc_like($prefix) . '%';

            $result = $wpdb->query(
                $wpdb->prepare(
                    "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
                    '_transient_' . $like,
                    '_transient_timeout_' . $like
                )
            );

            if (is_int($result)) {
                $deleted += $result;
            }
        }

        // The DELETE went round get_option(), so WordPress' own copy of the
        // autoloaded set is now stale and would keep serving rows that no
        // longer exist. Dropping that one cache entry is enough; flushing the
        // whole object cache would evict every other plugin's data to fix a
        // problem of ours.
        if (function_exists('wp_cache_delete')) {
            wp_cache_delete('alloptions', 'options');
        }

        return $deleted;
    }
}
