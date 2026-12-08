<?php

declare(strict_types=1);

/**
 * SiteCheck `.htaccess` template (spec "`.htaccess` template"): separate
 * blocks with sfx markers, access-control and Options directives only, both
 * Apache syntaxes, resolved paths, nginx text only when the server looks
 * like nginx. The block patterns are run through PCRE here, as Apache does.
 *
 * Run: php tests/site-check-template-test.php
 */

function __($text, $domain = null)
{
    return $text;
}

require_once __DIR__ . '/../inc/SiteCheck/Checks/FileChecks.php';
require_once __DIR__ . '/../inc/SiteCheck/Status.php';
require_once __DIR__ . '/../inc/SiteCheck/Template.php';

use SFX\SiteCheck\Template;

function assert_true($condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
}

function assert_same($expected, $actual, string $message): void
{
    if ($expected !== $actual) {
        fwrite(STDERR, "FAIL: {$message}\n  expected: " . var_export($expected, true) . "\n  actual:   " . var_export($actual, true) . "\n");
        exit(1);
    }
}

// Real folders: the uploads guard resolves paths. One teardown, declared before the first fixture.
$T = realpath(sys_get_temp_dir()) . '/sfx-tpl-' . bin2hex(random_bytes(6));
register_shutdown_function(static function () use ($T): void {
    if (strpos($T, '/sfx-tpl-') !== false && is_dir($T)) {
        exec('rm -rf ' . escapeshellarg($T));
    }
});
foreach (['/srv/www/wp', '/data/media/uploads', '/x/www', '/x/www-uploads', '/x/www/wp-content/uploads'] as $d) {
    if (!mkdir($T . $d, 0755, true)) {
        fwrite(STDERR, "FAIL: fixture {$d}\n");
        exit(1);
    }
}

$locations = [
    'wordpress' => ['dir' => $T . '/srv/www/wp/', 'url' => 'https://ex.test/wp/'],
    'web'       => ['dir' => $T . '/srv/www/', 'url' => 'https://ex.test/'],
    'uploads'   => ['dir' => $T . '/data/media/uploads/', 'url' => 'https://ex.test/media/uploads/'],
];

$blocks = [];
foreach (Template::blocks($locations, false) as $block) {
    $blocks[$block['id']] = $block;
}
assert_same(['sensitive', 'hidden', 'git', 'indexes', 'uploads', 'xmlrpc'], array_keys($blocks), 'Apache blocks, no nginx text on Apache');

/** The FilesMatch pattern of a block, as a PHP regex. */
function files_match(string $text): string
{
    assert_true(preg_match('/<FilesMatch "([^"]+)">/', $text, $m) === 1, 'block has a FilesMatch');
    return "\x01" . $m[1] . "\x01";
}

// ------------------------------------------------------------ every block

$allowed = ['<FilesMatch', '</FilesMatch>', '<Files', '</Files>', '<IfModule', '</IfModule>', 'Require', 'Order', 'Deny', 'Options'];
foreach ($blocks as $id => $block) {
    $lines = explode("\n", rtrim($block['text'], "\n"));
    $allowed_here = $id === 'git' ? array_merge($allowed, ['RedirectMatch']) : $allowed;
    assert_true(preg_match('/^# BEGIN sfx-[a-z-]+$/', $lines[0]) === 1, "{$id}: starts with # BEGIN sfx-…");
    assert_same('# END ' . substr($lines[0], 8), end($lines), "{$id}: ends with the matching # END sfx-…");
    $without_404 = preg_replace('/^\s*RedirectMatch 404 "[^"]+"$/m', '', $block['text']);
    assert_true($id === 'git' || $without_404 === $block['text'], "{$id}: RedirectMatch only in the .git block");
    assert_true(preg_match('/\b(Rewrite\w*|Redirect\w*|Header|php_flag|php_value|\w*Handler)\b/i', $without_404) !== 1, "{$id}: no RewriteRule, Redirect to a target, Header, php_flag or handler change");
    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#') {
            continue;
        }
        $first = strtok($line, ' >');
        $first = in_array($first . '>', $allowed, true) ? $first . '>' : $first;
        assert_true(in_array($first, $allowed_here, true), "{$id}: only access-control and Options directives (found '{$line}')");
    }
    assert_true($block['title'] !== '', "{$id}: has a title");
}

