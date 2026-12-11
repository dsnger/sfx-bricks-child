<?php

declare(strict_types=1);

namespace SFX;

use Parsedown;

if (!defined('ABSPATH')) {
  exit;
}

class GitHubThemeUpdater
{
  private string $theme_slug;
  private string $theme_version;
  private string $theme_name;
  private string $github_url = 'https://github.com/dsnger/sfx-bricks-child'; // Replace with your GitHub repo URL
  private ?object $github_response = null;
  private ?string $github_username = null;
  private ?string $github_repo = null;
  private ?string $response_revision = null; // token revision $github_response was fetched with
  private bool $debug = false;

  public function __construct()
  {
    // Enable debug mode if debug_updater=1 parameter is present and the user is an administrator
    if (isset($_GET['debug_updater']) && $_GET['debug_updater'] === '1' && current_user_can('manage_options')) {
      $this->debug = true;
    }

    // Extract username and repo from GitHub URL
    $path = parse_url($this->github_url, PHP_URL_PATH);
    [$this->github_username, $this->github_repo] = array_slice(explode('/', trim($path, '/')), 0, 2);

    $theme = wp_get_theme(get_stylesheet());
    $this->theme_slug = get_stylesheet();

    // Enhanced version detection with fallbacks
    $this->theme_version = $this->get_reliable_theme_version($theme);
    $this->theme_name = $theme->get('Name');

    // Enhanced debugging for version detection
    $this->debug_log('=== THEME VERSION DEBUGGING ===');
    $this->debug_log('Theme slug: ' . $this->theme_slug);
    $this->debug_log('Final theme version: ' . $this->theme_version);
    $this->debug_log('=== END VERSION DEBUGGING ===');

    $this->debug_log('Initialized for ' . $this->theme_name . ' (v' . $this->theme_version . ')');
    $this->debug_log('GitHub URL: ' . $this->github_url);
    $this->debug_log('GitHub User/Repo: ' . $this->github_username . '/' . $this->github_repo);
  }

  /**
   * Get reliable theme version with multiple fallback methods
   */
  private function get_reliable_theme_version(\WP_Theme $theme): string
  {
    $version_sources = [];

    // Method 1: WordPress theme object (cached)
    $wp_version = $theme->get('Version');
    $version_sources['wp_theme_object'] = $wp_version;
    $this->debug_log('Method 1 - WP Theme Object: ' . $wp_version);

    // Method 2: Direct style.css file reading (uncached)
    $style_css_path = get_stylesheet_directory() . '/style.css';
    if (file_exists($style_css_path)) {
      $style_contents = file_get_contents($style_css_path);
      if (preg_match('/Version:\s*(.+)/i', $style_contents, $matches)) {
        $file_version = trim($matches[1]);
        $version_sources['style_css_file'] = $file_version;
        $this->debug_log('Method 2 - Direct style.css: ' . $file_version);
      }
    }

    // Method 3: Fresh theme object (bypass potential caching)
    $fresh_theme = wp_get_theme(get_stylesheet());
    if (method_exists($fresh_theme, 'cache_delete')) {
      $fresh_theme->cache_delete();
    }
    $fresh_version = $fresh_theme->get('Version');
    $version_sources['fresh_wp_theme'] = $fresh_version;
    $this->debug_log('Method 3 - Fresh WP Theme: ' . $fresh_version);

    // Analyze version consistency
    $unique_versions = array_unique(array_values($version_sources));

    if (count($unique_versions) === 1) {
      $this->debug_log('✓ All version sources agree: ' . $unique_versions[0]);
      return $unique_versions[0];
    } else {
      $this->debug_log('⚠ Version mismatch detected across sources:');
      foreach ($version_sources as $source => $version) {
        $this->debug_log("  - {$source}: {$version}");
      }

      // Prioritize direct file reading over cached WordPress data
      if (isset($version_sources['style_css_file'])) {
        $this->debug_log('→ Using style.css file version as most reliable: ' . $version_sources['style_css_file']);
        return $version_sources['style_css_file'];
      }

      // Fallback to WordPress theme object
      $this->debug_log('→ Falling back to WordPress theme object: ' . $wp_version);
      return $wp_version;
    }
  }

