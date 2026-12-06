<?php

declare(strict_types=1);

/**
 * The purge rules for the updater's three network-option records: a single
 * site always deletes them; on multisite only the main site, run by a user
 * with manage_network_options, deletes the network records. The records are
 * never exported.
 */

require __DIR__ . '/support/data-purge-stubs.php';
require dirname(__DIR__) . '/inc/DataPurge.php';

use SFX\DataPurge;
use SFX\UpdaterStatus;
use SFX\UpdaterToken;

$records = [UpdaterToken::OPTION, UpdaterStatus::FAILURE_OPTION, UpdaterStatus::REJECTION_OPTION];

/** Seed the three records, run the purge, return the names still stored. */
function purge_with_records(array $records, bool $multisite, bool $main, bool $cap, bool $legacy_row = false): array
{
    global $test_options, $test_site_options;

    test_reset();
    $GLOBALS['test_multisite']   = $multisite;
    $GLOBALS['test_main_site']   = $main;
    $GLOBALS['test_network_cap'] = $cap;

    foreach ($records as $name) {
        if ($multisite) {
            $test_site_options[$name] = 'x';
        } else {
            $test_options[$name] = 'x';
        }
    }
    if ($legacy_row) {
        $test_options[UpdaterStatus::FAILURE_OPTION] = 'legacy';
    }

    DataPurge::run();

    return [
        'site'    => array_keys($test_site_options),
        'options' => array_keys($test_options),
    ];
}

$left = purge_with_records($records, false, true, false);
assert_same([], array_merge($left['site'], $left['options']), 'single site: all three records are deleted');

$left = purge_with_records($records, true, false, true, true);
assert_same($records, $left['site'], 'subsite: the network records stay, even for a super admin');
assert_same([], $left['options'], 'subsite: the legacy per-site error row is removed');

$left = purge_with_records($records, true, true, false);
assert_same($records, $left['site'], 'main site without manage_network_options: the network records stay');

$left = purge_with_records($records, true, true, true);
assert_same([], $left['site'], 'main site, super admin: all three network records are deleted');

// The three names are an ownership list of their own; export is an explicit
// list that must never name them.
foreach (glob(dirname(__DIR__) . '/inc/ImportExport/*.php') as $file) {
    $source = (string) file_get_contents($file);
    foreach ($records as $name) {
        assert_true(strpos($source, $name) === false, 'token_not_exported: ' . basename($file) . " does not name {$name}");
    }
}

global $failures;

if ($failures > 0) {
    echo "Tests failed: {$failures}\n";
    exit(1);
}

echo "PASS: all updater purge tests\n";
exit(0);
