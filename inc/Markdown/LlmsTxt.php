<?php

declare(strict_types=1);

namespace SFX\Markdown;

/**
 * Site-wide /llms.txt (D13): answers only an address nothing else claimed.
 */
class LlmsTxt
{
    private const LIMIT = 500;

    /** @return array<string,string> */
    public static function headers(): array
    {
        return [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'X-Robots-Tag' => 'noindex',
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-SFX-Llms-Txt' => '1',
        ];
    }

    /**
     * D13: exact path, no query string, status 404 (or Rank Math's own 200), no Bricks maintenance.
     * GET/HEAD only and no feed/robots request: WordPress also reads query vars from a POST body, and
     * a gate may exempt feed and robots requests (the theme's password gate covers /llms.txt with any
     * query string since 2026-11-22; this stays as a second line).
     */
    public static function matches(string $request_uri, string $home_path, int $status, ?string $matched_rule, bool $maintenance_applied, string $method, bool $is_feed, bool $is_robots): bool
    {
        if ($maintenance_applied || $is_feed || $is_robots || !in_array($method, ['GET', 'HEAD'], true) || str_contains($request_uri, '?')) {
            return false;
        }
        if ($request_uri !== rtrim($home_path, '/') . '/llms.txt') {
            return false;
        }

        return $status === 404 || ($status === 200 && $matched_rule === '^llms\.txt$');
    }

    public static function maybe_serve(): void
    {
        $uri = (string) ($_SERVER['REQUEST_URI'] ?? '');
        $home_path = self::home_path();
        $rule = $GLOBALS['wp']->matched_rule ?? null;
        // A missing class or method counts as applied: better no index than one past maintenance.
        $maintenance = !class_exists('\Bricks\Maintenance') || !method_exists('\Bricks\Maintenance', 'is_applied')
            || \Bricks\Maintenance::is_applied();

        if (!self::matches($uri, $home_path, (int) http_response_code(), is_string($rule) ? $rule : null, (bool) $maintenance, (string) ($_SERVER['REQUEST_METHOD'] ?? ''), is_feed(), is_robots())) {
            return;
        }

        status_header(200);
        foreach (self::headers() as $name => $value) {
            header("{$name}: {$value}");
        }
        if (!defined('DONOTCACHEPAGE')) {
            define('DONOTCACHEPAGE', true);
        }
        echo self::render();
        exit;
    }

    /** From the stored option, not home_url(): Polylang turns home_url() called from theme files into the language home (/de/). */
    public static function home_path(): string
    {
        return (string) (wp_parse_url((string) get_option('home'), PHP_URL_PATH) ?: '/');
    }

    public static function render(): string
    {
        $out = '# ' . Escape::heading_tail(Escape::label(self::decode((string) get_bloginfo('name')))) . "\n";
        $tagline = self::decode((string) get_bloginfo('description'));
        if ($tagline !== '') {
            $out .= "\n> " . Escape::label($tagline) . "\n";
        }
        $intro = Settings::intro();
        if ($intro !== '') {
            $out .= "\n" . $intro . "\n"; // Verbatim Markdown from an administrator (spec § 2).
        }
        $labels = Settings::offered_post_types();
        $lang = null;
        foreach (self::sections() as $section) {
            $label = Escape::heading_tail(Escape::label($labels[$section['type']] ?? $section['type']));
            if ($section['lang'] === null) {
                $out .= "\n## {$label}\n\n";
            } else {
                if ($section['slug'] !== $lang) {
                    $lang = $section['slug']; // the slug, not the name: two languages may share a name
                    $out .= "\n## " . Escape::heading_tail(Escape::label((string) $section['lang'])) . "\n";
                }
                $out .= "\n### {$label}\n\n";
            }
            $posts = $section['posts'];
            foreach (array_slice($posts, 0, self::LIMIT) as $post) {
                $title = self::decode((string) get_the_title($post));
                if (preg_match('/[^\s\p{Z}]/u', $title) === 0) {
                    $title = (string) get_permalink($post); // Untitled: an empty label would leave nothing to read.
                }
                $out .= '- [' . Escape::label($title) . '](' . Escape::destination(self::address($post)) . ")\n";
            }
            if (count($posts) > self::LIMIT) {
                $out .= "\n" . Escape::block_start(Escape::text(__('More entries exist than are listed here.', 'sfxtheme'))) . "\n";
            }
        }

        return $out;
    }