foreach (['sensitive', 'hidden', 'uploads'] as $id) {
    $text = $blocks[$id]['text'];
    assert_true(strpos($text, "<IfModule mod_authz_core.c>") !== false && strpos($text, 'Require all denied') !== false, "{$id}: Apache 2.4 syntax");
    assert_true(strpos($text, "<IfModule !mod_authz_core.c>") !== false && strpos($text, 'Deny from all') !== false && strpos($text, 'Order allow,deny') !== false, "{$id}: Apache 2.2 syntax");
}

// ------------------------------------------------------------ sensitive files

assert_same($T . '/srv/www/.htaccess', $blocks['sensitive']['file'], 'root blocks go into the web root');
$sensitive = files_match($blocks['sensitive']['text']);
foreach (['.wp-config.php.swo', 'wp-config.php.swo', 'wp-config.php.bak', 'wp-config.bak', 'wp-config.php.old', 'wp-config.php.save', 'wp-config.php.orig', 'wp-config.php.txt', 'wp-config.php~', '.wp-config.php.swp', 'WP-CONFIG.PHP.BAK',
          'dump.sql', 'DUMP.SQL', 'site.sql.gz', 'debug.log', 'php_errors.LOG', 'error_log', '.env', 'readme.html', 'license.txt', 'README.HTML'] as $name) {
    assert_true(preg_match($sensitive, $name) === 1, "sensitive block denies {$name}");
}
foreach (['wp-config.php', 'wp-config-sample.php', 'index.php', 'style.css', 'image.jpg', 'my-error_log-viewer.js', 'catalog.txt', 'readme.txt', 'environment.js'] as $name) {
    assert_true(preg_match($sensitive, $name) !== 1, "sensitive block leaves {$name} alone");
}

// One list of copy suffixes: every name FileChecks flags as a wp-config copy is denied here.
$copy = new ReflectionClassConstant(\SFX\SiteCheck\Checks\FileChecks::class, 'CONFIG_COPY');
foreach (explode('|', \SFX\SiteCheck\Checks\FileChecks::COPY_SUFFIXES) as $suffix) {
    foreach (["wp-config.php.{$suffix}", ".wp-config.php.{$suffix}", "wp-config.{$suffix}"] as $name) {
        assert_true(preg_match($copy->getValue(), $name) === 1, "FileChecks flags {$name}");
        assert_true(preg_match($sensitive, $name) === 1, "sensitive block denies every flagged copy: {$name}");
    }
}
assert_true(preg_match('/subfolder/i', $blocks['sensitive']['note']) === 1 && strpos($blocks['sensitive']['note'], 'readme.html') !== false && strpos($blocks['sensitive']['note'], '.log') !== false,
    'sensitive block says it also applies in subfolders (readme.html, .log)');

// ------------------------------------------------------------ hidden files

assert_same($T . '/srv/www/.htaccess', $blocks['hidden']['file'], 'hidden-files block goes into the web root');
$hidden = files_match($blocks['hidden']['text']);
foreach (['.user.ini', '.htpasswd', '.DS_Store', '.gitignore', '.env'] as $name) {
    assert_true(preg_match($hidden, $name) === 1, "hidden-files block denies {$name}");
}
assert_true(strpos($blocks['hidden']['note'], '.svn') !== false, 'the note names the gap: files inside a hidden folder are not covered');
// FilesMatch sees the file name only: .well-known/acme-challenge/<token> is never a dot name.
foreach (['acme-token', 'apple-app-site-association', 'index.php', 'style.css', 'image.jpg'] as $name) {
    assert_true(preg_match($hidden, $name) !== 1, "hidden-files block leaves {$name} alone");
}

// ------------------------------------------------------------ .git

