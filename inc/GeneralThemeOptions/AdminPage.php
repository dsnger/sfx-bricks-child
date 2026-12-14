<?php

namespace SFX\GeneralThemeOptions;

class AdminPage
{

  public static $menu_slug = 'sfx-general-theme-options';
  public static $page_title = 'General Theme Options';
  public static $description = 'Enable or disable core scripts, styles, and optional CSS modules for performance and customization.';


  public static function register()
  {
    add_action('admin_menu', [self::class, 'add_submenu_page']);
    add_action('admin_head', [self::class, 'add_inline_styles']);
    add_action('admin_post_sfx_purge_theme_data', [self::class, 'handle_purge']);
  }

  /**
   * The Danger Zone's handler.
   *
   * Four gates before anything is deleted, in this order: the nonce, the
   * theme's own access gate, manage_options, and the typed phrase. The last
   * one is the reason this is safe to expose at all — the disabled button in
   * the browser is convenience and is simply absent from a request built by
   * hand.
   */
  public static function handle_purge(): void
  {
    check_admin_referer('sfx_purge_theme_data');
    \SFX\AccessControl::die_if_unauthorized_theme();

    if (!current_user_can('manage_options')) {
      wp_die(
        esc_html__('You do not have permission to delete theme data.', 'sfxtheme'),
        esc_html__('Access Denied', 'sfxtheme'),
        ['response' => 403, 'back_link' => true]
      );
    }

    $typed = isset($_POST['sfx_purge_confirmation']) && is_string($_POST['sfx_purge_confirmation'])
      ? wp_unslash($_POST['sfx_purge_confirmation'])
      : '';

    if (!\SFX\DataPurge::confirmed($typed)) {
      wp_die(
        esc_html__('The confirmation phrase did not match. Nothing was deleted.', 'sfxtheme'),
        esc_html__('Not confirmed', 'sfxtheme'),
        ['response' => 400, 'back_link' => true]
      );
    }

    // Media Credits meta is editor-authored content, so it needs its own
    // deliberate act rather than riding along with the settings.
    $include_media_credits = !empty($_POST['sfx_purge_media_credits']);

    $report = \SFX\DataPurge::run($include_media_credits);

    // The counts travel in the URL so the notice can report what actually
    // happened. An irreversible operation that always claims success is worse
    // than one that admits it removed less than expected.
    wp_safe_redirect(
      add_query_arg(
        [
          'sfx-purged'        => '1',
          'sfx-options'       => (int) $report['options'],
          'sfx-meta'          => (int) $report['meta_keys'],
          'sfx-transients'    => (int) $report['transients'],
          'sfx-tables'        => (int) $report['tables'],
          'sfx-tables-locked' => $report['tables_locked'] ? 1 : 0,
          'sfx-tables-failed' => $report['tables_failed'] ? 1 : 0,
          'sfx-probes-failed' => count($report['probes_failed']),
          'sfx-probes-unregistered' => count($report['probes_unregistered']),
          'sfx-sc-refused'    => count($report['site_check_refused']),
          'sfx-sc-hooks-failed' => count($report['site_check_hooks_failed']),
          'sfx-purge-busy'    => $report['busy'] ? 1 : 0,
          'sfx-htaccess-busy' => !empty($report['htaccess_busy']) ? 1 : 0,
          'sfx-htaccess-failed' => (string) ($report['htaccess_failed'] ?? ''),
        ],
        admin_url('admin.php?page=' . self::$menu_slug)
      )
    );
    exit;
  }

  public static function add_submenu_page(): void
  {
    // Only register menu if user has theme settings access
    if (!\SFX\AccessControl::can_access_theme_settings()) {
      return;
    }

    add_submenu_page(
      \SFX\SFXBricksChildAdmin::$menu_slug,
      self::$page_title,
      self::$page_title,
      'manage_options',
      self::$menu_slug,
      [self::class, 'render_page'],
      1
    );
  }

