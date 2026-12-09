<?php

declare(strict_types=1);

namespace SFX;

/**
 * Creates, replaces or removes one marked block in an .htaccess file and
 * leaves every other byte as it was. Knows nothing about what the block says.
 *
 * Shared by the Security Header module, General Theme Options and DataPurge,
 * so the block can be removed by its marker name without a module edge.
 * Writes in place under flock with an identity re-check, as WordPress core
 * writes .htaccess, which keeps the file's inode, owner, group, mode, ACLs and
 * a symlink's target. Never writes on multisite.
 */
final class HtaccessBlock
{
    private const BOM = "\xEF\xBB\xBF";
    private const ATTEMPTS = 3;

    /** Test seam: called after the file was read and before it is opened for writing. */
    public static $between_read_and_write = null;

    /** Test seam: fn(resource $fh, string $bytes, bool $restore): int|false, in place of fwrite(). */
    public static $writer = null;

    /** @var resource|null */
    private static $lock = null;
    private static int $depth = 0;

    /**
     * Runs $fn under the theme's one .htaccess lock (D7). Re-entrant within a
     * request; another process holding it gives busy.
     *
     * @return mixed $fn's result, or ['ok' => false, 'reason' => 'busy']
     */
    public static function locked(callable $fn)
    {
        if (self::$depth > 0) {
            self::$depth++;
            try {
                return $fn();
            } finally {
                self::$depth--;
            }
        }
        $h = fopen(__FILE__, 'r');
        if ($h === false || !flock($h, LOCK_EX | LOCK_NB)) {
            if ($h !== false) {
                fclose($h);
            }

            return ['ok' => false, 'reason' => 'busy'];
        }
        self::$lock = $h;
        self::$depth = 1;
        try {
            return $fn();
        } finally {
            self::$depth = 0;
            self::$lock = null;
            flock($h, LOCK_UN);
            fclose($h);
        }
    }

    /** The site's root .htaccess. */
    public static function path(): string
    {
        if (!function_exists('get_home_path')) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
        }