  /**
   * Enhanced debug logging with multiple output methods
   */
  private function debug_log(string $message): void
  {
    if (!$this->debug) {
      return;
    }

    $formatted_message = 'Theme Updater: ' . $message;

    // Try multiple logging methods
    error_log($formatted_message);

    // Also store in option for easier viewing
    $debug_log = get_option('github_theme_updater_debug', []);
    $debug_log[] = [
      'time' => current_time('mysql'),
      'message' => $message
    ];

    // Keep only last 50 entries
    $debug_log = array_slice($debug_log, -50);
    update_option('github_theme_updater_debug', $debug_log);

    // For admin users, also try console log
    if (is_admin() && current_user_can('manage_options')) {
      add_action('admin_footer', function () use ($formatted_message) {
        echo "<script>console.log('" . esc_js($formatted_message) . "');</script>";
      });
    }
  }

  /**
   * Get debug logs for display
   */
  public function get_debug_logs(): array
  {
    return get_option('github_theme_updater_debug', []);
  }

  /**
   * Clear debug logs
   */
  public function clear_debug_logs(): void
  {
    delete_option('github_theme_updater_debug');
    $this->debug_log('Debug logs cleared');
  }

  /**
   * The latest release, validated, or null. The token is read when the request is built
   * (no copy is kept). A result that arrives after the token changed is discarded unrecorded.
   */
  public function fetch_release(): ?object
  {
    $revision = UpdaterToken::revision();
    if ($this->github_response !== null && $this->response_revision === $revision && $this->revision_still($revision)) {
      return $this->github_response;
    }
    $this->github_response = null;

    $token = UpdaterToken::get();
    $request_uri = sprintf('https://api.github.com/repos/%s/%s/releases/latest', $this->github_username, $this->github_repo);
    $args = [
      'headers' => [
        'User-Agent' => 'WordPress/' . get_bloginfo('version'),
        'Accept' => 'application/vnd.github+json',
        'X-GitHub-Api-Version' => '2022-11-28',
      ],
      'timeout' => 30,
      'redirection' => 0, // a 3xx is a failure; never follow it with the token
    ];
    if ($token !== '') {
      $args['headers']['Authorization'] = 'Bearer ' . $token;
    }

    $this->debug_log('Requesting: ' . $request_uri);
    $response = wp_remote_get($request_uri, $args);

    if (!$this->revision_still($revision)) {
      $this->debug_log('Token changed during the check - result discarded');
      return null;
    }
    if (is_wp_error($response)) {
      return $this->release_failure('transport', 0, $revision);
    }

    $code = (int) wp_remote_retrieve_response_code($response);
    $this->debug_log('Response code: ' . $code);
    if ($code !== 200) {
      $headers = wp_remote_retrieve_headers($response);
      $headers = is_object($headers) && method_exists($headers, 'getAll') ? $headers->getAll() : (array) $headers;
      // A repeated header arrives as an array; classify() compares strings.
      $headers = array_map(static fn($value) => is_array($value) ? implode(', ', $value) : (string) $value, $headers);
      return $this->release_failure(UpdaterStatus::classify($code, $headers, wp_remote_retrieve_body($response)), $code, $revision);
    }

    $release = $this->validate_release(wp_remote_retrieve_body($response));
    if ($release === null) {
      return $this->release_failure('invalid_response', $code, $revision);
    }

    UpdaterStatus::clear();
    $this->debug_log('GitHub response received. Tag: ' . $release->tag_name);
    $this->response_revision = $revision;
    return $this->github_response = $release;
  }

  /**
   * Whether the database still holds $revision. On a mismatch the cached token is dropped, so a
   * cache left stale by a concurrent save cannot discard every later check; a failed read changes nothing.
   */
  private function revision_still(string $revision): bool
  {
    $fresh = UpdaterToken::revision_fresh();
    if ($fresh !== null && $fresh !== $revision) {
      UpdaterToken::forget_cached();
    }
    return $fresh === $revision;
  }

  /** Records and logs code + category only; the body and any transport message are dropped here. */
  private function release_failure(string $category, int $code, string $revision): ?object
  {
    UpdaterStatus::record($category, $code, $revision);
    UpdaterStatus::log($category, $code);
    $this->debug_log('GitHub check failed: HTTP ' . $code . ', ' . $category);
    return null;
  }

  /** A JSON object with a version tag and a usable package; display fields default to ''. */
  private function validate_release(string $body): ?object
  {
    $release = json_decode($body);
    if (!is_object($release) || !is_string($release->tag_name ?? null)
      || preg_match('/^v?\d+(\.\d+)*(-[0-9A-Za-z.-]+)?$/D', $release->tag_name) !== 1) {
      return null;
    }
    $release->published_at = is_string($release->published_at ?? null) ? $release->published_at : '';
    $release->body = is_string($release->body ?? null) ? $release->body : '';
    return $this->package_for($release) !== '' ? $release : null;
  }

