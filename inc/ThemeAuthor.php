<?php

declare(strict_types=1);

namespace SFX;

/**
 * Per-site theme author name and link (spec docs/superpowers/specs/2026-12-14-theme-author-design.md):
 * replaces the style.css author under Appearance → Themes (card, Theme Details, Customizer theme list).
 *
 * Root service: GeneralThemeOptions registers the settings and calls register(); DataPurge deletes the options.
 */
class ThemeAuthor
{
    public const OPTION_NAME = 'sfx_general_theme_author';
    public const OPTION_URI = 'sfx_general_theme_author_uri';
    private const PROTOCOLS = ['https', 'http'];

    public static function register(): void
    {
        add_filter('wp_prepare_themes_for_js', [self::class, 'filter_themes']);
    }

    /**
     * D2: the theme name's rule.
     *
     * @param mixed $value
     */
    public static function sanitize_name($value): string
    {
        return ThemeName::sanitize($value);
    }

    /**
     * D3: http/https only, schemeless gets https:// (core does so only since 6.9), relative refused; idempotent.
     *
     * @param mixed $value
     */
    public static function sanitize_uri($value): string
    {
        if (!is_string($value)) {
            return '';
        }
        $url = trim($value);
        if ($url === '') {
            return '';
        }
        if (!str_contains($url, ':') && !in_array($url[0], ['/', '#', '?'], true)) {
            $url = 'https://' . $url;
        }
        $url = esc_url_raw($url, self::PROTOCOLS);
        return preg_match('#^https?://#i', $url) ? $url : '';
    }

    /**
     * This theme's entry only (D6). Core prints `author` and `authorAndUri` unescaped as element text.
     *
     * @param mixed $themes Prepared themes keyed by stylesheet.
     * @return mixed
     */
    public static function filter_themes($themes)
    {
        $slug = get_stylesheet();
        if (!is_array($themes) || !isset($themes[$slug]) || !is_array($themes[$slug])) {
            return $themes;
        }
        $name = self::sanitize_name(get_option(self::OPTION_NAME, ''));
        $uri = self::sanitize_uri(get_option(self::OPTION_URI, ''));
        if ($name !== '') {
            $text = htmlspecialchars($name, ENT_NOQUOTES, 'UTF-8', false); // D5: core's display() form
            $themes[$slug]['author'] = $text;
        } elseif ($uri !== '' && isset($themes[$slug]['author']) && is_string($themes[$slug]['author'])) {
            $text = $themes[$slug]['author']; // D4: the header name, already in core's form
        } else {
            return $themes;
        }
        // Brief: a name without a link shows no link, never the header's.
        $themes[$slug]['authorAndUri'] = $uri === ''
            ? $text
            : '<a href="' . esc_url($uri, self::PROTOCOLS) . '">' . $text . '</a>';
        return $themes;
    }

    /** @param array<string, mixed> $args */
    public static function render_name_field(array $args = []): void
    {
        printf(
            '<input type="text" id="%1$s" name="%1$s" value="%2$s" maxlength="%3$d" class="regular-text" placeholder="%4$s" aria-describedby="%1$s-desc" />',
            esc_attr(self::OPTION_NAME),
            esc_attr(self::sanitize_name(get_option(self::OPTION_NAME, ''))),
            ThemeName::MAX_LENGTH,
            esc_attr((string) wp_get_theme()->get('Author'))
        );
        self::description(self::OPTION_NAME, $args);
    }

    /** @param array<string, mixed> $args */
    public static function render_uri_field(array $args = []): void
    {
        // Not type="url": the shared tabbed form would be blocked by a hidden invalid field (spec Behaviour 1).
        printf(
            '<input type="text" inputmode="url" id="%1$s" name="%1$s" value="%2$s" class="regular-text" placeholder="%3$s" aria-describedby="%1$s-desc" />',
            esc_attr(self::OPTION_URI),
            esc_attr(self::sanitize_uri(get_option(self::OPTION_URI, ''))),
            esc_attr((string) wp_get_theme()->get('AuthorURI'))
        );
        self::description(self::OPTION_URI, $args);
    }

    /** @param array<string, mixed> $args */
    private static function description(string $id, array $args): void
    {
        printf('<p class="description" id="%s-desc">%s</p>', esc_attr($id), esc_html((string) ($args['description'] ?? '')));
    }
}
