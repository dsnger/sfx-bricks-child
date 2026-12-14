<?php

declare(strict_types=1);

namespace SFX;

/**
 * Per-site theme name (spec docs/superpowers/specs/2026-12-14-theme-name-design.md): replaces the
 * style.css name under Appearance → Themes, in the Customizer's active-theme panel and in At a Glance.
 *
 * Root service: GeneralThemeOptions registers the setting and calls register(); DataPurge deletes the option.
 */
class ThemeName
{
    public const OPTION = 'sfx_general_theme_name';
    public const MAX_LENGTH = 100;

    public static function register(): void
    {
        add_filter('wp_prepare_themes_for_js', [self::class, 'filter_themes']);
        // After core's register_controls (priority 10) has added the panel.
        add_action('customize_register', [self::class, 'customize_panel'], 20);
        add_filter('update_right_now_text', [self::class, 'at_a_glance'], 99);
    }

    /**
     * Sanitize callback and reader normalization (D2): idempotent, so the double sanitize of a new option agrees.
     *
     * @param mixed $value
     */
    public static function sanitize($value): string
    {
        if (!is_string($value)) {
            return '';
        }
        $name = mb_substr(sanitize_text_field($value), 0, self::MAX_LENGTH);
        return (string) preg_replace('/^[\s\p{Z}]+|[\s\p{Z}]+$/u', '', $name);
    }

    /** The stored name, normalized; '' means the style.css name. */
    public static function get(): string
    {
        return self::sanitize(get_option(self::OPTION, ''));
    }

    /**
     * This theme's entry only (D4). Core prints `name` unescaped ({{{ data.name }}}) as element text.
     *
     * @param mixed $themes Prepared themes keyed by stylesheet.
     * @return mixed
     */
    public static function filter_themes($themes)
    {
        $slug = get_stylesheet();
        $name = self::get();
        if ($name === '' || !is_array($themes) || !isset($themes[$slug]) || !is_array($themes[$slug])) {
            return $themes;
        }
        $themes[$slug]['name'] = self::encode($name);
        return $themes;
    }

    /**
     * The Customizer's "Active theme" panel title (Behaviour 3).
     *
     * @param \WP_Customize_Manager $manager
     */
    public static function customize_panel($manager): void
    {
        $name = self::get();
        if ($name === '' || !$manager->is_theme_active()) {
            return;
        }
        $panel = $manager->get_panel('themes');
        if ($panel) {
            // json() decodes it, the template escapes it: the same form core passes (display('Name')).
            $panel->title = self::encode($name);
        }
    }

    /**
     * At a Glance: only core's own sentence; core runs sprintf() on the result, so % is doubled.
     *
     * @param mixed $content
     * @return mixed
     */
    public static function at_a_glance($content)
    {
        // Core's string in core's text domain, to recognise the untouched sentence (not a new string).
        if (!is_string($content) || $content !== __('WordPress %1$s running %2$s theme.')) {
            return $content;
        }
        $name = self::get();
        if ($name === '') {
            return $content;
        }
        $shown = self::encode($name);
        if (current_user_can('switch_themes')) {
            $shown = '<a href="themes.php">' . $shown . '</a>';
        }
        return str_replace('%2$s', str_replace('%', '%%', $shown), $content);
    }

    /** @param array<string, mixed> $args */
    public static function render_field(array $args = []): void
    {
        printf(
            '<input type="text" id="%1$s" name="%1$s" value="%2$s" maxlength="%3$d" class="regular-text" placeholder="%4$s" aria-describedby="%1$s-desc" />',
            esc_attr(self::OPTION),
            esc_attr(self::get()),
            self::MAX_LENGTH,
            esc_attr((string) wp_get_theme()->get('Name'))
        );
        printf('<p class="description" id="%s-desc">%s</p>', esc_attr(self::OPTION), esc_html((string) ($args['description'] ?? '')));
    }

    /**
     * Element-text encoding like core's kses'd header (D3): <, >, & encoded, quotes raw, no double encoding.
     */
    private static function encode(string $name): string
    {
        return htmlspecialchars($name, ENT_NOQUOTES, 'UTF-8', false);
    }
}
