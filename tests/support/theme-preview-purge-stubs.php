<?php

declare(strict_types=1);

/**
 * Uploads doubles for the DataPurge suites, so the real \SFX\ThemePreviewImage
 * can delete a preview image's files. One teardown removes the uploads root,
 * declared before anything is created (AGENTS.md Don'ts).
 */

$GLOBALS['test_uploads_root'] = sys_get_temp_dir() . '/sfx-purge-uploads-' . getmypid() . '-' . bin2hex(random_bytes(4));
register_shutdown_function(static function (): void {
    $root = $GLOBALS['test_uploads_root'];
    if (!is_dir($root)) {
        return;
    }
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $f) {
        $f->isDir() ? rmdir($f->getPathname()) : unlink($f->getPathname());
    }
    rmdir($root);
});

if (!function_exists('wp_upload_dir')) {
    function wp_upload_dir(): array
    {
        return ['baseurl' => 'https://site.example/wp-content/uploads', 'basedir' => $GLOBALS['test_uploads_root'], 'error' => false];
    }
}
if (!function_exists('wp_delete_file_from_directory')) {
    // Core's containment check (wp-admin/includes/file.php), minus stream wrappers.
    function wp_delete_file_from_directory($file, $directory): bool
    {
        $real_file = realpath($file);
        $real_dir = realpath($directory);
        if ($real_file === false || $real_dir === false || strpos($real_file, rtrim($real_dir, '/') . '/') !== 0) {
            return false;
        }
        return unlink($file);
    }
}

require_once dirname(__DIR__, 2) . '/inc/ThemePreviewImage.php';
