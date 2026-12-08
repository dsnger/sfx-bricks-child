<?php

declare(strict_types=1);

namespace SFX\SiteCheck;

use SFX\SiteCheck\Checks\FileChecks;

/**
 * The `.htaccess` copy template (spec "`.htaccess` template"). Text only — the
 * module never writes a server file. Each block carries `# BEGIN sfx-…` /
 * `# END sfx-…` so it can be added and removed on its own, and holds only
 * access-control and `Options` directives plus the `.git` block's one
 * `RedirectMatch 404`: no rewrite, redirect target, header or handler change,
 * so WordPress' block, caching plugins and the Redirects module are not touched.
 *
 * Every root block, by what it matches, leaves index.php and ordinary files
 * reachable in any `.htaccess`; the uploads block cannot (it denies index.php
 * in the root), so it is withheld wherever its own folder holds the site's
 * entry points (spec, amended 2026-12-08).
 */
final class Template
{
    /** PHP-like extensions anywhere in a name (spec rule 6), case-insensitive. */
    private const PHP_LIKE = '(?i)\.(php|pht|phar)';

    /** Any URL path with a `.git` segment (RedirectMatch sees the decoded URL path). */
    private const GIT_PATH = '(?i)(^|/)\.git(/|$)';

    /** wp-config copies (FileChecks' suffixes), dumps, logs, error_log, .env, readme.html, license.txt. */
    private const SENSITIVE = '(?i)^(\.?wp-config.*(\.(' . FileChecks::COPY_SUFFIXES . ')|~)|.*\.sql(\.gz)?|.*\.log|error_log|\.env|readme\.html|license\.txt)$';

    /** WordPress decides this from SERVER_SOFTWARE (wp-includes/vars.php). */
    public static function looks_like_nginx(): bool
    {
        return !empty($GLOBALS['is_nginx']);
    }

