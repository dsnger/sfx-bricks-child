<?php

declare(strict_types=1);

namespace SFX\SiteCheck\Checks;

use SFX\HeaderDelivery;
use SFX\SiteCheck\Evidence;
use SFX\SiteCheck\Fetch;
use SFX\SiteCheck\Observations;
use SFX\SiteCheck\RunContext;
use SFX\SiteCheck\Status;
use SFX\SiteCheck\ThemeSwitches;

/**
 * security_headers: the home page's response headers as the browser received
 * them; content is judged, not presence. version_leaks: the installed
 * WordPress version in the home page's generator meta tag and the main
 * feed's generator element, and server/PHP versions in the home page headers.
 */
final class HeaderChecks
{
    /** @return list<array{url:string, target:string, kind:string}> */
    public static function candidates(string $id, RunContext $ctx): array
    {
        // The browser cannot follow a redirect (`redirect: 'manual'`): the server resolves it first.
        $url = self::canonical_home() ?? home_url('/');
        $home = [['url' => $url, 'target' => Observations::target_of($url), 'kind' => 'home']];
        if ($id === 'security_headers') {
            return $home;
        }
        $feed = Observations::feed_url();

        return array_merge($home, [['url' => $feed, 'target' => Observations::target_of($feed), 'kind' => 'feed']]);
    }

    public static function observe(string $id, RunContext $ctx, array $plan, array $seen, array $comparison): array
    {
        return $id === 'security_headers'
            ? self::security_header_facts($plan, $seen, $comparison) + ['delivery' => self::delivery_facts($ctx)]
            : self::version_facts($ctx, $plan, $seen, $comparison);
    }

    public static function grade(string $id, array $facts, RunContext $ctx): array
    {
        return $id === 'security_headers' ? self::grade_security_headers($facts) : self::grade_version_leaks($facts);
    }

    /**
     * home_url('/') after at most two redirects that stay on the site (each URL passing
     * Fetch's guard, so scheme, host and port stay; a fragment dropped); null when one leaves
     * it, a third would be needed, or a request gave no answer ($why: 'redirects' | 'error').
     *
     * @param list<string> $keep header names Fetch returns whole (the delivery part's)
     */
    public static function canonical_home(array $keep = [], ?string &$why = null): ?string
    {
        $url = home_url('/');
        for ($hop = 0; ; $hop++) {
            $r = Fetch::loopback('GET', $url, null, false, $keep);
            if ($r['error'] !== '') {
                $why = 'error';
                return null;
            }
            if (!$r['redirect']) {
                return $url;
            }
            $next = explode('#', self::absolute((string) $r['location'], $url), 2)[0];
            if ($hop === 2 || $next === '' || !Fetch::allowed_url($next)) {
                $why = 'redirects';
                return null;
            }
            $url = $next;
        }
    }

    private static function page_state(?array $obs, bool $feed = false): array
    {
        if ($obs === null) {
            return ['state' => 'unknown', 'reason' => __('not fetched', 'sfxtheme')];
        }
        $r = Observations::response($obs);
        if ($obs['error'] !== '') {
            return ['state' => 'unknown', 'reason' => $obs['error'] === 'timeout' ? __('no answer within 10 seconds', 'sfxtheme') : __('the request failed', 'sfxtheme')];
        }
        if ($r['challenge']) {
            return ['state' => 'unknown', 'reason' => __('a security service answered with a challenge page', 'sfxtheme')];
        }
        if ($r['redirect']) {
            return ['state' => 'unknown', 'reason' => $feed ? __('the feed redirects; redirects are not followed', 'sfxtheme') : __('the home page redirects; redirects are not followed', 'sfxtheme')];
        }
        if ($r['status'] < 200 || $r['status'] >= 300) {
            return ['state' => 'unknown', 'reason' => $feed
                /* translators: %d: HTTP status code */
                ? sprintf(__('the feed answered with status %d', 'sfxtheme'), $r['status'])
                /* translators: %d: HTTP status code */
                : sprintf(__('the home page answered with status %d', 'sfxtheme'), $r['status'])];
        }

        return ['state' => 'ok', 'reason' => ''];
    }

