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

## Theme preview image

| Step | How | Observed | Screenshot |
|---|---|---|---|
| Before | Appearance → Themes | `screenshot.png` | [before](2026-12-14-theme-preview-before.jpg) |
| Upload | Brand & Styling → Welcome Header, 1200×900 PNG via the field, saved | stored `…/uploads/2026/12/theme-screenshot-<time>-<rand>.webp` — the theme's Image Optimizer converted it and added `-150x150`, `-300`, `-600`, `-1200` copies | [settings](2026-12-14-theme-preview-settings.jpg) |
| AC-8 grid | Appearance → Themes | our card shows the upload; Bricks and Ipsum unchanged | [after](2026-12-14-theme-preview-after.jpg) |
| AC-8 details | theme details overlay | upload shown | [details](2026-12-14-theme-preview-details.jpg) |
| AC-8 Customizer | installed-themes list | `sfx-bricks-child → …theme-screenshot-….webp`; `bricks → …/bricks/screenshot.png`; `ipsum → …/ipsum/screenshot.jpg` | — |
| AC-9 replace | JPG uploaded over it | new file stored; the old file and all four copies deleted | — |
| AC-9 remove | "Entfernen", saved | option `''`; no `theme-screenshot-*` file left; Themes grid back to `screenshot.png` | — |
| debug.log | today's entries | no warning or error from this change | — |

Not run live (unit tests only): purge (it would wipe the shared test site's settings), SVG and
`unfiltered_upload` bypass (the browser's own type check stops an SVG before upload; the server-side
refusal is pinned in `tests/custom-dashboard-theme-screenshot-test.php`), stale two-tab saves.

Real WordPress check of the URL rule (`wp eval-file`, WordPress 7.2): `javascript:`, `JaVaScRiPt:`,
`ftp:` → `''`; `/contact`, `#top`, `?x=1`, `//evil.example` → kept by `esc_url_raw` but dropped by
the host/scheme check; `client.example` → `http://client.example`; matches the test stubs.