    /**
     * `file` is where the text goes: a path, '' for the server configuration
     * (nginx), or null when that location is unknown on this site.
     *
     * `group` is the target file group (root, uploads, nginx); `checks` the
     * check IDs a block answers; `withheld` why no text is given ('' if it is).
     *
     * @param array $locations Locations::current()
     * @return list<array{id:string, title:string, file:?string, note:string, text:string, group:string, checks:list<string>, withheld:string}>
     */
    public static function blocks(array $locations, bool $nginx): array
    {
        $root = $locations['web']['dir'] ?? null;
        $uploads = $locations['uploads']['dir'] ?? null;
        $in = static fn(?string $dir, string $name): ?string => $dir === null ? null : $dir . $name;
        $uploads_withheld = self::uploads_withheld($locations);

        $blocks = [
            self::block('sensitive', __('Root folder: sensitive files', 'sfxtheme'), $in($root, '.htaccess'), 'sensitive-files', [
                '<FilesMatch "' . self::SENSITIVE . '">',
                self::deny("\t"),
                '</FilesMatch>',
            ], __('This rule also applies in every subfolder: a plugin\'s readme.html or any .log file below this folder is blocked too.', 'sfxtheme'), 'root', ['logs_public', 'config_copies', 'backups_public', 'vcs_env', 'public_files']),
            self::block('hidden', __('Root folder: hidden files', 'sfxtheme'), $in($root, '.htaccess'), 'hidden-files', [
                '<FilesMatch "^\\.">',
                self::deny("\t"),
                '</FilesMatch>',
            ], __('Blocks files whose name starts with a dot, such as .user.ini, .htpasswd or .DS_Store, in this folder and every subfolder. Certificate checks under .well-known keep working: their file names do not start with a dot. Files inside a folder whose name starts with a dot, such as .svn, are not covered: remove such folders from the web folder, as with .git.', 'sfxtheme'), 'root', []),
            // Answers 404 for any path with a .git segment; harmless in any .htaccess (it matches .git paths only).
            self::block('git', __('Root folder: .git folder', 'sfxtheme'), $in($root, '.htaccess'), 'git', [
                '<IfModule mod_alias.c>',
                "\tRedirectMatch 404 \"" . self::GIT_PATH . '"',
                '</IfModule>',
            ], __('Best remove .git from the web folder. If it must stay, this block makes every address inside .git answer "not found".', 'sfxtheme'), 'root', ['vcs_env']),
            self::block('indexes', __('Root folder: directory listing', 'sfxtheme'), $in($root, '.htaccess'), 'indexes', [
                'Options -Indexes',
            ], __('Warning: some hosts do not allow this directive (AllowOverride). The whole site then shows error 500. If that happens, remove the block at once and ask the host to switch directory listing off.', 'sfxtheme'), 'root', ['dir_listing']),
            self::block('uploads', __('Uploads folder: no PHP', 'sfxtheme'), $in($uploads, '.htaccess'), 'uploads-php', [
                '<FilesMatch "' . self::PHP_LIKE . '">',
                self::deny("\t"),
                '</FilesMatch>',
            ], '', 'uploads', ['php_in_uploads'], $uploads_withheld),
            self::block('xmlrpc', __('Root folder: XML-RPC (optional)', 'sfxtheme'), $in($root, '.htaccess'), 'xmlrpc', [
                '# ' . __('Apps and Jetpack need XML-RPC. Remove the leading # only if nothing on this site uses it.', 'sfxtheme'),
                '# <Files xmlrpc.php>',
                preg_replace('/^/m', '# ', self::deny("\t")),
                '# </Files>',
            ], '', 'root', ['xmlrpc']),
        ];

        if ($nginx) {
            // nginx matches the decoded URI: decode once, escape regex characters, quote (spaces).
            $path = $locations['uploads'] === null ? '' : rawurldecode((string) parse_url((string) $locations['uploads']['url'], PHP_URL_PATH));
            // Compared with the site's home host only (the established web root's URL), never the WordPress host.
            $site = $locations['web']['url'] ?? '';
            $same_host = $locations['uploads'] !== null && $site !== ''
                && strtolower((string) parse_url((string) $locations['uploads']['url'], PHP_URL_HOST)) === strtolower((string) parse_url((string) $site, PHP_URL_HOST));
            // Never a pattern rooted at "/" (it would deny PHP site-wide), never for another host.
            if ($locations['web'] === null) {
                $uploads_rule = ['# ' . __('The web folder of this site is not established (site and WordPress address differ), so no uploads rule is given; ask the host.', 'sfxtheme')];
            } elseif ($locations['uploads'] !== null && !$same_host) {
                $uploads_rule = ['# ' . __('The uploads are served from another host (CDN or offload): set the uploads rule there.', 'sfxtheme')];
            } elseif ($locations['uploads'] === null) {
                $uploads_rule = ['# ' . __('The uploads folder could not be determined on this site, so no uploads rule is given; ask the host.', 'sfxtheme')];
            } elseif (trim($path, '/') === '') {
                $uploads_rule = ['# ' . __('The uploads are served from the site root, so an uploads rule would deny PHP on the whole site; none is given — ask the host.', 'sfxtheme')];
            } else {
                $uploads_rule = [
                    'location ~* "^' . str_replace('"', '\\"', preg_quote($path)) . '.*\\.(php|pht|phar)" {',
                    "\tdeny all;",
                    '}',
                ];
            }
            $blocks[] = self::block('nginx', __('nginx (server configuration, for the host)', 'sfxtheme'), '', 'nginx', array_merge([
                '# ' . __('Place these blocks before the location block that hands PHP files to PHP (usually location ~ \.php$): nginx uses the first matching regular-expression location.', 'sfxtheme'),
                'location ~* (^|/)(\.?wp-config[^/]*(\.(' . FileChecks::COPY_SUFFIXES . ')|~)|[^/]*\.sql(\.gz)?|[^/]*\.log|error_log|\.env|readme\.html|license\.txt)$ {',
                "\tdeny all;",
                '}',
                'location ~ /\.(?!well-known/) {',
                "\tdeny all;",
                '}',
                'location ~ /\.git(/|$) {',
                "\tdeny all;",
                '}',
            ], $uploads_rule, [
                'autoindex off;',
            ]), '', 'nginx', []);
        }

        return $blocks;
    }