    /**
     * Judged here, from the whole header values (up to 8 KB), so the facts
     * stay small: per line a state — ok | missing | report_only |
     * upgrade_only | present | weak | invalid | cut — and a short detail
     * (the offending value). Rule 4 first: the home page must answer with a
     * non-empty body while the comparison clearly did not serve a page; a
     * header value cut at the bound is `cut`, never ok.
     */
    private static function security_header_facts(array $plan, array $seen, array $comparison): array
    {
        $obs = Observations::preferred($seen[$plan['issued'][0]['url'] ?? ''] ?? []);
        $facts = self::page_state($obs) + ['lines' => []];
        $graded_url = (string) ($plan['issued'][0]['url'] ?? '');
        if ($facts['state'] === 'ok' && trim((string) $obs['body']) === '') {
            $facts = ['state' => 'unknown', 'reason' => __('empty answer', 'sfxtheme'), 'lines' => []];
        } elseif ($facts['state'] === 'ok' && !Evidence::comparison_refused($comparison)) {
            $facts = ['state' => 'unknown', 'reason' => Observations::soft404_text($comparison), 'lines' => []];
        }
        if ($facts['state'] === 'ok') {
            $h = $obs['headers'];
            $cut = $obs['headers_cut'] ?? [];
            $get = static fn(string $name): string => (string) ($h[$name] ?? '');
            $whole = static fn(string ...$names): bool => array_intersect($names, $cut) === [];
            $csp = $get('content-security-policy');
            $facts['lines'] = [
                'strict-transport-security' => $whole('strict-transport-security') ? self::judge_hsts($get('strict-transport-security')) : self::line('cut'),
                'content-security-policy'   => $whole('content-security-policy', 'content-security-policy-report-only') ? self::judge_csp($csp, isset($h['content-security-policy-report-only'])) : self::line('cut'),
                'framing'                   => $whole('x-frame-options', 'content-security-policy') ? self::judge_framing($get('x-frame-options'), $csp) : self::line('cut'),
                'x-content-type-options'    => $whole('x-content-type-options') ? self::judge_nosniff($get('x-content-type-options')) : self::line('cut'),
                'referrer-policy'           => $whole('referrer-policy') ? self::judge_referrer($get('referrer-policy')) : self::line('cut'),
                'permissions-policy'        => $whole('permissions-policy') ? self::judge_permissions($get('permissions-policy')) : self::line('cut'),
            ];
        }

        return $facts + ['url' => $graded_url];
    }

    /** Referrer-Policy tokens browsers know; the last known one counts. */
    private const REFERRER = ['no-referrer', 'no-referrer-when-downgrade', 'origin', 'origin-when-cross-origin', 'same-origin', 'strict-origin', 'strict-origin-when-cross-origin', 'unsafe-url'];

    /** The tokens that keep the full URL from other sites. */
    private const REFERRER_SAFE = ['no-referrer', 'same-origin', 'strict-origin', 'strict-origin-when-cross-origin'];

    /** @return array{0:string, 1:string} state, detail */
    private static function line(string $state, string $detail = ''): array
    {
        return [$state, Observations::short($detail, 100)];
    }

    /**
     * HSTS after RFC 6797 §6.1: directives `name [= token | quoted-string]`
     * separated by `;`, names case-insensitive and not repeated, exactly one
     * `max-age` with a digits-only value. Anything malformed is ignored by
     * browsers, so it is `invalid` here; `max-age=0` is `weak`.
     */
    private static function judge_hsts(string $value): array
    {
        if (trim($value) === '') {
            return self::line('missing');
        }
        $token = '[!#$%&\'*+.^_`|~0-9A-Za-z-]+';
        $directives = [];
        $offset = 0;
        $length = strlen($value);
        while ($offset < $length) {
            if (preg_match('/\G[ \t]*(?:(' . $token . ')(?:[ \t]*=[ \t]*(?:(' . $token . ')|"((?:[^"\\\\]|\\\\.)*)"))?)?[ \t]*(;|$)/', $value, $m, PREG_UNMATCHED_AS_NULL, $offset) !== 1 || $m[0] === '') {
                return self::line('invalid', $value);
            }
            $offset += strlen($m[0]);
            if (($m[1] ?? null) !== null) {
                $name = strtolower($m[1]);
                if (array_key_exists($name, $directives)) {
                    return self::line('invalid', $value);
                }
                // null = no value given; includeSubDomains and preload must not have one.
                $directives[$name] = $m[2] ?? ($m[3] !== null ? stripslashes($m[3]) : null);
                if (in_array($name, ['includesubdomains', 'preload'], true) && $directives[$name] !== null) {
                    return self::line('invalid', $value);
                }
            }
            if (($m[4] ?? '') === '') {
                break;
            }
        }
        $age = $directives['max-age'] ?? null;
        if (!is_string($age) || preg_match('/^\d+$/', $age) !== 1) {
            return self::line('invalid', $value);
        }

        return (int) $age > 0 ? self::line('ok') : self::line('weak', $value);
    }

    /**
     * The policies of a Content-Security-Policy header: a comma separates
     * policies (CSP3 policy list), each enforced on its own.
     *
     * @return list<array<string, list<string>>>
     */
    private static function csp_policies(string $csp): array
    {
        $out = [];
        foreach (explode(',', $csp) as $policy) {
            $directives = self::csp_directives($policy);
            if ($directives !== []) {
                $out[] = $directives;
            }
        }

        return $out;
    }

    /** @return array<string, list<string>> CSP directive => values of one policy; the first of a repeated directive wins */
    private static function csp_directives(string $csp): array
    {
        $out = [];
        foreach (explode(';', $csp) as $part) {
            $tokens = preg_split('/\s+/', trim($part), -1, PREG_SPLIT_NO_EMPTY) ?: [];
            if ($tokens !== []) {
                $name = strtolower(array_shift($tokens));
                $out[$name] = $out[$name] ?? $tokens;
            }
        }

        return $out;
    }

    /**
     * CSP is not graded in detail (owner ruling 2026-10-12): an enforcing
     * policy is `present` (Grün); only the mixed-content rules
     * upgrade-insecure-requests / block-all-mixed-content (the module default
     * is the first) → Hinweis; none or only Report-Only → Gelb.
     */
    private static function judge_csp(string $csp, bool $report_only): array
    {
        $names = [];
        foreach (self::csp_policies($csp) as $policy) {
            $names = array_merge($names, array_keys($policy));
        }
        if ($names === []) {
            return self::line($report_only ? 'report_only' : 'missing');
        }

        return array_diff($names, ['upgrade-insecure-requests', 'block-all-mixed-content']) === [] ? self::line('upgrade_only') : self::line('present');
    }

