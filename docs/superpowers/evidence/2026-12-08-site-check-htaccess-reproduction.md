# Site check .htaccess template — Apache reproduction (2026-12-08)

Story: `docs/superpowers/stories/2026-12-08-site-check-htaccess-template-safety-story.md` AC-7 (and the AC-6 signal). Plan Task 4a.
Run on a disposable `php:8.2-apache` container (the DDEV demo runs nginx, where `.htaccess` has no effect). `mod_rewrite` loaded and `AllowOverride All` asserted before any case; the docroot's `index.php` is a front controller that prints `HOME` for `/` and answers 404 for any other routed path, as WordPress does. The WordPress rewrite block sits below the pasted blocks, as the template's steps say. The container is removed by a `trap` declared before it starts (checked afterwards: no container left).

Old template = `inc/SiteCheck/Template.php` on `main` (v0.44.3), every block concatenated as on the incident site. New = this branch, every block of the root group.

## Output

```
image: php@sha256:b984866993ba8189f1df9f4fc4a09be9ad7603fd27b20e42a693c830f751f98d
apache: Server version: Apache/2.4.71 (Debian); rewrite_module loaded; AllowOverride All
== baseline: WordPress block only
  ok   / → 200
  ok   / says HOME
  ok   /style.css → 200
  ok   /nope → 404
== run 1: old template, every block pasted into the root .htaccess (the incident)
  ok   / → 403 (not 200)
  ok   /style.css → 403 (not 200)
== run 2: new template, every root-group block pasted into the root .htaccess
  ok   / → 200
  ok   / says HOME
  ok   /style.css → 200
  ok   /.git/HEAD → 404
  ok   /.git/config → 404
  ok   /.git/ → 404
== run 3: new uploads block in uploads/.htaccess (the indicator's signal)
  ok   /wp-content/uploads/sfx-site-check-0123456789abcdef0123456789abcdef.php → 403
  ok   /wp-content/uploads/sfx-site-check-0123456789abcdef0123456789abcdef.txt → 404
  ok   / → 200
== run 3b: without the uploads block
  ok   /wp-content/uploads/sfx-site-check-0123456789abcdef0123456789abcdef.php → 404
  ok   /wp-content/uploads/sfx-site-check-0123456789abcdef0123456789abcdef.txt → 404
RESULT: PASS
```

Duration 1 min 19 s (image pull included).

## The `.htaccess` files used

Run 1 (old, whole template in the root):

```apache
# BEGIN sfx-sensitive-files
<FilesMatch "(?i)^(\.?wp-config.*(\.(bak|old|save|orig|txt|swp|swo)|~)|.*\.sql(\.gz)?|.*\.log|error_log|\.env|readme\.html|license\.txt)$">
	<IfModule mod_authz_core.c>
		Require all denied
	</IfModule>
	<IfModule !mod_authz_core.c>
		Order allow,deny
		Deny from all
	</IfModule>
</FilesMatch>
# END sfx-sensitive-files
# BEGIN sfx-hidden-files
<FilesMatch "^\.">
	<IfModule mod_authz_core.c>
		Require all denied
	</IfModule>
	<IfModule !mod_authz_core.c>
		Order allow,deny
		Deny from all
	</IfModule>
</FilesMatch>
# END sfx-hidden-files
# BEGIN sfx-git
<IfModule mod_authz_core.c>
	Require all denied
</IfModule>
<IfModule !mod_authz_core.c>
	Order allow,deny
	Deny from all
</IfModule>
# END sfx-git
# BEGIN sfx-indexes
Options -Indexes
# END sfx-indexes
# BEGIN sfx-uploads-php
<FilesMatch "(?i)\.(php|pht|phar)">
	<IfModule mod_authz_core.c>
		Require all denied
	</IfModule>
	<IfModule !mod_authz_core.c>
		Order allow,deny
		Deny from all
	</IfModule>
</FilesMatch>
# END sfx-uploads-php
# BEGIN sfx-xmlrpc
# Apps and Jetpack need XML-RPC. Remove the leading # only if nothing on this site uses it.
# <Files xmlrpc.php>
# 	<IfModule mod_authz_core.c>
# 		Require all denied
# 	</IfModule>
# 	<IfModule !mod_authz_core.c>
# 		Order allow,deny
# 		Deny from all
# 	</IfModule>
# </Files>
# END sfx-xmlrpc
# BEGIN WordPress
<IfModule mod_rewrite.c>
RewriteEngine On
RewriteBase /
RewriteRule ^index\.php$ - [L]
RewriteCond %{REQUEST_FILENAME} !-f
RewriteCond %{REQUEST_FILENAME} !-d
RewriteRule . /index.php [L]
</IfModule>
# END WordPress
```

