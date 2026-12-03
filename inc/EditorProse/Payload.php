<?php

declare(strict_types=1);

namespace SFX\EditorProse;

/**
 * Builds what the editor script puts into the canvas. Bricks does the real work
 * (compiling the classes, scoping to the canvas); this only drives it the way
 * Bricks drives it for component classes (Block_Editor::generate_gutenberg_global_classes_css).
 */
class Payload
{
    /** The Assets statics Bricks saves around its own editor compile. */
    private const ASSET_STATICS = [
        'global_classes_elements',
        'inline_css',
        'inline_css_breakpoints',
        'unique_inline_css',
        'inline_css_dynamic_data',
        'current_generating_element',
    ];

    /** WordPress' classic editor stylesheet (edit-post/classic.css) gives every block, at every nesting level and
     *  the post title too, a frame the frontend never has: 840px max-width and 28px top/bottom margins
     *  (`html :where(.wp-block)`), centred by auto side margins on any block outside a flex/grid layout. Both
     *  rules are repeated with their exact selectors — same specificity, later in the canvas — so only they are
     *  reverted to the layered cascade (Bricks' defaults); every more specific rule (data-align widths, layout
     *  rules such as is-layout-constrained, block-library styles such as `.wp-block-image`, contextual spacing,
     *  prose classes, the title rule) still wins. Injected into the canvas document only, never the admin page. */
    public const BLOCK_MARGIN_RESET = "html :where(.wp-block) { max-width: revert-layer; margin-top: revert-layer; margin-bottom: revert-layer; }\n"
        . ".editor-styles-wrapper :where(:not(.is-layout-flex, .is-layout-grid)) > .wp-block { margin-left: revert-layer; margin-right: revert-layer; }\n";

    /** Editor-only frames the frontend never has: the classic-theme alignment wrapper around a wide/full block
     *  and the wrapper around a Bricks component block. An aligned component is left alone: live, Bricks wraps it
     *  in div.alignwide/alignfull, which the editor's block element (alignment class mirrored by the script) stands for. Live, the prose wrapper's child is the block itself, so
     *  these frames must not take a width — neither WordPress' classic one (840px, 1100px wide) nor one from a
     *  prose rule aimed at the wrapper's children. `!important` because the prose class's specificity is
     *  unknown; only horizontal box values, so vertical spacing stays as it is. */
    public const EDITOR_FRAME_RESET = '.is-root-container .wp-block[data-align="wide"]:not([data-block]), '
        . '.is-root-container .wp-block[data-align="full"]:not([data-block]), '
        . '.is-root-container [data-type^="bricks-components/"]:not([data-align], [data-align] > *, .alignwide, .alignfull), '
        . '.is-root-container [data-type^="bricks-component-ids/"]:not([data-align], [data-align] > *, .alignwide, .alignfull) '
        . "{ max-width: none !important; width: auto !important; margin-left: 0 !important; margin-right: 0 !important; padding-left: 0 !important; padding-right: 0 !important; }\n";

    public static function build(array $o, string $post_type, string $baseline_url = ''): array
    {
        $classes = array_merge(['brxe-' . $o['element']], $o['classes']);
        $links = [];
        if ($o['baseline']) {
            $classes[] = 'sfx-prose';
            if ($baseline_url !== '') {
                $links[] = $baseline_url;
            }
        }

        $css = '';
        try {
            $compiled = $o['classes'] === [] ? '' : self::compile($o['classes'], $o['element']);
            if ($compiled !== '') {
                $fonts = self::font_links($compiled);
                $css = (string) \Bricks\Integrations\Block_Editor::scope_css_for_gutenberg($compiled);
                $links = array_merge($links, $fonts);
            }
        } catch (\Throwable $e) {
            $css = '';
            self::log_debug('Bricks class CSS could not be built: ' . $e->getMessage());
        }

        $css .= self::BLOCK_MARGIN_RESET;
        $css .= self::EDITOR_FRAME_RESET;
        $css .= self::width_rule($o['content_width']);
        $css .= self::title_rule($o['title_gap']);
        $css = (string) apply_filters('sfx_editor_prose_css', $css, $post_type);

        return ['classes' => $classes, 'css' => $css, 'links' => array_values(array_unique($links))];
    }