    /**
     * An enforcing `frame-ancestors` wins over X-Frame-Options (browsers then
     * ignore the latter); only exactly `'none'` or `'self'` counts. Without
     * it: X-Frame-Options DENY or SAMEORIGIN.
     */
    private static function judge_framing(string $xfo, string $csp): array
    {
        // Every enforcing policy with frame-ancestors applies; XFO counts only when none has it.
        $seen = false;
        foreach (self::csp_policies($csp) as $policy) {
            $ancestors = $policy['frame-ancestors'] ?? null;
            if ($ancestors === null) {
                continue;
            }
            $seen = true;
            if (!in_array(strtolower(implode(' ', $ancestors)), ["'none'", "'self'"], true)) {
                return self::line('weak', 'frame-ancestors ' . implode(' ', $ancestors));
            }
        }
        if ($seen) {
            return self::line('ok');
        }
        $xfo = strtolower(trim($xfo));
        if (in_array($xfo, ['deny', 'sameorigin'], true)) {
            return self::line('ok');
        }

        return $xfo === '' ? self::line('missing') : self::line('invalid', 'X-Frame-Options ' . $xfo);
    }

    private static function judge_nosniff(string $value): array
    {
        $value = strtolower(trim($value));
        if ($value === '') {
            return self::line('missing');
        }

        return $value === 'nosniff' ? self::line('ok') : self::line('invalid', $value);
    }

    /** The last recognised token wins (as browsers read a list); only REFERRER_SAFE is ok. */
    private static function judge_referrer(string $value): array
    {
        if (trim($value) === '') {
            return self::line('missing');
        }
        $last = null;
        foreach (explode(',', strtolower($value)) as $token) {
            $token = trim($token);
            if (in_array($token, self::REFERRER, true)) {
                $last = $token;
            }
        }
        if ($last === null) {
            return self::line('invalid', $value);
        }

        return in_array($last, self::REFERRER_SAFE, true) ? self::line('ok') : self::line('weak', $last);
    }

    /** Permissions-Policy is not graded in detail (ruling): present → Grün, missing → Gelb. */
    private static function judge_permissions(string $value): array
    {
        return trim($value) === '' ? self::line('missing') : self::line('present');
    }

    /** Cache signs HeaderDelivery reads besides the module's headers. */
    private const CACHE_SIGNS = ['cf-cache-status', 'age', 'x-cache', 'x-cache-status'];

    /**
     * The server-side delivery part (spec "The check", AC-9): the canonical
     * home URL (at most two redirects, each URL passing Fetch's guard), then
     * through Fetch in one budget: the page cache-busted, plain once more to
     * measure (the resolving request warmed it), style.css and the run's
     * comparison URL. Graded by HeaderDelivery against the cache-busted
     * answer ("consistent with the uncached answer"). Facts only, no bodies.
     */
    private static function delivery_facts(RunContext $ctx): array
    {
        $keep = array_merge(HeaderDelivery::KNOWN, self::CACHE_SIGNS);
        // The resolving requests also warm the cache for the plain request below.
        $url = self::canonical_home($keep, $why);
        if ($url === null) {
            return ['state' => 'unknown', 'reason' => (string) $why];
        }
        $busted = self::delivery_response(Fetch::loopback('GET', $url . (strpos($url, '?') === false ? '?' : '&') . 'sfxcb=' . bin2hex(random_bytes(6)), null, false, $keep));
        $expected = HeaderDelivery::expected_from($busted);
        if ($expected === null) {
            return ['state' => 'unknown', 'reason' => HeaderDelivery::usable($busted, 'page'), 'url' => $url];
        }
        $page = self::delivery_response(Fetch::loopback('GET', $url, null, false, $keep));
        $file = self::delivery_response(Fetch::loopback('GET', get_stylesheet_uri(), null, false, $keep));
        $comparison = self::delivery_response(Fetch::loopback('GET', OutsideChecks::comparison_url('security_headers', $ctx), null, false, $keep));
        $graded = HeaderDelivery::classify($expected, $busted, $page, $file, $comparison);
        $rows = [];
        foreach ($graded['rows'] as $name => $row) {
            if (isset($expected[$name]) || $row['page']['result'] !== 'ok' || $row['file']['result'] !== 'ok') {
                $rows[$name] = $row;
            }
        }

        return ['state' => 'ok', 'reason' => '', 'url' => $url, 'expected' => array_keys($expected), 'cache' => $graded['cache'], 'rows' => $rows, 'page_cache' => \SFX\PageCache::detect()['name']];
    }

    /** A Fetch answer in HeaderDelivery's response contract. */
    public static function delivery_response(array $r): array
    {
        return [
            'status'       => (int) $r['status'],
            'redirect'     => (bool) $r['redirect'],
            'error'        => (string) $r['error'],
            'body'         => (string) $r['body'],
            'content_type' => (string) ($r['headers']['content-type'] ?? ''),
            'challenge'    => (bool) $r['challenge'],
            'headers_all'  => (array) ($r['headers_all'] ?? []),
            'cut'          => (array) ($r['headers_cut'] ?? []),
        ];
    }