  /**
   * Add inline styles for the settings page.
   */
  public static function add_inline_styles(): void
  {
    $screen = get_current_screen();
    if (!$screen || strpos($screen->id, self::$menu_slug) === false) {
      return;
    }
    ?>
    <style>
      .sfx-theme-options .sfx-tabs-nav {
        margin-top: 20px;
      }
      .sfx-theme-options .sfx-tab-content {
        display: block;
        margin-bottom: 20px;
      }
      .sfx-theme-options .sfx-tab-content[hidden] {
        display: none;
      }
      /* Without JavaScript the tab bar stays hidden and both panels show, each with its heading. */
      .sfx-theme-options:not(.sfx-tabs-ready) .sfx-tabs-nav {
        display: none;
      }
      .sfx-theme-options:not(.sfx-tabs-ready) .sfx-tab-content {
        border-top: 1px solid #c3c4c7;
        border-radius: 4px;
      }
      .sfx-theme-options.sfx-tabs-ready .sfx-tab-content > h2 {
        display: none;
      }
      .sfx-theme-options .sfx-stacked-field {
        margin: 0 0 24px;
      }
      .sfx-theme-options .sfx-tab-content > div.description {
        color: #646970;
        margin: 0 0 20px;
      }
      /* Copy CSS button styles */
      .sfx-copy-css-btn {
        margin-left: 10px !important;
        vertical-align: middle;
        transition: background-color 0.2s, border-color 0.2s;
      }
      .sfx-copy-css-btn.copied {
        background-color: #00a32a !important;
        border-color: #00a32a !important;
        color: #fff !important;
      }
      .sfx-copy-css-btn.error {
        background-color: #d63638 !important;
        border-color: #d63638 !important;
        color: #fff !important;
      }
      /* CSS Variables display */
      .sfx-css-variables {
        margin-top: 8px;
      }
      .sfx-css-variables summary {
        cursor: pointer;
        color: #2271b1;
        font-size: 12px;
        user-select: none;
      }
      .sfx-css-variables summary:hover {
        color: #135e96;
      }
      .sfx-css-variables[open] summary {
        margin-bottom: 6px;
      }
      .sfx-variables-wrapper {
        display: flex;
        gap: 8px;
        align-items: flex-start;
      }
      .sfx-variables-list {
        display: block;
        flex: 1;
        background: #f6f7f7;
        border: 1px solid #c3c4c7;
        border-radius: 3px;
        padding: 8px 10px;
        font-size: 11px;
        line-height: 1.6;
        color: #1e1e1e;
        word-break: break-word;
        max-width: 500px;
      }
      .sfx-copy-vars-btn {
        flex-shrink: 0;
        transition: background-color 0.2s, border-color 0.2s;
      }
      .sfx-copy-vars-btn.copied {
        background-color: #00a32a !important;
        border-color: #00a32a !important;
        color: #fff !important;
      }
      /* Danger Zone — set apart on purpose: this is the one control on the
         page that cannot be undone by saving again. */
      .sfx-danger-zone {
        margin-top: 3rem;
        padding: 1.25rem 1.5rem;
        border: 1px solid #d63638;
        border-left-width: 4px;
        border-radius: 4px;
        background: #fcf0f1;
        max-width: 48rem;
      }
      .sfx-theme-options.sfx-tabs-ready .sfx-danger-zone {
        margin-top: 0;
      }

      .sfx-danger-zone h2 {
        margin-top: 0;
        color: #8a1f21;
      }

      .sfx-danger-zone code {
        background: #fff;
        border: 1px solid #dcdcde;
        padding: 0.1em 0.4em;
      }

      .sfx-danger-zone__button:not(:disabled) {
        border-color: #d63638;
        color: #d63638;
      }

      .sfx-danger-zone__button:not(:disabled):hover {
        background: #d63638;
        border-color: #d63638;
        color: #fff;
      }
    </style>
    <script>
    document.addEventListener('DOMContentLoaded', function() {
      // Helper function to copy text to clipboard
      function copyToClipboard(text) {
        if (navigator.clipboard && navigator.clipboard.writeText) {
          return navigator.clipboard.writeText(text);
        } else {
          // Fallback for older browsers
          return new Promise(function(resolve, reject) {
            var textarea = document.createElement('textarea');
            textarea.value = text;
            textarea.style.position = 'fixed';
            textarea.style.opacity = '0';
            document.body.appendChild(textarea);
            textarea.select();
            var success = document.execCommand('copy');
            document.body.removeChild(textarea);
            if (success) {
              resolve();
            } else {
              reject(new Error('Fallback copy failed'));
            }
          });
        }
      }
      
      // Copy CSS file content
      document.querySelectorAll('.sfx-copy-css-btn').forEach(function(btn) {
        btn.addEventListener('click', function(e) {
          e.preventDefault();
          var button = this;
          var cssUrl = button.dataset.cssFile;
          var labelCopy = button.dataset.labelCopy;
          var labelCopied = button.dataset.labelCopied;
          var labelError = button.dataset.labelError;
          
          button.disabled = true;
          
          fetch(cssUrl)
            .then(function(response) {
              if (!response.ok) {
                throw new Error('Network response was not ok');
              }
              return response.text();
            })
            .then(function(css) {
              return copyToClipboard(css);
            })
            .then(function() {
              button.textContent = labelCopied;
              button.classList.add('copied');
              button.classList.remove('error');
              
              setTimeout(function() {
                button.textContent = labelCopy;
                button.classList.remove('copied');
                button.disabled = false;
              }, 2000);
            })
            .catch(function(err) {
              console.error('Copy CSS error:', err);
              button.textContent = labelError;
              button.classList.add('error');
              button.classList.remove('copied');
              
              setTimeout(function() {
                button.textContent = labelCopy;
                button.classList.remove('error');
                button.disabled = false;
              }, 2000);
            });
        });
      });
      
      // Copy CSS variables
      document.querySelectorAll('.sfx-copy-vars-btn').forEach(function(btn) {
        btn.addEventListener('click', function(e) {
          e.preventDefault();
          var button = this;
          var variables = button.dataset.variables;
          var labelCopy = button.dataset.labelCopy;
          var labelCopied = button.dataset.labelCopied;
          
          button.disabled = true;
          
          copyToClipboard(variables)
            .then(function() {
              button.textContent = labelCopied;
              button.classList.add('copied');
              
              setTimeout(function() {
                button.textContent = labelCopy;
                button.classList.remove('copied');
                button.disabled = false;
              }, 2000);
            })
            .catch(function(err) {
              console.error('Copy variables error:', err);
              button.disabled = false;
            });
        });
      });
    });
    </script>
    <?php
  }