        return get_home_path() . '.htaccess';
    }

    /**
     * The stored option value straight from the options row, bypassing
     * WordPress' option caches (get_option() answers from alloptions and
     * notoptions first, wp-includes/option.php in 6.9). Null when absent.
     *
     * @throws \RuntimeException when the query fails, so a failure never reads as absent
     */
    public static function fresh_option(string $name)
    {
        global $wpdb;
        $value = $wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name = %s LIMIT 1", $name));
        if ($wpdb->last_error !== '') {
            throw new \RuntimeException('Option read failed: ' . $name);
        }

        return $value === null ? null : maybe_unserialize($value);
    }

    /**
     * @return array{exists: bool, bytes: string, markers: string (none|valid|damaged|unreadable), damaged_lines: list<int>, block: ?list<string>, eol: string}
     */
    public static function read(string $path, string $marker): array
    {
        $exists = is_file($path);
        $bytes = $exists ? @file_get_contents($path) : (self::absent($path) ? '' : false);
        if ($bytes === false) {
            // A file that cannot be read is no proof that the block is absent.
            return ['exists' => true, 'bytes' => '', 'markers' => 'unreadable', 'damaged_lines' => [], 'block' => null, 'eol' => "\n"];
        }
        $p = self::parse($bytes, $marker);

        return ['exists' => $exists, 'bytes' => $bytes, 'markers' => $p['markers'], 'damaged_lines' => $p['damaged_lines'], 'block' => $p['block'], 'eol' => $p['eol']];
    }

    /** True only when the folder can be listed and holds no entry of that name: a failed stat (unreachable folder, dangling link) is no proof. */
    private static function absent(string $path): bool
    {
        $list = @scandir(dirname($path));

        return $list !== false && !in_array(basename($path), $list, true);
    }

    /** @param list<string> $lines the block's lines, without the marker lines */
    public static function put(string $path, string $marker, array $lines): array
    {
        return self::write($path, $marker, $lines, false);
    }

    public static function remove(string $path, string $marker, bool $delete_if_empty): array
    {
        return self::write($path, $marker, null, $delete_if_empty);
    }

    /**
     * Removal with the status-only check of D22: the URLs are requested with a
     * random query before and after; when all answered 200 before and one does
     * not after, the previous block is put back. Removal never depends on the
     * site answering.
     *
     * @param list<string> $urls
     */
    public static function remove_checked(string $path, string $marker, array $urls, bool $delete_if_empty): array
    {
        return self::locked(static function () use ($path, $marker, $urls, $delete_if_empty): array {
            $previous = self::read($path, $marker)['block'];
            // A file that cannot be written fails without the before-requests.
            $healthy = $previous !== null && is_writable($path) && self::all_ok($urls);
            $r = self::remove($path, $marker, $delete_if_empty);
            $r['checked'] = false;
            $r['rolled_back'] = false;
            if (!$r['ok'] || $previous === null || !$healthy) {
                return $r;
            }
            $r['checked'] = true;
            if (!self::all_ok($urls)) {
                $back = self::put($path, $marker, $previous);
                $r['rolled_back'] = $back['ok'];
                $r['rollback_reason'] = $back['reason'];
                if (!$back['ok']) {
                    // The site failed and the block could not be put back: never report "removed".
                    $r['ok'] = false;
                    $r['reason'] = 'rollback_failed';
                }
            }

            return $r;
        });
    }

    /** @param list<string> $urls */
    private static function all_ok(array $urls): bool
    {
        $ok = true;
        foreach ($urls as $url) {
            $sep = strpos($url, '?') === false ? '?' : '&';
            $response = wp_remote_get($url . $sep . 'sfx-rc=' . bin2hex(random_bytes(8)), [
                'redirection'         => 0,
                'timeout'             => 10,
                'limit_response_size' => 1024, // memory only: just the status is used; WordPress still reads the rest of the transfer
                'sslverify'           => apply_filters('https_local_ssl_verify', false),
                'cookies'             => [],
            ]);
            if (is_wp_error($response) || (int) wp_remote_retrieve_response_code($response) !== 200) {
                $ok = false;
            }
        }

        return $ok;
    }

    /** @param list<string>|null $lines null removes the block */
    private static function write(string $path, string $marker, ?array $lines, bool $delete_if_empty): array
    {
        $result = ['ok' => false, 'reason' => '', 'before' => '', 'previous' => null, 'created' => false];
        if (is_multisite()) {
            return ['reason' => 'multisite'] + $result;
        }

        return self::locked(static function () use ($path, $marker, $lines, $delete_if_empty, $result): array {
            for ($attempt = 0; $attempt < self::ATTEMPTS; $attempt++) {
                clearstatcache(true, $path);
                $exists = is_file($path);
                if (!$exists && !self::absent($path)) {
                    return ['reason' => 'not_readable'] + $result;
                }
                if ($exists ? !is_writable($path) : !is_writable(dirname($path))) {
                    return ['reason' => 'not_writable'] + $result;
                }
                $bytes = $exists ? @file_get_contents($path) : '';
                if ($bytes === false) {
                    return ['reason' => 'not_readable'] + $result;
                }
                $p = self::parse($bytes, $marker);
                if ($p['markers'] === 'damaged') {
                    return ['reason' => 'markers_damaged', 'before' => $bytes] + $result;
                }
                if ($lines === null && $p['markers'] === 'none') {
                    return ['ok' => true, 'before' => $bytes] + $result;
                }
                $new = self::splice($bytes, $p, $lines, $marker);
                if (is_callable(self::$between_read_and_write)) {
                    (self::$between_read_and_write)();
                }

                $h = fopen($path, 'c+');
                if ($h === false) {
                    return ['reason' => 'not_writable', 'before' => $bytes] + $result;
                }
                if (!flock($h, LOCK_EX)) {
                    fclose($h);

                    return ['reason' => 'busy', 'before' => $bytes] + $result;
                }
                $current = (string) stream_get_contents($h);
                if ($current !== $bytes) {
                    flock($h, LOCK_UN);
                    fclose($h);
                    continue; // another writer changed it: read again
                }
                $created = !$exists;
                if ($created) {
                    @chmod($path, 0644);
                }
                $out = ['before' => $bytes, 'previous' => $p['block'], 'created' => $created] + $result;
                if ($new === '' && $delete_if_empty) {
                    $gone = unlink($path);
                    flock($h, LOCK_UN);
                    fclose($h);

                    return $gone ? ['ok' => true] + $out : ['reason' => 'not_writable'] + $out;
                }
                if (!self::replace_contents($h, $new)) {
                    $restored = self::replace_contents($h, $bytes, true);
                    flock($h, LOCK_UN);
                    fclose($h);

                    return ['reason' => $restored ? 'short_write' : 'restore_failed'] + $out;
                }
                flock($h, LOCK_UN);
                fclose($h);

                return ['ok' => true] + $out;
            }

            return ['reason' => 'busy'] + $result;
        });
    }

    /** @param resource $h */
    private static function replace_contents($h, string $bytes, bool $restore = false): bool
    {
        if (!ftruncate($h, 0) || !rewind($h)) {
            return false;
        }
        $written = is_callable(self::$writer) ? (self::$writer)($h, $bytes, $restore) : fwrite($h, $bytes);

        return $written === strlen($bytes) && fflush($h);
    }

    /**
     * @return array{markers: string, damaged_lines: list<int>, block: ?list<string>, eol: string, start: int, end: int, bom: int}
     */
    private static function parse(string $bytes, string $marker): array
    {
        $bom = strncmp($bytes, self::BOM, 3) === 0 ? 3 : 0;
        $eol = preg_match('/\r?\n/', $bytes, $m) === 1 ? $m[0] : "\n";
        $begin = '# BEGIN ' . $marker;
        $end = '# END ' . $marker;
        $begins = [];
        $ends = [];
        $offset = $bom;
        $number = 0;
        $len = strlen($bytes);
        $spans = [];
        while ($offset < $len) {
            $nl = strpos($bytes, "\n", $offset);
            $stop = $nl === false ? $len : $nl + 1;
            $line = rtrim(substr($bytes, $offset, $stop - $offset), "\n");
            $line = substr($line, -1) === "\r" ? substr($line, 0, -1) : $line;
            $number++;
            $spans[$number] = [$offset, $stop, $line];
            if ($line === $begin) {
                $begins[] = $number;
            } elseif ($line === $end) {
                $ends[] = $number;
            }
            $offset = $stop;
        }
        $base = ['damaged_lines' => [], 'block' => null, 'eol' => $eol, 'start' => $bom, 'end' => $bom, 'bom' => $bom];
        if ($begins === [] && $ends === []) {
            return ['markers' => 'none'] + $base;
        }
        if (count($begins) !== 1 || count($ends) !== 1 || $ends[0] < $begins[0]) {
            $numbers = array_merge($begins, $ends);
            sort($numbers);

            return ['markers' => 'damaged', 'damaged_lines' => $numbers] + $base;
        }
        $block = [];
        for ($n = $begins[0] + 1; $n < $ends[0]; $n++) {
            $block[] = $spans[$n][2];
        }

        return ['markers' => 'valid', 'block' => $block, 'start' => $spans[$begins[0]][0], 'end' => $spans[$ends[0]][1]] + $base;
    }

    /** @param list<string>|null $lines */
    private static function splice(string $bytes, array $p, ?array $lines, string $marker): string
    {
        $block = $lines === null ? '' : implode($p['eol'], array_merge(['# BEGIN ' . $marker], $lines, ['# END ' . $marker])) . $p['eol'];

        return substr($bytes, 0, $p['start']) . $block . substr($bytes, $p['end']);
    }
}
