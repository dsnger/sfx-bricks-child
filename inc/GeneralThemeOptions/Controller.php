<?php

declare(strict_types=1);

namespace SFX\GeneralThemeOptions;


class Controller
{

  public const OPTION_NAME = 'sfx_general_options';

  /** Daily retry of the Security Header block's removal while that module is disabled. */
  public const HTACCESS_CLEANUP = 'sfx_general_options_htaccess_cleanup';

  /** This request's failed removal, for the notice. */
  private static ?array $htaccess_left = null;

  /**
   * Cache for style modules directory path.
   */
  private string $modules_dir;
  private string $modules_uri;

  public function __construct()
  {
    self::maybe_set_default_options();

    // Initialize paths
    $this->modules_dir = get_stylesheet_directory() . '/assets/css/frontend/modules/';
    $this->modules_uri = get_stylesheet_directory_uri() . '/assets/css/frontend/modules/';

    // Initialize components
    AdminPage::register();
    Settings::register();
    \SFX\ThemePreviewImage::register();
    \SFX\ThemeName::register();
    \SFX\ThemeAuthor::register();

    // Register hooks through consolidated system
    add_action('sfx_init_settings', [$this, 'handle_options']);

    // Enqueue optional style modules
    add_action('wp_enqueue_scripts', [$this, 'enqueue_optional_styles'], 20);

    // The Security Header module does not load while disabled; its .htaccess block is removed from here.
    add_action(self::HTACCESS_CLEANUP, [self::class, 'cleanup_htaccess_by_cron']);
    add_action('admin_notices', [self::class, 'htaccess_notice']);
  }


  public function handle_options(): void
  {
    if ($this->is_option_enabled('disable_bricks_css')) {
      $this->disable_bricks_css();
    }

    if ($this->is_option_enabled('disable_bricks_js')) {
      $this->disable_bricks_js();
    }

    $this->handle_image_optimizer();
    $this->handle_security_header();
    $this->handle_smooth_scroll();

  }


  public function handle_image_optimizer(): void {

    if (!$this->is_option_enabled('enable_image_optimizer')) {
      \SFX\ImageOptimizer\Settings::delete_all_options();
    }

  }

  public function handle_security_header(): void {

    if (!$this->is_option_enabled('enable_security_header')) {
      \SFX\SecurityHeader\Settings::delete_all_options();
      if (is_admin() && current_user_can('manage_options')) {
        self::remove_htaccess_block();
      }
    }

  }

  /**
   * Removes the disabled module's .htaccess block while one is in the file
   * (read from the file, not from an option); a failure schedules the daily
   * retry and is shown in this request's notice.
   */
  private static function remove_htaccess_block(): void
  {
    $marker = \SFX\DataPurge::SECURITY_HEADER_MARKER;
    if (\SFX\HtaccessBlock::read(\SFX\HtaccessBlock::path(), $marker)['markers'] === 'none') {
      return;
    }
    $r = \SFX\DataPurge::remove_security_header_block();
    if ($r['ok']) {
      return;
    }
    self::$htaccess_left = $r;
    if (!is_multisite() && wp_next_scheduled(self::HTACCESS_CLEANUP) === false) {
      wp_schedule_event(time() + DAY_IN_SECONDS, 'daily', self::HTACCESS_CLEANUP);
    }
  }

  /**
   * The cron path: intent is read from the options rows inside the lock, so
   * a module enabled again with its switch on keeps its block.
   */
  public static function cleanup_htaccess_by_cron(): void
  {
    \SFX\HtaccessBlock::locked(static function (): void {
      try {
        $general = \SFX\HtaccessBlock::fresh_option(self::OPTION_NAME);
        $switch = \SFX\HtaccessBlock::fresh_option('sfx_security_header_htaccess');
      } catch (\RuntimeException $e) {
        return; // unknown intent: remove nothing, keep the event
      }
      if (is_array($general) && !empty($general['enable_security_header']) && !empty($switch)) {
        wp_clear_scheduled_hook(self::HTACCESS_CLEANUP);

        return;
      }
      $r = \SFX\DataPurge::remove_security_header_block();
      if (!$r['present']) {
        wp_clear_scheduled_hook(self::HTACCESS_CLEANUP);
      }
    });
  }

  /** Why the block could not be removed, as plain text. */
  public static function htaccess_reason(string $code): string
  {
    $texts = [
      'busy'            => __('the .htaccess was being changed at that moment', 'sfxtheme'),
      'not_writable'    => __('the .htaccess is not writable', 'sfxtheme'),
      'not_readable'    => __('the .htaccess cannot be read', 'sfxtheme'),
      'multisite'       => __('on multisite the theme does not change server files', 'sfxtheme'),
      'markers_damaged' => __('its marker lines are damaged', 'sfxtheme'),
      'site_failed'     => __('the site stopped answering without them, so they were put back', 'sfxtheme'),
      'rollback_failed' => __('the site stopped answering without them, and putting them back failed: check the .htaccess now', 'sfxtheme'),
      'restore_failed'  => __('writing the file failed and writing its previous content back failed too: restore it from a backup now', 'sfxtheme'),
      'short_write'     => __('writing the file failed; its previous content was written back', 'sfxtheme'),
    ];

    return $texts[$code] ?? $code;
  }

