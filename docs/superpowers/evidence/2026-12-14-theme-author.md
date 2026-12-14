# Evidence — per-site theme author (AC-8)

Spec: [2026-12-14-theme-author-design.md](../specs/2026-12-14-theme-author-design.md). Run 2026-12-14 in
Chrome (Claude in Chrome) on the local DDEV site, WordPress 7.2, German admin, logged in as an
administrator. The branch's `SHIPPED` files were copied into the site's theme folder for the run.

## Prior state (recorded before the first write)

- `sfx_general_theme_author`, `sfx_general_theme_author_uri`, `sfx_general_theme_name`: absent
  (`ddev wp option get` exit 1).
- `sfx_general_theme_preview_image`: present (its option id predates the run).
- Theme folder `wp-content/themes/sfx-bricks-child` (version 0.44.1): copied whole to the scratchpad.

## Steps and results

| Step | Result | Screenshot |
|---|---|---|
| Theme Details before | "Von Daniel Sänger (smilefx.io)", linked to `https://smilefx.io/` | [details-before](2026-12-14-theme-author-details-before.jpg) |
| Theme Preview tab | "Theme-Name", then "Theme-Autor" (placeholder `Daniel Sänger (smilefx.io)`), then "Autor-Link" (placeholder `https://smilefx.io/`), then "Theme-Vorschaubild"; each label above its field | [settings-fields](2026-12-14-theme-author-settings-fields.jpg) |
| Typed `Müller & Söhne's <b>Agentur</b>` and `agentur.example/?a=1&b=2`, saved through the form | `ddev wp option get` → `Müller & Söhne's Agentur` (tags stripped) and `https://agentur.example/?a=1&b=2` (`https://` added, `&` raw) | — |
| Theme Details after | "Von Müller & Söhne's Agentur", linked; overlay HTML `<a href="https://agentur.example/?a=1&amp;b=2">Müller &amp; Söhne's Agentur</a>` | [details-after](2026-12-14-theme-author-details-after.jpg) |
| Card (DOM) | `.theme-author` reads `Von Müller &amp; Söhne's Agentur`; core hides the card's author line by CSS, so it is read from the DOM, not seen | — |
| Other themes (DOM) | Bricks and Ipsum keep their `author` / `authorAndUri` | — |
| Link emptied, name kept, saved | option `''`; Theme Details "Von Müller & Söhne's Agentur" with **no** link (0 `<a>` in the author line) | [details-name-only](2026-12-14-theme-author-details-name-only.jpg) |
| Name emptied, link `javascript:alert(1)`, saved | both options `''`; Theme Details back to "Von Daniel Sänger (smilefx.io)" linked to `https://smilefx.io/` | — |

## Restore (done after the run)

- `sfx_general_theme_author`, `sfx_general_theme_author_uri` deleted; `ddev wp option get` exit 1 for both.
- `sfx_general_theme_name` had been created empty by the form saves; deleted, absent again.
- `sfx_general_theme_preview_image` and `sfx_general_options`: re-saved by the form with their unchanged values.
- Theme folder restored from the copy (`rsync --delete`); `diff -rq` against the copy: no differences;
  active theme back at 0.44.1.

## Not covered by this run

The link-only case (header name linked to a new link) and the Customizer's installed-theme list:
both covered by `tests/theme-author-test.php` (AC-4) and the shared `wp_prepare_themes_for_js` path.
The data purge in the browser: `tests/data-purge-test.php` Case 14.
