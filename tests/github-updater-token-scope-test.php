<?php

declare(strict_types=1);

// The GitHub token may only go to this theme's own release asset API URL, never to any URL containing "github.com".

namespace {
    define('ABSPATH', dirname(__DIR__) . '/');

    $failures = 0;

    function assert_same(mixed $expected, mixed $actual, string $message): void
    {
        global $failures;
        if ($expected !== $actual) {
            $failures++;
            echo "FAIL: {$message} (expected " . var_export($expected, true) . ', got ' . var_export($actual, true) . ")\n";
        }
    }

    require dirname(__DIR__) . '/inc/GitHubThemeUpdater.php';

    $ref = new ReflectionClass(\SFX\GitHubThemeUpdater::class);
    $updater = $ref->newInstanceWithoutConstructor();
    foreach (['github_username' => 'dsnger', 'github_repo' => 'sfx-bricks-child', 'debug' => false] as $prop => $value) {
        $property = $ref->getProperty($prop);
        if (PHP_VERSION_ID < 80100) {
            $property->setAccessible(true); // required on 8.0, deprecated from 8.5
        }
        $property->setValue($updater, $value);
    }

    $cases = [
        'https://api.github.com/repos/dsnger/sfx-bricks-child/releases/assets/123' => true,
        'https://api.github.com/repos/DSNGER/sfx-bricks-child/releases/assets/123' => true,
        'https://api.github.com/repos/dsnger/sfx-bricks-child/zipball/v0.29.0' => false,
        'https://github.com/dsnger/sfx-bricks-child/releases/download/v0.29.0/sfx-bricks-child.zip' => false,
        'https://api.github.com/repos/someone-else/plugin/releases/assets/123' => false,
        'https://api.github.com/repos/dsnger/sfx-bricks-child-evil/releases/assets/123' => false,
        'https://evil.example/api.github.com/repos/dsnger/sfx-bricks-child/releases/assets/123' => false,
        'https://api.github.com.evil.example/repos/dsnger/sfx-bricks-child/releases/assets/123' => false,
        'https://api.github.com:8443/repos/dsnger/sfx-bricks-child/releases/assets/123' => false,
        'https://user@api.github.com/repos/dsnger/sfx-bricks-child/releases/assets/123' => false,
        'http://api.github.com/repos/dsnger/sfx-bricks-child/releases/assets/123' => false,
        'https://api.github.com/repos/dsnger/sfx-bricks-child/releases/assets/12a' => false,
        'https://api.github.com/repos/dsnger/sfx-bricks-child/releases/assets/123/' => false,
        'https://api.github.com/repos/dsnger/sfx-bricks-child/releases/assets/123?x=1' => false,
        "https://api.github.com/repos/dsnger/sfx-bricks-child/releases/assets/123\n" => false,
        'https://api.github.com/repos/dsnger/sfx-bricks-child/../../someone-else/plugin/releases/assets/123' => false,
        'https://api.github.com/repos/dsnger/sfx-bricks-child/%2e%2e/%2E%2E/someone-else/plugin/releases/assets/123' => false,
        'https://api.github.com/repos/dsnger/sfx-bricks-child/releases/assets/./../123' => false,
        'https://api.github.com/repos/dsnger/sfx-bricks-child/.%2e/.%2e/other/repo/releases/assets/123' => false,
        'https://api.github.com/repos/dsnger/sfx-bricks-child/%2E./%2E./other/repo/releases/assets/123' => false,
        'https://api.github.com/repos/dsnger/sfx-bricks-child/%252e%252e/%252e%252e/other/repo/releases/assets/123' => false,
        'https://api.github.com/repos/dsnger/sfx-bricks-child/..%2f..%2fother/repo/releases/assets/123' => false,
        'https://api.github.com/repos/dsnger/sfx-bricks-child/.%2e%5c.%2e%5cother/repo/releases/assets/123' => false,
    ];
    foreach ($cases as $url => $expected) {
        assert_same($expected, $updater->is_own_asset_url($url), 'own asset URL = ' . var_export($expected, true) . ": {$url}");
    }

    if ($failures > 0) {
        echo "Tests failed: {$failures}\n";
        exit(1);
    }
    echo "github-updater-token-scope-test: PASS\n";
}
