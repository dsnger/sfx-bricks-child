<?php

declare(strict_types=1);

namespace SFX\SecurityHeader;

/**
 * Proof that an answer came from this site's PHP, not from a CDN or proxy
 * cache (D18), the canonical frontend URL, and the theme's own requests in
 * the HeaderDelivery response contract.
 */
final class Origin
{
    public const PARAM = 'sfx-hc';
    public const HEADER = 'X-SFX-Origin-Check';
    private const TTL = 600;
    private const MAX = 5;
    private const BODY_LIMIT = 65536;

    /** A new token, kept beside at most four other unexpired ones; never replaces another's. */
    public static function issue(): string
    {
        try {
            $state = ServerSync::stored(); // fresh: never write back a cached state without the pause
        } catch (\RuntimeException $e) {
            return bin2hex(random_bytes(8)); // not stored: never echoed, so the check fails closed
        }
        $now = time();
        $tokens = array_filter((array) ($state['tokens'] ?? []), static fn ($expiry) => (int) $expiry > $now);
        arsort($tokens);
        $tokens = array_slice($tokens, 0, self::MAX - 1, true);
        $token = bin2hex(random_bytes(8));
        $tokens[$token] = $now + self::TTL;
        $state['tokens'] = $tokens;
        update_option(ServerSync::STATE, $state, false);

        return $token;
    }

    /** The token to echo for this request, or null: only an exact, unexpired, issued one. */
    public static function echo_value(): ?string
    {
        $given = $_GET[self::PARAM] ?? null;
        if (!is_string($given) || $given === '') {
            return null;
        }
        $now = time();
        $state = (array) get_option(ServerSync::STATE, []);
        foreach ((array) ($state['tokens'] ?? []) as $token => $expiry) {
            if ((int) $expiry > $now && hash_equals((string) $token, $given)) {
                return (string) $token;
            }
        }

        return null;
    }

    /** Hooked on send_headers. */
    public static function echo_header(): void
    {
        $token = self::echo_value();
        if ($token !== null && !headers_sent()) {
            header(self::HEADER . ': ' . $token);
        }
    }

    /**
     * home_url('/'), following at most two redirects that keep scheme, host
     * and port (Polylang's / → /de/), to a 200 page.
     *
     * @return array{url: ?string, reason: string}
     */
    public static function canonical_url(): array
    {
        $url = home_url('/');
        $origin = self::origin_of($url);
        for ($hop = 0; $hop <= 2; $hop++) {
            $r = self::fetch($url);
            if ($r['status'] === 200 && $r['error'] === '') {
                return ['url' => $url, 'reason' => ''];
            }
            if (!$r['redirect'] || $hop === 2) {
                return ['url' => null, 'reason' => $r['redirect'] ? 'too_many_redirects' : ($r['error'] !== '' ? $r['error'] : 'HTTP ' . $r['status'])];
            }
            $next = self::absolute((string) ($r['headers_all']['location'][0] ?? ''), $url);
            if ($next === '' || self::origin_of($next) !== $origin) {
                return ['url' => null, 'reason' => 'off_site_redirect'];
            }
            $url = $next;
        }

        return ['url' => null, 'reason' => 'too_many_redirects'];
    }

    /** One request in the HeaderDelivery response contract: no cookies, no redirects, values as lists cut at 8 KB. */
    public static function fetch(string $url): array
    {
        $response = wp_remote_get($url, [
            'redirection' => 0,
            'timeout'     => 10,
            'sslverify'   => apply_filters('https_local_ssl_verify', false),
            'cookies'     => [],
        ]);
        if (is_wp_error($response)) {
            $message = $response->get_error_message();

            return ['status' => 0, 'redirect' => false, 'error' => stripos($message, 'timed out') !== false ? 'timeout' : 'network', 'body' => '', 'content_type' => '', 'challenge' => false, 'headers_all' => [], 'cut' => []];
        }
        $raw = wp_remote_retrieve_headers($response);
        $raw = is_object($raw) && method_exists($raw, 'getAll') ? $raw->getAll() : (array) $raw;
        $all = [];
        $cut = [];
        $scalar = [];
        foreach ($raw as $name => $values) {
            $name = strtolower((string) $name);
            foreach ((array) $values as $value) {
                $value = (string) $value;
                if (strlen($value) > \SFX\HeaderDelivery::CUT) {
                    $value = substr($value, 0, \SFX\HeaderDelivery::CUT);
                    $cut[$name] = true;
                }
                $all[$name][] = $value;
            }
            $scalar[$name] = implode(', ', $all[$name] ?? []);
        }
        $status = (int) wp_remote_retrieve_response_code($response);
        $body = substr((string) wp_remote_retrieve_body($response), 0, self::BODY_LIMIT);

        return [
            'status'       => $status,
            'redirect'     => $status >= 300 && $status < 400,
            'error'        => '',
            'body'         => $body,
            'content_type' => $scalar['content-type'] ?? '',
            'challenge'    => \SFX\Challenge::detected($scalar, $body),
            'headers_all'  => $all,
            'cut'          => array_keys($cut),
        ];
    }

    /** $url with this request's query parameter appended. */
    public static function with_param(string $url, string $name, string $value): string
    {
        return $url . (strpos($url, '?') === false ? '?' : '&') . $name . '=' . rawurlencode($value);
    }

    private static function origin_of(string $url): string
    {
        $p = parse_url($url);
        $scheme = strtolower((string) ($p['scheme'] ?? ''));
        $port = $p['port'] ?? ($scheme === 'https' ? 443 : 80);

        return $scheme . '://' . strtolower((string) ($p['host'] ?? '')) . ':' . $port;
    }

    private static function absolute(string $location, string $base): string
    {
        if ($location === '') {
            return '';
        }
        if (preg_match('#^https?://#i', $location) === 1) {
            return $location;
        }
        $p = parse_url($base);
        $root = $p['scheme'] . '://' . $p['host'] . (isset($p['port']) ? ':' . $p['port'] : '');
        if (strpos($location, '//') === 0) {
            return $p['scheme'] . ':' . $location;
        }

        return $root . ($location[0] === '/' ? $location : '/' . $location);
    }
}