    /** Apache 2.4 inside mod_authz_core, 2.2 otherwise. */
    private static function deny(string $indent): string
    {
        return implode("\n", [
            $indent . '<IfModule mod_authz_core.c>',
            $indent . "\tRequire all denied",
            $indent . '</IfModule>',
            $indent . '<IfModule !mod_authz_core.c>',
            $indent . "\tOrder allow,deny",
            $indent . "\tDeny from all",
            $indent . '</IfModule>',
        ]);
    }

    /**
     * Offered (text and copy button) only when the last saved run graded one
     * of the block's checks Rot or Gelb; otherwise folded, with the reason.
     * A block without checks is always folded (optional hardening).
     *
     * @param array{date:int, results:array<string,array>}|null $last Runs::last()
     * @return array{offered:bool, reason:string}
     */
    public static function state(array $block, ?array $last): array
    {
        if ($block['group'] === 'nginx') {
            return ['offered' => true, 'reason' => ''];
        }
        if ($block['checks'] === []) {
            return ['offered' => false, 'reason' => __('Optional hardening: no check asks for it.', 'sfxtheme')];
        }
        if ($last === null) {
            return ['offered' => false, 'reason' => __('No check saved yet: run the check first.', 'sfxtheme')];
        }
        $statuses = [];
        foreach ($block['checks'] as $id) {
            $statuses[] = (string) ($last['results'][$id]['status'] ?? '');
        }
        if (array_intersect($statuses, [Status::RED, Status::YELLOW]) !== []) {
            return ['offered' => true, 'reason' => ''];
        }
        if (array_diff($statuses, [Status::GREEN]) === []) {
            return ['offered' => false, 'reason' => __('The last saved check found no problem here.', 'sfxtheme')];
        }
        return ['offered' => false, 'reason' => __('The last saved check could not confirm a problem here; see its result.', 'sfxtheme')];
    }

    /**
     * Why no Apache uploads block is given, or ''. Obeying "put it into the
     * uploads folder" must never deny index.php: so not when that folder is
     * unknown, does not resolve, or is (or contains) the web or WordPress root.
     */
    private static function uploads_withheld(array $locations): string
    {
        $uploads = $locations['uploads']['dir'] ?? null;
        if ($uploads === null) {
            return __('The uploads folder could not be determined on this site, so no uploads rule is given; ask the host.', 'sfxtheme');
        }
        $u = realpath($uploads);
        if ($u === false) {
            return __('The uploads folder could not be resolved on this server, so no uploads rule is given; ask the host.', 'sfxtheme');
        }
        foreach (['web', 'wordpress'] as $key) {
            $dir = $locations[$key]['dir'] ?? null;
            if ($dir === null) {
                continue;
            }
            $r = realpath($dir);
            if ($r === false || self::contains($u, $r)) {
                return __('The uploads folder holds the site\'s own PHP files here, so this rule would take the whole site down; none is given — ask the host.', 'sfxtheme');
            }
        }
        return '';
    }

    /**
     * True when $outer is $inner or one of its ancestors. Directory boundary,
     * not string prefix (/x/www-uploads does not contain /x/www); Windows
     * separators and drive-letter case normalised.
     */
    public static function contains(string $outer, string $inner): bool
    {
        $norm = static function (string $p): string {
            $p = rtrim(str_replace('\\', '/', $p), '/') . '/';
            return preg_match('#^[A-Za-z]:/#', $p) === 1 ? strtolower($p[0]) . substr($p, 1) : $p;
        };
        return strpos($norm($inner), $norm($outer)) === 0;
    }

    /**
     * @param list<string> $lines
     * @param list<string> $checks
     */
    private static function block(string $id, string $title, ?string $file, string $marker, array $lines, string $note, string $group, array $checks, string $withheld = ''): array
    {
        return [
            'id' => $id,
            'title' => $title,
            'file' => $file,
            'note' => $note,
            'text' => $withheld !== '' ? '' : '# BEGIN sfx-' . $marker . "\n" . implode("\n", $lines) . "\n# END sfx-" . $marker . "\n",
            'group' => $group,
            'checks' => $checks,
            'withheld' => $withheld,
        ];
    }
}
