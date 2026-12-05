<?php

declare(strict_types=1);

namespace SFX;

/**
 * Credential-safe records of GitHub updater failures. Stores only
 * {code, category, revision, time}; never a response body, header or token.
 * Blocking categories (auth, not_found, forbidden) also write a rejection
 * bound to the revision it was seen on; transient ones never touch it.
 */
final class UpdaterStatus
{
    public const FAILURE_OPTION   = 'sfx_github_updater_last_error';
    public const REJECTION_OPTION = 'sfx_github_updater_rejection';

    private const BLOCKING = ['auth', 'not_found', 'forbidden'];

    public static function classify(int $code, array $headers, string $body): string
    {
        if ($code === 401) {
            return 'auth';
        }
        if ($code === 404) {
            return 'not_found';
        }
        if ($code === 429) {
            return 'rate_limited';
        }
        if ($code === 403) {
            $headers = array_change_key_case($headers, CASE_LOWER);
            $decoded = json_decode($body, true);
            $message = is_array($decoded) && is_string($decoded['message'] ?? null) ? $decoded['message'] : '';
            if ((string) ($headers['x-ratelimit-remaining'] ?? '') === '0' || stripos($message, 'rate limit') !== false) {
                return 'rate_limited';
            }
            return 'forbidden';
        }
        return 'unexpected';
    }

    public static function record(string $category, int $code, string $revision): void
    {
        $entry = ['code' => $code, 'category' => $category, 'revision' => $revision, 'time' => time()];
        update_site_option(self::FAILURE_OPTION, $entry);
        if (in_array($category, self::BLOCKING, true)) {
            update_site_option(self::REJECTION_OPTION, $entry);
        }
    }

    public static function clear(): void
    {
        delete_site_option(self::FAILURE_OPTION);
        delete_site_option(self::REJECTION_OPTION);
    }

    public static function blocking_rejection(string $current_revision): ?array
    {
        $entry = self::valid(get_site_option(self::REJECTION_OPTION, false));
        return $entry !== null && $entry['revision'] === $current_revision ? $entry : null;
    }

    public static function last_failure(): ?array
    {
        return self::valid(get_site_option(self::FAILURE_OPTION, false));
    }

    public static function message(string $category): string
    {
        switch ($category) {
            case 'auth':
                return __('GitHub rejected the access token. Check the token in the theme settings.', 'sfxtheme');
            case 'not_found':
                return __('The theme repository was not found or the token cannot see it.', 'sfxtheme');
            case 'forbidden':
                return __('The access token lacks permission to read the theme repository.', 'sfxtheme');
            case 'rate_limited':
                return __('GitHub rate limit reached. The check is retried later.', 'sfxtheme');
            case 'invalid_response':
                return __('GitHub returned a response the updater could not read.', 'sfxtheme');
            case 'transport':
                return __('GitHub could not be reached. The check is retried later.', 'sfxtheme');
            default:
                return __('GitHub returned an unexpected response.', 'sfxtheme');
        }
    }

    public static function log(string $category, int $code): void
    {
        error_log("SFX theme updater: HTTP {$code}, {$category}");
    }

    /** An old-format value (code/message/time) has no category and counts as absent. */
    private static function valid($entry): ?array
    {
        return is_array($entry) && isset($entry['category'], $entry['revision'], $entry['code'], $entry['time']) ? $entry : null;
    }
}