assert_same($T . '/srv/www/.htaccess', $blocks['git']['file'], '.git block goes into the root .htaccess (amended 2026-12-08)');
assert_true(strpos($blocks['git']['text'], 'Require') === false && strpos($blocks['git']['text'], 'Deny') === false, '.git block denies nothing site-wide');
assert_true(strpos($blocks['git']['text'], '<IfModule mod_alias.c>') !== false, '.git block is ignored without mod_alias');
assert_true(preg_match('/RedirectMatch 404 "([^"]+)"/', $blocks['git']['text'], $m) === 1, '.git block answers 404');
$git = "\x01" . $m[1] . "\x01";
foreach (['/.git/HEAD', '/.git/config', '/sub/dir/.git/objects/ab/cd', '/.GIT/config', '/.git', '/.git/'] as $path) {
    assert_true(preg_match($git, $path) === 1, ".git block hits {$path}");
}
foreach (['/', '/index.php', '/style.css', '/.github/x', '/x.git', '/.gitignore', '/my.git/HEAD', '/wp-login.php', '/wp-content/uploads/a.jpg'] as $path) {
    assert_true(preg_match($git, $path) !== 1, ".git block leaves {$path} alone");
}

// ------------------------------------------------------------ directory listing

assert_true(strpos($blocks['indexes']['text'], 'Options -Indexes') !== false, 'Options -Indexes in its own block');
assert_true(strpos($blocks['indexes']['note'], '500') !== false && strpos($blocks['indexes']['note'], 'AllowOverride') !== false, 'listing block warns about error 500 (AllowOverride)');
assert_same($T . '/srv/www/.htaccess', $blocks['indexes']['file'], 'listing block goes into the web root');

// ------------------------------------------------------------ uploads

assert_same($T . '/data/media/uploads/.htaccess', $blocks['uploads']['file'], 'uploads block path is the resolved uploads dir');
$uploads = files_match($blocks['uploads']['text']);
foreach (['x.php', 'X.PHP', 'x.php.jpg', 'shell.PhP.png', 'a.phtml', 'a.PHTML', 'b.php5', 'b.php7', 'c.phar', 'd.pht', 'e.Pht.gif', 'f.php7.jpg'] as $name) {
    assert_true(preg_match($uploads, $name) === 1, "uploads block denies {$name}");
}
foreach (['photo.jpg', 'php.jpg', 'my-php-notes.pdf', 'phpinfo.png', 'graph.svg'] as $name) {
    assert_true(preg_match($uploads, $name) !== 1, "uploads block leaves {$name} alone");
}

// ------------------------------------------------------------ XML-RPC: commented out

foreach (explode("\n", trim($blocks['xmlrpc']['text'])) as $line) {
    assert_true($line === '' || $line[0] === '#', "xmlrpc block is entirely commented out ('{$line}')");
}
assert_true(stripos($blocks['xmlrpc']['text'], 'Jetpack') !== false, 'xmlrpc block names apps and Jetpack');
assert_true(strpos($blocks['xmlrpc']['text'], 'xmlrpc.php') !== false, 'xmlrpc block targets xmlrpc.php');

// ------------------------------------------------------------ fallbacks and nginx

$no_web = $locations;
$no_web['web'] = null;
$files = array_column(Template::blocks($no_web, false), 'file', 'id');
foreach (['sensitive', 'hidden', 'git', 'indexes', 'xmlrpc'] as $id) {
    assert_same(null, $files[$id], "{$id}: web root unknown → location unknown, no bare .htaccess path");
}
assert_same($T . '/data/media/uploads/.htaccess', $files['uploads'], 'uploads path unaffected by an unknown web root');
$no_uploads = $locations;
$no_uploads['uploads'] = null;
$files = array_column(Template::blocks($no_uploads, true), 'file', 'id');
assert_same(null, $files['uploads'], 'uploads unknown → location unknown');
assert_same($T . '/srv/www/.htaccess', $files['sensitive'], 'root path unaffected by unknown uploads');
foreach (Template::blocks($no_uploads, true) as $block) {
    assert_true(strpos($block['text'], '.htaccess') === false || $block['id'] !== 'uploads', 'no bare path in block text');
}

