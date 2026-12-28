<?php

declare(strict_types=1);

namespace SFX\CustomDashboard;

/**
 * Asset management for Custom Dashboard
 *
 * @package SFX_Bricks_Child_Theme
 */
class AssetManager
{
    /**
     * Register asset hooks
     *
     * @return void
     */
    public static function register(): void
    {
        add_action('admin_enqueue_scripts', [self::class, 'enqueue_admin_assets'], 20);
        add_action('admin_enqueue_scripts', [self::class, 'enqueue_dashboard_assets'], 20);
    }

    /**
     * Check if we're on the settings page
     *
     * @return bool
     */
    private static function is_settings_page(): bool
    {
        $screen = get_current_screen();
        return $screen && strpos($screen->id, AdminPage::$menu_slug) !== false;
    }

    /**
     * Check if we're on the site dashboard page
     *
     * @return bool
     */
    private static function is_dashboard_page(): bool
    {
        return DashboardScreen::is_site_dashboard();
    }

    /**
     * Check if custom dashboard is enabled
     *
     * @return bool
     */
    private static function is_custom_dashboard_enabled(): bool
    {
        $options = get_option(Settings::$option_name, []);
        return !empty($options['enable_custom_dashboard']);
    }

    /**
     * Enqueue admin settings page assets
     *
     * @return void
     */
    public static function enqueue_admin_assets(): void
    {
        if (!self::is_settings_page()) {
            return;
        }

        // Enqueue WordPress media library and editor
        wp_enqueue_media();
        wp_enqueue_editor();

        $css_file = get_stylesheet_directory() . '/inc/CustomDashboard/assets/admin-style.css';
        $js_file = get_stylesheet_directory() . '/inc/CustomDashboard/assets/admin-script.js';

        if (file_exists($css_file)) {
            wp_enqueue_style(
                'sfx-custom-dashboard-admin',
                get_stylesheet_directory_uri() . '/inc/CustomDashboard/assets/admin-style.css',
                [],
                filemtime($css_file)
            );
            wp_add_inline_style('sfx-custom-dashboard-admin', self::get_preview_css());
        }

        // jQuery UI for sortable (all required dependencies)
        wp_enqueue_script('jquery-ui-core');
        wp_enqueue_script('jquery-ui-widget');
        wp_enqueue_script('jquery-ui-mouse');
        wp_enqueue_script('jquery-ui-sortable');

        // Enqueue CodeMirror for CSS editor if on custom_css subtab
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $current_subtab = isset($_GET['subtab']) ? sanitize_key($_GET['subtab']) : '';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $current_tab = isset($_GET['tab']) ? sanitize_key($_GET['tab']) : '';
        
        if ($current_tab === 'brand' && $current_subtab === 'custom_css') {
            self::enqueue_code_editor();
        }

        // The logo fields' upload behaviour, shared with the theme preview image (assets/js/backend).
        wp_enqueue_script(
            'sfx-logo-upload',
            get_stylesheet_directory_uri() . '/assets/js/backend/logo-upload.js',
            ['jquery'],
            (string) filemtime(get_stylesheet_directory() . '/assets/js/backend/logo-upload.js'),
            true
        );

        if (file_exists($js_file)) {
            wp_enqueue_script(
                'sfx-custom-dashboard-admin',
                get_stylesheet_directory_uri() . '/inc/CustomDashboard/assets/admin-script.js',
                ['jquery', 'jquery-ui-core', 'jquery-ui-widget', 'jquery-ui-mouse', 'jquery-ui-sortable', 'media-editor', 'sfx-logo-upload'],
                filemtime($js_file),
                true
            );

            // Pass option name and default values to JavaScript for dynamic field management
            wp_localize_script('sfx-custom-dashboard-admin', 'sfxDashboardAdmin', [
                'optionName' => Settings::$option_name,
                'defaultIcon' => Settings::DEFAULT_CUSTOM_ICON,
                'availableRoles' => Settings::get_available_roles(),
                'urlSuggestions' => Settings::get_wordpress_url_suggestions(),
                'strings' => [
                    // General
                    'remove' => __('Remove', 'sfxtheme'),
                    'edit' => __('Edit', 'sfxtheme'),
                    'icon' => __('Icon', 'sfxtheme'),
                    'title' => __('Title', 'sfxtheme'),
                    'url' => __('URL', 'sfxtheme'),
                    'custom' => __('Custom', 'sfxtheme'),
                    'untitled' => __('Untitled', 'sfxtheme'),
                    'linkTitle' => __('Link Title', 'sfxtheme'),
                    'svgIcon' => __('SVG Icon', 'sfxtheme'),
                    'openIn' => __('Open in', 'sfxtheme'),
                    'sameTab' => __('Same Tab', 'sfxtheme'),
                    'newTab' => __('New Tab', 'sfxtheme'),
                    'done' => __('Done', 'sfxtheme'),
                    'confirmRemove' => __('Are you sure you want to remove this custom link?', 'sfxtheme'),
                    // Roles
                    'allRoles' => __('All Roles', 'sfxtheme'),
                    'oneRole' => __('1 Role', 'sfxtheme'),
                    'roles' => __('Roles', 'sfxtheme'),
                    // Groups
                    'groupTitle' => __('Group Title', 'sfxtheme'),
                    'addLink' => __('+ Add Link', 'sfxtheme'),
                    'removeGroup' => __('Remove Group', 'sfxtheme'),
                    'confirmRemoveGroup' => __('Are you sure you want to remove this group and all its links?', 'sfxtheme'),
                    'collapseExpand' => __('Collapse/Expand', 'sfxtheme'),
                    // Validation messages
                    'errorTitleAndUrl' => __('Both title and URL are required', 'sfxtheme'),
                    'errorTitleTooLong' => __('Title is too long (max 100 characters)', 'sfxtheme'),
                    'errorInvalidUrl' => __('Invalid URL protocol', 'sfxtheme'),
                    'errorInvalidSvg' => __('Invalid SVG (must include <svg> tags)', 'sfxtheme'),
                    // URL Suggestions Modal
                    'selectLink' => __('Select a WordPress Link', 'sfxtheme'),
                    'searchLinks' => __('Search links...', 'sfxtheme'),
                    'browseLinks' => __('Browse WordPress Links', 'sfxtheme'),
                    'close' => __('Close', 'sfxtheme'),
                ],
            ]);
        }
    }

