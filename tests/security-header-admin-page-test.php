<?php

declare(strict_types=1);

/**
 * The Security Header page (plan Task 6): the switch, disabled with its
 * reason where the theme does not write; the status panel from the stored
 * state, escaped at output; an unchecked write with the manual undo text;
 * the snippets; no request on page load.
 */

require __DIR__ . '/support/security-header-admin-stubs.php';

use SFX\SecurityHeader\AdminPage;
use SFX\SecurityHeader\ServerSync;

$htaccess = $GLOBALS['root'] . '/.htaccess';
$foreign = "# BEGIN WordPress\nRewriteEngine On\n# END WordPress\n";

function page(): string
{
    $GLOBALS['requests'] = [];
    ob_start();
    AdminPage::render_page();
    $out = ob_get_clean();
    check($GLOBALS['requests'] === [], 'no request on page load');

    return $out;
}

/** The switch's <input> tag. */
function switch_input(string $html): string
{
    preg_match('/<input type="checkbox" name="' . ServerSync::SWITCH . '"[^>]*>/', $html, $m);

    return $m[0] ?? '';
}

// ---------------------------------------------------------------- Apache, fresh
reset_state($foreign);
enable(true, false);
$html = page();
check(switch_input($html) !== '' && strpos(switch_input($html), 'disabled') === false, 'Apache: switch enabled');
check(strpos($html, 'Not checked yet') !== false && strpos($html, 'None (switch off)') !== false, 'fresh state shown');
check(strpos($html, 'name="action" value="sfx_security_header_check"') !== false, 'Check now form present');
check(strpos($html, 'add_header') === false && strpos($html, 'Apache: add these lines') === false, 'no snippet while the theme can write');

// ---------------------------------------------------------------- nginx
$GLOBALS['is_apache'] = false;
$GLOBALS['is_nginx'] = true;
$html = page();
check(strpos(switch_input($html), 'disabled="disabled"') !== false, 'nginx: switch disabled');
check(strpos($html, 'Your server runs nginx') !== false, 'nginx: reason shown');
check(strpos($html, 'add_header X-Frame-Options &quot;SAMEORIGIN&quot; always;') !== false, 'nginx snippet shown');
check(strpos($html, 'Apache: add these lines') === false, 'nginx: no Apache snippet');
$GLOBALS['is_nginx'] = false;
$html = page();
check(strpos($html, 'could not be recognised') !== false && strpos($html, 'Apache: add these lines') !== false && strpos($html, 'add_header') !== false, 'unknown server: reason, both snippets');
$GLOBALS['is_apache'] = true;
$GLOBALS['multisite'] = true;
$html = page();
check(strpos(switch_input($html), 'disabled="disabled"') !== false && strpos($html, 'multisite') !== false && strpos($html, 'add_header') !== false, 'multisite: disabled, both snippets');
$GLOBALS['multisite'] = false;

// ---------------------------------------------------------------- write started, never checked
reset_state($foreign);
enable();
$GLOBALS['opts'][ServerSync::STATE] = ['last' => ['result' => 'write_started', 'reason' => '', 'time' => time(), 'since' => time(), 'trigger' => 'settings']];
$html = page();
check(strpos($html, 'Not checked — run Check now') !== false, 'write_started → not checked, run Check now');
check(strpos($html, 'delete the lines from &quot;# BEGIN SFX Security Headers&quot; to &quot;# END SFX Security Headers&quot; in ' . htmlspecialchars($htaccess)) !== false, 'manual undo text with the path');