  public static function render_page()
  {
    // Block direct URL access for unauthorized users
    \SFX\AccessControl::die_if_unauthorized_theme();
    ?>
    <div class="wrap sfx-theme-options">
      <h1><?php esc_html_e('General Theme Options', 'sfxtheme'); ?></h1>
      <?php settings_errors(); ?>
      <?php self::render_tab_nav(); ?>
      <form method="post" action="options.php" id="sfx-theme-options-form" enctype="multipart/form-data">
        <?php
        settings_fields(\SFX\GeneralThemeOptions\Settings::$OPTION_GROUP);

        // The page is long: a save button above the tabs and one below.
        submit_button(null, 'primary', 'submit', true, ['id' => 'submit-top']);

        self::render_sections();

        submit_button();
        ?>
      </form>
      <div class="sfx-tab-content" id="sfx-panel-danger-zone" role="tabpanel" aria-labelledby="sfx-panel-danger-zone-tab">
        <?php self::render_danger_zone(); ?>
      </div>
      <?php self::render_tabs_script(); ?>
    </div>
    <?php
  }

  /**
   * Delete every setting this theme stored, while the theme is still active.
   *
   * WordPress runs no uninstall routine for a theme — uninstall.php is a
   * plugin convention and delete_theme() never includes it. The only moment
   * this can happen is now, from a screen the theme itself renders, which is
   * why the control lives here rather than behind a promise about later.
   */
  private static function render_danger_zone(): void
  {
    $present = 0;

    foreach (\SFX\DataPurge::option_names() as $option) {
      if (get_option($option, null) !== null) {
        $present++;
      }
    }

    if (isset($_GET['sfx-purged'])) {
      $removed_options    = isset($_GET['sfx-options']) ? absint($_GET['sfx-options']) : 0;
      $removed_meta       = isset($_GET['sfx-meta']) ? absint($_GET['sfx-meta']) : 0;
      $removed_transients = isset($_GET['sfx-transients']) ? absint($_GET['sfx-transients']) : 0;
      $removed_tables     = isset($_GET['sfx-tables']) ? absint($_GET['sfx-tables']) : 0;
      $tables_locked      = !empty($_GET['sfx-tables-locked']);
      $tables_failed      = !empty($_GET['sfx-tables-failed']);
      $probes_failed      = isset($_GET['sfx-probes-failed']) ? absint($_GET['sfx-probes-failed']) : 0;
      $probes_unregistered = isset($_GET['sfx-probes-unregistered']) ? absint($_GET['sfx-probes-unregistered']) : 0;
      $site_check_refused = isset($_GET['sfx-sc-refused']) ? absint($_GET['sfx-sc-refused']) : 0;
      $site_check_hooks_failed = isset($_GET['sfx-sc-hooks-failed']) ? absint($_GET['sfx-sc-hooks-failed']) : 0;
      $purge_busy         = !empty($_GET['sfx-purge-busy']);
    }

    if (isset($_GET['sfx-purged']) && $purge_busy) {
      wp_admin_notice(
        esc_html__('Nothing was deleted: the Sicherheits-Check was busy at that moment. Run the purge again.', 'sfxtheme'),
        ['type' => 'warning', 'dismissible' => true]
      );
    } elseif (isset($_GET['sfx-purged'])) {
      wp_admin_notice(
        sprintf(
          /* translators: 1: settings removed, 2: cached rows removed */
          esc_html__('Theme data deleted: %1$d settings and %2$d cached rows.', 'sfxtheme'),
          $removed_options,
          $removed_transients
        ) . ' ' . sprintf(
          /* translators: %d: number of redirect tables (rules, 404 log) removed */
          esc_html__('Redirect tables deleted: %d.', 'sfxtheme'),
          $removed_tables
        ) . ' ' . ($removed_meta > 0
          ? esc_html__('The copyright and AI markings on your media were deleted as well.', 'sfxtheme')
          : esc_html__('Your posts, pages and media, including the copyright and AI markings, were not touched.', 'sfxtheme'))
        . ($tables_locked
          ? ' ' . esc_html__('Redirect tables not deleted: another redirect change was in progress. Run the purge again to delete them.', 'sfxtheme')
          : '')
        . ($tables_failed
          ? ' ' . esc_html__('Some redirect tables could not be deleted because of a database error. Run the purge again.', 'sfxtheme')
          : '')
        . ($probes_failed > 0
          ? ' ' . sprintf(
            /* translators: %d: number of test files left in the uploads folder */
            esc_html__('%d Sicherheits-Check test file(s) in the uploads folder could not be deleted; their record was kept so the purge can be run again once they are deletable.', 'sfxtheme'),
            $probes_failed
          )
          : '')
        . ($probes_unregistered > 0
          ? ' ' . sprintf(
            /* translators: %d: number of files */
            esc_html__('%d file(s) in the Sicherheits-Check test folder were not created by a recorded test run; they were kept. Check them and delete them by hand.', 'sfxtheme'),
            $probes_unregistered
          )
          : '')
        . ($site_check_refused > 0
          ? ' ' . sprintf(
            /* translators: %d: number of settings */
            esc_html__('%d Sicherheits-Check setting(s) could not be deleted (the check was in use or the database refused). Run the purge again.', 'sfxtheme'),
            $site_check_refused
          )
          : '')
        . ($site_check_hooks_failed > 0
          ? ' ' . sprintf(
            /* translators: %d: number of scheduled tasks */
            esc_html__('%d scheduled task(s) of the Sicherheits-Check could not be removed. Run the purge again.', 'sfxtheme'),
            $site_check_hooks_failed
          )
          : ''),
        // Every count, not just the options. A second purge with the media
        // box ticked removes attachment meta while the options are already
        // gone, and transients regenerate between runs — both are successful
        // purges that would otherwise be styled as failures. Tables left
        // behind under the lock are a partial result, so they warn.
        [
          'type'        => !$tables_locked && !$tables_failed && $probes_failed === 0 && $probes_unregistered === 0 && $site_check_refused === 0 && $site_check_hooks_failed === 0 && ($removed_options + $removed_meta + $removed_transients + $removed_tables) > 0 ? 'success' : 'warning',
          'dismissible' => true,
        ]
      );
    }
    // The Security Header block: its own notice, not the Sicherheits-Check busy text.
    if (isset($_GET['sfx-purged']) && !empty($_GET['sfx-htaccess-busy'])) {
      wp_admin_notice(
        esc_html__('The theme\'s lines in the .htaccess were not removed: the .htaccess was being changed at that moment. Run the purge again.', 'sfxtheme'),
        ['type' => 'warning', 'dismissible' => true]
      );
    } elseif (isset($_GET['sfx-purged']) && isset($_GET['sfx-htaccess-failed']) && sanitize_key(wp_unslash($_GET['sfx-htaccess-failed'])) !== ''
      && \SFX\HtaccessBlock::read(\SFX\HtaccessBlock::path(), \SFX\DataPurge::SECURITY_HEADER_MARKER)['markers'] !== 'none') {
      // A reload after the block was removed by hand has nothing left to show.
      wp_admin_notice(
        '<p>' . esc_html(sprintf(
          /* translators: %s: reason */
          __('The theme\'s .htaccess block could not be removed: %s. Delete these lines by hand:', 'sfxtheme'),
          Controller::htaccess_reason(sanitize_key(wp_unslash($_GET['sfx-htaccess-failed'])))
        )) . '</p><pre>' . esc_html(Controller::htaccess_lines()) . '</pre>',
        ['type' => 'warning', 'dismissible' => true, 'paragraph_wrap' => false]
      );
    } elseif (isset($_GET['sfx-purged']) && in_array(sanitize_key(wp_unslash($_GET['sfx-htaccess-failed'] ?? '')), ['rollback_failed', 'restore_failed'], true)) {
      // The block is gone, but putting it back or the old bytes failed: the file needs a look, there are no lines to list.
      wp_admin_notice(
        esc_html(sprintf(
          /* translators: %s: reason */
          __('The theme\'s .htaccess block was removed, but: %s.', 'sfxtheme'),
          Controller::htaccess_reason(sanitize_key(wp_unslash($_GET['sfx-htaccess-failed'])))
        )),
        ['type' => 'error', 'dismissible' => true]
      );
    }
    ?>
    <div class="sfx-danger-zone">
      <h2><?php esc_html_e('Danger Zone', 'sfxtheme'); ?></h2>

      <p>
        <?php esc_html_e('Deletes every setting this theme stored, right now. There is no undo.', 'sfxtheme'); ?>
      </p>

      <p>
        <strong><?php esc_html_e('Will be deleted:', 'sfxtheme'); ?></strong>
        <?php
        printf(
          /* translators: %d: number of stored settings found on this site */
          esc_html__('all theme settings (%d found on this site) and the theme\'s cached data, on this site only.', 'sfxtheme'),
          (int) $present
        );
        ?>
        <?php esc_html_e('This includes every redirect rule and the 404 log.', 'sfxtheme'); ?>
        <?php esc_html_e('It also removes the structured-data settings, the per-page structured-data fields and the structured-data fields of your contact infos: area labels, structured opening hours and the organization and leave-out marks.', 'sfxtheme'); ?>
        <?php esc_html_e('It also removes the llms.txt intro text and the "Leave out of llms.txt" marks on your pages.', 'sfxtheme'); ?>
        <?php if (\SFX\DataPurge::deletes_network_updater_token()) { esc_html_e('This also deletes the GitHub access token for theme updates for all sites of the network.', 'sfxtheme'); } ?>
        <?php if (!is_multisite()) { esc_html_e('This also deletes the GitHub access token for theme updates.', 'sfxtheme'); } ?>
        <br>
        <strong><?php esc_html_e('Will be kept:', 'sfxtheme'); ?></strong>
        <?php esc_html_e('your content. Contact infos (apart from their structured-data fields named above), social accounts, custom scripts, posts, pages and media files all stay as they are — and so do the copyright notices on your media, unless you tick the box below.', 'sfxtheme'); ?>
      </p>

      <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
        <input type="hidden" name="action" value="sfx_purge_theme_data">
        <?php wp_nonce_field('sfx_purge_theme_data'); ?>

        <p>
          <label for="sfx-purge-confirmation">
            <?php
            printf(
              /* translators: %s: the exact phrase the user must type */
              esc_html__('Type %s to enable the button:', 'sfxtheme'),
              '<code>' . esc_html(\SFX\DataPurge::CONFIRMATION_PHRASE) . '</code>'
            );
            ?>
          </label>
          <br>
          <input type="text" id="sfx-purge-confirmation" name="sfx_purge_confirmation"
                 class="regular-text" autocomplete="off" spellcheck="false"
                 data-expected="<?php echo esc_attr(\SFX\DataPurge::CONFIRMATION_PHRASE); ?>">
        </p>

        <p>
          <label for="sfx-purge-media-credits">
            <input type="checkbox" id="sfx-purge-media-credits" name="sfx_purge_media_credits" value="1">
            <?php esc_html_e('Also delete the copyright and AI markings stored on my media files. These were typed by an editor and may matter legally — they are kept unless you tick this.', 'sfxtheme'); ?>
          </label>
        </p>

        <p>
          <button type="submit" id="sfx-purge-submit" class="button button-secondary sfx-danger-zone__button">
            <?php esc_html_e('Delete all theme data now', 'sfxtheme'); ?>
          </button>
        </p>
      </form>
    </div>

    <script>
      (function () {
        var field = document.getElementById('sfx-purge-confirmation');
        var button = document.getElementById('sfx-purge-submit');

        if (!field || !button) {
          return;
        }

        // Disabled from here, not from the markup: with JavaScript off the
        // button has to stay usable, and the server-side check on the typed
        // phrase is what actually guards the deletion either way.
        button.disabled = true;

        field.addEventListener('input', function () {
          button.disabled = field.value.trim() !== field.dataset.expected;
        });
      }());
    </script>
    <?php
  }