Run 2 (new, root group in the root):

```apache
# BEGIN sfx-sensitive-files
<FilesMatch "(?i)^(\.?wp-config.*(\.(bak|old|save|orig|txt|swp|swo)|~)|.*\.sql(\.gz)?|.*\.log|error_log|\.env|readme\.html|license\.txt)$">
	<IfModule mod_authz_core.c>
		Require all denied
	</IfModule>
	<IfModule !mod_authz_core.c>
		Order allow,deny
		Deny from all
	</IfModule>
</FilesMatch>
# END sfx-sensitive-files
# BEGIN sfx-hidden-files
<FilesMatch "^\.">
	<IfModule mod_authz_core.c>
		Require all denied
	</IfModule>
	<IfModule !mod_authz_core.c>
		Order allow,deny
		Deny from all
	</IfModule>
</FilesMatch>
# END sfx-hidden-files
# BEGIN sfx-git
<IfModule mod_alias.c>
	RedirectMatch 404 "(?i)(^|/)\.git(/|$)"
</IfModule>
# END sfx-git
# BEGIN sfx-indexes
Options -Indexes
# END sfx-indexes
# BEGIN sfx-xmlrpc
# Apps and Jetpack need XML-RPC. Remove the leading # only if nothing on this site uses it.
# <Files xmlrpc.php>
# 	<IfModule mod_authz_core.c>
# 		Require all denied
# 	</IfModule>
# 	<IfModule !mod_authz_core.c>
# 		Order allow,deny
# 		Deny from all
# 	</IfModule>
# </Files>
# END sfx-xmlrpc
# BEGIN WordPress
<IfModule mod_rewrite.c>
RewriteEngine On
RewriteBase /
RewriteRule ^index\.php$ - [L]
RewriteCond %{REQUEST_FILENAME} !-f
RewriteCond %{REQUEST_FILENAME} !-d
RewriteRule . /index.php [L]
</IfModule>
# END WordPress
```

Run 3 (new uploads block, in `wp-content/uploads/.htaccess`):

```apache
# BEGIN sfx-uploads-php
<FilesMatch "(?i)\.(php|pht|phar)">
	<IfModule mod_authz_core.c>
		Require all denied
	</IfModule>
	<IfModule !mod_authz_core.c>
		Order allow,deny
		Deny from all
	</IfModule>
</FilesMatch>
# END sfx-uploads-php
```

## The script