    /**
     * Enqueue WordPress CodeMirror for CSS editing
     *
     * @return void
     */
    private static function enqueue_code_editor(): void
    {
        // Use WordPress built-in code editor
        $settings = wp_enqueue_code_editor(['type' => 'text/css']);
        
        if ($settings === false) {
            // Code editor disabled, fallback to plain textarea
            return;
        }
        
        // Add inline script to initialize CodeMirror
        wp_add_inline_script(
            'code-editor',
            sprintf(
                'jQuery(function($) {
                    var $textarea = $(".sfx-code-editor");
                    if ($textarea.length) {
                        var editorSettings = %s;
                        editorSettings.codemirror.lineNumbers = true;
                        editorSettings.codemirror.lineWrapping = true;
                        editorSettings.codemirror.viewportMargin = Infinity;
                        window.sfxCodeMirrorEditor = wp.codeEditor.initialize($textarea, editorSettings);
                    }
                });',
                wp_json_encode($settings)
            )
        );
    }

    /**
     * Enqueue dashboard page assets
     *
     * @return void
     */
    public static function enqueue_dashboard_assets(): void
    {
        if (!self::is_dashboard_page() || !self::is_custom_dashboard_enabled()) {
            return;
        }

        // Always load default stylesheet
        $css_file = get_stylesheet_directory() . '/inc/CustomDashboard/assets/dashboard-style.css';
        
        if (file_exists($css_file)) {
            wp_enqueue_style(
                'sfx-custom-dashboard',
                get_stylesheet_directory_uri() . '/inc/CustomDashboard/assets/dashboard-style.css',
                [],
                filemtime($css_file)
            );

            // Inject custom brand CSS variables
            self::inject_brand_styles();
            
            // Add custom CSS on top if set
            $options = get_option(Settings::$option_name, []);
            $custom_css = $options['dashboard_custom_css'] ?? '';
            
            if (!empty($custom_css)) {
                wp_add_inline_style('sfx-custom-dashboard', $custom_css);
            }
        }

        // Check if user notes are enabled to load Pell editor
        $options = get_option(Settings::$option_name, []);
        $user_notes_enabled = !empty($options['allow_user_notes']);

        // Load Pell editor if user notes are enabled
        if ($user_notes_enabled) {
            $pell_css = get_stylesheet_directory() . '/inc/CustomDashboard/assets/pell.min.css';
            $pell_js = get_stylesheet_directory() . '/inc/CustomDashboard/assets/pell.min.js';

            if (file_exists($pell_css)) {
                wp_enqueue_style(
                    'sfx-pell-editor',
                    get_stylesheet_directory_uri() . '/inc/CustomDashboard/assets/pell.min.css',
                    [],
                    filemtime($pell_css)
                );
            }

            if (file_exists($pell_js)) {
                wp_enqueue_script(
                    'sfx-pell-editor',
                    get_stylesheet_directory_uri() . '/inc/CustomDashboard/assets/pell.min.js',
                    [],
                    filemtime($pell_js),
                    true
                );
            }
        }

        $js_file = get_stylesheet_directory() . '/inc/CustomDashboard/assets/dashboard-script.js';
        
        if (file_exists($js_file)) {
            $deps = $user_notes_enabled ? ['sfx-pell-editor'] : [];
            
            wp_enqueue_script(
                'sfx-custom-dashboard',
                get_stylesheet_directory_uri() . '/inc/CustomDashboard/assets/dashboard-script.js',
                $deps,
                filemtime($js_file),
                true
            );

            // Pass data to dashboard script
            wp_localize_script('sfx-custom-dashboard', 'sfxDashboard', [
                'ajaxUrl' => admin_url('admin-ajax.php'),
                'userNotesEnabled' => $user_notes_enabled,
                'strings' => [
                    'saving' => __('Saving...', 'sfxtheme'),
                    'saved' => __('Saved!', 'sfxtheme'),
                    'error' => __('Error saving note.', 'sfxtheme'),
                    'confirmReset' => __('Reset to the default note? Your personal note will be deleted.', 'sfxtheme'),
                    'enterLink' => __('Enter the link URL:', 'sfxtheme'),
                    'openNewTab' => __('Open link in new tab?', 'sfxtheme'),
                    'yes' => __('Yes', 'sfxtheme'),
                    'no' => __('No', 'sfxtheme'),
                    'codeView' => __('HTML Code', 'sfxtheme'),
                    'save' => __('Save', 'sfxtheme'),
                    'placeholder' => __('Click edit to add your personal note...', 'sfxtheme'),
                ],
            ]);
        }
    }

    /**
     * Resolve a color key to its CSS value
     * 
     * Handles both hex colors and semantic CSS variable references
     *
     * @param string $color_key The color key from settings
     * @param array<string, array<string, mixed>> $brand_colors The brand colors array
     * @param string $fallback Fallback color if key not found
     * @return string CSS color value (hex or hsl(var(--name)))
     */
    private static function resolve_color(string $color_key, array $brand_colors, string $fallback = '#667eea'): string
    {
        if (!isset($brand_colors[$color_key])) {
            return $fallback;
        }
        
        $color_data = $brand_colors[$color_key];
        $color = $color_data['color'] ?? $fallback;
        
        // If it's a CSS variable reference, wrap it in hsl()
        if (!empty($color_data['is_variable'])) {
            return 'hsl(' . $color . ')';
        }

        return $color;
    }

    /**
     * Get the saved options, with the defaults of the settings page for every styling value that is missing or empty
     *
     * @return array<string, mixed>
     */
    private static function get_style_options(): array
    {
        $saved = array_filter((array) get_option(Settings::$option_name, []), static fn($value): bool => $value !== null && $value !== '');

        return $saved
            + Settings::get_default_brand_colors()
            + Settings::get_default_header_settings()
            + Settings::get_default_card_settings()
            + Settings::get_default_layout_settings();
    }

    /**
     * Generate the light and dark palette from the options
     *
     * @param array<string, mixed> $options From get_style_options()
     * @return array{light: array<string, array{h: float, s: float, l: float}>, dark: array<string, array{h: float, s: float, l: float}>}
     */
    private static function build_palettes(array $options): array
    {
        $status_colors = [
            'success' => $options['brand_success_color'],
            'warning' => $options['brand_warning_color'],
            'error' => $options['brand_error_color'],
        ];
        // User-picked secondary/accent actually drive --secondary / --accent
        $brand_overrides = [
            'secondary' => $options['brand_secondary_color'],
            'accent' => $options['brand_accent_color'],
        ];
        $border = self::resolve_color($options['brand_border_color'], Settings::get_brand_colors(), 'hsl(var(--border))');

        $palettes = [];
        foreach (['light', 'dark'] as $mode) {
            $palette = ColorUtils::generatePalette($options['brand_primary_color'], $mode, $status_colors, $brand_overrides);
            $palette['border'] = $palette['input'] = self::to_hsl($border, $palette);
            $palettes[$mode] = $palette;
        }

        return $palettes;
    }

    /**
     * Get the HSL values behind a color from resolve_color()
     *
     * @param string $value Hex color or hsl(var(--name))
     * @param array<string, array{h: float, s: float, l: float}> $palette Palette of the color mode
     * @return array{h: float, s: float, l: float}
     */
    private static function to_hsl(string $value, array $palette): array
    {
        return str_starts_with($value, 'hsl(') ? $palette[substr($value, strlen('hsl(var(--'), -2)] : ColorUtils::hexToHsl($value);
    }

    /**
     * Get the surfaces the three text color picks stand on
     *
     * In dark mode the header darkens hex picks; the cards use them unchanged.
     *
     * @param array<string, mixed> $options From get_style_options()
     * @param bool $is_dark
     * @return array<string, array<int, string>> Text color field => colors as resolve_color() returns them, two for a gradient
     */
    private static function get_text_surfaces(array $options, bool $is_dark): array
    {
        $brand_colors = Settings::get_brand_colors();
        $header = !empty($options['brand_header_gradient'])
            ? [
                self::resolve_color($options['brand_header_gradient_start'], $brand_colors, $options['brand_primary_color']),
                self::resolve_color($options['brand_header_gradient_end'], $brand_colors, $options['brand_secondary_color']),
            ]
            : [self::resolve_color($options['brand_header_bg_color'], $brand_colors, $options['brand_primary_color'])];

        return [
            'brand_header_text_color' => $is_dark ? array_map([self::class, 'adapt_for_dark_mode'], $header) : $header,
            'card_text_color' => [self::resolve_color($options['card_background_color'], $brand_colors, 'hsl(var(--secondary))')],
            'card_hover_text_color' => [self::resolve_color($options['card_hover_background_color'], $brand_colors, 'hsl(var(--primary))')],
        ];
    }

    /**
     * Get black or white, whichever is readable on the surfaces
     *
     * @param array<int, string> $surfaces From get_text_surfaces()
     * @param array<string, array{h: float, s: float, l: float}> $palette Palette of the color mode
     * @return string Hex color
     */
    private static function get_automatic_text_color(array $surfaces, array $palette): string
    {
        return ColorUtils::getReadableForeground(array_map(static function (string $surface) use ($palette): string {
            $hsl = self::to_hsl($surface, $palette);
            return ColorUtils::hslToHex($hsl['h'], $hsl['s'], $hsl['l']);
        }, $surfaces));
    }

    /**
     * Get the CSS for the previews beside the color selects on the settings page: the light mode of the saved settings
     *
     * @return string
     */
    private static function get_preview_css(): string
    {
        $options = self::get_style_options();
        $palette = self::build_palettes($options)['light'];
        $css = ".sfx-color-select-wrapper {\n" . ColorUtils::paletteToCss($palette) . "}\n";

        foreach (self::get_text_surfaces($options, false) as $field => $surfaces) {
            $text = ColorUtils::hslToCssValue(ColorUtils::hexToHsl(self::get_automatic_text_color($surfaces, $palette)));
            $css .= ".sfx-color-select-wrapper:has(#{$field}) { --primary-foreground: {$text}; --secondary-foreground: {$text}; }\n";
        }

        return $css;
    }

    /**
     * Adapt a resolved color value for dark-mode use.
     *
     * Semantic CSS-variable strings (e.g. "hsl(var(--secondary))") pass
     * through unchanged because the underlying var auto-adapts when the
     * dashboard switches theme. Hex values are darkened so user picks
     * intended for light backgrounds stay legible against a dark surface.
     *
     * @param string $value Either a hex color (#rrggbb) or a CSS color string
     * @return string Dark-mode-adjusted value
     */
    private static function adapt_for_dark_mode(string $value): string
    {
        if ($value === '' || $value[0] !== '#') {
            return $value;
        }

        $hsl = ColorUtils::hexToHsl($value);
        $hsl['l'] = min($hsl['l'], 45);
        $hsl['s'] = min($hsl['s'], 80);
        return ColorUtils::hslToHex($hsl['h'], $hsl['s'], $hsl['l']);
    }

    /**
     * Inject brand styles as CSS variables
     *
     * @return void
     */
    private static function inject_brand_styles(): void
    {
        $options = self::get_style_options();
        
        // Generate cache key from relevant options
        $cache_keys = [
            'brand_primary_color',
            'brand_secondary_color',
            'brand_accent_color',
            'brand_success_color',
            'brand_warning_color',
            'brand_error_color',
            'brand_border_radius',
            'brand_border_width',
            'brand_shadow_enabled',
            'brand_shadow_intensity',
            'brand_header_gradient',
            'brand_header_gradient_start',
            'brand_header_gradient_end',
            'brand_header_bg_color',
            'brand_header_text_color',
            'brand_border_color',
            'card_border_width',
            'card_border_radius',
            'card_shadow_enabled',
            'card_background_color',
            'card_text_color',
            'card_border_color',
            'card_hover_background_color',
            'card_hover_text_color',
            'card_hover_border_color',
            'dashboard_gap',
            'stats_columns',
            'quicklinks_columns',
            'widgets_columns',
        ];
        
        $cache_data = ['__v' => 3];
        foreach ($cache_keys as $key) {
            $cache_data[$key] = $options[$key] ?? '';
        }
        $cache_key = 'sfx_brand_css_' . md5(serialize($cache_data));
        
        // Try to get cached CSS
        $cached_css = get_transient($cache_key);
        if ($cached_css !== false) {
            wp_add_inline_style('sfx-custom-dashboard', $cached_css);
            return;
        }
        
        $secondary = $options['brand_secondary_color'];
        $accent = $options['brand_accent_color'];
        $radius = $options['brand_border_radius'];
        $border_width = $options['brand_border_width'];
        $shadow_enabled = !empty($options['brand_shadow_enabled']);
        $shadow_intensity = absint($options['brand_shadow_intensity']);

        ['light' => $light_palette, 'dark' => $dark_palette] = self::build_palettes($options);

        // Color map for brand color selections
        $brand_colors = Settings::get_brand_colors();
        
        // Header background: solid, or a gradient when there are two surfaces
        $light_surfaces = self::get_text_surfaces($options, false);
        $dark_surfaces = self::get_text_surfaces($options, true);
        $header_bg = static fn(array $colors): string => isset($colors[1])
            ? "linear-gradient(135deg, {$colors[0]} 0%, {$colors[1]} 100%)"
            : $colors[0];

        // Card styling options
        $card_border_width = $options['card_border_width'];
        $card_radius = $options['card_border_radius'];
        $card_shadow_enabled = !empty($options['card_shadow_enabled']);
        
        // Resolve color settings from admin options
        $border_color = self::resolve_color($options['brand_border_color'], $brand_colors, 'hsl(var(--border))');
        $card_bg_color = $light_surfaces['card_text_color'][0];
        $card_border_color = self::resolve_color($options['card_border_color'], $brand_colors, 'hsl(var(--border))');
        $card_hover_bg = $light_surfaces['card_hover_text_color'][0];
        $card_hover_border = self::resolve_color($options['card_hover_border_color'], $brand_colors, 'hsl(var(--primary))');
        
        // Column and gap settings
        $dashboard_gap = max(10, min(50, absint($options['dashboard_gap'])));
        $stats_columns = max(2, min(6, absint($options['stats_columns'])));
        $quicklinks_columns = max(2, min(6, absint($options['quicklinks_columns'])));
        $widgets_columns = max(1, min(4, absint($options['widgets_columns'] ?? 3)));

        // Build shared variables array
        $shared_vars = [
            'secondary' => $secondary,
            'accent' => $accent,
            'radius' => $radius,
            'border_width' => $border_width,
            'border_color' => $border_color,
            'card_border_width' => $card_border_width,
            'card_radius' => $card_radius,
            'card_bg_color' => $card_bg_color,
            'card_border_color' => $card_border_color,
            'card_hover_bg' => $card_hover_bg,
            'card_hover_border' => $card_hover_border,
        ];

        // Light mode specific
        $light_vars = self::build_mode_vars($light_palette, $shadow_enabled, $shadow_intensity, $header_bg($light_surfaces['brand_header_text_color']), $card_shadow_enabled, 'light');
        
        // Dark mode specific
        $dark_vars = self::build_mode_vars($dark_palette, $shadow_enabled, $shadow_intensity, $header_bg($dark_surfaces['brand_header_text_color']), $card_shadow_enabled, 'dark');

        // "Primary Foreground" and "Secondary Foreground" mean black or white, whichever is readable on the
        // surface of the mode. Any other text pick is the user's own color and stays.
        $text_color = static function (string $field, array $surfaces, array $palette) use ($options, $brand_colors): string {
            return in_array($options[$field], ['primary-foreground', 'secondary-foreground'], true) || !isset($brand_colors[$options[$field]])
                ? self::get_automatic_text_color($surfaces[$field], $palette)
                : self::resolve_color($options[$field], $brand_colors);
        };
        foreach (['header_text_color' => 'brand_header_text_color', 'card_text_color' => 'card_text_color', 'card_hover_text' => 'card_hover_text_color'] as $var => $field) {
            $light_vars[$var] = $text_color($field, $light_surfaces, $light_palette);
            $dark_vars[$var] = $text_color($field, $dark_surfaces, $dark_palette);
        }

        // Generate CSS
        $light_css_block = self::generate_css_vars_block($light_vars, $shared_vars);
        $dark_css_block = self::generate_css_vars_block($dark_vars, $shared_vars);

        $custom_css = "
/* Light Mode (default) */
body.index-php #wpcontent,
body.index-php:has([data-theme=\"light\"]) #wpcontent,
.sfx-dashboard-container,
.sfx-dashboard-container[data-theme=\"light\"] {
{$light_css_block}
}

/* Dark Mode */
body.index-php:has([data-theme=\"dark\"]) #wpcontent,
.sfx-dashboard-container[data-theme=\"dark\"] {
{$dark_css_block}
}

/* System preference (when data-theme='system') */
@media (prefers-color-scheme: dark) {
  body.index-php:has([data-theme=\"system\"]) #wpcontent,
  .sfx-dashboard-container[data-theme=\"system\"] {
{$dark_css_block}
  }
}

/* Dashboard gap variable */
.sfx-dashboard-container {
    --sfx-dashboard-gap: {$dashboard_gap}px;
}

/* Grid layouts */
.sfx-stats-grid {
    grid-template-columns: repeat({$stats_columns}, 1fr);
    gap: var(--sfx-dashboard-gap);
}
.sfx-quicklinks-grid {
    grid-template-columns: repeat({$quicklinks_columns}, 1fr);
    gap: var(--sfx-dashboard-gap);
}
.sfx-content-grid {
    gap: var(--sfx-dashboard-gap);
}
.sfx-dashboard-widgets-grid {
    grid-template-columns: repeat({$widgets_columns}, 1fr);
    gap: var(--sfx-dashboard-gap);
}
.sfx-status-bar {
    gap: var(--sfx-dashboard-gap);
    margin-bottom: var(--sfx-dashboard-gap);
}
.sfx-welcome-section {
    margin-bottom: var(--sfx-dashboard-gap);
}
.sfx-stats-grid {
    margin-bottom: var(--sfx-dashboard-gap);
}
.sfx-content-grid {
    margin-bottom: var(--sfx-dashboard-gap);
}
.sfx-form-submissions-section,
.sfx-wp-dashboard-widgets-section {
    margin-top: var(--sfx-dashboard-gap);
}
.sfx-note-section {
    margin-top: var(--sfx-dashboard-gap);
    margin-bottom: var(--sfx-dashboard-gap);
}
@media (max-width: 1024px) {
    .sfx-stats-grid, .sfx-quicklinks-grid {
        grid-template-columns: repeat(3, 1fr);
    }
}
@media (max-width: 768px) {
    .sfx-stats-grid, .sfx-quicklinks-grid {
        grid-template-columns: repeat(2, 1fr);
    }
}
@media (max-width: 480px) {
    .sfx-stats-grid {
        grid-template-columns: 1fr;
    }
    .sfx-quicklinks-grid {
        grid-template-columns: repeat(2, 1fr);
    }
}

/* Color transition for smooth theme switching */
.sfx-dashboard-container,
.sfx-dashboard-container * {
    transition: background-color 0.2s ease, color 0.2s ease, border-color 0.2s ease, box-shadow 0.2s ease;
}
        ";

        // Cache generated CSS for 12 hours
        set_transient($cache_key, $custom_css, 12 * HOUR_IN_SECONDS);
        
        wp_add_inline_style('sfx-custom-dashboard', $custom_css);
    }

    /**
     * Build mode-specific CSS variables
     *
     * @param array $palette Color palette
     * @param bool $shadow_enabled Whether shadows are enabled
     * @param int $shadow_intensity Shadow intensity level (0-3)
     * @param string $header_bg Header background value
     * @param bool $card_shadow_enabled Whether card shadows are enabled
     * @param string $mode 'light' or 'dark'
     * @return array<string, string>
     */
    private static function build_mode_vars(array $palette, bool $shadow_enabled, int $shadow_intensity, string $header_bg, bool $card_shadow_enabled, string $mode): array
    {
        $is_dark = $mode === 'dark';
        
        $shadows = $is_dark ? [
            0 => 'none',
            1 => '0 2px 4px rgba(0, 0, 0, 0.3)',
            2 => '0 4px 6px rgba(0, 0, 0, 0.4)',
            3 => '0 8px 16px rgba(0, 0, 0, 0.5)',
        ] : [
            0 => 'none',
            1 => '0 2px 4px rgba(0, 0, 0, 0.08)',
            2 => '0 4px 6px rgba(0, 0, 0, 0.1)',
            3 => '0 8px 16px rgba(0, 0, 0, 0.15)',
        ];
        
        $header_shadow_opacity = $is_dark ? '0.3' : '0.1';
        
        return [
            'palette_css' => ColorUtils::paletteToCss($palette),
            'shadow' => $shadow_enabled ? ($shadows[$shadow_intensity] ?? $shadows[1]) : 'none',
            'header_shadow' => ($shadow_enabled && $shadow_intensity > 0) ? "0 4px 6px rgba(0, 0, 0, {$header_shadow_opacity})" : 'none',
            'header_bg' => $header_bg,
            'card_shadow' => $card_shadow_enabled ? ($is_dark ? '0 2px 4px rgba(0, 0, 0, 0.3)' : '0 2px 4px rgba(0, 0, 0, 0.08)') : 'none',
        ];
    }

    /**
     * Generate CSS variables block from mode and shared variables
     *
     * @param array<string, string> $mode_vars Mode-specific variables
     * @param array<string, mixed> $shared_vars Shared variables
     * @return string CSS block content
     */
    private static function generate_css_vars_block(array $mode_vars, array $shared_vars): string
    {
        return "{$mode_vars['palette_css']}  --sfx-radius: {$shared_vars['radius']}px;
  --sfx-border-width: {$shared_vars['border_width']}px;
  --sfx-shadow: {$mode_vars['shadow']};
  --sfx-header-shadow: {$mode_vars['header_shadow']};
  --sfx-header-bg: {$mode_vars['header_bg']};
  --sfx-card-border-width: {$shared_vars['card_border_width']}px;
  --sfx-card-radius: {$shared_vars['card_radius']}px;
  --sfx-card-shadow: {$mode_vars['card_shadow']};
  
  /* Legacy compatibility variables */
  --primary-color: hsl(var(--primary));
  --secondary-color: {$shared_vars['secondary']};
  --accent-color: {$shared_vars['accent']};
  --border-radius: var(--sfx-radius);
  --border-width: var(--sfx-border-width);
  --border-color: {$shared_vars['border_color']};
  --box-shadow: var(--sfx-shadow);
  --header-shadow: var(--sfx-header-shadow);
  --header-bg-color: var(--sfx-header-bg);
  --header-text-color: {$mode_vars['header_text_color']};
  --card-bg-color: {$shared_vars['card_bg_color']};
  --card-text-color: {$mode_vars['card_text_color']};
  --card-border-width: var(--sfx-card-border-width);
  --card-border-color: {$shared_vars['card_border_color']};
  --card-border-radius: var(--sfx-card-radius);
  --card-shadow: var(--sfx-card-shadow);
  --card-hover-bg: {$shared_vars['card_hover_bg']};
  --card-hover-text: {$mode_vars['card_hover_text']};
  --card-hover-border: {$shared_vars['card_hover_border']};";
    }
}