$nginx = array_column(Template::blocks($locations, true), null, 'id');
assert_true(isset($nginx['nginx']), 'nginx text shown when the server looks like nginx');
$text = $nginx['nginx']['text'];
assert_true(strpos($text, 'deny all;') !== false, 'nginx text denies');
assert_true(strpos($text, '/media/uploads/') !== false, 'nginx uploads rule uses the uploads URL path');
assert_true(strpos($text, 'autoindex off;') !== false, 'nginx text turns listings off');
assert_true(strpos($text, 'location ~ /\\.(?!well-known/) {') !== false, 'nginx denies dot paths, except .well-known');
$dot = '#/\\.(?!well-known/)#';
assert_true(preg_match($dot, '/.user.ini') === 1 && preg_match($dot, '/.well-known/acme-challenge/x') !== 1, 'nginx dot rule: .user.ini denied, .well-known allowed');
assert_true(preg_match('/^# BEGIN sfx-nginx/', $text) === 1 && preg_match('/# END sfx-nginx$/', rtrim($text)) === 1, 'nginx text carries sfx markers');
assert_true(preg_match('/\b(rewrite|return|add_header)\b/', $text) !== 1, 'nginx text: no rewrite, return or add_header');
assert_true(preg_match('/^# .*before.*PHP/m', $text) === 1, 'nginx text says the deny locations go before the PHP location block');
assert_true(strpos($text, 'location ~ \\.php$') !== false, 'nginx placement hint names the usual PHP location');

$GLOBALS['is_nginx'] = true;
assert_same(true, Template::looks_like_nginx(), 'WordPress\' $is_nginx → nginx');
$GLOBALS['is_nginx'] = false;
assert_same(false, Template::looks_like_nginx(), 'not nginx');

// Gate B pass 3: the PHP-like rule matches the extension anywhere in the name (rule 6), Apache and nginx.
foreach (['x.phtml~', 'x.php~', 'x.php_old', 'x.phpx', 'x.pharx'] as $name) {
    assert_true(preg_match($uploads, $name) === 1, "uploads block denies {$name}");
}
$nginx_text = array_column(Template::blocks($locations, true), null, 'id')['nginx']['text'];
preg_match('/location ~\* "([^"]+)" \{/', substr($nginx_text, strpos($nginx_text, '/media/uploads/') - 20), $m);
$re = '~' . ($m[1] ?? 'none') . '~i';
foreach (['/media/uploads/x.phtml~', '/media/uploads/x.php~', '/media/uploads/2026/x.php.jpg'] as $uri) {
    assert_true(preg_match($re, $uri) === 1, "nginx uploads rule denies {$uri}");
}
assert_true(preg_match($re, '/index.php') !== 1 && preg_match($re, '/wp-login.php') !== 1, 'nginx uploads rule stays inside uploads');
// Unknown uploads: no nginx uploads rule at all (never the whole site).
$text = array_column(Template::blocks($no_uploads, true), null, 'id')['nginx']['text'];
assert_true(strpos($text, '^/.*') === false && preg_match('/location ~\* \^\/\.\*/', $text) !== 1, 'unknown uploads → no site-wide PHP deny');
assert_true(preg_match('/(php\[57\]|phtml)/', $text) !== 1, 'unknown uploads → no PHP deny location in the nginx text');

// Gate B pass 4: nginx matches the decoded URI, so the uploads path is decoded once, escaped and quoted.
$encoded = $locations;
$encoded['uploads']['url'] = 'https://ex.test/media%20files/(x)/';
$text = array_column(Template::blocks($encoded, true), null, 'id')['nginx']['text'];
assert_true(strpos($text, 'location ~* "^/media files/\(x\)/.*\.(php|pht|phar)" {') !== false && preg_match('/location ~\* "(\^\/media[^"]+)" \{/', $text, $m) === 1, 'decoded, regex-escaped and quoted: ' . $text);
assert_true(preg_match('~' . $m[1] . '~i', '/media files/(x)/shell.php') === 1, 'the rule matches the decoded URI nginx sees');

// Gate B pass 7: uploads on another host (CDN) or at "/" → no nginx uploads rule, a note instead.
foreach (['https://cdn.example/' => 'CDN at the root', 'https://cdn.example/media/' => 'CDN with a path', 'https://ex.test/' => 'uploads at /'] as $url => $what) {
    $cdn = $locations;
    $cdn['uploads']['url'] = $url;
    $text = array_column(Template::blocks($cdn, true), null, 'id')['nginx']['text'];
    assert_true(preg_match('/(php\|pht\|phar)/', $text) !== 1, "{$what}: no PHP deny location");
    assert_true(strpos($text, 'another host') !== false || strpos($text, 'could not be determined') !== false || strpos($text, 'root') !== false, "{$what}: a note says why");
}

