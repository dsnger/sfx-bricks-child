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
    /** admin-post action of the settings page's one-post buttons (spec § 3). */
    public const TOGGLE = 'sfx_markdown_llms_exclude';
    /** admin-ajax action and nonce action of the combobox's suggestions (spec § 1a). */
    public const FIND = 'sfx_markdown_llms_find';
    /** Entries the picker lists at once, as on the Redirects picker. */
    public const PICKER_LIMIT = 200;

    public static function register(): void
    {
        add_action('add_meta_boxes', [self::class, 'add_meta_box'], 10, 2);
        add_action('save_post', [self::class, 'save']);
        add_action('admin_post_' . self::TOGGLE, [self::class, 'handle_toggle']);
        add_action('wp_ajax_' . self::FIND, [self::class, 'handle_find']);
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
        self::set($post_id, ($_POST[self::FIELD] ?? null) === '1');
    }

    /**
     * The one write of the flag, for the checkbox and the settings page. True when the requested state reads back
     * from the database: the write functions also return false for an unchanged value, and get_post_meta() answers
     * '' for a failed read too, so a failed include could not be told from a done one.
     */
    public static function set(int $post_id, bool $exclude): bool
    {
        global $wpdb;
        if ($exclude) {
            update_post_meta($post_id, self::META, '1');
        } else {
            delete_post_meta($post_id, self::META);
        }
        $values = $wpdb->get_col($wpdb->prepare("SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = %s", $post_id, self::META));
        if (!is_array($values) || $wpdb->last_error !== '') {
            return false;
        }

        return $exclude ? $values !== [] && array_diff($values, ['1']) === [] : $values === [];
    }

    /** Nonce action of one button: the direction and the post are bound in, so it cannot act on another post or flip the state. */
    public static function toggle_action(int $post_id, bool $exclude): string
    {
        return 'sfx_markdown_llms_exclude_' . ($exclude ? '1' : '0') . '_' . $post_id;
    }

    /** One normalisation of the search term for GET and POST (spec § 1). */
    public static function search_term($raw): string
    {
        return is_string($raw) ? mb_substr(sanitize_text_field(wp_unslash($raw)), 0, 100) : '';
    }

    public static function page_number($raw): int
    {
        return is_string($raw) && ctype_digit($raw) && (int) $raw > 0 ? min((int) $raw, 100000) : 1;
    }

    /**
     * Settings-page button: leave one post out or include it again (spec § 3). Nothing is written
     * before input, nonce, capability and post type have passed.
     */
    public static function handle_toggle(): void
    {
        $id = $_POST['post_id'] ?? null;
        $dir = $_POST['exclude'] ?? null;
        if (!is_string($id) || !ctype_digit($id) || (int) $id <= 0 || !in_array($dir, ['0', '1'], true)) {
            wp_die(esc_html__('Invalid request.', 'sfxtheme'), '', ['response' => 400]);
        }
        $id = (int) $id;
        $exclude = $dir === '1';
        $nonce = $_POST['_wpnonce'] ?? null;
        if (!is_string($nonce) || !wp_verify_nonce(wp_unslash($nonce), self::toggle_action($id, $exclude))) {
            wp_die(esc_html__('The link has expired. Please reload the page and try again.', 'sfxtheme'), '', ['response' => 403]);
        }
        if (!\SFX\AccessControl::can_access_theme_settings() || !self::can_edit($id)) {
            wp_die(esc_html__('Sorry, you are not allowed to do that.', 'sfxtheme'), '', ['response' => 403]);
        }
        $post = get_post($id);
        if (!$post instanceof \WP_Post || !isset(Settings::offered_post_types()[$post->post_type])) {
            wp_die(esc_html__('Invalid request.', 'sfxtheme'), '', ['response' => 400]);
        }

        $args = ['sfx_llms_done' => self::set($id, $exclude) ? ($exclude ? 'excluded' : 'included') : 'failed'];
        $args['sfx_llms_out_page'] = self::page_number($_POST['sfx_llms_out_page'] ?? null);
        wp_safe_redirect(AdminPage::url($args));
        exit;
    }

    /**
     * Entries for the "Leave a page out" picker (spec § 1a): posts of one listed type, all of them or
     * those whose title matches, only those the user may change, each leave-out with its own nonce.
     */
    public static function handle_find(): void
    {
        check_ajax_referer(self::FIND); // a bad nonce ends here with -1 and 403
        if (!\SFX\AccessControl::can_access_theme_settings() || !current_user_can('manage_options')) {
            wp_send_json_error(['message' => __('Sorry, you are not allowed to do that.', 'sfxtheme')], 403);
        }
        $type = $_GET['type'] ?? null;
        if (!is_string($type) || !in_array($type, Settings::get()['post_types'], true)) {
            wp_send_json_error(['message' => __('Unknown content type.', 'sfxtheme')], 400);
        }
        $term = self::search_term($_GET['q'] ?? null);
        // Fewer than two characters list the type's entries, as on the Redirects picker.
        [$posts, $more] = self::search($type, mb_strlen($term) < 2 ? '' : $term);
        $items = [];
        foreach ($posts as $p) {
            if (!self::can_edit($p->ID)) {
                continue; // nothing is disclosed that the user could not act on
            }
            $left_out = get_post_meta($p->ID, self::META, true) !== '';
            $title = html_entity_decode(wp_strip_all_tags((string) get_the_title($p)), ENT_QUOTES, 'UTF-8');
            $item = [
                'id' => $p->ID,
                'title' => $title !== '' ? $title : __('(no title)', 'sfxtheme'),
                'details' => html_entity_decode(self::details($p), ENT_QUOTES, 'UTF-8'),
                'left_out' => $left_out,
            ];
            if (!$left_out) {
                $item['nonce'] = wp_create_nonce(self::toggle_action($p->ID, true));
            }
            $items[] = $item;
        }
        wp_send_json_success(['items' => $items, 'more' => $more]);
    }

    /** What tells same-titled posts apart (spec § 2a): path, type, status unless published, language. Plain text. */
    public static function details(\WP_Post $p): string
    {
        return implode(' · ', self::detail_parts($p));
    }

    /**
     * The same details as a list: the path first, then type, status and language.
     *
     * @return string[]
     */
    public static function detail_parts(\WP_Post $p): array
    {
        $details = [wp_make_link_relative((string) get_permalink($p)), Settings::offered_post_types()[$p->post_type] ?? $p->post_type];
        if ($p->post_status !== 'publish') {
            $status = get_post_status_object($p->post_status);
            $details[] = $status ? (string) $status->label : $p->post_status;
        }
        if (function_exists('pll_get_post_language')) {
            $lang = pll_get_post_language($p->ID, 'name');
            if (is_string($lang) && $lang !== '') {
                $details[] = $lang;
            }
        }

        return $details;
    }

    /**
     * One page of the left-out posts of the offered types, newest first (spec § 2). 'any' already
     * omits trash and auto-draft (internal statuses are excluded from search).
     *
     * @return array{0: \WP_Post[], 1: int} the posts and the number of pages
     */
    public static function excluded_posts(int $page = 1): array
    {
        return self::paged([
            'post_type' => array_keys(Settings::offered_post_types()),
            'meta_query' => [['key' => self::META, 'compare' => 'EXISTS']],
            'orderby' => ['date' => 'DESC', 'ID' => 'DESC'],
            'posts_per_page' => 100,
        ], $page);
    }

    /**
     * Posts of one listed type for the picker, by title: all of them, or those whose title matches
     * (spec § 1a). At most PICKER_LIMIT; "more" says the list was cut.
     *
     * @return array{0: \WP_Post[], 1: bool} the posts and whether more exist
     */
    public static function search(string $type, string $term = ''): array
    {
        if (!in_array($type, Settings::get()['post_types'], true)) {
            return [[], false];
        }
        $args = [
            'post_type' => [$type],
            'orderby' => ['title' => 'ASC', 'ID' => 'ASC'],
            'posts_per_page' => self::PICKER_LIMIT,
        ];
        if ($term !== '') {
            $args['s'] = $term;
            $args['search_columns'] = ['post_title']; // WP 6.2+; older versions also match content (spec § 1)
        }
        [$posts, $pages] = self::paged($args, 1);

        return [$posts, $pages > 1];
    }

    /** @return array{0: \WP_Post[], 1: int} */
    private static function paged(array $args, int $page): array
    {
        $args += ['post_status' => 'any', 'paged' => $page, 'ignore_sticky_posts' => true];
        $index = LlmsTxt::index_ids();
        if ($index !== []) {
            $args['post__not_in'] = $index;
        }
        if (function_exists('pll_languages_list')) {
            $args['lang'] = ''; // Polylang's admin language filter must not hide a post in another language.
        }
        $query = new \WP_Query($args);

        return [$query->posts, (int) $query->max_num_pages];
    }
}