  /** First .zip asset whose name, url and browser_download_url are all strings. */
  private function zip_asset(object $release): ?object
  {
    foreach (is_array($release->assets ?? null) ? $release->assets : [] as $asset) {
      if (is_object($asset) && is_string($asset->name ?? null) && is_string($asset->url ?? null)
        && is_string($asset->browser_download_url ?? null) && str_ends_with(strtolower($asset->name), '.zip')) {
        return $asset;
      }
    }
    return null;
  }

  /**
   * Package URL for a release, '' when none is usable: with a token the asset's API url
   * (downloaded by download_package), without one its public download URL, else the zipball.
   */
  public function package_for(object $release): string
  {
    $asset = $this->zip_asset($release);
    if ($asset !== null) {
      return UpdaterToken::get() !== '' ? $asset->url : $asset->browser_download_url;
    }
    return is_string($release->zipball_url ?? null) ? $release->zipball_url : '';
  }

  public function initialize(): void
  {
    $this->debug_log('Initializing hooks');

    add_filter('pre_set_site_transient_update_themes', [$this, 'modify_transient'], 10, 1);
    add_filter('themes_api', [$this, 'theme_popup'], 10, 3);
    add_filter('upgrader_pre_download', [$this, 'download_package'], 10, 4);
    // The token form's result is shown once; WordPress drops it from the address bar.
    add_filter('removable_query_args', static fn($args) => array_merge((array) $args, ['sfx_token_result']));

    // Add admin menu for debugging
    add_action('admin_menu', [$this, 'add_debug_menu']);

    // Add admin notice for updates
    add_action('admin_notices', [$this, 'update_admin_notice']);
    add_action('admin_notices', [$this, 'rejection_notice']);
    add_action('network_admin_notices', [$this, 'rejection_notice']);

    // Token save/delete: before any output and before the page's connection test. On a network only the main site's page holds the form.
    if (!is_multisite() || is_main_site()) {
      add_action('admin_init', [UpdaterToken::class, 'handle_post']);
    }

    // Clear update transient when theme is updated
    add_action('upgrader_process_complete', [$this, 'clear_update_transient'], 10, 2);
    add_action('switch_theme', [$this, 'clear_update_transient']);

    // Check for version changes
    add_action('admin_init', [$this, 'check_version_change']);
  }

  /**
   * Clear update transient when theme is updated or switched
   */
  public function clear_update_transient($upgrader = null, $hook_extra = null): void
  {
    // Check if our theme was updated
    if ($upgrader && isset($hook_extra['themes']) && is_array($hook_extra['themes'])) {
      foreach ($hook_extra['themes'] as $theme) {
        if ($theme === $this->theme_slug) {
          $this->debug_log('Theme updated - clearing update transient');
          delete_site_transient('update_themes');
          return;
        }
      }
    }
    
    // Also clear on theme switch
    if (!$upgrader) {
      $this->debug_log('Theme switched - clearing update transient');
      delete_site_transient('update_themes');
    }
  }

  /**
   * Check if theme version has changed and clear transient if needed
   */
  public function check_version_change(): void
  {
    $stored_version = get_option('sfx_theme_version_stored', '');
    $current_version = $this->theme_version;
    
    if ($stored_version !== $current_version) {
      // Entries from before this version may hold raw GitHub response bodies.
      delete_option('github_theme_updater_debug');
      // The pre-UpdaterStatus record held a raw response body. On multisite the blog option is never
      // the current record (that lives in sitemeta); on a single site keep a current-format record.
      $legacy = get_option(UpdaterStatus::FAILURE_OPTION, false);
      if ($legacy !== false && (is_multisite() || !is_array($legacy) || !isset($legacy['category']))) {
        delete_option(UpdaterStatus::FAILURE_OPTION);
      }
      $this->debug_log('Theme version changed from ' . $stored_version . ' to ' . $current_version . ' - clearing update transient');
      delete_site_transient('update_themes');
      update_option('sfx_theme_version_stored', $current_version);
    }
  }

  /**
   * Add debug menu to admin
   */
  public function add_debug_menu(): void
  {
    if (!current_user_can(UpdaterToken::capability())) {
      return;
    }

    add_theme_page(
      __('Theme Updates', 'sfxtheme'),
      __('Theme Updates', 'sfxtheme'),
      UpdaterToken::capability(),
      'theme-updater-debug',
      [$this, 'debug_page']
    );
  }

