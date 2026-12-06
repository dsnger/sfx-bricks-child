<?php

declare(strict_types=1);

namespace SFX;

/**
 * Storage and form handling for the GitHub access token the updater sends.
 * The token lives in one network option, sealed with libsodium secretbox under a key
 * derived from the auth salt (the envelope format of the SFX plugins), together with a
 * plain revision that changes on every save; it never goes into a redirect, log, record or error.
 */
final class UpdaterToken
{
    public const OPTION = 'sfx_github_updater_token';

    private const PAGE = 'themes.php?page=theme-updater-debug';

    private const NONCE_BYTES = 24;
    /** secretbox adds a 16-byte MAC to a 1–255-byte token. */
    private const CIPHER_MIN = 17;
    private const CIPHER_MAX = 271;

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

    /** 'absent' | 'readable' | 'unreadable' (a row that does not open: other keys, a v0.44.0 plain record, damage). */
    public static function state(): string
    {
        $missing = new \stdClass(); // a stored value can be false or null too
        $stored = get_site_option(self::OPTION, $missing);
        if ($stored === $missing) {
            return 'absent';
        }
        return self::usable($stored) === null ? 'unreadable' : 'readable';
    }

    /** The site key, derived from the auth salt as in the SFX plugins. */
    private static function key(): string
    {
        return hash_hkdf('sha256', wp_salt('auth'), 32, 'sfx_bricks_child_github_token/v1', '');
    }

    /**
     * Whether wp_salt('auth') takes both halves from wp-config.php; otherwise WordPress keeps them in the
     * database next to the envelope. Mirrors core's choice: a constant counts only if set, unique among the
     * security constants and not the placeholder; AUTH_* falls back to SECRET_*, then to the database.
     */
    public static function salts_in_config(): bool
    {
        $values = [];
        foreach (['AUTH', 'SECURE_AUTH', 'LOGGED_IN', 'NONCE', 'SECRET'] as $first) {
            foreach (['KEY', 'SALT'] as $second) {
                if (defined("{$first}_{$second}")) {
                    $values["{$first}_{$second}"] = (string) constant("{$first}_{$second}");
                }
            }
        }
        $counts = array_count_values($values);
        // Core's own placeholder string, in its own text domain, as wp_salt() compares it.
        $placeholders = ['put your unique phrase here', __('put your unique phrase here')];
        // Truthy like core's check: '' and '0' do not count.
        $config = static fn(string $name): bool => (bool) ($values[$name] ?? '')
            && $counts[$values[$name]] === 1 && !in_array($values[$name], $placeholders, true);
        return ($config('AUTH_KEY') || $config('SECRET_KEY')) && ($config('AUTH_SALT') || $config('SECRET_SALT'));
    }

    private static function kid(string $key): string
    {
        return substr(hash_hmac('sha256', 'kid', $key), 0, 16);
    }

    /** A fresh nonce for every seal. Throws when random_bytes() or sodium does; save() reports that. */
    private static function seal(string $token, string $revision): array
    {
        $key = self::key();
        $nonce = random_bytes(self::NONCE_BYTES);
        return [
            'v' => 1,
            'kid' => self::kid($key),
            'nonce' => base64_encode($nonce),
            'cipher' => base64_encode(sodium_crypto_secretbox($token, $nonce, $key)),
            'revision' => $revision,
        ];
    }

    /**
     * ['token', 'revision'] if $value is an envelope sealed with this site's key; anything else
     * (absent, a v0.44.0 plain record, another key, damage) counts as no token. Never throws or warns.
     */
    private static function usable($value): ?array
    {
        if (!is_array($value) || count($value) !== 5) {
            return null;
        }
        foreach (['v', 'kid', 'nonce', 'cipher', 'revision'] as $k) {
            if (!array_key_exists($k, $value)) {
                return null;
            }
        }
        if ($value['v'] !== 1 || !is_string($value['kid']) || !is_string($value['nonce']) || !is_string($value['cipher'])
            || !is_string($value['revision']) || $value['revision'] === '') {
            return null;
        }
        $nonce = self::base64($value['nonce']);
        $cipher = self::base64($value['cipher']);
        if ($nonce === null || $cipher === null || strlen($nonce) !== self::NONCE_BYTES
            || strlen($cipher) < self::CIPHER_MIN || strlen($cipher) > self::CIPHER_MAX) {
            return null;
        }
        try {
            $key = self::key();
            if (!hash_equals(self::kid($key), $value['kid'])) {
                return null;
            }
            $token = sodium_crypto_secretbox_open($cipher, $nonce, $key);
        } catch (\Throwable $e) {
            return null;
        }
        return is_string($token) ? ['token' => $token, 'revision' => $value['revision']] : null;
    }

    /** Canonical base64 only, so one envelope has one spelling. */
    private static function base64(string $value): ?string
    {
        $raw = base64_decode($value, true);
        return $raw !== false && base64_encode($raw) === $value ? $raw : null;
    }

    /**
     * Revision straight from the database, past every cache. 'none' = no usable record
     * (row absent or malformed, as revision() reads it), null = the query failed (state unknown).
     */
    public static function revision_fresh(): ?string
    {
        $raw = self::fresh_var('meta_value', 'option_value');
        if ($raw === false) {
            return null;
        }
        return self::usable($raw === null ? null : maybe_unserialize($raw))['revision'] ?? 'none';
    }

    /**
     * Whether the row exists, whatever it holds, straight from the database; null = the query failed.
     * Counted, because get_var() also returns null for a row whose value is empty.
     */
    private static function row_exists_fresh(): ?bool
    {
        $count = self::fresh_var('COUNT(*)', 'COUNT(*)');
        return $count === false ? null : (int) $count > 0;
    }

    /** One column of this option's row, past every cache; false = the query failed. */
    private static function fresh_var(string $network_column, string $site_column)
    {
        global $wpdb;

        if (is_multisite()) {
            $sql = "SELECT {$network_column} FROM {$wpdb->sitemeta} WHERE meta_key = %s AND site_id = %d";
            $raw = $wpdb->get_var($wpdb->prepare($sql, self::OPTION, get_current_network_id()));
        } else {
            $sql = "SELECT {$site_column} FROM {$wpdb->options} WHERE option_name = %s";
            $raw = $wpdb->get_var($wpdb->prepare($sql, self::OPTION));
        }
        return $wpdb->last_error === '' ? $raw : false;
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

        try {
            $value = self::seal($token, bin2hex(random_bytes(8)));
        } catch (\Throwable $e) {
            return 'encrypt_failed'; // never a plain fallback
        }
        $revision = $value['revision'];
        // Fresh read-back, not the write's return value: a cached or swallowed failure must not count as saved,
        // and the read-back decrypts, so a stored value that does not open is not saved either.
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
        // The row itself must be gone: an unreadable record also reads as revision 'none'.
        return $done && self::row_exists_fresh() === false ? 'deleted' : 'failed';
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