    /** Permalink of the newest listed post, without ?markdown=1; null when nothing is listed. */
    public static function newest_listed_url(): ?string
    {
        $newest = null;
        foreach (self::sections() as $section) {
            foreach (array_slice($section['posts'], 0, self::LIMIT) as $post) {
                if ($newest === null || $post->post_date > $newest->post_date) {
                    $newest = $post;
                }
            }
        }

        return $newest === null ? null : (string) get_permalink($newest);
    }

    /**
     * Listed sections in output order, empty ones left out: with Polylang one per language (its name in
     * `lang`, its slug in `slug`) and translated type, then the untranslated types with both null (spec § 3).
     *
     * @return list<array{lang: ?string, slug: ?string, type: string, posts: \WP_Post[]}> up to LIMIT + 1 posts each
     */
    public static function sections(bool $apply_exclusion = true): array
    {
        $types = Settings::get()['post_types'];
        $polylang = function_exists('pll_languages_list') && function_exists('pll_is_translated_post_type') && pll_languages_list() !== [];
        $translated = $polylang ? array_values(array_filter($types, static fn(string $t): bool => (bool) pll_is_translated_post_type($t))) : [];
        $exclude = self::index_ids();
        $out = [];
        if ($polylang) {
            $names = pll_languages_list(['fields' => 'name']);
            foreach (pll_languages_list(['fields' => 'slug']) as $i => $slug) {
                foreach ($translated as $type) {
                    $out[] = ['lang' => (string) ($names[$i] ?? $slug), 'slug' => (string) $slug, 'type' => $type, 'posts' => self::query($type, (string) $slug, $exclude, $apply_exclusion)];
                }
            }
        }
        foreach (array_diff($types, $translated) as $type) {
            $out[] = ['lang' => null, 'slug' => null, 'type' => $type, 'posts' => self::query($type, $polylang ? '' : null, $exclude, $apply_exclusion)];
        }

        return array_values(array_filter($out, static fn(array $s): bool => $s['posts'] !== []));
    }

    /** @return int[] the posts index and, with Polylang, every translation of it (D8) */
    public static function index_ids(): array
    {
        $index = (int) get_option('page_for_posts');
        if ($index <= 0) {
            return [];
        }
        $ids = [$index];
        if (function_exists('pll_get_post_translations')) {
            $ids = array_merge($ids, array_map('intval', array_values((array) pll_get_post_translations($index))));
        }

        return array_values(array_unique($ids));
    }

    /** @param int[] $exclude */
    private static function query(string $type, ?string $lang, array $exclude, bool $apply_exclusion): array
    {
        $args = [
            'post_type' => $type,
            'post_status' => 'publish',
            'has_password' => false,
            'numberposts' => self::LIMIT + 1,
            'orderby' => $type === 'page' ? ['menu_order' => 'ASC', 'title' => 'ASC'] : 'date',
            'order' => 'DESC',
        ];
        if ($exclude !== []) {
            $args['post__not_in'] = $exclude;
        }
        if ($apply_exclusion) {
            $args['meta_query'] = [['key' => ExcludeField::META, 'compare' => 'NOT EXISTS']];
        }
        if ($lang !== null) {
            $args['lang'] = $lang;
        }

        return get_posts($args);
    }

    private static function address($post): string
    {
        return add_query_arg('markdown', '1', (string) get_permalink($post));
    }

    /** WordPress stores names and titles entity-encoded, and get_the_title() adds numeric entities (wptexturize). */
    private static function decode(string $s): string
    {
        return \WP_HTML_Decoder::decode_text_node($s);
    }
}