// ---------------------------------------------------------------- escaping
reset_state($foreign);
enable();
$GLOBALS['opts'][ServerSync::STATE] = [
    'last'  => ['result' => 'refused', 'reason' => 'cannot_check', 'seen' => '<script>alert(1)</script>', 'time' => time(), 'since' => time()],
    'check' => ['time' => time(), 'url' => 'https://site.test/"><script>alert(2)</script>', 'result' => 'checked', 'reason' => '', 'cache' => 'observed', 'comparison_reason' => '',
        'rows' => ['x-frame-options' => ['page' => ['result' => '<img src=x onerror=alert(3)>', 'reason' => ''], 'file' => ['result' => 'ok', 'reason' => '']]]],
];
$GLOBALS['opts']['sfx_csp'] = '</code><script>alert(4)</script>';
$html = page();
check(strpos($html, '<script>alert') === false && strpos($html, '<img src=x') === false, 'stored values never reach the page unescaped');
check(strpos($html, '&lt;script&gt;alert(1)&lt;/script&gt;') !== false, 'seen value shown escaped');
check(strpos($html, 'Apache: add these lines') !== false, 'refused write → Apache snippet as the manual path');

// ---------------------------------------------------------------- red cached page with cause text, other lines
reset_state("Header always set X-Frame-Options \"DENY\"\nHeader bogus\n" . $foreign);
enable(true, false);
$GLOBALS['opts'][ServerSync::STATE] = ['check' => ['time' => time(), 'url' => 'https://site.test/', 'result' => 'checked', 'reason' => '', 'cache' => 'observed', 'comparison_reason' => '',
    'rows' => ['x-frame-options' => ['page' => ['result' => 'missing', 'reason' => ''], 'file' => ['result' => 'missing', 'reason' => '']]]]];
$html = page();
check(strpos($html, 'Switch on &quot;Also deliver headers through the .htaccess&quot;') !== false, 'switch off + missing → switch remedy first');
check(strpos($html, 'Line 1: X-Frame-Options') !== false && strpos($html, 'Line 2: not recognised') !== false, 'other header lines listed with line numbers');

// ---------------------------------------------------------------- partial after-write result, file-only shortfall
reset_state($foreign);
enable();
$GLOBALS['opts'][ServerSync::STATE] = ['last' => ['result' => 'written', 'reason' => '', 'time' => time(), 'trigger' => 'settings', 'server_may_not_apply' => false,
    'file' => ['x-frame-options' => ['result' => 'missing', 'reason' => ''], 'referrer-policy' => ['result' => 'ok', 'reason' => '']]],
    'check' => ['time' => time(), 'url' => 'https://site.test/', 'result' => 'checked', 'reason' => '', 'cache' => 'observed', 'comparison_reason' => '',
    'rows' => ['x-frame-options' => ['page' => ['result' => 'ok', 'reason' => ''], 'file' => ['result' => 'missing', 'reason' => '']]]]];
$html = page();
check(strpos($html, 'After the write, on style.css: missing: x-frame-options') !== false, 'a partial after-write result is shown in red');
check(strpos($html, 'do not take effect on files here') !== false, 'page fine, file short, switch on → file-specific cause');
// Risk pass gbhc8m3q: an unmeasured file cell keeps its reason and gets no configuration diagnosis.
$GLOBALS['opts'][ServerSync::STATE]['check']['rows']['x-frame-options']['file'] = ['result' => 'not_checked', 'reason' => 'timeout'];
unset($GLOBALS['opts'][ServerSync::STATE]['last']);
$html = page();
check(strpos($html, 'style.css: not checked — the request timed out') !== false && strpos($html, 'do not take effect') === false, 'file not measured → its reason (once above the table), no server diagnosis');

// ---------------------------------------------------------------- conrizon.com 2026-12-09: only neutral headers missing → not red
$six = ['strict-transport-security' => ['max-age=31536000'], 'content-security-policy' => ["default-src 'self'; frame-ancestors 'self'"], 'x-content-type-options' => ['nosniff'],
    'referrer-policy' => ['strict-origin-when-cross-origin'], 'permissions-policy' => ['camera=()']]; // x-frame-options left out: CSP covers it