  /**
   * Debug page content
   */
  public function debug_page(): void
  {
    if (!current_user_can(UpdaterToken::capability())) {
      return;
    }

    $result = $this->token_result_notice();
    if ($result !== null) {
      echo '<div class="notice notice-' . esc_attr($result[0]) . '"><p>' . esc_html($result[1]) . '</p></div>';
    }

    // Handle actions with nonce verification
    if (isset($_GET['action']) && isset($_GET['_wpnonce'])) {
      if (!wp_verify_nonce($_GET['_wpnonce'], 'sfx_updater_debug_action')) {
        echo '<div class="notice notice-error"><p>Security check failed. Please try again.</p></div>';
      } else {
        switch ($_GET['action']) {
          case 'force_check':
            delete_site_transient('update_themes');
            $this->debug_log('Manual force check triggered from debug page');
            echo '<div class="notice notice-success"><p>Update check forced!</p></div>';
            break;
          case 'clear_logs':
            $this->clear_debug_logs();
            echo '<div class="notice notice-success"><p>Debug logs cleared!</p></div>';
            break;
        }
      }
    }

    echo '<div class="wrap">';
    echo '<h1>' . esc_html__('Theme Updates', 'sfxtheme') . '</h1>';

    $this->token_section();

    // Current status
    echo '<h2>Current Status</h2>';
    echo '<table class="form-table">';
    echo '<tr><th>Theme Name</th><td>' . esc_html($this->theme_name) . '</td></tr>';
    echo '<tr><th>Current Version</th><td>' . esc_html($this->theme_version) . '</td></tr>';
    echo '<tr><th>GitHub URL</th><td><a href="' . esc_url($this->github_url) . '" target="_blank">' . esc_html($this->github_url) . '</a></td></tr>';
    echo '<tr><th>GitHub Username</th><td>' . esc_html($this->github_username) . '</td></tr>';
    echo '<tr><th>GitHub Repo</th><td>' . esc_html($this->github_repo) . '</td></tr>';
    echo '<tr><th>Debug Mode</th><td>' . ($this->debug ? 'Enabled' : 'Disabled') . '</td></tr>';
    echo '</table>';

    // Action buttons
    echo '<h2>Actions</h2>';
    echo '<p>';
    $page_url = remove_query_arg('sfx_token_result');
    $force_check_url = wp_nonce_url(add_query_arg('action', 'force_check', $page_url), 'sfx_updater_debug_action');
    $clear_logs_url = wp_nonce_url(add_query_arg('action', 'clear_logs', $page_url), 'sfx_updater_debug_action');
    echo '<a href="' . esc_url($force_check_url) . '" class="button button-primary">Force Update Check</a> ';
    echo '<a href="' . esc_url($clear_logs_url) . '" class="button">Clear Debug Logs</a>';
    echo '</p>';

    // Test GitHub connection
    echo '<h2>GitHub Connection Test</h2>';
    $this->github_response = null; // Reset to force fresh request
    $release = $this->fetch_release();

    if ($release !== null) {
      echo '<div class="notice notice-success"><p><strong>✓ Successfully connected to GitHub!</strong></p></div>';
      echo '<p><strong>Latest Release:</strong> ' . esc_html($this->github_response->tag_name) . '</p>';
      echo '<p><strong>Published:</strong> ' . esc_html($this->github_response->published_at) . '</p>';
      
      // Clear any stored errors since connection succeeded
      delete_option('sfx_github_updater_last_error');

      // Version comparison analysis
      $latest_version = ltrim($this->github_response->tag_name, 'v');
      $current_version = $this->theme_version;
      $comparison = version_compare($latest_version, $current_version, 'gt');

      echo '<h3>Version Analysis</h3>';
      echo '<table class="form-table">';
      echo '<tr><th>Current Theme Version</th><td>' . esc_html($current_version) . '</td></tr>';
      echo '<tr><th>Latest GitHub Version</th><td>' . esc_html($latest_version) . '</td></tr>';
      echo '<tr><th>Update Available?</th><td>';
      if ($comparison) {
        echo '<span style="color: green; font-weight: bold;">✓ YES - Update from ' . esc_html($current_version) . ' to ' . esc_html($latest_version) . '</span>';
      } else {
        echo '<span style="color: orange; font-weight: bold;">✗ NO - Current (' . esc_html($current_version) . ') is same or newer than GitHub (' . esc_html($latest_version) . ')</span>';
      }
      echo '</td></tr>';
      echo '</table>';

      // Recommendation
      if (!$comparison) {
        echo '<div class="notice notice-warning">';
        echo '<p><strong>Recommendation:</strong> ';
        if (version_compare($current_version, $latest_version, 'gt')) {
          echo 'Your local version is newer than GitHub. Consider creating a new release with version <code>v' . esc_html($current_version) . '</code> or higher.';
        } else {
          echo 'Versions are identical. No update needed.';
        }
        echo '</p></div>';
      }
    } else {
      echo '<div class="notice notice-error"><p><strong>✗ Failed to connect to GitHub</strong></p></div>';
      
      // Show last error details
      $last_error = UpdaterStatus::last_failure();
      if ($last_error) {
        echo '<div style="background: #fff5f5; border: 1px solid #c00; padding: 15px; margin: 10px 0; border-radius: 4px;">';
        echo '<p><strong>Last Error (at ' . esc_html(gmdate('Y-m-d H:i:s', (int) $last_error['time'])) . ' UTC):</strong></p>';
        echo '<p>Response Code: <code>' . esc_html((string) $last_error['code']) . '</code></p>';
        echo '<p>Message: ' . esc_html(UpdaterStatus::message((string) $last_error['category'])) . '</p>';
        echo '</div>';
      }
      // A timeout after a rejection does not lift it; this page is where the notice links to.
      $blocked = $this->blocked_text();
      if ($blocked !== null) {
        echo '<div class="notice notice-warning inline"><p><strong>' . esc_html__('Theme updates are blocked.', 'sfxtheme') . '</strong> ' . esc_html($blocked) . '</p></div>';
      }
    }

    // Debug logs
    echo '<h2>Debug Logs</h2>';
    $logs = $this->get_debug_logs();
    if (empty($logs)) {
      echo '<p>No debug logs available.</p>';
    } else {
      echo '<div style="background: #f1f1f1; padding: 10px; max-height: 400px; overflow-y: auto; font-family: monospace; font-size: 12px;">';
      foreach (array_reverse($logs) as $log) {
        echo '<div><strong>' . esc_html($log['time']) . ':</strong> ' . esc_html($log['message']) . '</div>';
      }
      echo '</div>';
    }

    echo '</div>';
  }

