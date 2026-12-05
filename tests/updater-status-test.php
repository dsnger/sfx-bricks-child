<?php

declare(strict_types=1);

// UpdaterStatus: credential-safe failure/rejection records of the GitHub updater.

namespace SFX {
    $GLOBALS['sfx_logged'] = [];
    function error_log(string $message): bool
    {
        $GLOBALS['sfx_logged'][] = $message;
        return true;
    }
}

namespace {
    define('ABSPATH', dirname(__DIR__) . '/');

    $failures = 0;
    $options = [];

    function assert_same(mixed $expected, mixed $actual, string $message): void
    {
        global $failures;
        if ($expected !== $actual) {
            $failures++;
            echo "FAIL: {$message} (expected " . var_export($expected, true) . ', got ' . var_export($actual, true) . ")\n";
        }
    }
    function get_site_option(string $key, $default = false)
    {
        global $options;
        return array_key_exists($key, $options) ? $options[$key] : $default;
    }
    function update_site_option(string $key, $value): bool
    {
        global $options;
        $options[$key] = $value;
        return true;
    }
    function delete_site_option(string $key): bool
    {
        global $options;
        unset($options[$key]);
        return true;
    }
    function __(string $text, string $domain = 'default'): string
    {
        return $text;
    }

    require dirname(__DIR__) . '/inc/UpdaterStatus.php';

    use SFX\UpdaterStatus as S;

    $F = S::FAILURE_OPTION;
    $R = S::REJECTION_OPTION;
    assert_same('sfx_github_updater_last_error', $F, 'failure option name');
    assert_same('sfx_github_updater_rejection', $R, 'rejection option name');

    // classify_cases
    $cases = [
        [401, [], '', 'auth'],
        [404, [], '', 'not_found'],
        [429, [], '', 'rate_limited'],
        [403, ['x-ratelimit-remaining' => '0'], '', 'rate_limited'],
        [403, [], '{"message":"API rate limit exceeded"}', 'rate_limited'],
        [403, [], '{"message":"Resource not accessible"}', 'forbidden'],
        [403, ['x-ratelimit-remaining' => '42'], 'not json', 'forbidden'],
        [302, [], '', 'unexpected'],
        [500, [], '', 'unexpected'],
    ];
    foreach ($cases as [$code, $headers, $body, $expected]) {
        assert_same($expected, S::classify($code, $headers, $body), "classify {$code} {$expected}");
    }

    // rejection_survives_transient_failure
    $options = [];
    S::record('auth', 401, 'A');
    S::record('transport', 0, 'A');
    S::record('rate_limited', 429, 'A');
    assert_same('auth', $options[$R]['category'] ?? null, 'rejection kept: category');
    assert_same('A', $options[$R]['revision'] ?? null, 'rejection kept: revision');
    assert_same('rate_limited', $options[$F]['category'] ?? null, 'failure holds the latest');
    assert_same(['code', 'category', 'revision', 'time'], array_keys($options[$F]), 'record shape');

    // concurrent_transient_writer_cannot_erase_rejection (transient writers never touch the rejection)
    $options = [];
    S::record('auth', 401, 'A');
    S::record('transport', 0, 'A');
    assert_same('auth', $options[$R]['category'] ?? null, 'concurrent transient writer: rejection intact');

    // stale_rejection_hidden
    $options = [];
    S::record('auth', 401, 'A');
    for ($i = 0; $i < 3; $i++) {
        S::record('transport', 0, 'B');
        assert_same(null, S::blocking_rejection('B'), "stale rejection hidden #{$i}");
    }
    assert_same('auth', S::blocking_rejection('A')['category'] ?? null, 'rejection visible for its own revision');
    S::record('not_found', 404, 'B');
    assert_same(['not_found', 'B'], [$options[$R]['category'] ?? null, $options[$R]['revision'] ?? null], 'blocking overwrites rejection');
    S::clear();
    assert_same(false, isset($options[$R]) || isset($options[$F]), 'clear removes both');

    // transient_writer_never_deletes_rejection
    $options = [];
    S::record('auth', 401, 'A');
    $options[$R] = ['code' => 401, 'category' => 'auth', 'revision' => 'B', 'time' => 1];
    S::record('transport', 0, 'B');
    assert_same(['auth', 'B'], [$options[$R]['category'] ?? null, $options[$R]['revision'] ?? null], 'transient writer keeps newer rejection');

    // old_format_ignored
    $options = [$F => ['code' => 500, 'message' => 'x', 'time' => 1]];
    set_error_handler(function ($no, $str) use (&$failures) {
        $failures++;
        echo "FAIL: unexpected PHP notice: {$str}\n";
        return true;
    });
    assert_same(null, S::last_failure(), 'old format: last_failure null');
    assert_same(null, S::blocking_rejection('A'), 'no rejection: null');
    S::record('transport', 0, 'A');
    restore_error_handler();
    assert_same('transport', S::last_failure()['category'] ?? null, 'old format overwritten');

    // message: one non-empty text per category
    foreach (['auth', 'not_found', 'forbidden', 'rate_limited', 'unexpected', 'invalid_response', 'transport'] as $cat) {
        assert_same(true, S::message($cat) !== '', "message for {$cat}");
    }

    // log: code and category only
    $GLOBALS['sfx_logged'] = [];
    S::log('auth', 401);
    assert_same(['SFX theme updater: HTTP 401, auth'], $GLOBALS['sfx_logged'], 'log line');

    // no_secret_in_record_or_log
    $secret = 'k3Jd92LmQpZx81vBnRtY';
    $token = 'github_pat_' . $secret;
    $bodies = [
        "bad credentials for {$token}",
        'token=' . rawurlencode($token . '+/='),
        json_encode(['message' => 'Bad credentials', 'detail' => ['token' => $token]]),
    ];
    $options = [];
    $GLOBALS['sfx_logged'] = [];
    foreach ($bodies as $body) {
        $category = S::classify(401, ['authorization' => "Bearer {$token}"], $body);
        S::record($category, 401, 'A');
        S::log($category, 401);
        S::classify(403, [], $body);
    }
    $haystack = json_encode($options) . implode("\n", $GLOBALS['sfx_logged']);
    for ($i = 0; $i + 8 <= strlen($secret); $i++) {
        assert_same(false, str_contains($haystack, substr($secret, $i, 8)), "secret substring {$i} absent");
    }

    if ($failures > 0) {
        echo "Tests failed: {$failures}\n";
        exit(1);
    }
    echo "updater-status-test: PASS\n";
}