    /** A Location against the URL it came from; '' for a form this check does not follow. */
    private static function absolute(string $location, string $base): string
    {
        return \SFX\HeaderDelivery::location($location, $base);
    }

    /** @return list<array{id:string,status:string,label:string}> */
    private static function delivery_findings(array $d): array
    {
        $reasons = [
            'redirects'          => __('the home page redirects off-site or too often', 'sfxtheme'),
            'error'              => __('the request failed or the time for this check ran out', 'sfxtheme'),
            'redirect'           => __('the answer was a redirect', 'sfxtheme'),
            'status'             => __('the answer was not successful', 'sfxtheme'),
            'challenge'          => __('a security service answered with a challenge page', 'sfxtheme'),
            'empty'              => __('empty answer', 'sfxtheme'),
            'not_css'            => __('style.css did not answer with a stylesheet', 'sfxtheme'),
            'no_comparison'      => __('the comparison address gave no usable answer', 'sfxtheme'),
            'soft_404'           => __('every address answers with a page, so the answer proves nothing', 'sfxtheme'),
            'cache_not_observed' => __('cache not observed: the page answer showed no sign of a page cache', 'sfxtheme'),
            'cut'                => __('too long to read completely; not judged', 'sfxtheme'),
            'repeated'           => __('the uncached answer sends it twice, so there is nothing to compare', 'sfxtheme'),
        ];
        $why = static fn(string $code): string => $reasons[$code] ?? $code;
        $prefix = __('Delivery (server-side)', 'sfxtheme') . ': ';
        if (($d['state'] ?? '') !== 'ok') {
            return [Observations::finding('security_headers', 'delivery', Status::UNKNOWN, $prefix . sprintf(
                /* translators: %s: reason */
                __('not checked — %s', 'sfxtheme'),
                $why((string) ($d['reason'] ?? ''))
            ))];
        }
        $rows = (array) ($d['rows'] ?? []);
        if ($rows === []) {
            return [Observations::finding('security_headers', 'delivery', Status::HINT, $prefix . __('the uncached home page sends none of the module\'s headers, so there is nothing to compare', 'sfxtheme'))];
        }
        $findings = [];
        // A reason every row of a column shares is said once, not per header, inside the one finding.
        $shared = [];
        $states = [];
        foreach (['page' => __('cached home page', 'sfxtheme'), 'file' => 'style.css'] as $col => $label) {
            $cells = array_column($rows, $col);
            $reasons_seen = array_unique(array_map(static fn(array $c): string => $c['result'] === 'not_checked' ? (string) $c['reason'] : '', $cells));
            if (count($reasons_seen) === 1 && $reasons_seen[0] !== '') {
                $code = $reasons_seen[0];
                // No page cache seen is no defect: without a red result the finding stays Grün (D28).
                $states[] = $code === 'cache_not_observed' ? Status::GREEN : Status::UNKNOWN;
                $shared[$col] = $label . ': ' . sprintf(
                    /* translators: %s: reason */
                    __('not checked — %s', 'sfxtheme'),
                    $why($code)
                );
            }
        }
        $labels = [
            'missing'    => __('missing', 'sfxtheme'),
            'differs'    => __('differs from the uncached answer (outdated, or another rule changes it)', 'sfxtheme'),
            'still_sent' => __('sent, although the uncached answer does not send it', 'sfxtheme'),
            'conflict'   => __('conflict (sent twice)', 'sfxtheme'),
        ];
        // One finding for both columns: per column the headers grouped by result, so a cause that
        // hits every header is said once (orchestrator msg_9ad801415f33).
        $parts = [];
        $page_red = false;
        $file_red = false;
        $not_judged = false;
        $framing_by_csp = false;
        $other = [];
        // The headers "reach style.css" unless a file cell is red or unmeasured; a hint does not count.
        $file_ok = array_filter($rows, static fn(array $r): bool => ($r['file']['result'] ?? '') === 'not_checked' || \SFX\HeaderDelivery::red((array) $r['file'])) === [];
        foreach (['page' => __('cached home page', 'sfxtheme'), 'file' => 'style.css'] as $col => $label) {
            if (isset($shared[$col])) {
                $parts[] = $shared[$col];
                continue;
            }
            $groups = [];
            foreach ($rows as $name => $row) {
                $cell = (array) $row[$col];
                $result = (string) $cell['result'];
                if ($result === 'ok') {
                    $states[] = Status::GREEN;
                    continue;
                }
                if ($result === 'not_checked') {
                    $states[] = $cell['reason'] === 'cache_not_observed' ? Status::GREEN : Status::UNKNOWN;
                    $groups[sprintf(__('not checked — %s', 'sfxtheme'), $why((string) $cell['reason']))][] = $name;
                    continue;
                }
                $red = \SFX\HeaderDelivery::red($cell);
                $states[] = $red ? Status::RED : Status::GREEN; // compared, not judged (D27, D28)
                $by_csp = !$red && $name === 'x-frame-options' && $result !== 'still_sent';
                $not_judged = $not_judged || (!$red && !$by_csp);
                if (!$red && !$by_csp) {
                    $other[$name] = true;
                }
                $framing_by_csp = $framing_by_csp || $by_csp;
                $page_red = $page_red || ($col === 'page' && $red);
                $file_red = $file_red || ($col === 'file' && $red);
                $groups[$labels[$result] ?? $result][] = $name;
            }
            $text = [];
            foreach ($groups as $what => $names) {
                $text[] = sprintf('%1$s (%2$d): %3$s', $what, count($names), implode(', ', $names));
            }
            $parts[] = $label . ': ' . ($text === [] ? __('all arrive', 'sfxtheme') : implode('; ', $text));
        }
        if ($parts === []) {
            return $findings;
        }
        $summary = $prefix . implode('; ', $parts) . '.';
        if ($not_judged) {
            $summary .= ' ' . __('Shown for information: the risk grading covers only the six protective headers (HSTS, CSP, X-Frame-Options, nosniff, Referrer-Policy, Permissions-Policy); the others and headers sent in addition are compared for delivery, not judged.', 'sfxtheme');
        }
        if ($framing_by_csp) {
            $summary .= ' ' . __('X-Frame-Options is not needed there: the Content-Security-Policy\'s frame-ancestors \'none\' or \'self\' protects against framing.', 'sfxtheme');
        }
        $cache = (string) ($d['page_cache'] ?? '');
        if (!$page_red && $file_red) {
            $summary .= ' ' . __('style.css lacks headers the uncached page sends: the server does not add them to files. Remedy: in Security Header, switch on "Also deliver headers through the .htaccess" (it covers all files); with it on, check that mod_headers is active and that no other rule removes them.', 'sfxtheme');
            if ($cache !== '') {
                /* translators: %s: name of the page cache plugin */
                $summary .= ' ' . sprintf(__('Page cache found: %s.', 'sfxtheme'), $cache);
            }
        }
        if ($page_red) {
            $summary .= ' ' . ($file_ok
                ? __('The headers reach style.css but not the cached home page: the page cache answers from PHP before the theme (e.g. WP Fastest Cache "via php", often behind a proxy where its rewrite rules do not match), or a proxy/CDN keeps older answers.', 'sfxtheme')
                : __('Possible causes: the page cache serves stored pages without these headers, or answers from PHP before the theme, or a proxy/CDN keeps older answers.', 'sfxtheme'));
            $summary .= ' ' . __('Remedy: in Security Header, switch on "Also deliver headers through the .htaccess" (it covers pages the cache serves as files and all files); make the cache\'s rewrite rules work; purge proxy/CDN caches; or set the headers in the server or proxy configuration.', 'sfxtheme');
            if ($cache !== '') {
                /* translators: %s: name of the page cache plugin */
                $summary .= ' ' . sprintf(__('Page cache found: %s.', 'sfxtheme'), $cache);
            }
        }
        $status = Status::worst($states, Status::GREEN);
        if ($status === Status::GREEN) {
            $summary = $prefix . self::delivery_green_line($rows, (array) ($d['expected'] ?? []), $why, count($other), $framing_by_csp);
        }
        // Marked long: the header list plus cause and remedy run past the usual stored-text limit.
        $findings[] = Observations::finding('security_headers', 'delivery-summary', $status, $summary) + ['long' => true];

        return $findings;
    }