// Gate B pass 8: only with an established web root and uploads on its host below the root.
$split = $locations;
$split['web'] = null;
$split['wordpress'] = ['dir' => $T . '/srv/www/wp/', 'url' => 'https://wp.example/'];
$split['uploads']['url'] = 'https://wp.example/media/';
$text = array_column(Template::blocks($split, true), null, 'id')['nginx']['text'];
assert_true(preg_match('/(php\|pht\|phar)/', $text) !== 1, 'web root not established → no uploads rule, never compared with the WordPress host');
assert_true(strpos($text, 'not established') !== false, 'and the note says why');

// ------------------------------------------------------------ amended 2026-12-08: placement, withholding, offered/folded

// Groups: every Apache block but uploads targets the root .htaccess; uploads its own; nginx its own.
$groups = array_column(Template::blocks($locations, true), 'group', 'id');
assert_same(['sensitive' => 'root', 'hidden' => 'root', 'git' => 'root', 'indexes' => 'root', 'uploads' => 'uploads', 'xmlrpc' => 'root', 'nginx' => 'nginx'], $groups, 'target groups');

// Placement rule: no root block, pasted anywhere, denies the entry points or ordinary files by what it matches.
foreach ($blocks as $id => $block) {
    if ($block['group'] !== 'root') {
        continue;
    }
    assert_true(preg_match('/^\s*(Require all denied|Deny from all)/m', preg_replace('/<FilesMatch[\s\S]*?<\/FilesMatch>|^#.*$/m', '', $block['text'])) !== 1, "{$id}: no deny outside a file-name match");
    if (preg_match('/<FilesMatch "([^"]+)">/', $block['text'], $m) === 1) {
        foreach (['index.php', 'wp-login.php', 'wp-cron.php', 'style.css', 'app.js', 'image.jpg', 'admin-ajax.php', 'load-styles.php'] as $name) {
            assert_true(preg_match("\x01" . $m[1] . "\x01", $name) !== 1, "{$id}: leaves {$name} reachable in any .htaccess");
        }
    }
}
// The uploads block is the one that would deny index.php: that is why it is withheld where its folder holds entry points.
assert_true(preg_match($uploads, 'index.php') === 1, 'uploads block denies index.php (the reason for its own group)');

$withheld = static function (array $loc): array {
    return array_column(Template::blocks($loc, false), null, 'id')['uploads'];
};
assert_same('', $withheld($locations)['withheld'], 'separate uploads folder → block given');
foreach ([
    'uploads = web root'            => ['uploads' => $T . '/srv/www/'],
    'uploads = WordPress root'      => ['uploads' => $T . '/srv/www/wp/'],
    'uploads contains the web root' => ['uploads' => $T . '/srv/'],
    'dot spelling of the web root'  => ['uploads' => $T . '/srv/www/wp/../'],
    'unresolvable uploads'          => ['uploads' => $T . '/nope/uploads/'],
] as $what => $set) {
    $loc = $locations;
    $loc['uploads']['dir'] = $set['uploads'];
    $b = $withheld($loc);
    assert_true($b['withheld'] !== '' && $b['text'] === '', "{$what}: no uploads block");
}
$loc = $locations;
$loc['web'] = null;
$loc['uploads']['dir'] = $T . '/srv/';
assert_true($withheld($loc)['withheld'] !== '', 'web unknown, uploads contains the WordPress root → withheld');
$loc = $locations;
$loc['uploads'] = null;
assert_true($withheld($loc)['withheld'] !== '' && $withheld($loc)['text'] === '', 'uploads unknown → withheld');
if (@symlink($T . '/srv/www', $T . '/link-to-www')) {
    $loc = $locations;
    $loc['uploads']['dir'] = $T . '/link-to-www/';
    assert_true($withheld($loc)['withheld'] !== '', 'symlink to the web root → withheld');
}
$loc = ['wordpress' => ['dir' => $T . '/x/www/', 'url' => 'https://ex.test/'], 'web' => ['dir' => $T . '/x/www/', 'url' => 'https://ex.test/'], 'uploads' => ['dir' => $T . '/x/www-uploads/', 'url' => 'https://ex.test/up/']];
assert_same('', $withheld($loc)['withheld'], 'directory boundary, not string prefix: www-uploads beside www → given');
$loc['uploads']['dir'] = $T . '/x/www/wp-content/uploads/';
assert_same('', $withheld($loc)['withheld'], 'ordinary wp-content/uploads → given');