  /**
   * One tab per settings section, plus the Danger Zone, which has its own form.
   */
  private static function render_tab_nav(): void
  {
    global $wp_settings_sections;

    $tabs = [];
    foreach ((array) ($wp_settings_sections[Settings::$OPTION_GROUP] ?? []) as $section) {
      $tabs['sfx-panel-' . $section['id']] = $section['title'];
    }
    $tabs['sfx-panel-danger-zone'] = __('Danger Zone', 'sfxtheme');

    echo '<div class="sfx-tabs-nav" role="tablist">';
    foreach ($tabs as $panel => $title) {
      printf(
        '<button type="button" id="%1$s-tab" class="sfx-tab-btn" role="tab" aria-controls="%1$s" aria-selected="false">%2$s</button>',
        esc_attr($panel),
        esc_html($title)
      );
    }
    echo '</div>';
  }

  /**
   * Render the settings sections as tab panels of one form, so saving keeps both.
   * Tabs and option cards reuse WP Optimizer's look (.sfx-tab-btn, .sfx-option-card).
   */
  private static function render_sections(): void
  {
    global $wp_settings_sections, $wp_settings_fields;

    $page = Settings::$OPTION_GROUP;

    if (!isset($wp_settings_sections[$page])) {
      return;
    }

    foreach ((array) $wp_settings_sections[$page] as $section) {
      $panel = 'sfx-panel-' . $section['id'];
      printf(
        '<div class="sfx-tab-content" id="%1$s" role="tabpanel" aria-labelledby="%1$s-tab">',
        esc_attr($panel)
      );
      echo '<h2>' . esc_html($section['title']) . '</h2>';

      if ($section['callback']) {
        echo '<div class="description">';
        call_user_func($section['callback'], $section);
        echo '</div>';
      }

      // Theme name and preview image: label above each field (spec 2026-12-14-theme-name-design.md, Behaviour 1).
      if ($section['id'] === Settings::$OPTION_NAME . '_preview_section') {
        foreach ((array) ($wp_settings_fields[$page][$section['id']] ?? []) as $field) {
          echo '<div class="sfx-stacked-field">';
          printf('<p><label for="%s"><strong>%s</strong></label></p>', esc_attr($field['args']['label_for'] ?? ''), esc_html($field['title']));
          call_user_func($field['callback'], $field['args']);
          echo '</div>';
        }
        echo '</div>';
        continue;
      }

      echo '<div class="sfx-option-cards">';
      foreach ((array) ($wp_settings_fields[$page][$section['id']] ?? []) as $field) {
        $id = $field['args']['id'];
        echo '<div class="sfx-option-card">';
        printf('<h2><label for="%s">%s</label></h2>', esc_attr($id), esc_html($field['title']));
        printf(
          '<p class="sfx-option-card__desc" id="%s-desc">%s</p>',
          esc_attr($id),
          esc_html($field['args']['description'] ?? '')
        );
        echo '<div class="sfx-option-card__control">';
        call_user_func($field['callback'], $field['args']);
        echo '</div></div>';
      }
      echo '</div></div>';
    }
  }