    /**
     * The one short line of a delivery part without a red result (D28): where the protective
     * headers arrive, which column was not checked and why, how many other module headers
     * differ — no names, no claim that the difference is harmless.
     */
    private static function delivery_green_line(array $rows, array $expected, callable $why, int $other, bool $framing_by_csp): string
    {
        $arrive = [];
        $skipped = [];
        // The protective headers the uncached answer sends; rows also hold unexpected, absent ones.
        $compared = count(array_intersect($expected, \SFX\HeaderDelivery::PROTECTIVE));
        $named = ['page' => __('cached home page', 'sfxtheme'), 'file' => 'style.css'];
        foreach (['page' => __('the cached home page', 'sfxtheme'), 'file' => 'style.css'] as $col => $label) {
            $reason = '';
            foreach (array_intersect_key($rows, array_flip(\SFX\HeaderDelivery::PROTECTIVE)) as $row) {
                if (($row[$col]['result'] ?? '') === 'not_checked') {
                    $reason = (string) $row[$col]['reason'];
                }
            }
            if ($reason === '') {
                $arrive[] = $label;
            } else {
                /* translators: 1: where (the cached home page or style.css), 2: reason */
                $skipped[] = sprintf(__('%1$s not checked — %2$s', 'sfxtheme'), $named[$col], $why($reason));
            }
        }
        $parts = [];
        if ($arrive !== []) {
            $where = implode(' ' . __('and', 'sfxtheme') . ' ', $arrive);
            // Say only what was compared: all six, some of them, or none (Gate B gblook5r).
            $parts[] = $compared === count(\SFX\HeaderDelivery::PROTECTIVE)
                /* translators: %s: where, e.g. "the cached home page and style.css" */
                ? sprintf(__('the protective headers arrive on %s', 'sfxtheme'), $where)
                : ($compared > 0
                    /* translators: 1: number of protective headers, 2: where */
                    ? sprintf(__('the protective headers the site sends (%1$d of 6) arrive on %2$s', 'sfxtheme'), $compared, $where)
                    /* translators: %s: where */
                    : sprintf(__('delivery matches the uncached answer on %s', 'sfxtheme'), $where));
        }
        $line = implode('; ', array_merge($parts, $skipped)) . '.';
        if ($other > 0) {
            /* translators: %d: number of headers */
            $line .= ' ' . sprintf(__('Other headers of the module that do not arrive there or differ: %d; only the six protective headers are graded.', 'sfxtheme'), $other);
        }
        if ($framing_by_csp) {
            $line .= ' ' . __('X-Frame-Options is not needed there: the Content-Security-Policy\'s frame-ancestors \'none\' or \'self\' protects against framing.', 'sfxtheme');
        }

        return $line;
    }

