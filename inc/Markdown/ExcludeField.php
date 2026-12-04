<?php

declare(strict_types=1);

namespace SFX\Markdown;

/**
 * Per-post "Leave out of llms.txt" checkbox, administrators only (spec § 1). The leading underscore keeps
 * the meta protected (no Custom Fields box, no REST write); it is deliberately not registered.
 */
final class ExcludeField
{
    public const META = '_sfx_markdown_llms_exclude';

    private const NONCE_ACTION = 'sfx_markdown_llms_exclude_save';
    private const NONCE_FIELD = 'sfx_markdown_llms_exclude_nonce';
    private const FIELD = 'sfx_markdown_llms_exclude';

    public static function register(): void
    {
        add_action('add_meta_boxes', [self::class, 'add_meta_box'], 10, 2);
        add_action('save_post', [self::class, 'save']);
    }

    public static function can_edit(int $post_id): bool
    {
        return current_user_can('manage_options') && current_user_can('edit_post', $post_id);
    }

    public static function add_meta_box($post_type, $post): void
    {
        if (!$post instanceof \WP_Post || !isset(Settings::offered_post_types()[$post_type]) || !self::can_edit($post->ID)) {
            return;
        }
        add_meta_box('sfx_markdown_llms_exclude', __('llms.txt', 'sfxtheme'), [self::class, 'render_meta_box'], $post_type, 'side', 'low');
    }

    public static function render_meta_box($post): void
    {
        if (!$post instanceof \WP_Post || !self::can_edit($post->ID)) {
            return;
        }
        wp_nonce_field(self::NONCE_ACTION, self::NONCE_FIELD);
        echo '<p><label><input type="checkbox" name="' . esc_attr(self::FIELD) . '" value="1"';
        checked(get_post_meta($post->ID, self::META, true) === '1');
        echo ' /> ' . esc_html__('Leave out of llms.txt', 'sfxtheme') . '</label></p>';
        echo '<p class="description">' . esc_html__('The Markdown version of this page stays available.', 'sfxtheme') . '</p>';
    }

    /** Processed only with its nonce, so Quick Edit, REST and other saves leave the flag untouched. */
    public static function save($post_id): void
    {
        $post_id = (int) $post_id;
        $nonce = $_POST[self::NONCE_FIELD] ?? null;
        // save_post also fires for other posts updated in the same request; only the posted form's post counts.
        if ((int) ($_POST['post_ID'] ?? 0) !== $post_id || !is_string($nonce) || !wp_verify_nonce(wp_unslash($nonce), self::NONCE_ACTION)
            || wp_is_post_autosave($post_id) || wp_is_post_revision($post_id) || !self::can_edit($post_id)) {
            return;
        }
        if (($_POST[self::FIELD] ?? null) === '1') {
            update_post_meta($post_id, self::META, '1');
        } else {
            delete_post_meta($post_id, self::META);
        }
    }

    /**
     * Excluded posts of the offered types for the settings page, newest first, up to 501 (500 shown plus a
     * "more" marker). 'any' already omits trash and auto-draft (internal statuses are excluded from search).
     *
     * @return \WP_Post[]
     */
    public static function excluded_posts(): array
    {
        $args = [
            'post_type' => array_keys(Settings::offered_post_types()),
            'post_status' => 'any',
            'numberposts' => 501,
            'orderby' => 'date',
            'order' => 'DESC',
            'meta_query' => [['key' => self::META, 'compare' => 'EXISTS']],
        ];
        $index = LlmsTxt::index_ids();
        if ($index !== []) {
            $args['post__not_in'] = $index;
        }
        if (function_exists('pll_languages_list')) {
            $args['lang'] = ''; // Polylang's admin language filter must not hide an exclusion in another language.
        }

        return get_posts($args);
    }
}
