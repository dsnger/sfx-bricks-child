<?php

declare(strict_types=1);

/**
 * SFX\HeaderDelivery: the delivery table of the spec ("The check"), the
 * usable-evidence rules on every surface, value-aware cache evidence, and the
 * per-header 8 KB cut. SFX\PageCache: which page cache is active.
 */

require_once __DIR__ . '/../inc/Challenge.php';
require_once __DIR__ . '/../inc/HeaderDelivery.php';
require_once __DIR__ . '/../inc/PageCache.php';

use SFX\HeaderDelivery as D;

function check($condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
}

function resp(array $headers = [], array $over = []): array
{
    $all = [];
    foreach ($headers as $name => $v) {
        $all[strtolower($name)] = is_array($v) ? $v : [$v];
    }

    return $over + ['status' => 200, 'redirect' => false, 'error' => '', 'body' => '<html>page</html>', 'content_type' => 'text/html', 'challenge' => false, 'headers_all' => $all, 'cut' => []];
}

$expected = ['x-frame-options' => 'SAMEORIGIN', 'x-content-type-options' => 'nosniff', 'content-security-policy' => "default-src 'self'"];
$hit = ['cf-cache-status' => 'HIT'];
$ref = resp($expected);
$css = static fn (array $h, array $o = []) => resp($h, $o + ['body' => 'body{}', 'content_type' => 'text/css; charset=UTF-8']);
$refused = ['status' => 404, 'redirect' => false, 'error' => '', 'challenge' => false];

function row(array $out, string $name, string $res): string
{
    return $out['rows'][$name][$res]['result'];
}

function reason(array $out, string $name, string $res): string
{
    return $out['rows'][$name][$res]['reason'];
}

// ---------------------------------------------------------------- KNOWN
check(in_array('content-security-policy', D::KNOWN, true) && in_array('x-permitted-cross-domain-policies', D::KNOWN, true) && count(D::KNOWN) === 15, 'KNOWN lists the module\'s 15 headers');

// ---------------------------------------------------------------- green with a cache hit
$out = D::classify($expected, $ref, resp($expected + $hit), $css($expected), $refused);
check($out['cache'] === 'observed', 'CF HIT is cache evidence');
foreach ($expected as $n => $v) {
    check(row($out, $n, 'page') === 'ok' && row($out, $n, 'file') === 'ok', "green {$n}");
}
check(row($out, 'permissions-policy', 'page') === 'ok', 'expected absent and absent → ok');

// ---------------------------------------------------------------- a reference that sends a header twice proves nothing
$out = D::classify($expected, resp(['content-security-policy' => ["default-src 'self'", 'frame-ancestors none']] + $expected), resp($expected + $hit), $css($expected), $refused);
check(row($out, 'content-security-policy', 'page') === 'not_checked' && reason($out, 'content-security-policy', 'page') === 'repeated', 'repeated in the reference → not checked, never ok');

// ---------------------------------------------------------------- table rows
$out = D::classify($expected, $ref, resp(['x-frame-options' => 'SAMEORIGIN'] + $hit), $css([]), $refused);
check(row($out, 'x-content-type-options', 'page') === 'missing', 'missing on cached page');
check(row($out, 'x-frame-options', 'file') === 'missing', 'missing on static file');

$out = D::classify($expected, $ref, resp(['x-frame-options' => 'DENY'] + $expected + $hit), $css($expected), $refused);
check(row($out, 'x-frame-options', 'page') === 'differs', 'different value → differs');

$out = D::classify($expected, $ref, resp($expected + $hit + ['permissions-policy' => 'camera=()']), $css($expected), $refused);
check(row($out, 'permissions-policy', 'page') === 'still_sent', 'header not expected but present → still_sent');

$out = D::classify($expected, $ref, resp(['x-frame-options' => ['SAMEORIGIN', 'SAMEORIGIN']] + $expected + $hit), $css($expected), $refused);
check(row($out, 'x-frame-options', 'page') === 'conflict', 'two identical values → conflict');