    private static function grade_security_headers(array $facts): array
    {
        $note = __('Judged by content, on the home page as your browser received it. Delivery to the cached home page and to style.css is measured from the server and compared with the uncached answer.', 'sfxtheme');
        $delivery = self::delivery_findings((array) ($facts['delivery'] ?? ['state' => 'unknown', 'reason' => 'error']));
        if (($facts['state'] ?? '') !== 'ok') {
            $f = Observations::finding('security_headers', '/', Status::UNKNOWN, __('Home page', 'sfxtheme') . ': ' . (string) ($facts['reason'] ?? ''));
            return Observations::result(array_merge([$f], $delivery), Status::UNKNOWN, 'browser', $note);
        }

        $names = [
            'strict-transport-security' => 'Strict-Transport-Security (HSTS)',
            'content-security-policy'   => 'Content-Security-Policy',
            'framing'                   => 'X-Frame-Options / frame-ancestors',
            'x-content-type-options'    => 'X-Content-Type-Options',
            'referrer-policy'           => 'Referrer-Policy',
            'permissions-policy'        => 'Permissions-Policy',
        ];
        // Headers the delivery part found missing on the cached home page at the address the
        // browser graded: the browser's "missing" for them has that cause and is not repeated.
        $delivered = (array) ($facts['delivery'] ?? []);
        // Facts saved before 2026-12-09 have no url: the browser then graded "/".
        $same_url = ($delivered['state'] ?? '') === 'ok' && ($delivered['url'] ?? '') === (string) ($facts['url'] ?? home_url('/'));
        $same_cause = [];
        foreach ($same_url ? (array) ($delivered['rows'] ?? []) : [] as $header => $row) {
            if (($row['page']['result'] ?? '') === 'missing') {
                $same_cause[$header] = true; // framing is judged from two headers: its finding always stays
            }
        }
        $findings = [];
        foreach ($names as $key => $name) {
            [$state, $detail] = array_pad((array) ($facts['lines'][$key] ?? ['missing']), 2, '');
            $detail = (string) $detail;
            if ($state === 'missing' && isset($same_cause[$key])) {
                continue;
            }
            switch ($state) {
                case 'ok':
                    $line = [Status::GREEN, $key === 'framing' ? __('set (X-Frame-Options or CSP frame-ancestors)', 'sfxtheme') : __('set', 'sfxtheme')];
                    break;
                case 'report_only':
                    $line = [Status::YELLOW, __('missing (a Report-Only policy does not protect)', 'sfxtheme')];
                    break;
                case 'upgrade_only':
                    $line = [Status::HINT, __('only mixed-content rules such as the module default upgrade-insecure-requests; a stricter policy is optional', 'sfxtheme')];
                    break;
                case 'weak':
                    $line = [Status::YELLOW, $key === 'strict-transport-security'
                        ? __('present, but without a positive max-age', 'sfxtheme')
                        /* translators: %s: the header value that protects little */
                        : sprintf(__('present, protects little (%s)', 'sfxtheme'), $detail)];
                    break;
                case 'present':
                    $line = [Status::GREEN, __('set — its content is not judged in detail', 'sfxtheme')];
                    break;
                case 'cut':
                    $line = [Status::UNKNOWN, __('too long to read completely; not judged', 'sfxtheme')];
                    break;
                case 'invalid':
                    /* translators: %s: the value that is not recognised */
                    $line = [Status::YELLOW, sprintf(__('present, but not recognised: %s', 'sfxtheme'), $detail)];
                    break;
                default:
                    $line = [Status::YELLOW, __('missing', 'sfxtheme')];
            }
            $findings[] = Observations::finding('security_headers', $key, $line[0], $name . ': ' . $line[1]);
        }

        $result = Observations::result(array_merge($findings, $delivery), Status::GREEN, 'browser', $note);
        // Guidance in mixed states (D28): no browser finding asks for a header, so the steps to
        // fill or switch on headers would ask for what is already set.
        $browser = array_column($findings, 'status');
        if ($result['status'] !== Status::GREEN && array_diff($browser, [Status::GREEN, Status::HINT]) === []) {
            $result['guidance'] = array_intersect(array_column($delivery, 'status'), [Status::RED, Status::UNKNOWN]) !== []
                ? __('The headers are set in Security Header. The delivery finding above names why they do not arrive on cached pages or files, or why it could not be measured, and what to do.', 'sfxtheme')
                : __('The protective headers are set. The findings above name what could still be improved; change it in Security Header if you want to.', 'sfxtheme');
        }

        return $result;
    }

