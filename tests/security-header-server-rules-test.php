<?php

declare(strict_types=1);

/**
 * SecurityHeader ServerRules: the Apache block and the nginx snippet carry
 * the visitor's headers literally and can never add a directive (AC-7, the
 * abuse path); hand-written Header lines are listed (AC-11); HeaderSet equals
 * what PHP sent before the split.
 */

$test_options = [];

function get_option($name, $default = false)
{
    global $test_options;

    return array_key_exists($name, $test_options) ? $test_options[$name] : $default;
}

function esc_url_raw($url)
{
    return $url;
}

require_once __DIR__ . '/../inc/HeaderDelivery.php';
require_once __DIR__ . '/../inc/SecurityHeader/HeaderSet.php';
require_once __DIR__ . '/../inc/SecurityHeader/ServerRules.php';

use SFX\SecurityHeader\HeaderSet;
use SFX\SecurityHeader\ServerRules;

function check($condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
}

$filesmatch = '<FilesMatch "(?i)^(?!.*\.(php[0-9]?|phtml|phar)(\.|$)).*\.[^.]+$">';

// ---------------------------------------------------------------- block shape
$r = ServerRules::apache(['X-Frame-Options' => 'SAMEORIGIN', 'Referrer-Policy' => 'strict-origin-when-cross-origin', 'Permissions-Policy' => '']);
check($r['refused'] === [], 'plain values accepted');
check($r['lines'] === [
    '# Written by the SFX Bricks Child theme (Security Header). Delete these lines to undo.',
    '<IfModule mod_headers.c>',
    $filesmatch,
    'Header unset X-Frame-Options',
    'Header always set X-Frame-Options "SAMEORIGIN"',
    'Header unset Referrer-Policy',
    'Header always set Referrer-Policy "strict-origin-when-cross-origin"',
    '</FilesMatch>',
    '</IfModule>',
], 'block lines: unset + always set per header, empty values left out');
check(preg_match('~' . str_replace('~', '\~', substr($filesmatch, 13, -2)) . '~', 'style.css') === 1, 'FilesMatch admits style.css');
foreach (['index.php', 'index.PHP', 'x.php.jpg', 'x.phtml', 'x.phar', 'x.php7', 'noext'] as $name) {
    check(preg_match('~' . str_replace('~', '\~', substr($filesmatch, 13, -2)) . '~', $name) === 0, "FilesMatch excludes {$name}");
}

// ---------------------------------------------------------------- escaping and refusal (abuse path)
$r = ServerRules::apache(['Content-Security-Policy' => "script-src 'self' \"x\" \\ %{HOME}e 100%"]);
check($r['refused'] === [] && in_array('Header always set Content-Security-Policy "script-src \'self\' \\"x\\" \\\\ %%{HOME}e 100%%"', $r['lines'], true), 'quote, backslash and % escaped literally');

$pp = 'geolocation=(self "https://maps.example")';
$r = ServerRules::apache(['Permissions-Policy' => $pp]);
check($r['refused'] === [] && in_array('Header always set Permissions-Policy "geolocation=(self \\"https://maps.example\\")"', $r['lines'], true), 'quoted-origin Permissions-Policy written with \\"');

foreach ([
    'newline'      => ['Content-Security-Policy', "default-src 'self'\nHeader set X-Evil 1", 'sfx_csp'],
    'cr'           => ['Content-Security-Policy', "a\rb", 'sfx_csp'],
    'non-ascii'    => ['Permissions-Policy', 'camera=(self "https://bücher.example")', 'sfx_permissions_policy'],
    'env expansion'=> ['Content-Security-Policy', 'default-src ${HOME}', 'sfx_csp'],
    'expr'         => ['X-Frame-Options', '  expr=%{REQUEST_URI}', 'sfx_x_frame_options'],
    'long'         => ['Content-Security-Policy', str_repeat('a', 8001), 'sfx_csp'],
    'hsts'         => ['Strict-Transport-Security', 'max-age=1; includeSubDomains" env=x', 'sfx_hsts_max_age'],
] as $case => [$name, $value, $setting]) {
    $r = ServerRules::apache(['X-Content-Type-Options' => 'nosniff', $name => $value]);
    check(($r['refused'][$name] ?? '') === $setting, "refused ({$case}) names {$setting}");
}
$r = ServerRules::apache(['Strict-Transport-Security' => 'max-age=63072000; includeSubDomains; preload']);
check($r['refused'] === [], 'valid HSTS accepted');

// ---------------------------------------------------------------- nginx
$n = ServerRules::nginx(['X-Frame-Options' => 'SAMEORIGIN', 'Content-Security-Policy' => 'default-src $x', 'Permissions-Policy' => $pp, 'Referrer-Policy' => "a\\b", 'X-Test' => 'é', 'Long' => str_repeat('a', 4001), 'Empty' => '']);
check($n['lines'] === ['add_header X-Frame-Options "SAMEORIGIN" always;'], 'nginx writes only literal-safe values');
check(array_keys($n['left_out']) === ['Content-Security-Policy', 'Permissions-Policy', 'Referrer-Policy', 'X-Test', 'Long'], 'nginx names what it left out');

// ---------------------------------------------------------------- other Header lines
$file = "# BEGIN SFX Security Headers\nHeader always set X-Frame-Options \"SAMEORIGIN\"\n# END SFX Security Headers\n"
    . "Header always set X-Frame-Options DENY\n"
    . "  header unset content-security-policy\n"
    . "Header set X-Powered-By none\n"
    . "Header bogus\n"
    . "Header onsuccess append Referrer-Policy x\n";
$other = ServerRules::other_header_lines($file, 'SFX Security Headers');
check($other === [
    ['line' => 4, 'name' => 'X-Frame-Options', 'recognised' => true],
    ['line' => 5, 'name' => 'content-security-policy', 'recognised' => true],
    ['line' => 7, 'name' => '', 'recognised' => false],
    ['line' => 8, 'name' => 'Referrer-Policy', 'recognised' => true],
], 'own block skipped, foreign module headers listed, unparsable listed, other headers ignored');

check(ServerRules::hash(['a', 'b']) === hash('sha256', "a\nb"), 'hash of the lines');

// ---------------------------------------------------------------- HeaderSet equals the pre-split output
$test_options = ['sfx_csp' => "default-src 'self'", 'sfx_csp_report_uri' => 'https://ex.test/csp', 'sfx_permissions_policy' => 'camera=()', 'sfx_restrict_sensitive_browser_features' => true, 'sfx_hsts_include_subdomains' => true];
$h = HeaderSet::visitor();
check($h['Content-Security-Policy'] === "default-src 'self' report-uri https://ex.test/csp; report-to https://ex.test/csp;", 'CSP with report uri');
check($h['Strict-Transport-Security'] === 'max-age=63072000; includeSubDomains', 'HSTS');
check($h['Permissions-Policy'] === 'camera=(), geolocation=(), microphone=()', 'restricted features');
check(count($h) === 15, 'all 15 headers present');
$test_options = ['sfx_disable_csp_header' => true, 'sfx_disable_hsts_header' => true];
$h = HeaderSet::visitor();
check(!isset($h['Content-Security-Policy']) && !isset($h['Strict-Transport-Security']) && !isset($h['Permissions-Policy']), 'disabled headers absent');

echo "PASS: security-header-server-rules-test\n";
