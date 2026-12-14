<?php

declare(strict_types=1);

// "Disable jQuery" must not apply inside the Customizer preview: its preview scripts
// (customize-base, customize-selective-refresh, wp-util …) depend on jquery, so removing it
// there logs "dependencies that are not registered: jquery" and breaks the live preview.
// On the normal front end the option stays in force.

define('ABSPATH', __DIR__ . '/');

$test_actions = [];
$test_preview = false;
$test_deregistered = [];

function add_action($hook, $callback, $priority = 10, $args = 1): bool
{
    $GLOBALS['test_actions'][$hook][] = $callback;
    return true;
}

function add_filter($hook, $callback, $priority = 10, $args = 1): bool
{
    return true;
}

function is_admin(): bool { return false; }
function is_customize_preview(): bool { return $GLOBALS['test_preview']; }
function wp_deregister_script(string $handle): void { $GLOBALS['test_deregistered'][] = $handle; }

require_once dirname(__DIR__) . '/inc/WPOptimizer/Controller.php';

function deregistered_with_preview(bool $preview): array
{
    $GLOBALS['test_actions'] = [];
    $GLOBALS['test_deregistered'] = [];
    $GLOBALS['test_preview'] = $preview;

    $controller = (new ReflectionClass(\SFX\WPOptimizer\Controller::class))->newInstanceWithoutConstructor();
    $reflection = new ReflectionMethod($controller, 'disable_jquery');
    if (PHP_VERSION_ID < 80100) {
        $reflection->setAccessible(true);
    }
    $reflection->invoke($controller);

    foreach ($GLOBALS['test_actions']['wp_enqueue_scripts'] ?? [] as $callback) {
        $callback();
    }
    return $GLOBALS['test_deregistered'];
}

$failed = false;
$front = deregistered_with_preview(false);
if ($front !== ['jquery', 'jquery-core']) {
    echo 'FAIL: front end should deregister jquery and jquery-core, got [' . implode(', ', $front) . "]\n";
    $failed = true;
}
$preview = deregistered_with_preview(true);
if ($preview !== []) {
    echo 'FAIL: Customizer preview should keep jQuery, but deregistered [' . implode(', ', $preview) . "]\n";
    $failed = true;
}

if ($failed) {
    exit(1);
}
echo "PASS: disable_jquery skips the Customizer preview and still applies on the front end\n";