    /**
     * Per source (home, feed) one state: found | clean | absent (feed only:
     * both variants 404/410) | unknown with a reason. Rule 4 wins over the
     * generator marker: a match counts only in a 2xx answer that is no
     * challenge, no redirect and no soft-404 — truncation alone does not
     * void a match within the bytes read. "clean" needs both variants read
     * completely without a match. Header leaks come from the home page.
     */
    private static function version_facts(RunContext $ctx, array $plan, array $seen, array $comparison): array
    {
        $version = (string) ($GLOBALS['wp_version'] ?? '');
        // Server fact: does WordPress itself print a generator tag on the front end?
        // As wp_generator() does: its type filter, then the_generator; has_action() may answer priority 0.
        $type = (string) apply_filters('wp_generator_type', 'xhtml');
        $generator_off = has_action('wp_head', 'wp_generator') === false
            || trim((string) apply_filters('the_generator', get_the_generator($type), $type)) === '';
        $facts = ['sources' => [], 'leaks' => [], 'wpo_version_off' => ThemeSwitches::wp_optimizer('disable_wp_version')];
        $feeds_off = ThemeSwitches::wp_optimizer('disable_feeds');
        // A source the plan did not fetch (rule 6, Locations) stays Nicht prüfbar, with its reason.
        foreach ($plan['skipped'] as $skip) {
            foreach (self::candidates('version_leaks', $ctx) as $c) {
                if ($c['target'] === $skip['target']) {
                    $facts['sources'][] = ['target' => $c['target'], 'kind' => $c['kind'], 'state' => 'unknown', 'reason' => (string) $skip['reason']];
                }
            }
        }
        foreach ($plan['issued'] as $c) {
            $variants = $seen[$c['url']] ?? [];
            $facts['sources'][] = ['target' => $c['target'], 'kind' => $c['kind']] + self::source_state($c['kind'], $variants, $comparison, $version, $generator_off, $feeds_off);
            if ($c['kind'] !== 'home') {
                continue;
            }
            $obs = Observations::preferred($variants);
            // Only a normal answer counts: a challenge or error page may come from another server.
            if (self::page_state($obs)['state'] === 'ok') {
                foreach (['server', 'x-powered-by', 'x-aspnet-version'] as $name) {
                    $value = (string) ($obs['headers'][$name] ?? '');
                    if (preg_match('/\d+\.\d+/', $value) === 1) {
                        $facts['leaks'][$name] = Observations::short($value, 100);
                    }
                }
            }
        }

        return $facts;
    }

    /** @return array{state:string, reason:string} */
    private static function source_state(string $kind, array $variants, array $comparison, string $version, bool $generator_off = false, bool $feeds_off = false): array
    {
        $states = [];
        $reason = '';
        foreach (['busted', 'plain'] as $v) {
            [$state, $why] = self::variant_state($kind, $variants[$v] ?? null, $comparison, $version, $generator_off, $feeds_off);
            $states[] = $state;
            if ($reason === '' && $why !== '') {
                $reason = $why;
            }
        }
        if (in_array('found', $states, true)) {
            return ['state' => 'found', 'reason' => ''];
        }
        if ($states === ['clean', 'clean']) {
            return ['state' => 'clean', 'reason' => ''];
        }
        if (array_diff($states, ['clean', 'off']) === [] && in_array('off', $states, true)) {
            return ['state' => 'off', 'reason' => ''];
        }
        if ($kind === 'feed' && $states === ['gone', 'gone']) {
            return ['state' => 'absent', 'reason' => ''];
        }
        // "Disable Feeds"' own answer, fresh (404/410) or a stored 2xx copy, possibly beside a plain 404/410.
        $off = ['switched_off', 'switched_off_stored'];
        if ($kind === 'feed' && array_diff($states, array_merge($off, ['gone'])) === [] && array_intersect($off, $states) !== []) {
            return ['state' => 'switched_off', 'reason' => '', 'stored' => in_array('switched_off_stored', $states, true)];
        }

        return ['state' => 'unknown', 'reason' => $reason !== '' ? $reason : __('the two fetches did not agree', 'sfxtheme')];
    }

    /** @return array{0:string, 1:string} found | clean | off | gone | switched_off | switched_off_stored | failed, and the reason for failed */
    private static function variant_state(string $kind, ?array $obs, array $comparison, string $version, bool $generator_off = false, bool $feeds_off = false): array
    {
        $state = self::page_state($obs, $kind === 'feed');
        if ($state['state'] !== 'ok') {
            $r = $obs === null ? null : Observations::response($obs);
            // Rule 4 before the status: only a complete, non-empty error page means "not present".
            $gone = $r !== null && !$r['challenge'] && !$r['redirect'] && in_array($r['status'], [404, 410], true)
                && trim($r['body']) !== '' && !$r['truncated'];
            if ($gone && $kind === 'feed' && $feeds_off && Observations::wp_die_xml($r['body'], false)) {
                return ['switched_off', '']; // "Disable Feeds"' own fresh answer
            }
            return [$gone ? 'gone' : 'failed', $gone ? '' : $state['reason']];
        }
        $r = Observations::response($obs);
        if ($r['body'] === '') {
            return ['failed', __('empty answer', 'sfxtheme')];
        }
        // Soft-404 (rule 4): judged as if complete, so a truncated answer still counts its match.
        if (Evidence::classify(['truncated' => false] + $r, $comparison) !== Evidence::OK200) {
            return ['failed', Observations::soft404_text($comparison)];
        }
        if ($version !== '' && self::shows_version($kind, $r['body'], $version, $r['truncated'])) {
            return ['found', ''];
        }
        if ($r['truncated']) {
            // Owner ruling 2026-10-11: Bricks home pages often exceed what is read. When WordPress
            // itself prints no generator (WP Optimizer's switch, or removed), the cut page is judged.
            // Only a part read that WordPress' tag processor reads as an HTML document counts as "no version in the part read".
            $parsed = Observations::html_document($r['body']) !== null;
            return $kind === 'home' && $generator_off && $parsed ? ['off', ''] : ['failed', __('too large to read completely, no version in the part read', 'sfxtheme')];
        }
        // A feed is clean only as a complete, well-formed feed document (rule 4: unparseable).
        $parsed = $kind === 'feed'
            ? in_array(Observations::xml_root($r['body']), ['rss', 'feed', 'rdf'], true) && Observations::well_formed_xml($r['body'])
            : Observations::html_document($r['body']) !== null;

        if (!$parsed && $kind === 'feed' && $feeds_off && Observations::wp_die_xml($r['body'], $r['truncated'])) {
            return ['switched_off_stored', '']; // a 2xx copy of the switch's answer (spec change 2026-12-09)
        }

        return $parsed ? ['clean', ''] : ['failed', $kind === 'feed' ? __('the answer is not a feed', 'sfxtheme') : __('the answer is not an HTML page', 'sfxtheme')];
    }


