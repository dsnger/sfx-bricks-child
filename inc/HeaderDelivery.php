<?php

declare(strict_types=1);

namespace SFX;

/**
 * Grades whether the module's security headers arrive on a cached page and
 * on a static file, by one table for the Security Header page and Site Check
 * (spec "The check"). Pure: it gets the responses, it requests nothing.
 *
 * Response contract (every producer): status int, redirect bool, error string,
 * body string, content_type string, challenge bool, headers_all (lower-case
 * name => list of values, each cut at 8 KB), cut (names whose value was cut).
 */
final class HeaderDelivery
{
    /** Every header the Security Header module can send, lower case. */
    public const KNOWN = [
        'strict-transport-security',
        'content-security-policy',
        'content-security-policy-report-only',
        'permissions-policy',
        'x-frame-options',
        'x-content-type-options',
        'cross-origin-embedder-policy',
        'cross-origin-embedder-policy-report-only',
        'cross-origin-opener-policy',
        'cross-origin-opener-policy-report-only',
        'cross-origin-resource-policy',
        'access-control-allow-methods',
        'access-control-allow-headers',
        'referrer-policy',
        'x-permitted-cross-domain-policies',
    ];

    /** The headers whose loss weakens a site: the ones the Site Check's browser part grades. */
    public const PROTECTIVE = [
        'strict-transport-security',
        'content-security-policy',
        'x-frame-options',
        'x-content-type-options',
        'referrer-policy',
        'permissions-policy',
    ];

    /** Results that are red when they weaken protection; still_sent never does (story's fifth change record). */
    private const WEAKENING = ['missing', 'differs', 'conflict'];

    public const CUT = 8192;

    /**
     * Is this delivery cell red? Its 'weakens' mark from classify(); a cell stored before
     * the mark existed keeps the earlier rule until the next check (spec D27).
     */
    public static function red(array $cell): bool
    {
        return (bool) ($cell['weakens'] ?? in_array($cell['result'] ?? '', ['missing', 'differs', 'still_sent', 'conflict'], true));
    }

    /** '' when the response is evidence, else why not. $kind: page|file (style.css). */
    /**
     * A redirect's Location resolved against the full URL it came from (RFC 3986 § 5.2: absolute,
     * scheme-relative, root-relative, query-only and path-relative with dot segments); '' when
     * empty or the base has no scheme and host. Shared by the module page and the Site Check.
     */
    public static function location(string $location, string $base): string
    {
        $location = trim($location);
        $b = parse_url($base);
        if ($location === '' || !isset($b['scheme'], $b['host'])) {
            return '';
        }
        if (preg_match('#^https?://#i', $location) === 1) {
            return $location;
        }
        if (strpos($location, '//') === 0) {
            return $b['scheme'] . ':' . $location;
        }
        $root = $b['scheme'] . '://' . $b['host'] . (isset($b['port']) ? ':' . $b['port'] : '');
        $base_path = (string) ($b['path'] ?? '') ?: '/';
        $cut = strcspn($location, '?#');
        $path = substr($location, 0, $cut);
        $tail = substr($location, $cut);
        if ($path === '') {
            return $root . $base_path . ($tail === '' || $tail[0] === '#' ? (isset($b['query']) ? '?' . $b['query'] : '') : '') . $tail;
        }
        if ($path[0] !== '/') {
            $path = substr($base_path, 0, (int) strrpos($base_path, '/') + 1) . $path;
        }
        $out = [];
        $segments = explode('/', $path);
        foreach ($segments as $i => $seg) {
            if ($seg === '.' || $seg === '..') {
                if ($seg === '..' && count($out) > 1) {
                    array_pop($out);
                }
                if ($i === count($segments) - 1) {
                    $out[] = ''; // "a/.." and "a/." end in a slash
                }
                continue;
            }
            $out[] = $seg;
        }

        return $root . implode('/', $out) . $tail;
    }

    public static function usable(array $resp, string $kind): string
    {
        $status = (int) ($resp['status'] ?? 0);
        if (($resp['error'] ?? '') !== '' || $status === 0) {
            return 'error';
        }
        if (!empty($resp['redirect']) || ($status >= 300 && $status < 400)) {
            return 'redirect';
        }
        if ($status < 200 || $status >= 300) {
            return 'status';
        }
        if (!empty($resp['challenge'])) {
            return 'challenge';
        }
        if (($resp['body'] ?? '') === '') {
            return 'empty';
        }
        if ($kind === 'file' && stripos((string) ($resp['content_type'] ?? ''), 'css') === false) {
            return 'not_css';
        }

        return '';
    }

    /**
     * Does the site answer any path with a page? false: the comparison was
     * refused (3xx, or 4xx but 401/429, as Evidence::comparison_refused());
     * true: a 2xx page; null: no usable answer (error, challenge, 401, 429, 5xx).
     */
    public static function catch_all(array $comparison): ?bool
    {
        $s = (int) ($comparison['status'] ?? 0);
        if (($comparison['error'] ?? '') !== '' || !empty($comparison['challenge']) || $s === 0) {
            return null;
        }
        if (!empty($comparison['redirect']) || ($s >= 300 && $s < 500 && !in_array($s, [401, 429], true))) {
            return false;
        }

        return $s >= 200 && $s < 300 ? true : null;
    }

