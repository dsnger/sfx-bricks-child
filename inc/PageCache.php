<?php

declare(strict_types=1);

namespace SFX;

/**
 * Which page cache this site runs, for the delivery check's wording only:
 * red and green come from measurements, never from this guess.
 */
final class PageCache
{
    /** Plugin file => [name, kind]. files: can serve pages as files; server: the web server caches. */
    private const PLUGINS = [
        'wp-fastest-cache/wpFastestCache.php' => ['WP Fastest Cache', 'files'],
        'wp-rocket/wp-rocket.php'             => ['WP Rocket', 'files'],
        'w3-total-cache/w3-total-cache.php'   => ['W3 Total Cache', 'files'],
        'wp-super-cache/wp-cache.php'         => ['WP Super Cache', 'files'],
        'litespeed-cache/litespeed-cache.php' => ['LiteSpeed Cache', 'server'],
    ];

    /** @return array{name: string, kind: string} kind: files|server|php|none */
    public static function detect(): array
    {
        $active = (array) get_option('active_plugins', []);
        foreach (self::PLUGINS as $file => [$name, $kind]) {
            if (in_array($file, $active, true)) {
                return ['name' => $name, 'kind' => $kind];
            }
        }
        if (defined('WP_CACHE') && WP_CACHE && defined('WP_CONTENT_DIR') && is_file(WP_CONTENT_DIR . '/advanced-cache.php')) {
            return ['name' => 'advanced-cache.php', 'kind' => 'php'];
        }

        return ['name' => '', 'kind' => 'none'];
    }
}
