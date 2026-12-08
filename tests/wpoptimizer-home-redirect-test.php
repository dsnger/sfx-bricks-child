<?php

declare(strict_types=1);

// The search, author-archive and attachment redirects must land on the home page with its
// trailing slash in one hop. home_url() without a path has none (on a Polylang site:
// https://site/de), so WordPress answered with a second 301 to add it.

define('ABSPATH', __DIR__ . '/');

$test_actions = [];
$test_is = ['search' => false, 'author' => false, 'attachment' => false];

final class TestRedirect extends Exception
{
}

function add_action($hook, $callback, $priority = 10, $args = 1): bool
{
    $GLOBALS['test_actions'][$hook][] = $callback;
    return true;
}

function add_filter($hook, $callback, $priority = 10, $args = 1): bool
{
    return true;
}

function is_search(): bool { return $GLOBALS['test_is']['search']; }
function is_author(): bool { return $GLOBALS['test_is']['author']; }
function is_attachment(): bool { return $GLOBALS['test_is']['attachment']; }

// As WordPress' home_url(): a path is appended only when one is given.
function home_url(string $path = ''): string
{
    $url = 'https://example.test/de';
    return $path !== '' ? $url . '/' . ltrim($path, '/') : $url;
}

// Thrown instead of returning, so the callback's exit is never reached.
function wp_redirect(string $location, int $status = 302): void
{
    throw new TestRedirect($status . ' ' . $location);
}

function wp_safe_redirect(string $location, int $status = 302): void
{
    wp_redirect($location, $status);
}

require_once dirname(__DIR__) . '/inc/WPOptimizer/Controller.php';

function redirect_of(string $method, string $condition): string
{
    $GLOBALS['test_actions'] = [];
    $GLOBALS['test_is'] = ['search' => false, 'author' => false, 'attachment' => false];
    $GLOBALS['test_is'][$condition] = true;

    $controller = (new ReflectionClass(\SFX\WPOptimizer\Controller::class))->newInstanceWithoutConstructor();
    $reflection = new ReflectionMethod($controller, $method);
    if (PHP_VERSION_ID < 80100) {
        $reflection->setAccessible(true);
    }
    $reflection->invoke($controller);

    $GLOBALS['post'] = null; // attachment without a parent post
    foreach ($GLOBALS['test_actions']['template_redirect'] ?? [] as $callback) {
        try {
            $callback();
        } catch (TestRedirect $redirect) {
            return $redirect->getMessage();
        }
    }
    return 'no redirect';
}

$failed = false;
foreach ([
    ['disable_search', 'search'],
    ['disable_author_archives', 'author'],
    ['disable_attachment_pages', 'attachment'],
] as [$method, $condition]) {
    $got = redirect_of($method, $condition);
    if ($got !== '301 https://example.test/de/') {
        fwrite(STDERR, "FAIL: {$method} should redirect with 301 to https://example.test/de/, got: {$got}\n");
        $failed = true;
    }
}

if ($failed) {
    exit(1);
}
echo "OK\n";