```bash
#!/bin/bash
# Apache reproduction for the site-check .htaccess template (story 2026-12-08 AC-7, AC-6 signal).
set -eu
SP="$(cd "$(dirname "$0")" && pwd)"
REPO=/Users/daniel/orca/workspaces/sfx-bricks-child/sitecheck-htaccess
IMAGE=php:8.2-apache
CID=""
cleanup() { if [ -n "$CID" ]; then docker rm -f "$CID" >/dev/null 2>&1 || true; fi; }
trap cleanup EXIT INT TERM

WWW="$SP/www"; OLD="$SP/old"
case "$WWW" in "$SP"/www) ;; *) echo "bad docroot" >&2; exit 1;; esac
rm -rf "$WWW" "$OLD"
mkdir -p "$WWW/wp-content/uploads" "$WWW/.git" "$OLD/inc/SiteCheck/Checks"
cd "$REPO"
git show main:inc/SiteCheck/Template.php > "$OLD/inc/SiteCheck/Template.php"
git show main:inc/SiteCheck/Checks/FileChecks.php > "$OLD/inc/SiteCheck/Checks/FileChecks.php"
cat > "$WWW/index.php" <<'PHP'
<?php
$p = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if ($p === '/' || $p === '/index.php') { echo 'HOME'; } else { http_response_code(404); echo 'NOT FOUND'; }
PHP
echo 'body{}' > "$WWW/style.css"
echo 'ref: refs/heads/main' > "$WWW/.git/HEAD"
printf '[core]\n\trepositoryformatversion = 0\n' > "$WWW/.git/config"
WP='# BEGIN WordPress
<IfModule mod_rewrite.c>
RewriteEngine On
RewriteBase /
RewriteRule ^index\.php$ - [L]
RewriteCond %{REQUEST_FILENAME} !-f
RewriteCond %{REQUEST_FILENAME} !-d
RewriteRule . /index.php [L]
</IfModule>
# END WordPress'

docker pull -q "$IMAGE" >/dev/null
echo "image: $(docker image inspect --format '{{index .RepoDigests 0}}' "$IMAGE")"
CID=$(docker run -d -p 127.0.0.1::80 -v "$WWW":/var/www/html "$IMAGE")
docker exec "$CID" a2enmod rewrite >/dev/null
docker exec "$CID" sed -i '/<Directory \/var\/www\/>/,/<\/Directory>/ s/AllowOverride None/AllowOverride All/' /etc/apache2/apache2.conf
docker exec "$CID" apache2ctl -k graceful
sleep 2
docker exec "$CID" apache2ctl -M 2>/dev/null | grep -q rewrite_module || { echo "rewrite not loaded" >&2; exit 1; }
docker exec "$CID" sh -c "sed -n '/<Directory \/var\/www\/>/,/<\/Directory>/p' /etc/apache2/apache2.conf" | grep -q 'AllowOverride All' || { echo "AllowOverride All not set" >&2; exit 1; }
echo "apache: $(docker exec "$CID" apache2ctl -v | head -1); rewrite_module loaded; AllowOverride All"
PORT=$(docker port "$CID" 80/tcp | head -1 | sed 's/.*://')
U="http://127.0.0.1:$PORT"
code() { curl -s -o /dev/null --max-time 10 -w '%{http_code}' "$U$1"; }
body() { curl -s --max-time 10 "$U$1"; }
for i in 1 2 3 4 5 6 7 8 9 10; do [ "$(code /style.css)" = 200 ] && break; sleep 1; done
fail=0
expect() { local got; got=$(code "$1"); if [ "$got" = "$2" ]; then echo "  ok   $1 → $got"; else echo "  FAIL $1 → $got (expected $2)"; fail=1; fi; }
expect_not() { local got; got=$(code "$1"); if [ "$got" != "$2" ]; then echo "  ok   $1 → $got (not $2)"; else echo "  FAIL $1 → $got"; fail=1; fi; }
HEX=0123456789abcdef0123456789abcdef

echo "== baseline: WordPress block only"
printf '%s\n' "$WP" > "$WWW/.htaccess"; rm -f "$WWW/wp-content/uploads/.htaccess"
expect / 200; [ "$(body /)" = HOME ] && echo "  ok   / says HOME" || { echo "  FAIL / body"; fail=1; }
expect /style.css 200; expect /nope 404
[ $fail = 0 ] || { echo "baseline failed, stop"; exit 1; }

echo "== run 1: old template, every block pasted into the root .htaccess (the incident)"
{ php "$SP/gen.php" "$OLD" old "$WWW"; printf '%s\n' "$WP"; } > "$WWW/.htaccess"
cp "$WWW/.htaccess" "$SP/run1.htaccess"
expect_not / 200; expect_not /style.css 200

echo "== run 2: new template, every root-group block pasted into the root .htaccess"
{ php "$SP/gen.php" "$REPO" root "$WWW"; printf '%s\n' "$WP"; } > "$WWW/.htaccess"
cp "$WWW/.htaccess" "$SP/run2.htaccess"
expect / 200; [ "$(body /)" = HOME ] && echo "  ok   / says HOME" || { echo "  FAIL / body"; fail=1; }
expect /style.css 200; expect /.git/HEAD 404; expect /.git/config 404; expect /.git/ 404

echo "== run 3: new uploads block in uploads/.htaccess (the indicator's signal)"
php "$SP/gen.php" "$REPO" uploads "$WWW" > "$WWW/wp-content/uploads/.htaccess"
cp "$WWW/wp-content/uploads/.htaccess" "$SP/run3-uploads.htaccess"
expect "/wp-content/uploads/sfx-site-check-$HEX.php" 403
expect "/wp-content/uploads/sfx-site-check-$HEX.txt" 404
expect / 200
echo "== run 3b: without the uploads block"
rm -f "$WWW/wp-content/uploads/.htaccess"
expect "/wp-content/uploads/sfx-site-check-$HEX.php" 404
expect "/wp-content/uploads/sfx-site-check-$HEX.txt" 404

[ $fail = 0 ] && echo "RESULT: PASS" || { echo "RESULT: FAIL"; exit 1; }
```