// ---------------------------------------------------------------- cache evidence, value-aware
foreach (['DYNAMIC', 'BYPASS', 'MISS'] as $v) {
    $out = D::classify($expected, $ref, resp($expected + ['cf-cache-status' => $v, 'last-modified' => 'Tue, 08 Dec 2026 10:00:00 GMT']), $css($expected), $refused);
    check($out['cache'] === 'not_observed', "CF {$v} is no cache evidence");
    check(row($out, 'x-frame-options', 'page') === 'not_checked' && reason($out, 'x-frame-options', 'page') === 'cache_not_observed', "no green page row with CF {$v}");
    check(row($out, 'x-frame-options', 'file') === 'ok', "file rows unaffected by cache evidence ({$v})");
}
$out = D::classify($expected, $ref, resp(['x-frame-options' => 'SAMEORIGIN']), $css($expected), $refused);
check(row($out, 'content-security-policy', 'page') === 'missing', 'red stays red without cache evidence');
$out = D::classify($expected, $ref, resp($expected, ['body' => "<html></html>\n<!-- WP Fastest Cache file was created in 0.1 seconds -->"]), $css($expected), $refused);
check($out['cache'] === 'observed', 'WP Fastest Cache comment is cache evidence');
$out = D::classify($expected, $ref, resp($expected + ['x-cache' => 'HIT from proxy']), $css($expected), $refused);
check($out['cache'] === 'observed', 'X-Cache HIT is cache evidence');
$out = D::classify($expected, $ref, resp($expected + ['age' => '120']), $css($expected), $refused);
check($out['cache'] === 'observed', 'Age > 0 is cache evidence');
$out = D::classify($expected, $ref, resp($expected + ['age' => '0', 'x-cache' => 'MISS']), $css($expected), $refused);
check($out['cache'] === 'not_observed', 'Age 0 and X-Cache MISS are not');

// ---------------------------------------------------------------- comparison (catch-all)
check(D::catch_all($refused) === false, '404 comparison → refused');
check(D::catch_all(['status' => 301, 'redirect' => true, 'error' => '', 'challenge' => false]) === false, 'redirect comparison → refused');
check(D::catch_all(['status' => 200, 'redirect' => false, 'error' => '', 'challenge' => false]) === true, '200 comparison → catch-all');
foreach ([401, 429, 500, 503] as $s) {
    check(D::catch_all(['status' => $s, 'redirect' => false, 'error' => '', 'challenge' => false]) === null, "{$s} comparison → inconclusive");
}
check(D::catch_all(['status' => 403, 'redirect' => false, 'error' => '', 'challenge' => true]) === null, 'challenged 403 comparison → no answer');
check(D::catch_all(['status' => 0, 'redirect' => false, 'error' => 'timeout', 'challenge' => false]) === null, 'failed comparison → no answer');

$out = D::classify($expected, $ref, resp($expected + $hit), $css($expected), ['status' => 200, 'redirect' => false, 'error' => '', 'challenge' => false]);
check(row($out, 'x-frame-options', 'page') === 'not_checked' && reason($out, 'x-frame-options', 'page') === 'soft_404', 'maintenance page answering everything → soft_404');
check(row($out, 'x-frame-options', 'file') === 'ok', 'file rows still judged on a catch-all site');
$out = D::classify($expected, $ref, resp($expected + $hit), $css($expected), ['status' => 429, 'redirect' => false, 'error' => '', 'challenge' => false]);
check(reason($out, 'x-frame-options', 'page') === 'no_comparison' && strpos($out['comparison_reason'], '429') !== false, 'inconclusive comparison named with its status');

// ---------------------------------------------------------------- what is red (story's fifth change record, conrizon.com 2026-12-09)
// The six protective headers, as a hand-kept .htaccess sends them; the PHP answer adds eight neutral ones.
$six = [
    'strict-transport-security' => 'max-age=31536000',
    'content-security-policy'   => "default-src 'self'; frame-ancestors 'self'",
    'x-frame-options'           => 'SAMEORIGIN',
    'x-content-type-options'    => 'nosniff',
    'referrer-policy'           => 'strict-origin-when-cross-origin',
    'permissions-policy'        => 'camera=()',
];
$neutral = [
    'cross-origin-embedder-policy'             => 'unsafe-none',
    'cross-origin-embedder-policy-report-only' => 'unsafe-none',
    'cross-origin-opener-policy'               => 'unsafe-none',
    'cross-origin-opener-policy-report-only'   => 'unsafe-none',
    'cross-origin-resource-policy'             => 'cross-origin',
    'access-control-allow-methods'             => 'GET, POST',
    'access-control-allow-headers'             => 'Content-Type',
    'x-permitted-cross-domain-policies'        => 'none',
];
$php = $six + $neutral;
$red_cells = static function (array $out): array {
    $red = [];
    foreach ($out['rows'] as $name => $row) {
        foreach ($row as $col => $cell) {
            if (D::red($cell)) {
                $red[] = "{$name}/{$col}";
            }
        }
    }
    return $red;
};
$out = D::classify($php, resp($php), resp($six + $hit), $css($six), $refused);
check(row($out, 'cross-origin-embedder-policy', 'page') === 'missing' && row($out, 'access-control-allow-methods', 'file') === 'missing', 'conrizon: the neutral ones are still reported missing');
check($red_cells($out) === [], 'conrizon: only neutral headers missing → nothing red: ' . implode(', ', $red_cells($out)));
$out = D::classify($php, resp($php), resp($six), $css($six), $refused);
check($red_cells($out) === [], 'conrizon without a cache sign → nothing red either');
check(reason($out, 'strict-transport-security', 'page') === 'cache_not_observed', '…the six on the page are "cache not observed"');