    /** Site Check's expected set: the KNOWN headers of a usable uncached answer, or null. */
    public static function expected_from(array $reference): ?array
    {
        if (self::usable($reference, 'page') !== '') {
            return null;
        }
        $expected = [];
        foreach (self::KNOWN as $name) {
            $values = $reference['headers_all'][$name] ?? [];
            if ($values !== []) {
                $expected[$name] = (string) $values[0];
            }
        }

        return $expected;
    }

    /**
     * @param array<string, string> $expected lower-case name => value that should arrive; other KNOWN names should not
     * @return array{cache: string, comparison_reason: string, rows: array<string, array{page: array{result: string, reason: string}, file: array{result: string, reason: string}}>}
     */
    public static function classify(array $expected, array $reference, array $page, array $file, array $comparison): array
    {
        $catch_all = self::catch_all($comparison);
        $page_reason = $catch_all === null ? 'no_comparison' : ($catch_all ? 'soft_404' : self::usable($page, 'page'));
        $file_reason = self::usable($file, 'file');
        $cache = $page_reason !== '' ? 'unknown' : (self::cache_hit($page) ? 'observed' : 'not_observed');

        $rows = [];
        foreach (self::KNOWN as $name) {
            foreach (['page' => [$page, $page_reason], 'file' => [$file, $file_reason]] as $res => [$resp, $why]) {
                if ($why !== '') {
                    $rows[$name][$res] = ['result' => 'not_checked', 'reason' => $why];
                    continue;
                }
                $result = self::grade($name, $expected, $reference, $resp);
                if ($result['result'] === 'ok' && $res === 'page' && $cache === 'not_observed') {
                    $result = ['result' => 'not_checked', 'reason' => 'cache_not_observed'];
                }
                $result['weakens'] = in_array($result['result'], self::WEAKENING, true) && in_array($name, self::PROTECTIVE, true)
                    && !($name === 'x-frame-options' && self::framed_by_csp($resp));
                $rows[$name][$res] = $result;
            }
        }
        $s = (int) ($comparison['status'] ?? 0);
        $comparison_reason = $catch_all === null ? ($comparison['error'] ?? '') . (!empty($comparison['challenge']) ? ' challenge' : '') . ($s > 0 ? ' HTTP ' . $s : '') : '';

        return ['cache' => $cache, 'comparison_reason' => trim($comparison_reason), 'rows' => $rows];
    }

    /** @return array{result: string, reason: string} */
    private static function grade(string $name, array $expected, array $reference, array $resp): array
    {
        $values = $resp['headers_all'][$name] ?? [];
        $wanted = array_key_exists($name, $expected);
        if (in_array($name, $resp['cut'] ?? [], true) || ($wanted && in_array($name, $reference['cut'] ?? [], true))) {
            return ['result' => 'not_checked', 'reason' => 'cut'];
        }
        if ($wanted && count($reference['headers_all'][$name] ?? []) > 1) {
            return ['result' => 'not_checked', 'reason' => 'repeated']; // the uncached answer itself sends it twice
        }
        if (count($values) > 1) {
            return ['result' => 'conflict', 'reason' => ''];
        }
        if (!$wanted) {
            return ['result' => $values === [] ? 'ok' : 'still_sent', 'reason' => ''];
        }
        if ($values === []) {
            return ['result' => 'missing', 'reason' => ''];
        }

        return ['result' => trim((string) $values[0]) === trim($expected[$name]) ? 'ok' : 'differs', 'reason' => ''];
    }

    /**
     * Framing is protected by CSP alone: exactly one uncut CSP field in which every policy
     * with frame-ancestors lists exactly 'none' or 'self', and one has it — the rule of the
     * Site Check's framing finding, mirrored here since the Security Header page may not call it.
     */
    private static function framed_by_csp(array $resp): bool
    {
        $csp = $resp['headers_all']['content-security-policy'] ?? [];
        if (count($csp) !== 1 || in_array('content-security-policy', $resp['cut'] ?? [], true)) {
            return false;
        }
        $seen = false;
        foreach (explode(',', (string) $csp[0]) as $policy) {
            foreach (explode(';', $policy) as $directive) {
                $tokens = preg_split('/\s+/', strtolower(trim($directive)), -1, PREG_SPLIT_NO_EMPTY);
                if (($tokens[0] ?? '') !== 'frame-ancestors') {
                    continue;
                }
                if (!in_array(implode(' ', array_slice($tokens, 1)), ["'none'", "'self'"], true)) {
                    return false;
                }
                $seen = true;
                break; // only the first frame-ancestors of a policy counts
            }
        }

        return $seen;
    }

    /** Positive evidence that a cache answered; MISS, BYPASS, DYNAMIC and Last-Modified are none. */
    private static function cache_hit(array $page): bool
    {
        $h = $page['headers_all'] ?? [];
        if (strtoupper(trim((string) ($h['cf-cache-status'][0] ?? ''))) === 'HIT') {
            return true;
        }
        foreach ($h as $name => $values) {
            if (strpos($name, 'x-cache') === 0 && stripos(trim((string) ($values[0] ?? '')), 'HIT') === 0) {
                return true;
            }
        }
        if ((int) ($h['age'][0] ?? 0) > 0) {
            return true;
        }

        return strpos((string) ($page['body'] ?? ''), '<!-- WP Fastest Cache file was created') !== false;
    }
}