`gen.php` (prints the blocks of a Template version):

```php
<?php
// php gen.php <repo-root-with-inc> <old|root|uploads> <docroot>
function __($t, $d = null) { return $t; }
[$_, $root, $mode, $doc] = $argv;
require $root . '/inc/SiteCheck/Checks/FileChecks.php';
if (is_file($root . '/inc/SiteCheck/Status.php')) { require $root . '/inc/SiteCheck/Status.php'; }
require $root . '/inc/SiteCheck/Template.php';
$loc = [
    'wordpress' => ['dir' => $doc . '/', 'url' => 'http://localhost/'],
    'web' => ['dir' => $doc . '/', 'url' => 'http://localhost/'],
    'uploads' => ['dir' => $doc . '/wp-content/uploads/', 'url' => 'http://localhost/wp-content/uploads/'],
];
$out = '';
foreach (\SFX\SiteCheck\Template::blocks($loc, false) as $b) {
    $group = $b['group'] ?? 'all';
    if ($mode === 'old' || ($mode === 'root' && $group === 'root') || ($mode === 'uploads' && $group === 'uploads')) {
        $out .= $b['text'];
    }
}
echo $out;
```

## Browser check on the local DDEV demo (plan Task 4b, 2026-12-08)

The demo (`https://sfx-bricks-child.ddev.site`, nginx) ran this branch's eight changed runtime files, copied over its theme copy (originals backed up; the copy is otherwise v0.44.1 and equal to `main` in those files). Headless Chrome through Playwright, signed in as the demo's administrator with a one-hour WP-CLI session that was destroyed afterwards. Steps and results (`browser-check.log`):

