<?php

declare(strict_types=1);

namespace SFX\SecurityHeader;

use SFX\HtaccessBlock;


class Controller
{
    public const CRON = 'sfx_security_header_reconcile_daily';
    public const THROTTLE = 'sfx_security_header_reconcile_throttle';
    public const CHECK_ACTION = 'sfx_security_header_check';
    public const RETRY_ACTION = 'sfx_security_header_retry';

    private static bool $shutdown_queued = false;


    /**
     * Initialize the controller by registering all hooks
     */
    public function __construct()
    {
        Settings::register();
        AdminPage::register();
        AssetManager::register();
        
        // Method 1: For WordPress-generated pages and redirects
        add_filter('wp_headers', [self::class, 'filter_wp_headers']);
        
        // Method 2: Early header sending - fires as soon as WordPress determines the request
        add_action('send_headers', [self::class, 'send_security_headers'], 1);
        
        // Method 3: Fallback for frontend pages (template_redirect)
        add_action('template_redirect', [self::class, 'send_security_headers'], 1);

        // Origin proof for the theme's own checks of the server block (D18)
        add_action('send_headers', [Origin::class, 'echo_header'], 1);

        // The server block follows the settings (AC-5, AC-6)
        add_action('updated_option', [self::class, 'note_option'], 10, 3);
        add_action('added_option', [self::class, 'note_option'], 10, 1);
        add_action('admin_init', [self::class, 'reconcile_in_admin']);
        add_action(self::CRON, [self::class, 'reconcile_by_cron']);
        add_action('switch_theme', [self::class, 'remove_on_theme_switch']);
        add_action('admin_notices', [self::class, 'outdated_notice']);
        add_action('admin_post_' . self::CHECK_ACTION, [self::class, 'handle_check']);
        add_action('admin_post_' . self::RETRY_ACTION, [self::class, 'handle_retry']);
    }

    /** A module option changed: reconcile once, at the end of this request. */
    public static function note_option($option, $old = null, $new = null): void
    {
        if (self::$shutdown_queued || !in_array($option, array_merge(Settings::OPTIONS, [ServerSync::SWITCH, 'sfx_general_options']), true)) {
            return;
        }
        // General Theme Options holds every module's switch: only this module's switch counts,
        // so saving another module never ends a pause (AC-15).
        if ($option === 'sfx_general_options' && is_array($old) && is_array($new)
            && !empty($old['enable_security_header']) === !empty($new['enable_security_header'])) {
            return;
        }
        self::$shutdown_queued = true;
        add_action('shutdown', [self::class, 'reconcile_at_shutdown']);
    }

    public static function reconcile_at_shutdown(): void
    {
        if (self::may_write()) {
            ServerSync::reconcile('settings');
            self::sync_cron();
        }
    }

    /** Drift and retry: at most every 5 minutes, for administrators. */
    public static function reconcile_in_admin(): void
    {
        if (!current_user_can('manage_options') || get_transient(self::THROTTLE) !== false) {
            return;
        }
        set_transient(self::THROTTLE, 1, 5 * MINUTE_IN_SECONDS);
        ServerSync::reconcile('admin');
        self::sync_cron();
    }

    public static function reconcile_by_cron(): void
    {
        ServerSync::reconcile('cron');
        self::sync_cron();
    }

    /** One attempt: after the switch the theme's code no longer runs here. */
    public static function remove_on_theme_switch(): void
    {
        ServerSync::remove('theme_switch');
        wp_clear_scheduled_hook(self::CRON);
    }

    /** Daily retry while the switch is on or a block of ours is in the file. */
    public static function sync_cron(): void
    {
        $wanted = !is_multisite()
            && (!empty(get_option(ServerSync::SWITCH, false)) || HtaccessBlock::read(ServerSync::path(), ServerSync::MARKER)['markers'] !== 'none');
        $next = wp_next_scheduled(self::CRON);
        if ($wanted && $next === false) {
            wp_schedule_event(time() + DAY_IN_SECONDS, 'daily', self::CRON);
        } elseif (!$wanted && $next !== false) {
            wp_clear_scheduled_hook(self::CRON);
        }
    }