  /** The lines to delete by hand, or the damaged marker lines' numbers. */
  public static function htaccess_lines(): string
  {
    $marker = \SFX\DataPurge::SECURITY_HEADER_MARKER;
    $path = \SFX\HtaccessBlock::path();
    $read = \SFX\HtaccessBlock::read($path, $marker);
    if ($read['markers'] === 'unreadable') {
      return sprintf(
        /* translators: %s: path */
        __('%s cannot be read: open it on the server and delete the lines from "# BEGIN SFX Security Headers" to "# END SFX Security Headers".', 'sfxtheme'),
        $path
      );
    }
    if ($read['block'] === null) {
      return sprintf(
        /* translators: 1: path, 2: line numbers */
        __('In %1$s, lines %2$s: delete the lines "# BEGIN SFX Security Headers", "# END SFX Security Headers" and those between them.', 'sfxtheme'),
        $path,
        implode(', ', $read['damaged_lines'])
      );
    }

    return $path . "\n" . implode("\n", array_merge(['# BEGIN ' . $marker], $read['block'], ['# END ' . $marker]));
  }

  public static function htaccess_notice(): void
  {
    if (self::$htaccess_left === null || !current_user_can('manage_options') || !\SFX\AccessControl::can_access_theme_settings()) {
      return;
    }
    printf(
      '<div class="notice notice-error"><p>%s</p><pre>%s</pre></div>',
      esc_html(sprintf(
        /* translators: %s: reason */
        __('Security Header is disabled, but its lines in the .htaccess could not be removed: %s. Delete these lines by hand:', 'sfxtheme'),
        self::htaccess_reason((string) self::$htaccess_left['reason'])
      )),
      esc_html(self::htaccess_lines())
    );
  }

  public function handle_smooth_scroll(): void {

    if (!$this->is_option_enabled('enable_smooth_scroll')) {
      \SFX\SmoothScroll\Settings::delete_all_options();
    }

  }

  public function handle_wp_optimizer(): void {

    if (!$this->is_option_enabled('enable_wp_optimizer')) {
      \SFX\WPOptimizer\Settings::delete_all_options();
    }

  }


  private function disable_bricks_js(): void
  {
    add_action('wp_enqueue_scripts', function () {
      // Check if in Bricks Builder context
      if (function_exists('bricks_is_builder') && bricks_is_builder()) {
        return;
      }
      // Use WordPress option
      $options = get_option(self::OPTION_NAME, []);
      $disable_bricks_js = !empty($options['disable_bricks_js']);
      if ($disable_bricks_js) {
        wp_dequeue_script('bricks-scripts');
        wp_deregister_script('bricks-scripts');
      }
    }, 100);
  }


  private function disable_bricks_css(): void
  {
    add_action('wp_enqueue_scripts', [self::class, 'remove_bricks_styles'], 100);
  }

  /**
   * Remove Bricks' default frontend styles. `bricks-frontend` is re-registered
   * as an empty handle afterwards: the child theme's own stylesheets depend on
   * it (bricks-child → sfx-frontend → style modules), and WordPress drops any
   * handle whose dependency is missing.
   */
  public static function remove_bricks_styles(): void
  {
    // Use WordPress option
    $options = get_option(self::OPTION_NAME, []);
    $disable_bricks_css = !empty($options['disable_bricks_css']);
    if ($disable_bricks_css && !(function_exists('bricks_is_builder') && bricks_is_builder())) {
      $style_handles = [
        'bricks-frontend',
        // 'bricks-builder',
        'bricks-default-content',
        'bricks-element-posts',
        'bricks-isotope',
        'bricks-element-post-author',
        'bricks-element-post-comments',
        'bricks-element-post-navigation',
        'bricks-element-post-sharing',
        'bricks-element-post-taxonomy',
        'bricks-element-related-posts',
        'bricks-404',
        'wp-block-library',
        'classic-theme-styles',
        'global-styles',
        'bricks-admin',
      ];
      foreach ($style_handles as $handle) {
        wp_dequeue_style($handle);
        wp_deregister_style($handle);
      }
      wp_register_style('bricks-frontend', false);
    }
  }


  /**
   * Enqueue optional style modules based on settings.
   */
  public function enqueue_optional_styles(): void
  {
    // Skip in Bricks Builder
    if (function_exists('bricks_is_builder_main') && bricks_is_builder_main()) {
      return;
    }

    // Get options once (WordPress caches this)
    $options = get_option(self::OPTION_NAME, []);

    // Get style module definitions
    $style_fields = Settings::get_style_fields();

    foreach ($style_fields as $field) {
      $option_key = $field['id'];
      $file = $field['file'];
      $default = $field['default'] ?? 1;

      // Check if enabled (default is enabled)
      $is_enabled = isset($options[$option_key]) ? (bool) $options[$option_key] : (bool) $default;

      if ($is_enabled) {
        $file_path = $this->modules_dir . $file;
        
        // Only enqueue if file exists
        if (file_exists($file_path)) {
          $handle = 'sfx-style-' . str_replace('.css', '', $file);
          
          wp_enqueue_style(
            $handle,
            $this->modules_uri . $file,
            ['sfx-frontend'],
            filemtime($file_path)
          );
        }
      }
    }
  }


  private function is_option_enabled(string $option_key): bool
  {
    $options = get_option(self::OPTION_NAME, []);
    return !empty($options[$option_key]);
  }

  
  public static function get_feature_config(): array
  {
    return [
      'class' => self::class,
      'menu_slug' => AdminPage::$menu_slug,
      'page_title' => AdminPage::$page_title,
      'description' => AdminPage::$description,
      'error' => 'Missing GeneralThemeOptionsController class in theme',
      'hook'  => null,
    ];
  }

  public static function maybe_set_default_options(): void {
    if (false === get_option(self::OPTION_NAME, false)) {
        $defaults = [];
        foreach (Settings::get_all_fields() as $field) {
            $defaults[$field['id']] = $field['default'];
        }
        add_option(self::OPTION_NAME, $defaults);
    }
  }

}