$drop = static fn (array $h, string $n): array => array_diff_key($h, [$n => 1]);
foreach (array_keys($six) as $n) {
    if ($n === 'x-frame-options') {
        continue;
    }
    $out = D::classify($php, resp($php), resp($drop($six, $n) + $hit), $css($six), $refused);
    check($red_cells($out) === ["{$n}/page"], "protective {$n} missing on the cached page → red");
    $out = D::classify($php, resp($php), resp($six + $hit), $css([$n => 'other'] + $six), $refused);
    check($red_cells($out) === ["{$n}/file"], "protective {$n} differing on style.css → red");
}
$out = D::classify($php, resp($php), resp(['strict-transport-security' => ['max-age=1', 'max-age=1']] + $six + $hit), $css($six), $refused);
check($red_cells($out) === ['strict-transport-security/page'], 'protective header twice → red');

// Framing: X-Frame-Options missing is covered only by one uncut CSP whose frame-ancestors are 'none' or 'self'.
$out = D::classify($php, resp($php), resp($drop($six, 'x-frame-options') + $hit), $css($six), $refused);
check($red_cells($out) === [], "XFO missing, CSP frame-ancestors 'self' arrives → not red");
$csp_none = $six;
$csp_none['content-security-policy'] = "frame-ancestors 'none'";
$out = D::classify($csp_none, resp($csp_none), resp($drop($csp_none, 'x-frame-options') + $hit), $css($csp_none), $refused);
check($red_cells($out) === [], "frame-ancestors 'none' covers too");
$csp_wild = $six;
$csp_wild['content-security-policy'] = "default-src 'self'; frame-ancestors *";
$out = D::classify($csp_wild, resp($csp_wild), resp($drop($csp_wild, 'x-frame-options') + $hit), $css($csp_wild), $refused);
check($red_cells($out) === ['x-frame-options/page'], 'frame-ancestors * does not cover a missing XFO');
$no_fa = $six;
$no_fa['content-security-policy'] = "default-src 'self'";
$out = D::classify($no_fa, resp($no_fa), resp($drop($no_fa, 'x-frame-options') + $hit), $css($no_fa), $refused);
check($red_cells($out) === ['x-frame-options/page'], 'CSP without frame-ancestors does not cover a missing XFO');
$mixed = $six;
$mixed['content-security-policy'] = "frame-ancestors 'self', frame-ancestors https://evil.test";
$out = D::classify($mixed, resp($mixed), resp($drop($mixed, 'x-frame-options') + $hit), $css($mixed), $refused);
check($red_cells($out) === ['x-frame-options/page'], 'a second policy with another frame-ancestors does not cover');
$out = D::classify($php, resp($php), resp($drop($six, 'x-frame-options') + $hit, ['cut' => ['content-security-policy']]), $css($six), $refused);
check(in_array('x-frame-options/page', $red_cells($out), true), 'a cut CSP does not cover a missing XFO');

// Still sent (one field) is never red, of any header; neutral differs is not red.
$out = D::classify($drop($php, 'strict-transport-security'), resp($drop($php, 'strict-transport-security')), resp($php + $hit), $css($php), $refused);
check(row($out, 'strict-transport-security', 'page') === 'still_sent' && $red_cells($out) === [], 'still sent → not red');
$out = D::classify($php, resp($php), resp(['cross-origin-resource-policy' => 'same-origin'] + $php + $hit), $css($php), $refused);
check(row($out, 'cross-origin-resource-policy', 'page') === 'differs' && $red_cells($out) === [], 'neutral header differs → not red');
check(D::red(['result' => 'missing', 'reason' => '']) && !D::red(['result' => 'ok', 'reason' => '']), 'a stored cell without the mark keeps the earlier rule');