$all = $six + ['x-frame-options' => ['SAMEORIGIN'], 'cross-origin-opener-policy' => ['unsafe-none'], 'cross-origin-resource-policy' => ['cross-origin'], 'access-control-allow-methods' => ['GET, POST']];
$mk = static fn (array $h, string $type): array => ['status' => 200, 'redirect' => false, 'error' => '', 'body' => 'x', 'content_type' => $type, 'challenge' => false, 'headers_all' => $h, 'cut' => []];
$graded = \SFX\HeaderDelivery::classify(array_map(static fn ($v) => $v[0], $all), $mk($all, 'text/html'), $mk($six, 'text/html'), $mk($six, 'text/css'), ['status' => 404, 'redirect' => false, 'error' => '', 'challenge' => false]);
reset_state($foreign);
enable();
$GLOBALS['opts'][ServerSync::STATE] = ['last' => ['result' => 'written', 'reason' => '', 'time' => time(), 'trigger' => 'settings', 'server_may_not_apply' => false,
    'file' => array_column(array_map(static fn ($n, $r) => [$n, $r['file']], array_keys($graded['rows']), $graded['rows']), 1, 0)],
    'check' => ['time' => time(), 'url' => 'https://site.test/', 'result' => 'checked', 'reason' => ''] + $graded];
$html = page();
check(strpos($html, '<td class="sfx-status-red">') === false && strpos($html, '<span class="sfx-status-red">After the write') === false && strpos($html, 'After the write, on style.css: missing') !== false, 'conrizon: neutral headers missing, XFO covered by CSP → nothing red in the panel');
check(strpos($html, 'compared for delivery, not judged') !== false, 'conrizon: the hint says why');
check(strpos($html, '<td class="sfx-status-muted">missing (neutral)</td>') !== false, 'the missing ones are still listed, muted and marked neutral');
check(substr_count($html, 'not checked — ') === 1 && strpos($html, 'not checked: ') === false, 'the shared reason once above the table, cells say only "not checked"');
// Same answer without CSP frame-ancestors: XFO missing is red again.
$six['content-security-policy'] = ["default-src 'self'"];
$all['content-security-policy'] = ["default-src 'self'"];
$graded = \SFX\HeaderDelivery::classify(array_map(static fn ($v) => $v[0], $all), $mk($all, 'text/html'), $mk($six + ['age' => ['5']], 'text/html'), $mk($six, 'text/css'), ['status' => 404, 'redirect' => false, 'error' => '', 'challenge' => false]);
$GLOBALS['opts'][ServerSync::STATE]['check'] = ['time' => time(), 'url' => 'https://site.test/', 'result' => 'checked', 'reason' => ''] + $graded;
$html = page();
check(strpos($html, '<td class="sfx-status-red">missing</td>') !== false, 'XFO missing without frame-ancestors → red');
// A check that measured nothing is shown plainly.
$GLOBALS['opts'][ServerSync::STATE] = ['check' => ['time' => time(), 'url' => 'https://site.test/', 'result' => 'not_checked', 'reason' => 'origin']];
$html = page();
check(strpos($html, '<p>Not checked: ') !== false && strpos($html, 'class="sfx-status-red">Not checked') === false, 'nothing measured → not red');

// Gate B gbhr7k2q: "none arrived on style.css" follows the same red rule.
$GLOBALS['opts'][ServerSync::STATE] = ['last' => ['result' => 'written', 'reason' => '', 'time' => time(), 'trigger' => 'settings', 'server_may_not_apply' => true,
    'file' => ['strict-transport-security' => ['result' => 'missing', 'reason' => '', 'weakens' => true]]]];
$html = page();
check(strpos($html, '<span class="sfx-status-red">None of the headers arrived on style.css') !== false, 'all missing, a protective one among them → red');
$GLOBALS['opts'][ServerSync::STATE]['last']['file'] = ['cross-origin-opener-policy' => ['result' => 'missing', 'reason' => '', 'weakens' => false]];
$html = page();
check(strpos($html, '<span>None of the headers arrived on style.css') !== false, 'only neutral ones expected and missing → not red');

echo "PASS: security-header-admin-page-test\n";
