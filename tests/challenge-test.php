<?php

declare(strict_types=1);

/**
 * SFX\Challenge: the WAF/CDN challenge detector shared by Site Check and
 * Security Header. Observations::challenge() must keep answering the same.
 */

require_once __DIR__ . '/../inc/Challenge.php';
require_once __DIR__ . '/../inc/SiteCheck/Observations.php';

function assert_same($expected, $actual, string $message): void
{
    if ($expected !== $actual) {
        fwrite(STDERR, "FAIL: {$message}: expected " . var_export($expected, true) . ', got ' . var_export($actual, true) . "\n");
        exit(1);
    }
}

$cases = [
    'cf header'           => [['cf-mitigated' => 'challenge'], '', true],
    'cf header case'      => [['cf-mitigated' => ' Challenge '], '', true],
    'aws challenge'       => [['x-amzn-waf-action' => 'challenge'], '', true],
    'aws captcha'         => [['x-amzn-waf-action' => 'CAPTCHA'], '', true],
    'cf platform body'    => [[], '<script src="/cdn-cgi/challenge-platform/h/b/orchestrate"></script>', true],
    'cf opt body'         => [[], '<script>window._cf_chl_opt={}</script>', true],
    'just a moment'       => [[], "<title>\n Just a moment... </title>", true],
    'sucuri'              => [[], 'var x = "sucuri_cloudproxy_js";', true],
    'incapsula'           => [[], '<script src="/_Incapsula_Resource?x"></script>', true],
    'plain page'          => [['content-type' => 'text/html'], '<html><title>Home</title></html>', false],
    'empty'               => [[], '', false],
    'cf other value'      => [['cf-mitigated' => 'none'], '', false],
];

foreach ($cases as $name => [$headers, $body, $expected]) {
    assert_same($expected, \SFX\Challenge::detected($headers, $body), "Challenge::detected {$name}");
    assert_same($expected, \SFX\SiteCheck\Observations::challenge($headers, $body), "Observations::challenge {$name}");
}

echo "PASS: challenge-test\n";
