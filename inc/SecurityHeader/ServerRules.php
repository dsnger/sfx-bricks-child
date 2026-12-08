<?php

declare(strict_types=1);

namespace SFX\SecurityHeader;

/**
 * Turns the visitor's headers into server configuration: the Apache block
 * the theme writes (file-served responses only, D1/D2) and the nginx snippet
 * it shows. A value is written literally or not at all (D14, AC-7).
 */
final class ServerRules
{
    /** Only files with an extension and without a PHP-like extension anywhere in the name. */
    public const FILES_MATCH = '<FilesMatch "(?i)^(?!.*\.(php[0-9]?|phtml|phar)(\.|$)).*\.[^.]+$">';

    private const MAX_LINE = 8000;
    private const MAX_NGINX = 4000;

    private const SETTING = [
        'Strict-Transport-Security'           => 'sfx_hsts_max_age',
        'Content-Security-Policy'             => 'sfx_csp',
        'Content-Security-Policy-Report-Only' => 'sfx_csp',
        'Permissions-Policy'                  => 'sfx_permissions_policy',
        'X-Frame-Options'                     => 'sfx_x_frame_options',
    ];

    private const ACTIONS = ['set', 'append', 'merge', 'add', 'unset', 'echo', 'edit', 'edit*', 'setifempty', 'note'];

    /**
     * @param array<string, string> $headers
     * @return array{lines: list<string>, refused: array<string, string>} refused: header => setting; non-empty means do not write
     */
    public static function apache(array $headers): array
    {
        $lines = [
            '# Written by the SFX Bricks Child theme (Security Header). Delete these lines to undo.',
            '<IfModule mod_headers.c>',
            self::FILES_MATCH,
        ];
        $refused = [];
        foreach ($headers as $name => $value) {
            $value = (string) $value;
            if ($value === '') {
                continue;
            }
            $line = 'Header always set ' . $name . ' "' . strtr($value, ['\\' => '\\\\', '"' => '\\"', '%' => '%%']) . '"';
            if (!self::printable($value) || strpos($value, '${') !== false || stripos(ltrim($value), 'expr=') === 0
                || strlen($line) > self::MAX_LINE
                || ($name === 'Strict-Transport-Security' && preg_match('/^max-age=\d+(; includeSubDomains)?(; preload)?$/', $value) !== 1)) {
                $refused[$name] = self::SETTING[$name] ?? strtolower($name);
                continue;
            }
            $lines[] = 'Header unset ' . $name;
            $lines[] = $line;
        }
        $lines[] = '</FilesMatch>';
        $lines[] = '</IfModule>';

        return ['lines' => $lines, 'refused' => $refused];
    }

    /**
     * @param array<string, string> $headers
     * @return array{lines: list<string>, left_out: array<string, string>}
     */
    public static function nginx(array $headers): array
    {
        $lines = [];
        $left_out = [];
        foreach ($headers as $name => $value) {
            $value = (string) $value;
            if ($value === '') {
                continue;
            }
            if (!self::printable($value) || strpbrk($value, '$"\\') !== false || strlen($value) > self::MAX_NGINX) {
                $left_out[$name] = self::SETTING[$name] ?? strtolower($name);
                continue;
            }
            $lines[] = 'add_header ' . $name . ' "' . $value . '" always;';
        }

        return ['lines' => $lines, 'left_out' => $left_out];
    }

    /**
     * Header lines outside the theme's block that name one of the module's
     * headers (AC-11), and Header lines that cannot be parsed.
     *
     * @return list<array{line: int, name: string, recognised: bool}>
     */
    public static function other_header_lines(string $bytes, string $marker): array
    {
        $found = [];
        $inside = false;
        foreach (preg_split('/\r?\n/', $bytes) as $i => $raw) {
            $line = trim($raw);
            if ($line === '# BEGIN ' . $marker) {
                $inside = true;
                continue;
            }
            if ($line === '# END ' . $marker) {
                $inside = false;
                continue;
            }
            if ($inside || preg_match('/^header\s/i', $line . ' ') !== 1) {
                continue;
            }
            $t = preg_split('/\s+/', $line);
            $k = isset($t[1]) && in_array(strtolower($t[1]), ['always', 'onsuccess'], true) ? 2 : 1;
            $action = strtolower($t[$k] ?? '');
            $name = $t[$k + 1] ?? '';
            if (!in_array($action, self::ACTIONS, true) || $name === '') {
                $found[] = ['line' => $i + 1, 'name' => '', 'recognised' => false];
            } elseif (in_array(strtolower($name), \SFX\HeaderDelivery::KNOWN, true)) {
                $found[] = ['line' => $i + 1, 'name' => $name, 'recognised' => true];
            }
        }

        return $found;
    }

    /** @param list<string> $lines */
    public static function hash(array $lines): string
    {
        return hash('sha256', implode("\n", $lines));
    }

    private static function printable(string $value): bool
    {
        return preg_match('/^[\x20-\x7E]*$/', $value) === 1;
    }
}