    public static function compile(array $names, string $element): string
    {
        if (!self::bricks_api_available()) {
            self::log_debug('Bricks API unavailable; class CSS skipped.');
            return '';
        }

        $map = [];
        $ids = self::ids_by_name();
        foreach ($names as $name) {
            if (isset($ids[$name])) {
                $map[$ids[$name]] = [$element];
            }
        }
        if ($map === []) {
            return '';
        }

        $saved = [];
        foreach (self::ASSET_STATICS as $prop) {
            $saved[$prop] = \Bricks\Assets::$$prop;
        }

        try {
            \Bricks\Assets::$global_classes_elements = $map;
            return (string) \Bricks\Assets::generate_global_classes('sfx_editor_prose');
        } finally {
            foreach ($saved as $prop => $value) {
                \Bricks\Assets::$$prop = $value;
            }
        }
    }

    /** Stylesheet hrefs Bricks would load for fonts used in $css; preconnect links ignored. */
    public static function font_links(string $css): array
    {
        $html = (string) \Bricks\Assets::load_webfonts($css, true);
        preg_match_all('/<link\b[^>]*>/i', $html, $tags);

        $out = [];
        foreach ($tags[0] as $tag) {
            if (preg_match('/\brel=["\']stylesheet["\']/i', $tag) && preg_match('/\bhref=["\']([^"\']+)["\']/i', $tag, $href)) {
                $out[] = html_entity_decode($href[1], ENT_QUOTES | ENT_HTML5);
            }
        }

        return $out;
    }

    /** Debug-only trace for class-CSS problems; the editor itself never shows a notice. */
    private static function log_debug(string $message): void
    {
        if (defined('WP_DEBUG') && WP_DEBUG) {
            error_log('[sfx-editor-prose] ' . $message);
        }
    }

    /** Optional reading column on the wrapper around both title and blocks, so they share one edge whatever their
     *  font sizes (a `ch` width on each would differ: the root carries the prose font size, the title wrapper not). */
    public static function width_rule(string $width): string
    {
        return $width === '' ? '' : ".editor-styles-wrapper { max-width: {$width}; margin-left: auto; margin-right: auto; }\n";
    }

    public static function title_rule(string $gap): string
    {
        return $gap === '' ? '' : ".editor-styles-wrapper .editor-post-title { margin-block-end: {$gap}; }\n";
    }

    /** Configured names with no Bricks global class of that name (all of them when Bricks is absent). */
    public static function missing_classes(array $names): array
    {
        // Name lookup needs only Bricks' class data, not the whole compiler API.
        $ids = class_exists('Bricks\Database') && property_exists('Bricks\Database', 'global_data') ? self::ids_by_name() : [];

        return array_values(array_filter($names, static fn($n) => !isset($ids[$n])));
    }

    private static function bricks_api_available(): bool
    {
        if (!class_exists('Bricks\Database') || !class_exists('Bricks\Assets')
            || !class_exists('Bricks\Integrations\Block_Editor')
            || !method_exists('Bricks\Assets', 'generate_global_classes')
            || !method_exists('Bricks\Assets', 'load_webfonts')
            || !method_exists('Bricks\Integrations\Block_Editor', 'scope_css_for_gutenberg')
            || !property_exists('Bricks\Database', 'global_data')) {
            return false;
        }
        foreach (self::ASSET_STATICS as $prop) {
            if (!property_exists('Bricks\Assets', $prop)) {
                return false;
            }
        }

        return true;
    }

    /** @return array<string,string> class name => id */
    private static function ids_by_name(): array
    {
        $out = [];
        foreach ((array) (\Bricks\Database::$global_data['globalClasses'] ?? []) as $class) {
            if (is_array($class) && is_string($class['name'] ?? null) && !empty($class['id']) && !isset($out[$class['name']])) {
                $out[$class['name']] = (string) $class['id'];
            }
        }

        return $out;
    }
}