  /**
   * Token status and form on a single site or the network's main site; on a subsite only
   * where the form is. Prints neither the token nor anything derived from it.
   */
  private function token_section(): void
  {
    echo '<h2>' . esc_html__('GitHub access token', 'sfxtheme') . '</h2>';

    if (is_multisite() && !is_main_site()) {
      if (get_blog_option(get_main_site_id(), 'stylesheet') !== $this->theme_slug) {
        echo '<div class="notice notice-warning inline"><p>' . esc_html__('The main site of this network uses a different theme. Updates for this theme are only checked where it is active, so the main site should use it too.', 'sfxtheme') . '</p></div>';
      }
      echo '<p>' . esc_html__('The access token is managed on the main site.', 'sfxtheme') . ' <a href="' . esc_url(UpdaterToken::page_url()) . '">' . esc_html__('Open the theme updates page of the main site', 'sfxtheme') . '</a></p>';
      return;
    }

    // Only whether the old constant exists matters; its value is never read (spec D8).
    if (defined('SFX_GITHUB_TOKEN')) {
      echo '<div class="notice notice-warning inline"><p>' . esc_html__('The SFX_GITHUB_TOKEN constant in wp-config.php is no longer read. Enter the token in the form below, then remove the constant from wp-config.php.', 'sfxtheme') . '</p></div>';
    }

    if (!UpdaterToken::salts_in_config()) {
      echo '<div class="notice notice-warning inline"><p>' . esc_html__('The security keys AUTH_KEY and AUTH_SALT are not set in wp-config.php, so WordPress keeps them in the database. The saved token is then only as safe as the database. Add the keys to wp-config.php.', 'sfxtheme') . '</p></div>';
    }

    $state = UpdaterToken::state();
    $stored = $state !== 'absent';
    echo '<p>' . esc_html__('The theme is updated from a private GitHub repository. The updater needs an access token that can read it.', 'sfxtheme') . '</p>';
    /* translators: 1: GitHub account, 2: repository as owner/name. */
    echo '<p class="description">' . esc_html(sprintf(__('Create a fine-grained token on GitHub: resource owner %1$s, repository access only %2$s, permission "Contents: Read-only". Choose no expiry, or note the renewal date.', 'sfxtheme'), $this->github_username, $this->github_username . '/' . $this->github_repo));
    echo ' <a href="https://github.com/settings/personal-access-tokens/new" target="_blank" rel="noopener noreferrer">' . esc_html__('Create a token on GitHub', 'sfxtheme') . '</a></p>';

    echo '<form method="post" action="' . esc_url(UpdaterToken::page_url()) . '">';
    wp_nonce_field(UpdaterToken::nonce_action());
    echo '<input type="hidden" name="sfx_github_updater_token_action" value="1">';
    echo '<table class="form-table" role="presentation">';
    echo '<tr><th scope="row">' . esc_html__('Status', 'sfxtheme') . '</th><td>' . esc_html($state === 'readable' ? __('Token saved.', 'sfxtheme') : ($state === 'unreadable' ? $this->unreadable_text() : __('No token saved.', 'sfxtheme'))) . '</td></tr>';
    echo '<tr><th scope="row"><label for="sfx-github-updater-token">' . ($stored ? esc_html__('New token', 'sfxtheme') : esc_html__('Token', 'sfxtheme')) . '</label></th><td>';
    echo '<input type="password" id="sfx-github-updater-token" name="sfx_github_updater_token_input" value="" autocomplete="off" spellcheck="false" class="regular-text">';
    if ($stored) {
      echo '<p class="description">' . esc_html__('The saved token is never shown. Enter a new one to replace it.', 'sfxtheme') . '</p>';
    }
    echo '</td></tr></table>';
    echo '<p class="submit"><button type="submit" class="button button-primary">' . esc_html__('Save token', 'sfxtheme') . '</button>';
    if ($stored) {
      echo ' <button type="submit" name="sfx_github_updater_token_delete" value="1" class="button">' . esc_html__('Delete token', 'sfxtheme') . '</button>';
    }
    echo '</p></form>';
  }