    public static function outdated_notice(): void
    {
        if (!current_user_can('manage_options') || !\SFX\AccessControl::can_access_theme_settings()) {
            return;
        }
        $why = ServerSync::outdated();
        if ($why === null) {
            return;
        }
        if (ServerSync::paused()) {
            echo '<div class="notice notice-error"><p>' . esc_html(sprintf(
                /* translators: %s: why the server block could not be updated */
                __('Server headers outdated: pages from the page cache and files still send the previous security headers — %s', 'sfxtheme'),
                StatusPanel::reason($why)
            )) . '</p>';
            StatusPanel::retry_button();
            echo '<p><a href="' . esc_url(admin_url('admin.php?page=' . AdminPage::$menu_slug)) . '">' . esc_html__('Open Security Header', 'sfxtheme') . '</a></p></div>';

            return;
        }
        printf(
            '<div class="notice notice-warning"><p>%s <a href="%s">%s</a></p></div>',
            esc_html(sprintf(
                /* translators: %s: why the server block could not be updated */
                __('Server headers outdated: pages from the page cache and files still send the previous security headers — %s', 'sfxtheme'),
                StatusPanel::reason($why)
            )),
            esc_url(admin_url('admin.php?page=' . AdminPage::$menu_slug)),
            esc_html__('Open Security Header', 'sfxtheme')
        );
    }

    /** Check now: reconcile and measure under one lock hold, then back to the page. */
    public static function handle_check(): void
    {
        self::admin_action(self::CHECK_ACTION, static fn () => ServerSync::reconcile_and_check());
    }

    /** Try again after a rollback (AC-15): the one automatic-free attempt besides a settings change. */
    public static function handle_retry(): void
    {
        self::admin_action(self::RETRY_ACTION, static fn () => ServerSync::reconcile('retry'));
    }

    private static function admin_action(string $action, callable $run): void
    {
        if (!current_user_can('manage_options') || !\SFX\AccessControl::can_access_theme_settings()) {
            wp_die(esc_html__('You are not allowed to do this.', 'sfxtheme'), '', ['response' => 403]);
        }
        check_admin_referer($action);
        $run();
        self::sync_cron();
        wp_safe_redirect(admin_url('admin.php?page=' . AdminPage::$menu_slug));
        exit;
    }

    /** Never in a frontend request (AC-4). */
    private static function may_write(): bool
    {
        return (is_admin() && current_user_can('manage_options')) || wp_doing_cron() || (defined('WP_CLI') && WP_CLI);
    }

    /**
     * Send security headers directly via header() function.
     * Uses multiple hooks to ensure headers are sent regardless of caching or request type.
     */
    public static function send_security_headers(): void
    {
        // Don't send headers if already sent by PHP
        if (headers_sent()) {
            return;
        }
        
        // Prevent duplicate header sending
        static $headers_sent = false;
        if ($headers_sent) {
            return;
        }
        $headers_sent = true;
        
        $headers = self::build_headers_array();
        
        foreach ($headers as $name => $value) {
            if (!empty($value)) {
                header($name . ': ' . $value, true);
            }
        }
    }

    /**
     * The visitor's headers (HeaderSet, shared with the server block), minus
     * the CSP for a user working in the Bricks builder.
     */
    private static function build_headers_array(): array
    {
        $headers = HeaderSet::visitor();
        if (self::is_bricks_builder()) {
            unset($headers['Content-Security-Policy'], $headers['Content-Security-Policy-Report-Only']);
        }

        return $headers;
    }

    /**
     * Filter for wp_headers (backward compatibility)
     */
    public static function filter_wp_headers(array $headers): array
    {
        return array_merge($headers, self::build_headers_array());
    }

    /** The builder param alone is a URL anyone can type; only a user allowed to use the builder skips the CSP. */
    private static function is_bricks_builder(): bool
    {
        return function_exists('bricks_is_builder') && bricks_is_builder()
            && class_exists('\\Bricks\\Capabilities') && \Bricks\Capabilities::current_user_can_use_builder();
    }

    public static function get_feature_config(): array
    {
        return [
            'class' => self::class,
            'menu_slug' => AdminPage::$menu_slug,
            'page_title' => AdminPage::$page_title,
            'description' => AdminPage::$description,
            'activation_option_name' => 'sfx_general_options',
            'activation_option_key' => 'enable_security_header',
            'option_value' => true,
            'hook' => null,
            'error' => 'Missing SecurityHeaderController class in theme',
        ];
    }
}
