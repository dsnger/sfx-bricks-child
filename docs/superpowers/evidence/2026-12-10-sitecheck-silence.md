# Sicherheits-Check: code-free placeholder in uploads — proof (2026-12-10)

Finding on conrizon.com (theme 0.45.1, check 2026-12-09 19:12): `uploads/dashboard-logos/index.php`,
17 bytes `3c3f706870202f2f2053696c656e63650a` (`<?php // Silence` + LF), graded Gelb
"PHP file in the uploads folder, check it". Spec: `docs/superpowers/specs/2026-10-10-site-check-design.md`,
"Changed 2026-12-10".

## Before / after (battery tests)

The new tests run against the old code (`a54bdf1`, worktree copy with only the tests replaced):

```
== server-checks (old code a54bdf1 + new tests)
FAIL: code-free placeholder dashboard-logos/index.php → Grün
  expected: 'green'
  actual:   'yellow'
== outside-checks (old code a54bdf1 + new tests)
FAIL: /wp-content/uploads/: conrizon's `<?php // Silence` placeholder → requested
```

With the change: `tests/site-check-server-checks-test.php`, `tests/site-check-outside-checks-test.php`
and `tests/site-check-probe-test.php` pass, and `./quality.sh` passes (94 PHP, 9 JS tests).
Counter-cases that stay Gelb (server-checks test): comment then a command, `<?php /* x */ eval(...)`,
HTML after `?>`, text after `?>` on the comment line, a 600-byte comment file, an unclosed `/*`,
`#[Attr]`, a BOM before `<?php`, `<?` short tag, `<?php?>`, whitespace only, plain text, a vertical tab.
With `zend.multibyte=1` the UTF-7 case `<?php // +AAo-echo 1;` is not a placeholder (subprocess test).

Cross-check, not committed: 400,000 random files built from PHP lexer fragments; the 74,355 the
rule accepted were tokenised with `token_get_all()` (PHP 8.5.2) — none held a token other than
open tag, comment, doc comment, whitespace, close tag or whitespace-only inline HTML.

## Real run on the local test site

DDEV site `sfx-bricks-child.ddev.site`, theme copy replaced by this branch for the run and restored
afterwards (0.44.1 again, original `dashboard-logos/index.php` back). `uploads/dashboard-logos/index.php`
held exactly the conrizon bytes. Sicherheits-Check → "Jetzt prüfen":

![PHP-Dateien im Uploads-Ordner: Grün, harmlose Platzhalterdatei ohne Code](2026-12-10-sitecheck-silence/php-files-uploads-placeholder-green.png)