  /** [notice type, message] for a known sfx_token_result value, else null. The value itself is never printed. */
  private function token_result_notice(): ?array
  {
    switch (is_string($_GET['sfx_token_result'] ?? null) ? $_GET['sfx_token_result'] : '') {
      case 'saved':
        return ['success', __('The access token was saved.', 'sfxtheme')];
      case 'deleted':
        return ['success', __('The access token was deleted.', 'sfxtheme')];
      case 'unchanged':
        return ['info', __('This token is already saved. Nothing changed.', 'sfxtheme')];
      case 'empty':
        return ['info', __('No token entered. Nothing changed.', 'sfxtheme')];
      case 'invalid':
        return ['error', __('This does not look like a GitHub access token. Nothing was saved.', 'sfxtheme')];
      case 'failed':
        return ['error', __('The change could not be confirmed. Check the token status and try again.', 'sfxtheme')];
      case 'denied':
        return ['error', __('The security check failed. Nothing changed.', 'sfxtheme')];
      case 'encrypt_failed':
        return ['error', __('The token could not be encrypted on this server. Nothing was saved.', 'sfxtheme')];
      default:
        return null;
    }
  }

  /**
   * Warning on every admin screen while GitHub rejects the current token (auth, not_found,
   * forbidden). Transient failures show only on the updater page. On a network the link goes to the main site.
   * Not on the updater page itself: its own fresh connection test is the current result.
   */
  public function rejection_notice(): void
  {
    if (!current_user_can(UpdaterToken::capability())) {
      return;
    }
    if (!is_network_admin() && ($_GET['page'] ?? null) === 'theme-updater-debug') {
      return;
    }
    $cause = $this->blocked_text();
    if ($cause === null) {
      return;
    }
    echo '<div class="notice notice-warning"><p><strong>' . esc_html__('Theme updates are blocked.', 'sfxtheme') . '</strong> ' . esc_html($cause)
      . ' <a href="' . esc_url(UpdaterToken::page_url()) . '">' . esc_html__('Check the access token', 'sfxtheme') . '</a></p></div>';
  }

  /** Why updates are blocked for the current token, or null while no blocking rejection applies to it. */
  private function blocked_text(): ?string
  {
    $revision = UpdaterToken::revision();
    $rejection = UpdaterStatus::blocking_rejection($revision);
    if ($rejection === null) {
      return null;
    }
    if ($revision !== 'none') {
      return UpdaterStatus::message((string) $rejection['category']);
    }
    return UpdaterToken::state() === 'unreadable' ? $this->unreadable_text() : __('No GitHub access token is saved.', 'sfxtheme');
  }

