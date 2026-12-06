<?php

declare(strict_types=1);

namespace SFX;

/**
 * Storage and form handling for the GitHub access token the updater sends.
 * The token lives in one network option together with a revision that changes
 * on every save; it never goes into a redirect, log, record or error.
 */
final class UpdaterToken
{
    public const OPTION = 'sfx_github_updater_token';

    private const PAGE = 'themes.php?page=theme-updater-debug';

    public static function nonce_action(): string
    {
        return 'sfx_github_updater_token';
    }

    public static function capability(): string
    {
        return is_multisite() ? 'manage_network_options' : 'manage_options';
    }

    public static function is_valid_format(string $token): bool
    {
        return preg_match('/^[A-Za-z0-9_]{20,255}$/', $token) === 1;
    }

    public static function get(): string
    {
        return self::usable(get_site_option(self::OPTION, false))['token'] ?? '';
    }

    public static function revision(): string
    {
        return self::usable(get_site_option(self::OPTION, false))['revision'] ?? 'none';
    }

    /** The stored record if it holds a token and a revision; anything else (absent, a plain string, a partial array) counts as no token. */
    private static function usable($value): ?array
    {
        return is_array($value) && is_string($value['token'] ?? null) && is_string($value['revision'] ?? null) && $value['revision'] !== '' ? $value : null;
    }

    /**
     * Revision straight from the database, past every cache. 'none' = no usable record
     * (row absent or malformed, as revision() reads it), null = the query failed (state unknown).
     */
    public static function revision_fresh(): ?string
    {
        global $wpdb;

        if (is_multisite()) {
            $sql = "SELECT meta_value FROM {$wpdb->sitemeta} WHERE meta_key = %s AND site_id = %d";
            $raw = $wpdb->get_var($wpdb->prepare($sql, self::OPTION, get_current_network_id()));
        } else {
            $sql = "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s";
            $raw = $wpdb->get_var($wpdb->prepare($sql, self::OPTION));
        }
        if ($wpdb->last_error !== '') {
            return null;
        }
        return self::usable($raw === null ? null : maybe_unserialize($raw))['revision'] ?? 'none';
    }

    /** Drops this option from the object cache (value and "not an option" entry), so the next read goes to the database. */
    public static function forget_cached(): void
    {
        [$group, $prefix] = is_multisite() ? ['site-options', get_current_network_id() . ':'] : ['options', ''];
        wp_cache_delete($prefix . self::OPTION, $group);
        $notoptions = wp_cache_get($prefix . 'notoptions', $group);
        if (is_array($notoptions) && isset($notoptions[self::OPTION])) {
            unset($notoptions[self::OPTION]);
            wp_cache_set($prefix . 'notoptions', $notoptions, $group);
        }
    }

    public static function handle_post(): void
    {
        if (!isset($_POST['sfx_github_updater_token_action'])) {
            return;
        }
        if (!current_user_can(self::capability())
            || !wp_verify_nonce(is_string($_POST['_wpnonce'] ?? null) ? wp_unslash($_POST['_wpnonce']) : '', self::nonce_action())) {
            self::finish('denied');
        }

        $result = isset($_POST['sfx_github_updater_token_delete']) ? self::delete() : self::save();
        if ($result === 'saved' || $result === 'deleted') {
            UpdaterStatus::clear();
            delete_site_transient('update_themes');
        }
        self::finish($result);
    }

    private static function save(): string
    {
        $input = $_POST['sfx_github_updater_token_input'] ?? '';
        $token = is_string($input) ? trim((string) wp_unslash($input)) : '';
        if ($token === '') {
            return 'empty';
        }
        if (!self::is_valid_format($token)) {
            return 'invalid';
        }
        if (hash_equals(self::get(), $token)) {
            return 'unchanged';
        }

        $revision = bin2hex(random_bytes(8));
        // Fresh read-back, not the write's return value: a cached or swallowed failure must not count as saved.
        $value = ['token' => $token, 'revision' => $revision];
        // On a single site core's network option API stores with autoload 'no' (add_option and update_option alike).
        $written = self::guarded(static function () use ($value): void {
            update_site_option(self::OPTION, $value);
        });
        return $written && self::revision_fresh() === $revision ? 'saved' : 'failed';
    }

    private static function delete(): string
    {
        $done = self::guarded(static function (): void {
            delete_site_option(self::OPTION);
        });
        return $done && self::revision_fresh() === 'none' ? 'deleted' : 'failed';
    }

    /** Runs a write with wpdb errors suppressed, so a failing query is never logged or shown with the token in it. */
    private static function guarded(callable $write): bool
    {
        global $wpdb;

        $previous = $wpdb->suppress_errors(true);
        try {
            $write();
            return true;
        } catch (\Throwable $e) {
            return false;
        } finally {
            $wpdb->suppress_errors($previous);
        }
    }

    /** The updater page; on multisite always the main site's, where the form lives. */
    public static function page_url(): string
    {
        return is_multisite() ? get_admin_url(get_main_site_id(), self::PAGE) : admin_url(self::PAGE);
    }

    private static function finish(string $result): void
    {
        wp_safe_redirect(add_query_arg('sfx_token_result', $result, self::page_url()));
        exit;
    }
}