```
ok   reset done → template reload line visible: Die Ergebnisse haben sich geändert: Lade die Seite neu, damit diese Vorlage sie berücksichtigt.
ok   after the reload the reload line is gone
ok   no saved run: every Apache block folded into a closed disclosure (sfx-sc-tpl-sensitive:folded, sfx-sc-tpl-hidden:folded, sfx-sc-tpl-git:folded, sfx-sc-tpl-indexes:folded, sfx-sc-tpl-xmlrpc:folded, sfx-sc-tpl-uploads:folded, sfx-sc-tpl-nginx:open)
ok   run saved → template reload line visible
ok   php_in_uploads row: Selbst prüfen PHP-Ausführung im Uploads-Ordner Sicherheit1 Fund Befunde Unklar: Nicht angefragt: Der aktive Test wurde für diesen Lauf nicht angehakt. Von Hand: Öffne die oben genannte Adresse in einem privaten Browserfenster und vergleiche mit dem, was der Check erwartet (siehe „Warum“ unten). Eine
ok   php_in_uploads row after reload: Selbst prüfen PHP-Ausführung im Uploads-Ordner Sicherheit1 Fund Befunde Unklar: Nicht angefragt: Der aktive Test wurde für diesen Lauf nicht angehakt. Von Hand: Öffne die oben genannte Adresse in einem privaten Browserfenster und vergleiche mit dem, was der Check erwartet (siehe „Warum“ unten). Eine
ok   after the run: sfx-sc-tpl-sensitive:offered, sfx-sc-tpl-hidden:folded, sfx-sc-tpl-git:folded, sfx-sc-tpl-indexes:folded, sfx-sc-tpl-xmlrpc:folded, sfx-sc-tpl-uploads:folded, sfx-sc-tpl-nginx:offered
ok   select-all of the template panel does not contain the uploads block
ok   copy button sfx-sc-tpl-hidden copies exactly one block
ok   uploads disclosure starts closed: Nur in /var/www/html/wp-content/uploads/.htaccess. In der .htaccess des Hauptordners legt dieser Block die ganze Website lahm. Zum Anzeigen öffnen.
```

On this nginx demo the uploads indicator sees no server rule (nginx hands missing `.php` to PHP-FPM), so `php_in_uploads` stays "Selbst prüfen — Nicht angefragt", as the spec's fallback row says; the Hinweis row is proven by `tests/site-check-probe-test.php`, and the 403/404 signal it reads by the Apache run 3 above. The first attempt of this script failed one line because a hash-only `goto` does not reload the page (a test error); the run above reloads explicitly.

Screenshots (not committed): `1-no-run.png` (every block folded, "run the check first"), `2-php-in-uploads-row.png`, `3-after-run.png` (sensitive files offered, the rest folded with reasons), `4-uploads-open.png` (the uploads disclosure opened), `5-tab-top.png`.

## Real WordPress on Apache: the uploads indicator (2026-12-08, after the orchestrator's review)

A disposable WordPress (`wordpress:php8.2-apache`, Apache 2.4.69, mod_rewrite loaded, pretty permalinks working through the root `.htaccess`) with this branch's theme, German locale, and a throwaway database container; one `trap` removes both containers and the network. Script: `/private/tmp/claude-501/s/965431118361/scratchpad/apache-wp/run.sh`, browser step `/private/tmp/claude-501/s/965431118361/scratchpad/apache-wp/row.mjs`. The check was started from the page (active test not ticked), saved, and the row `php_in_uploads` read after a reload.

| State | missing `.php` / `.txt` in uploads | Row `PHP-Ausführung im Uploads-Ordner` |
|---|---|---|
| no uploads `.htaccess` | 404 / 404 | Selbst prüfen — "Nicht angefragt: Der aktive Test wurde für diesen Lauf nicht angehakt." |
| template block `sfx-uploads-php` in `wp-content/uploads/.htaccess` | 403 / 404, home page 200 | Info — "Indiz: Der Server sperrt .php-Adressen im Uploads-Ordner (HTTP 403 für eine nicht vorhandene Datei). Gewissheit gibt der aktive Test mit echter Datei." |

Screenshots (local): `/private/tmp/claude-501/s/965431118361/scratchpad/apache-wp/1-php-in-uploads-ohne-sperre.png`, `/private/tmp/claude-501/s/965431118361/scratchpad/apache-wp/2-php-in-uploads-mit-sperre.png`.

Date on the template tab: it uses `Runs::date_display()` (the site's own date and time format, like every date in the check). The DDEV demo's General Settings hold the English formats `F j, Y` / `g:i a`, hence "Dezember 8, 2026 2:48 p.m."; with the German formats the same call gives "8. Dezember 2026 14:28" (`wp_date()` checked on the demo).