  private function unreadable_text(): string
  {
    return __('A token is saved but cannot be read (the site\'s security keys may have changed). Enter it again.', 'sfxtheme');
  }

  /**
   * Show admin notice for available updates
   */
  public function update_admin_notice(): void
  {
    if (!current_user_can('manage_options')) {
      return;
    }

    // Only an offer newer than the installed version: an older entry can outlive an update.
    $transient = get_site_transient('update_themes');
    $new_version = (string) ($transient->response[$this->theme_slug]['new_version'] ?? '');
    if ($new_version === '' || !version_compare($new_version, $this->theme_version, 'gt')) {
      return;
    }
    $update_url = wp_nonce_url(
      self_admin_url('update.php?action=upgrade-theme&theme=' . urlencode($this->theme_slug)),
      'upgrade-theme_' . $this->theme_slug
    );
    echo '<div class="notice notice-info">';
    echo '<p><strong>' . esc_html__('Theme update available:', 'sfxtheme') . '</strong> ';
    /* translators: 1: theme name, 2: version number */
    echo esc_html(sprintf(__('%1$s version %2$s is available.', 'sfxtheme'), $this->theme_name, $new_version)) . ' ';
    echo '<a href="' . esc_url($update_url) . '">' . esc_html__('Update now', 'sfxtheme') . '</a></p>';
    echo '</div>';
  }

  public function modify_transient($transient)
  {
    if (!isset($transient->checked)) {
      $this->debug_log('No checked themes in transient');
      return $transient;
    }

    if (!isset($transient->checked[$this->theme_slug])) {
      $this->debug_log('Theme slug ' . $this->theme_slug . ' not found in checked themes');
      return $transient;
    }

    // Read from disk: after a bulk update WordPress rebuilds this transient in the request that
    // replaced the theme, where $this->theme_version still holds the version it started with.
    $current_version = $this->get_reliable_theme_version(wp_get_theme($this->theme_slug));
    $this->debug_log('Checking for updates. Current version: ' . $current_version);

    // An offer that is not newer than the installed version (left by such a rebuild) goes.
    $offered = (string) ($transient->response[$this->theme_slug]['new_version'] ?? '');
    if ($offered !== '' && !version_compare($offered, $current_version, 'gt')) {
      unset($transient->response[$this->theme_slug]);
    }

    $release = $this->fetch_release();
    if ($release === null) {
      $this->debug_log('No GitHub response available - cannot check for updates');
      return $transient;
    }

    $latest_version = ltrim($release->tag_name, 'v');

    $this->debug_log('Comparing versions - Current: ' . $current_version . ', Latest: ' . $latest_version);

    $doUpdate = version_compare($latest_version, $current_version, 'gt');
    if ($doUpdate) {
      $this->debug_log('Update available! ' . $current_version . ' → ' . $latest_version);

      $package = $this->package_for($release);
      $this->debug_log('Package: ' . $package);
      $obj = [
        'theme' => $this->theme_slug,
        'new_version' => $latest_version,
        'url' => $this->github_url,
        'package' => $package,
      ];
      $transient->response[$this->theme_slug] = $obj;
      $this->debug_log('Update added to transient');
    } else {
      unset($transient->response[$this->theme_slug]);
      $this->debug_log('No update needed. Current version is latest or newer');
    }
    return $transient;
  }

  /**
   * Private release asset download in two steps: the API asset URL with the token and
   * redirects off, then the signed location it redirects to, without the token.
   * Every failure is the updater's own WP_Error; no GitHub message or body passes through.
   */
  public function download_package($reply, $package, $upgrader, $hook_extra = [])
  {
    if ($reply !== false || !is_string($package) || !$this->is_own_asset_url($package)) {
      return $reply;
    }
    $token = UpdaterToken::get();
    if ($token === '') {
      return new \WP_Error('sfx_updater_no_token', __('The GitHub access token for theme updates is missing. Enter it on the theme updater page and check for updates again.', 'sfxtheme'));
    }

    $tmp = wp_tempnam('sfx-bricks-child-update.zip');
    if (!$tmp) {
      return new \WP_Error('sfx_updater_download_write', __('The theme update could not be written to a temporary file.', 'sfxtheme'));
    }
    $result = $this->download_asset($package, $token, $tmp);
    if ($result !== $tmp && is_file($tmp)) {
      unlink($tmp);
    }
    return $result;
  }

