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
check(strpos($html, 'not checked: the request timed out') !== false && strpos($html, 'do not take effect') === false, 'file not measured → its reason, no server diagnosis');

echo "PASS: security-header-admin-page-test\n";
