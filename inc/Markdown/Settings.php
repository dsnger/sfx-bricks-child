<?php

declare(strict_types=1);

namespace SFX\Markdown;

class Settings
{
    public const OPTION_NAME = 'sfx_markdown_options';
    public const OPTION_GROUP = 'sfx_markdown_options';
    public const INTRO_OPTION = 'sfx_markdown_llms_intro';

    public static function register(): void
    {
        add_action('sfx_init_admin_features', [self::class, 'register_settings']);
    }

    public static function register_settings(): void
    {
        register_setting(self::OPTION_GROUP, self::OPTION_NAME, [
            'type' => 'array',
            'sanitize_callback' => [self::class, 'sanitize'],
            'default' => self::defaults(),
        ]);
        register_setting(self::OPTION_GROUP, self::INTRO_OPTION, [
            'type' => 'string',
            'sanitize_callback' => [self::class, 'sanitize_intro'],
            'default' => '',
        ]);
    }

    public static function defaults(): array
    {
        return ['post_types' => ['page', 'post']];
    }

    /** Sanitized on every read, so imports and hand-edited values never reach the front end raw. */
    public static function get(): array
    {
        return self::sanitize(get_option(self::OPTION_NAME, self::defaults()));
    }

    /**
     * Total: any input yields the full, typed settings array. No post_types key means
     * an empty selection only when the form's _present field came with it; otherwise
     * (e.g. the [] an export writes for a never-saved option) the defaults apply.
     */
    public static function sanitize($raw): array
    {
        if (!is_array($raw) || (!array_key_exists('post_types', $raw) && !array_key_exists('_present', $raw))) {
            return self::defaults();
        }

        $offered = self::offered_post_types();
        $types = is_array($raw['post_types'] ?? null) ? $raw['post_types'] : [];
        $out = [];
        foreach ($types as $pt) {
            if (is_string($pt) && isset($offered[$pt]) && !in_array($pt, $out, true)) {
                $out[] = $pt;
            }
        }

        return ['post_types' => $out];
    }

    /** The llms.txt intro, re-sanitized on read; stored text that is not valid UTF-8 reads as empty. */
    public static function intro(): string
    {
        $raw = get_option(self::INTRO_OPTION, '');
        return is_string($raw) && preg_match('//u', $raw) === 1 ? self::clean_intro($raw) : '';
    }

    /** Markdown from an administrator, kept verbatim; invalid UTF-8 keeps the previous intro (spec § 2). */
    public static function sanitize_intro($raw): string
    {
        if (!is_string($raw)) {
            return '';
        }
        if (preg_match('//u', $raw) !== 1) {
            if (function_exists('add_settings_error')) {
                add_settings_error(self::INTRO_OPTION, 'invalid_utf8', __('The intro text was not saved: it is not valid UTF-8. The previous text was kept.', 'sfxtheme'));
            }
            return self::intro();
        }

        return self::clean_intro($raw);
    }

    private static function clean_intro(string $s): string
    {
        $s = str_replace(["\r\n", "\r"], "\n", $s);
        return trim((string) preg_replace('/(?![\n\t])\p{Cc}/u', '', $s));
    }

    /** Post types that can be served as Markdown: public ones plus page, minus media and Bricks templates. @return array<string,string> name => plural label */
    public static function offered_post_types(): array
    {
        $objects = get_post_types(['publicly_queryable' => true], 'objects') + get_post_types(['name' => 'page'], 'objects');
        unset($objects['attachment'], $objects['bricks_template']);

        $out = [];
        foreach ($objects as $name => $object) {
            $out[(string) $name] = (string) ($object->labels->name ?? $object->label ?? $name);
        }

        return $out;
    }
}