  /** Both download steps; a 200 on step 1 is streamed into $tmp. Returns $tmp, another file or a WP_Error. */
  private function download_asset(string $package, string $token, string $tmp)
  {
    $this->debug_log('Downloading release asset: ' . $package);
    $response = wp_safe_remote_get($package, [
      'timeout' => 300,
      'stream' => true,
      'filename' => $tmp,
      'redirection' => 0, // the token must not follow the redirect to the CDN
      'headers' => [
        'Authorization' => 'Bearer ' . $token,
        'Accept' => 'application/octet-stream',
        'X-GitHub-Api-Version' => '2022-11-28',
        'User-Agent' => 'WordPress/' . get_bloginfo('version'),
      ],
    ]);
    if (is_wp_error($response)) {
      $this->debug_log('Asset request failed: transport');
      return new \WP_Error('sfx_updater_download_transport', __('GitHub could not be reached for the theme update.', 'sfxtheme'));
    }

    $code = (int) wp_remote_retrieve_response_code($response);
    $this->debug_log('Asset response code: ' . $code);
    if ($code === 200) {
      clearstatcache(true, $tmp);
      return filesize($tmp) > 0
        ? $tmp
        : new \WP_Error('sfx_updater_download_empty', __('GitHub returned an empty theme update file.', 'sfxtheme'));
    }
    if (!in_array($code, [301, 302, 303, 307, 308], true)) {
      /* translators: %d: HTTP status code. */
      return new \WP_Error('sfx_updater_download_http', sprintf(__('GitHub refused the theme update download (HTTP %d). Check that the token can read the theme repository.', 'sfxtheme'), $code));
    }
    $location = wp_remote_retrieve_header($response, 'location');
    if (!is_string($location) || $location === '') {
      return new \WP_Error('sfx_updater_download_no_location', __('GitHub did not return a download location for the theme update.', 'sfxtheme'));
    }

    $file = download_url($location);
    if (is_wp_error($file)) {
      $data = $file->get_error_data();
      $status = is_array($data) && is_int($data['code'] ?? null) ? $data['code'] : 0;
      $this->debug_log('Release file download failed: HTTP ' . $status);
      return $status > 0
        /* translators: %d: HTTP status code. */
        ? new \WP_Error('sfx_updater_download_file_http', sprintf(__('The theme update file could not be downloaded (HTTP %d).', 'sfxtheme'), $status))
        : new \WP_Error('sfx_updater_download_file', __('The theme update file could not be downloaded.', 'sfxtheme'));
    }
    return $file;
  }

  /** https://api.github.com/repos/<owner>/<repo>/releases/assets/<digits> of $github_url's repository. */
  public function is_own_asset_url(string $url): bool
  {
    // A dot segment (in any encoding) would let the HTTP client normalise the path into another repository.
    $path = (string) parse_url($url, PHP_URL_PATH);
    do {
      $previous = $path;
      $path = rawurldecode($path);
    } while ($path !== $previous);
    if (array_intersect(preg_split('#[/\\\\]#', $path), ['.', '..'])) {
      return false;
    }
    $repo = preg_quote($this->github_username . '/' . $this->github_repo, '#');
    return preg_match('#^https://api\.github\.com/repos/' . $repo . '/releases/assets/\d+$#iD', $url) === 1;
  }

  public function theme_popup($result, $action, $args)
  {
    if ($action !== 'theme_information') {
      return $result;
    }
    if (!isset($args->slug) || $args->slug !== $this->theme_slug) {
      return $result;
    }

    $this->debug_log('Theme popup requested for ' . $this->theme_slug);

    $release = $this->fetch_release();
    if ($release === null) {
      return $result;
    }

    $theme = wp_get_theme($this->theme_slug);
    $release_body = $release->body;

    // If Parsedown class exists, convert markdown to HTML
    if (class_exists('\Parsedown')) {
      $parsedown = new \Parsedown();
      $release_body = $parsedown->text($release_body);
    }

    $info = [
      'name' => $theme->get('Name'),
      'slug' => $this->theme_slug,
      'version' => ltrim($release->tag_name, 'v'),
      'author' => $theme->get('Author'),
      'author_profile' => $theme->get('AuthorURI'),
      'last_updated' => $release->published_at,
      'homepage' => $theme->get('ThemeURI'),
      'short_description' => $theme->get('Description'),
      'sections' => [
        'description' => $theme->get('Description'),
        'changelog' => $release_body,
      ],
      'download_link' => $this->package_for($release), // the same package as the update; an own asset URL is fetched by download_package()
      'tested' => '6.7.1',
    ];
    return (object) $info;
  }
}