// ---------------------------------------------------------------- usable evidence
check(D::usable(resp(), 'page') === '', 'plain page usable');
check(D::usable(resp([], ['body' => '']), 'page') === 'empty', 'empty page');
check(D::usable(resp([], ['status' => 503]), 'page') === 'status', '503 page');
check(D::usable(resp([], ['status' => 301, 'redirect' => true]), 'page') === 'redirect', 'redirect');
check(D::usable(resp([], ['status' => 0, 'error' => 'timeout']), 'page') === 'error', 'timeout');
check(D::usable(resp([], ['challenge' => true]), 'page') === 'challenge', 'challenge');
check(D::usable($css([]), 'file') === '', 'css file usable');
check(D::usable($css([], ['body' => '']), 'file') === 'empty', 'empty style.css');
check(D::usable(resp(), 'file') === 'not_css', 'html answer for style.css');

$out = D::classify($expected, $ref, resp($expected + $hit), resp($expected), $refused);
check(row($out, 'x-frame-options', 'file') === 'not_checked' && reason($out, 'x-frame-options', 'file') === 'not_css', 'maintenance html for style.css → not_checked');
$out = D::classify($expected, $ref, resp([], ['challenge' => true]), $css($expected), $refused);
check(reason($out, 'x-frame-options', 'page') === 'challenge' && $out['cache'] === 'unknown', 'challenged page → not_checked, cache unknown');

// ---------------------------------------------------------------- 8 KB cut, per header
$long_a = str_repeat('a', 8192) . 'X';
$long_b = str_repeat('a', 8192) . 'Y';
$exp_long = ['content-security-policy' => $long_a, 'x-frame-options' => 'SAMEORIGIN'];
$cut_resp = resp(['content-security-policy' => substr($long_b, 0, 8192), 'x-frame-options' => 'SAMEORIGIN'] + $hit, ['cut' => ['content-security-policy']]);
$out = D::classify($exp_long, $ref, $cut_resp, $css(['x-frame-options' => 'SAMEORIGIN']), $refused);
check(row($out, 'content-security-policy', 'page') === 'not_checked' && reason($out, 'content-security-policy', 'page') === 'cut', 'cut value never ok');

// Site Check: reference with a cut CSP and a complete X-Frame-Options.
$reference = resp(['content-security-policy' => substr($long_a, 0, 8192), 'x-frame-options' => 'SAMEORIGIN'], ['cut' => ['content-security-policy']]);
$exp = D::expected_from($reference);
check($exp !== null && $exp['x-frame-options'] === 'SAMEORIGIN', 'expected_from keeps complete values');
$out = D::classify($exp, $reference, resp(['content-security-policy' => substr($long_a, 0, 8192), 'x-frame-options' => 'SAMEORIGIN'] + $hit), $css([]), $refused);
check(reason($out, 'content-security-policy', 'file') === 'cut', 'CSP cut in the reference → not_checked');
check(row($out, 'x-frame-options', 'file') === 'missing', 'complete XFO missing on the file → red');

check(D::expected_from(resp([], ['status' => 0, 'error' => 'timeout'])) === null, 'timed-out reference → null');
check(D::expected_from(resp([], ['challenge' => true])) === null, 'challenged reference → null');
check(array_keys(D::expected_from(resp(['x-frame-options' => 'DENY', 'server' => 'Apache']))) === ['x-frame-options'], 'only KNOWN headers expected');

// ---------------------------------------------------------------- redirect Location (risk pass gbhc8m3q)
$base = 'https://site.test/blog/?x=1';
foreach ([
    'de/' => 'https://site.test/blog/de/', '/de/' => 'https://site.test/de/', '../de/' => 'https://site.test/de/',
    './' => 'https://site.test/blog/', '?lang=de' => 'https://site.test/blog/?lang=de', '//cdn.test/a' => 'https://cdn.test/a',
    'http://other.test/' => 'http://other.test/', '' => '',
] as $loc => $want) {
    check(D::location($loc, $base) === $want, "Location '{$loc}' → {$want}");
}

// ---------------------------------------------------------------- PageCache
$GLOBALS['test_active'] = [];
function get_option($name, $default = false)
{
    return $name === 'active_plugins' ? $GLOBALS['test_active'] : $default;
}
check(\SFX\PageCache::detect()['kind'] === 'none', 'no cache plugin');
$GLOBALS['test_active'] = ['akismet/akismet.php', 'wp-fastest-cache/wpFastestCache.php'];
check(\SFX\PageCache::detect() === ['name' => 'WP Fastest Cache', 'kind' => 'files'], 'WP Fastest Cache serves files');
$GLOBALS['test_active'] = ['litespeed-cache/litespeed-cache.php'];
check(\SFX\PageCache::detect()['kind'] === 'server', 'LiteSpeed Cache is a server cache');

echo "PASS: header-delivery-test\n";
