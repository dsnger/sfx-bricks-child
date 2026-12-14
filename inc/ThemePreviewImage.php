<?php

declare(strict_types=1);

namespace SFX;

/**
 * Per-site theme preview image (spec docs/superpowers/specs/2026-12-14-dashboard-footer-design.md,
 * Part 2): an uploaded image replaces this theme's screenshot.png under Appearance → Themes.
 *
 * Root service: GeneralThemeOptions registers the setting and calls register();
 * DataPurge deletes the option and the files through delete_files().
 */
class ThemePreviewImage
{
    public const OPTION = 'sfx_general_theme_preview_image';
    public const MAX_BYTES = 2097152;
    private const FILE_FIELD = 'sfx_general_theme_preview_image_file';
    private const MIMES = ['png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'webp' => 'image/webp'];
    // The name upload() generates: theme-screenshot-<time>-<8 random>.<ext> (spec Effect).
    private const NAME = '/^(theme-screenshot-\d+-[A-Za-z0-9]{8})\.[A-Za-z0-9]+$/';

    /** This request's sanitized value: WordPress sanitizes twice when the option is new. */
    private static ?string $saved = null;

    public static function register(): void
    {
        add_filter('wp_prepare_themes_for_js', [self::class, 'replace_theme_screenshot']);
        add_action('update_option_' . self::OPTION, [self::class, 'after_update'], 10, 2);
    }

    /**
     * This theme's entry only, and only for our own upload.
     *
     * @param mixed $themes Prepared themes keyed by stylesheet.
     * @return mixed
     */
    public static function replace_theme_screenshot($themes)
    {
        // WordPress keys the list by stylesheet; this code runs only while this theme is active.
        $slug = get_stylesheet();
        if (!is_array($themes) || !isset($themes[$slug]) || !is_array($themes[$slug])) {
            return $themes;
        }
        $url = get_option(self::OPTION, '');
        if (self::stem($url) !== null) {
            $themes[$slug]['screenshot'] = [$url];
        }
        return $themes;
    }

    /**
     * Sanitize callback (spec D12): only an upload or a removal from the field
     * as rendered for the current image changes the value.
     *
     * @param mixed $value
     * @return string
     */
    public static function sanitize($value): string
    {
        if (is_string($value) && $value === self::$saved) {
            return $value;
        }

        $stored = get_option(self::OPTION, '');
        $stored = is_string($stored) ? $stored : '';
        $current = is_array($value) && ($value['was'] ?? null) === $stored;

        if (isset($_FILES[self::FILE_FIELD]) && !empty($_FILES[self::FILE_FIELD]['name'])) {
            if (!$current) {
                self::error('changed', __('The preview image was changed meanwhile. Reload the page and try again.', 'sfxtheme'));
                return self::$saved = $stored;
            }
            $url = self::upload($_FILES[self::FILE_FIELD]);
            return self::$saved = ($url ?? $stored);
        }

        if ($current && !empty($value['remove'])) {
            return self::$saved = '';
        }

        return self::$saved = $stored;
    }

    /**
     * After the option was written: delete the image it no longer names.
     *
     * @param mixed $old_value
     * @param mixed $value
     */
    public static function after_update($old_value, $value): void
    {
        $old = self::stem($old_value);
        if ($old !== null && $old !== self::stem($value)) {
            self::delete_files($old_value);
        }
    }

    /**
     * Delete an uploaded preview image and the Image Optimizer's copies of it
     * (<stem>-300.webp, <stem>-150x150.webp), each only inside uploads.
     *
     * @param mixed $url
     */
    public static function delete_files($url): void
    {
        $stem = self::stem($url);
        if ($stem === null) {
            return;
        }
        $uploads = wp_upload_dir();
        $dir = $uploads['basedir'] . '/' . dirname(substr($url, strlen(rtrim((string) $uploads['baseurl'], '/') . '/')));
        if (!function_exists('wp_delete_file_from_directory')) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
        }
        $family = '/^' . preg_quote($stem, '/') . '(-\d+(x\d+)?)?\.[A-Za-z0-9]+$/';
        foreach ((array) glob($dir . '/' . $stem . '*') as $file) {
            if (is_string($file) && preg_match($family, basename($file))) {
                wp_delete_file_from_directory($file, $uploads['basedir']);
            }
        }
    }

    public static function render_field(): void
    {
        $url = get_option(self::OPTION, '');
        $url = is_string($url) ? $url : '';
        echo '<input type="hidden" name="' . esc_attr(self::OPTION) . '[was]" value="' . esc_attr($url) . '" />';
        if (self::stem($url) !== null) {
            echo '<p><img src="' . esc_url($url) . '" alt="" style="max-width:240px;height:auto;border:1px solid #dcdcde;" /></p>';
            echo '<p><label><input type="checkbox" name="' . esc_attr(self::OPTION) . '[remove]" value="1" /> ' . esc_html__('Remove image', 'sfxtheme') . '</label></p>';
        }
        echo '<input type="file" id="' . esc_attr(self::OPTION) . '" name="' . esc_attr(self::FILE_FIELD) . '" accept="image/png,image/jpeg,image/webp" aria-describedby="' . esc_attr(self::OPTION . '-desc') . '" />';
    }

    /**
     * The file's stem when $url names our own upload in this site's uploads, else null.
     *
     * @param mixed $url
     */
    private static function stem($url): ?string
    {
        if (!is_string($url) || $url === '') {
            return null;
        }
        $base = rtrim((string) wp_upload_dir()['baseurl'], '/') . '/';
        if (strpos($url, $base) !== 0 || !preg_match(self::NAME, basename($url), $m)) {
            return null;
        }
        return $m[1];
    }

    /**
     * Validate and move an upload (spec D9). Returns its URL, or null with a settings error.
     *
     * @param array<string, mixed> $file
     */
    private static function upload(array $file): ?string
    {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            self::error('upload_failed', __('The file could not be uploaded. Please try again.', 'sfxtheme'));
            return null;
        }
        if ((int) $file['size'] > self::MAX_BYTES) {
            self::error('file_too_large', __('File too large. Maximum size is 2 MB.', 'sfxtheme'));
            return null;
        }
        // wp_handle_upload() skips its type check for users with unfiltered_upload.
        $ext = strtolower(pathinfo((string) $file['name'], PATHINFO_EXTENSION));
        $info = wp_getimagesize((string) $file['tmp_name']);
        if (!isset(self::MIMES[$ext]) || !is_array($info) || ($info['mime'] ?? '') !== self::MIMES[$ext]) {
            self::error('invalid_type', __('Invalid file type. Please use PNG, JPG or WebP.', 'sfxtheme'));
            return null;
        }

        if (!function_exists('wp_handle_upload')) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
        }
        $moved = wp_handle_upload($file, [
            'test_form' => false,
            'mimes' => self::MIMES,
            'unique_filename_callback' => static function ($dir, $name, $ext) {
                return 'theme-screenshot-' . time() . '-' . wp_generate_password(8, false) . $ext;
            },
        ]);
        if (!is_array($moved) || isset($moved['error']) || self::stem($moved['url'] ?? null) === null) {
            self::error('upload_failed', is_array($moved) && isset($moved['error']) ? (string) $moved['error'] : __('The file could not be uploaded. Please try again.', 'sfxtheme'));
            return null;
        }
        return $moved['url'];
    }

    private static function error(string $code, string $message): void
    {
        add_settings_error(self::OPTION, $code, $message);
    }
}
