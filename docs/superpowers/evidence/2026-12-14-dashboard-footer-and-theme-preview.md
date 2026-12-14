# Evidence — dashboard footer line and theme preview image (2026-12-14)

Spec: [2026-12-14 design](../specs/2026-12-14-dashboard-footer-design.md). Local DDEV test site
(WordPress 7.2), real Chrome, logged in as the site's administrator. The site's theme copy (0.44.1,
from the main checkout) was backed up, replaced by this branch's `SHIPPED` files for the run, and
restored afterwards; the footer values were set back to their defaults.

## Footer line

| Step | How | Observed | Screenshot |
|---|---|---|---|
| Before (0.44.1) | dashboard | `<a href="https://smilefx.io" target="_blank" rel="noopener noreferrer"><svg…> Erstellt von smilefx.io</a>` | [before](2026-12-14-dashboard-footer-before.jpg) |
| AC-1 upgrade, nothing saved | branch installed, option without footer keys | footer markup identical to before (whitespace-normalised `outerHTML`) | — |
| AC-1 other tab saved | Sections tab saved unchanged | option `footer_enabled 1, footer_text '', footer_url ''` | — |
| Settings | General tab | three fields "Footer-Zeile anzeigen", "Footer-Text", "Footer-Link", German, same table layout as the other fields (label column left, as on the whole page) | [settings](2026-12-14-dashboard-footer-settings.jpg) |
| AC-3 own text/link | saved through the form | `<a href="https://muster-agentur.example" target="_blank" rel="noopener noreferrer"><svg…> Website von Muster Agentur</a>` | [custom](2026-12-14-dashboard-footer-custom.png) |
| AC-4 direct write | `wp option patch` stores `javascript:alert(1)` (no sanitizer on the CLI) | `<span><svg…> Website von Muster Agentur</span>`, no link; span `inline-flex`, 13px, muted colour as the link | — |
| AC-4 form | `javascript:alert(1)` submitted in the Footer-Link field | stored `''` | — |
| AC-2 off | toggle off, saved | option `footer_enabled 0`; dashboard has no `.sfx-dashboard-footer` | [off](2026-12-14-dashboard-footer-off.jpg) |
| D6 | Brand tab saved afterwards | `footer_enabled` stays `0`, text kept | — |

## Theme preview image (on General Theme Options, after the amendment)

The image moved from the Custom Dashboard to General Theme Options with its own option and the root
service `inc/ThemePreviewImage.php` (spec amendment). This run is on that code; an earlier run at the
old location is superseded.

| Step | How | Observed | Screenshot |
|---|---|---|---|
| Before | Appearance → Themes | `screenshot.png` | [before](2026-12-14-theme-preview-before.jpg) |
| Field (first build, superseded by the logo-style field below) | General Theme Options, tab "Theme-Vorschau" | option card; form `enctype=multipart/form-data` | — |
| Upload (option not yet in the database) | 1200×900 PNG, "Änderungen speichern" | option `…/uploads/2026/12/theme-screenshot-<time>-<rand>.webp` (Image Optimizer converted it, copies `-150x150`, `-300`, `-600`, `-1200`); exactly one upload although WordPress sanitized twice; "Die Einstellungen wurden gespeichert." shown once; `sfx_general_options` unchanged | — |
| AC-8 grid | Appearance → Themes | our card shows the upload; Bricks and Ipsum keep their `screenshot.png`/`.jpg` | [after](2026-12-14-theme-preview-after.jpg) |
| AC-8 details | theme details overlay | upload shown | [details](2026-12-14-theme-preview-details.jpg) |
| D9 SVG | an SVG with a `<script>` chosen (no browser-side check any more) and saved | notice "Ungültiger Dateityp. Bitte verwende PNG, JPG oder WebP."; option and files unchanged; no SVG in uploads | — |
| AC-9 remove | "Bild entfernen" ticked, saved | option `''`; no `theme-screenshot-*` file left | — |
| Plain save | saved without a file | image kept | — |
| AC-9 replace | JPG over an existing image | new upload stored; the old file and its four copies deleted | — |
| Footer | dashboard with this code | default footer unchanged | — |
| debug.log | entries of this run | nothing from this change | — |

Earlier run at the old location (Custom Dashboard, superseded code) also showed the Customizer's
installed-themes list using the upload for this theme only; the filter is the same.

## Preview field like the agency-logo field (amendment 2, AC-10, AC-11)

Shared script `assets/js/backend/logo-upload.js`, test site on this branch, Chrome. `alert()` was
replaced by a recorder in the page so the browser messages could be read without blocking dialogs.

| Step | Observed | Screenshot |
|---|---|---|
| Side by side | agency-logo row and preview row: same buttons, preview frame, description below, label left | [side by side](2026-12-14-logo-and-preview-field-side-by-side.jpg) |
| Preview field, nothing stored | script loaded; "Bild auswählen" shown, "Entfernen" and the native input hidden; label "Theme-Vorschaubild" in the left column | [empty](2026-12-14-preview-field-empty.jpg) |
| Choose a PNG | preview appears, "Entfernen" appears; saved → option set, "Die Einstellungen wurden gespeichert." | [chosen](2026-12-14-preview-field-chosen.jpg) |
| Gate B case: stored image → "Entfernen" → valid JPG → SVG | after the SVG: message "Ungültiger Dateityp. Bitte verwende PNG, JPG oder WebP.", input empty, preview empty, remove checkbox ticked again | — |
| Same with a 2.4 MB file | message "Datei zu groß. Maximale Größe ist 2 MB.", same restored removed state; saved → option `''`, all `theme-screenshot-*` files deleted | — |
| Stored image → valid JPG → SVG | preview back to the stored image, remove not ticked, "Entfernen" shown | — |
| Agency logo (Custom Dashboard) | shared and dashboard scripts loaded; an SVG still accepted with preview; a 2.4 MB PNG refused with the logo's unchanged message "File too large. Maximum size is 200KB." and the field back to empty (before, the SVG preview stayed); PNG chosen and saved → `brand_logo` set; "Entfernen" clears the hidden URL, saved → `''` | — |
| Contact logo | stored SVG logo shown; choose PNG → preview; "Entfernen" → preview, file and hidden URL cleared (not saved) | — |
| No JavaScript | the served HTML (fetched raw) has the native file input visible, both buttons `display: none`, the "Bild entfernen" checkbox visible; with the page put back into that state: the checkbox removed the image, the native input uploaded one (Themes grid shows it). Chrome's JavaScript was not switched off; the extension cannot do that | [no JS](2026-12-14-preview-field-nojs.jpg) |
| debug.log | no entries from this run | — |

Cleanup: test preview image and test agency logo (with their converted copies) deleted; agency logo
empty as before; the stored contact logo untouched.

Not run live (unit tests only): purge (it would wipe the shared test site's settings; pinned in
`tests/data-purge-test.php` Case 12), the `unfiltered_upload` bypass and stale two-tab saves (pinned in
`tests/theme-preview-image-test.php`).

Real WordPress check of the URL rule (`wp eval-file`, WordPress 7.2): `javascript:`, `JaVaScRiPt:`,
`ftp:` → `''`; `/contact`, `#top`, `?x=1`, `//evil.example` → kept by `esc_url_raw` but dropped by
the host/scheme check; `client.example` → `http://client.example`; matches the test stubs.