// Gate B gbhtx5r2wq pass 1: Windows realpath() results (backslashes, drive letters) compare by directory.
assert_true(Template::contains('C:\\sites', 'C:\\sites\\wordpress'), 'Windows: parent contains child');
assert_true(Template::contains('c:\\sites\\', 'C:\\sites\\wordpress'), 'Windows: drive-letter case and trailing separator');
assert_true(Template::contains('C:\\sites\\wordpress', 'C:\\sites\\wordpress'), 'Windows: equal');
assert_true(!Template::contains('C:\\sites\\www-uploads', 'C:\\sites\\www'), 'Windows: sibling with a shared prefix');
assert_true(!Template::contains('C:\\sites\\wordpress\\wp-content\\uploads', 'C:\\sites\\wordpress'), 'Windows: uploads below the root is fine');
assert_true(!Template::contains('/x/www-uploads', '/x/www') && Template::contains('/x', '/x/www'), 'POSIX: boundary and ancestor');

// Offered only on Rot/Gelb (owner: "nur Blöcke für Prüfungen, die rot/gelb sind").
$run = static fn(array $statuses): array => ['run' => 'r', 'date' => 1, 'user' => 1, 'profile' => 'live', 'results' => array_map(static fn(string $st): array => ['status' => $st], $statuses)];
$state = static fn(string $id, ?array $last): array => Template::state($blocks[$id], $last);
assert_same(false, $state('indexes', null)['offered'], 'no saved run → folded');
assert_true(strpos($state('indexes', null)['reason'], 'run the check') !== false, 'no saved run → says so');
assert_same(true, $state('indexes', $run(['dir_listing' => 'red']))['offered'], 'listing red → offered');
assert_same(true, $state('indexes', $run(['dir_listing' => 'yellow']))['offered'], 'listing yellow → offered');
assert_same(false, $state('indexes', $run(['dir_listing' => 'green']))['offered'], 'listing green → folded');
assert_true(strpos($state('indexes', $run(['dir_listing' => 'green']))['reason'], 'no problem') !== false, 'green → "no problem"');
foreach (['hint', 'unknown'] as $st) {
    assert_same(false, $state('indexes', $run(['dir_listing' => $st]))['offered'], "listing {$st} → folded");
    assert_true(strpos($state('indexes', $run(['dir_listing' => $st]))['reason'], 'could not confirm') !== false, "{$st} → could not confirm");
}
assert_same(false, $state('indexes', $run(['https' => 'red']))['offered'], 'check missing from the run → folded');
assert_same(true, $state('sensitive', $run(['logs_public' => 'green', 'public_files' => 'yellow']))['offered'], 'one of several checks yellow → offered');
assert_same(false, $state('sensitive', $run(['logs_public' => 'green', 'config_copies' => 'green', 'backups_public' => 'green', 'vcs_env' => 'green', 'public_files' => 'hint']))['offered'], 'hint among greens → folded');
assert_same(false, $state('hidden', $run(['vcs_env' => 'red']))['offered'], 'hidden files: always folded (no check)');
assert_same(true, $state('uploads', $run(['php_in_uploads' => 'red']))['offered'], 'PHP runs in uploads → offered');
assert_same(false, $state('uploads', $run(['php_in_uploads' => 'hint']))['offered'], 'indicator hint → folded');
assert_same(true, $state('git', $run(['vcs_env' => 'yellow']))['offered'], '.git exposed → offered');
assert_same(true, Template::state(array_column(Template::blocks($locations, true), null, 'id')['nginx'], null)['offered'], 'nginx text unchanged: always shown');

echo "site-check template: ok\n";