    /**
     * The installed version in WordPress' own generator: a `<meta name="generator">`
     * whose content starts with "WordPress <version>" (home), or a `<generator>`
     * element naming WordPress with that version (RSS `?v=`, Atom `version=""`).
     */
    private static function shows_version(string $kind, string $body, string $version, bool $truncated = false): bool
    {
        $exact = '(?<![0-9.])' . preg_quote($version, '/') . '(?![0-9]|\.[0-9])';
        if ($kind === 'feed') {
            foreach (Observations::feed_generators($body, $truncated) as $generator) {
                if (stripos($generator, 'wordpress') !== false && preg_match('/' . $exact . '/', $generator) === 1) {
                    return true;
                }
            }
            return false;
        }
        // Home: the parsed generator meta tag (exact name, entities decoded, comments ignored).
        foreach (Observations::html_document($body)['meta'] ?? [] as $a) {
            if (strtolower(trim($a['name'] ?? '')) === 'generator'
                && preg_match('/^\s*WordPress\s+' . $exact . '/i', $a['content'] ?? '') === 1) {
                return true;
            }
        }

        return false;
    }

    private static function grade_version_leaks(array $facts): array
    {
        $note = __('The home page and the main feed as your browser received them. Only WordPress\' own generator tags count; asset ?ver= parameters are not checked.', 'sfxtheme');
        $findings = [];
        foreach ($facts['sources'] ?? [] as $s) {
            $target = (string) ($s['target'] ?? '');
            $where = ($s['kind'] ?? '') === 'feed' ? __('generator element of the feed', 'sfxtheme') : __('generator meta tag of the home page', 'sfxtheme');
            switch ($s['state'] ?? '') {
                case 'found':
                    /* translators: %s: where the version was found */
                    $findings[] = Observations::finding('version_leaks', $target, Status::YELLOW, $target . ' — ' . sprintf(__('shows the installed WordPress version (%s)', 'sfxtheme'), $where));
                    break;
                case 'clean':
                    $findings[] = Observations::finding('version_leaks', $target, Status::GREEN, $target . ' — ' . __('WordPress version not found in the sources checked', 'sfxtheme'));
                    break;
                case 'off':
                    // Grün when this theme's WP Optimizer removes the version (owner ruling 2026-10-11: the
                    // theme knows its own switch); otherwise Hinweis — the server sees its admin context only.
                    $findings[] = !empty($facts['wpo_version_off'])
                        ? Observations::finding('version_leaks', $target, Status::GREEN, $target . ' — ' . __('the WordPress version is removed by this theme\'s WP Optimizer; no version in the part read', 'sfxtheme'))
                        : Observations::finding('version_leaks', $target, Status::HINT, $target . ' — ' . __('According to the WordPress setting no version tag is printed; the page is too large to read completely, and no version was in the part read', 'sfxtheme'));
                    break;
                case 'absent':
                    $findings[] = Observations::finding('version_leaks', $target, Status::GREEN, $target . ' — ' . __('feed not present', 'sfxtheme'));
                    break;
                case 'switched_off':
                    $findings[] = Observations::finding('version_leaks', $target, Status::GREEN, $target . ' — ' . (empty($s['stored'])
                        ? __('feed switched off by this theme\'s WP Optimizer', 'sfxtheme')
                        : __('feed switched off by this theme\'s WP Optimizer. A page cache still serves a stored copy of that answer with status 200; purge the page cache once.', 'sfxtheme')));
                    break;
                default:
                    $findings[] = Observations::finding('version_leaks', $target, Status::UNKNOWN, $target . ' — ' . (string) ($s['reason'] ?? ''));
            }
        }
        foreach ($facts['leaks'] ?? [] as $name => $value) {
            /* translators: 1: header name, 2: header value */
            $findings[] = Observations::finding('version_leaks', (string) $name, Status::HINT, sprintf(__('%1$s reveals a version: %2$s', 'sfxtheme'), $name, $value));
        }

        return Observations::result($findings, Status::UNKNOWN, 'browser', $note);
    }
}