  /**
   * Switch tabs on the client; hidden panels stay in the form and are saved.
   * The open tab survives the save redirect through sessionStorage.
   */
  private static function render_tabs_script(): void
  {
    ?>
    <script>
    (function () {
      var wrap = document.querySelector('.sfx-theme-options');
      if (!wrap) { return; }
      var tabs = Array.prototype.slice.call(wrap.querySelectorAll('.sfx-tabs-nav [role="tab"]'));
      if (!tabs.length) { return; }
      var key = 'sfx-theme-options-tab';

      var form = document.getElementById('sfx-theme-options-form');

      function select(tab, focus) {
        var panel = document.getElementById(tab.getAttribute('aria-controls'));
        // The Danger Zone sits outside the settings form; hide that form and its save buttons there.
        if (form) { form.hidden = !form.contains(panel); }
        tabs.forEach(function (t) {
          var on = t === tab;
          t.classList.toggle('active', on);
          t.setAttribute('aria-selected', on ? 'true' : 'false');
          t.tabIndex = on ? 0 : -1;
          document.getElementById(t.getAttribute('aria-controls')).hidden = !on;
        });
        try { sessionStorage.setItem(key, tab.id); } catch (e) {}
        if (focus) { tab.focus(); }
      }

      tabs.forEach(function (tab, i) {
        tab.addEventListener('click', function (e) { e.preventDefault(); select(tab, false); });
        tab.addEventListener('keydown', function (e) {
          var next = e.key === 'ArrowRight' ? i + 1 : e.key === 'ArrowLeft' ? i - 1 : null;
          if (next === null) { return; }
          e.preventDefault();
          select(tabs[(next + tabs.length) % tabs.length], true);
        });
      });

      var saved = null;
      try { saved = document.getElementById(sessionStorage.getItem(key)); } catch (e) {}
      // After a purge, open the Danger Zone so its result notice is visible, then drop the
      // purge parameters from the address and the save referer, or saving later reopens it.
      if (/[?&]sfx-purged=/.test(window.location.search)) {
        saved = document.getElementById('sfx-panel-danger-zone-tab');
        var strip = function (u) {
          var url = new URL(u, window.location.href);
          Array.from(url.searchParams.keys()).forEach(function (k) {
            if (k.indexOf('sfx-') === 0) { url.searchParams.delete(k); }
          });
          return url.pathname + url.search + url.hash;
        };
        history.replaceState(null, '', strip(window.location.href));
        var referer = form && form.querySelector('input[name="_wp_http_referer"]');
        if (referer) { referer.value = strip(referer.value); }
      }
      select(tabs.indexOf(saved) >= 0 ? saved : tabs[0], false);
      wrap.classList.add('sfx-tabs-ready');
    }());
    </script>
    <?php
  }
}
