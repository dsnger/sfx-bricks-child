# Custom Dashboard colours: readable text on every surface — Design

**Date:** 2026-12-28 · **Story:** none — Daniel's brief in this session (finding on a client site, theme 0.44.2),
widened by him the same day to "das Gesamte noch mal prüfen und optimieren"
**Profile:** risk standard; security none; evidence battery+check+verification — derived: CSS values and their
calculation in one module, no new input, endpoint, option or permission; a real-browser measurement is the check.
**Gate A:** skipped — risk standard; security none; evidence battery+check+verification (lean mode)
**Checkpoints:** none

## Problem

Measured on the local site (default colours, contrast of every visible text in the dashboard): light mode 23 of 43
text places below target, dark mode 3 of 43. Causes:

1. `ColorUtils::getContrastingForeground()` takes black only above luminance 0.5, although black already has the
   higher contrast above 0.18: white on warning 2.15:1, success 2.28:1, accent 2.42:1.
2. Brand and status colours are used as text colour on light surfaces: links 1.74:1, update line 1.99:1, badges 2:1.
3. The tip card uses the text colour of the secondary surface but stands on a pale primary tint: 1.08:1.
4. Header and card text depend on the primary/secondary colour alone, not on the surface they stand on (gradient,
   another picked background, the darkened header in dark mode): 1.24:1 for a blue to light-grey gradient.
5. WordPress' `a:focus` colour (blue) wins over four link and button classes when they have keyboard focus.
6. The settings page: the colour preview beside the selects has no size (0 px), its automatic colours are undefined
   there, and "Border Color" ignores every pick that is not a hex colour.
7. Two sets of default colours: a site that never saved these settings gets a blue header although the settings
   page shows turquoise.

## Decisions (Daniel, 2026-12-28)

- **D1** White text stays on brand colours (primary, secondary, accent, header, cards) while it reaches 3:1; the
  quick action cards stay white (4.42:1, accepted). Status colours always reach 4.5:1.
- **D2** Primary and status colours used as text are shifted in lightness until they reach 4.5:1; surfaces, buttons
  and icons keep the original colour.
- **D3** The default header has no gradient ("beim Default … keinen Verlauf"): solid primary colour. The gradient
  stays an option. Saved settings are not changed: a stored gradient cannot be told apart from a chosen one.

Own decisions:

- **D4** The picks "Primary Foreground" and "Secondary Foreground" mean "black or white, whichever reads here": as
  header, card or card-hover text they are computed from the real surface, per colour mode, over both gradient ends.
  Every other pick (White, Gray, Foreground …) is the user's own and stays, readable or not.
- **D5** The critical state's button belongs to this fix (white 3.61:1 → black 5.58:1). The theme never sets that
  state today: `SystemInfoProvider` reports critical issues as "Should be improved", like WordPress' own widget.
- **D6** New CSS variables `--primary-text`, `--success-text`, `--warning-text`, `--destructive-text`; existing ones
  keep their names and meaning, because sites use them in "Additional CSS".
- **D7** Cache: `'__v'` goes from 2 to 3. Old transients are no longer read and expire within 12 hours.

## Acceptance criteria

- **AC-1** Default colours: text on warning, success, accent, destructive and primary is black, on secondary white.
- **AC-2** "View Details" reaches 4.5:1 in all three states, light and dark, also on hover and keyboard focus.
- **AC-3** With default colours every text in the dashboard reaches 4.5:1 (3:1 for large text), light and dark,
  except: the quick action cards (D1), and the footer link's pink hover colour (4.35:1 light, 4.25:1 dark, unchanged).
- **AC-4** Header, card and card-hover text follow D4 for solid, gradient, semantic and dark-mode surfaces; an
  explicit pick is not changed.
- **AC-5** For any brand or status colour, the `*-text` colours reach 4.5:1 on the card, on their own tints and on
  the muted surface, light and dark.
- **AC-6** A transient stored under the old key is not used; the new CSS is delivered.
- **AC-7** Never-saved settings give the same colours as the settings page shows; default header without gradient.
- **AC-8** The settings page shows a visible preview for every colour pick; "Border Color" works for every pick.
- **AC-9** New or changed strings carry the `sfxtheme` domain and a German translation.

## Build order and checks

1. `tests/custom-dashboard-colours-test.php` for AC-1, 2, 4, 5, 6, 7, 8 (border) and a guard that no text rule uses a
   raw brand or status colour — red against `main`.
2. `ColorUtils`, `AssetManager`, `Settings`, both stylesheets, translations — test green, `./quality.sh` green.
3. Browser run on the local site against the real dashboard and settings page (AC-2, 3, 6, 8), recorded in
   `docs/superpowers/evidence/2026-12-28-dashboard-colours.md`.

No run of 45 minutes or more; one unit, handover at the merge; nothing outside the repository needs the human.

**Sources and impact boundary:** `inc/CustomDashboard/` (`ColorUtils`, `AssetManager`, `Settings`, `AdminPage`,
`DashboardRenderer`, `SystemInfoProvider`, all three stylesheets), `ImportExport` (option contract unchanged),
`DataPurge` (no new key). `ColorUtils` has no caller outside the module. No third-party API; the WordPress functions
used are already in use there.

## Non-goals

New settings or colour pickers; a live preview of unsaved colours; changing saved settings; a "critical" state in
`SystemInfoProvider`; the remaining `!important` rules of the stylesheet.
