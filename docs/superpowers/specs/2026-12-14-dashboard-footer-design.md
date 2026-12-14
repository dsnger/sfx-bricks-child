# Custom Dashboard footer line: switch, text and link — Design

**Date:** 2026-12-14 · **Story:** none — the orchestrator's brief in this session, relaying Daniel
**Profile:** risk standard; security standard; evidence battery+check — derived: an admin-entered URL
and text reach admin HTML output (trust boundary, escaping), so security is not `none`; no shared
contract, migration or new endpoint, so risk is `standard`.
**Gate A:** runs — risk standard; security standard; evidence battery+check (lean mode: security is not `none`)
**Checkpoints:** none

## Problem

The Custom Dashboard footer (`inc/CustomDashboard/DashboardRenderer.php`, the `<footer
class="sfx-dashboard-footer">` block) always prints a heart icon and "Made by smilefx.io" (German
"Erstellt von smilefx.io") linked to `https://smilefx.io`, `target="_blank" rel="noopener
noreferrer"`. Sites are built for clients, so the line must be switchable off and its text and link
changeable. It must stay backwards compatible.

## Behaviour

Three new fields in the existing option `sfx_custom_dashboard`, on the existing settings page, tab
**General** (section `sfx_custom_dashboard_main`), after the sidebar fields, rendered by the
existing `Settings::render_field()` types — no new admin UI:

| Field id | Type | Default | Saved as |
|---|---|---|---|
| `footer_enabled` | `checkbox` | `1` | `1` / `0` |
| `footer_text` | `text` | `''` | `sanitize_text_field()` |
| `footer_url` | `url` | `''` | `esc_url_raw($v, ['http', 'https'])` — anything else saves as `''` |

Output, decided in one private renderer method:

1. `footer_enabled` empty → no `<footer>` element at all.
2. Text: `footer_text` when not empty, else the translated default `Made by smilefx.io`.
3. Link: `esc_url(footer_url, ['http', 'https'])` when that is not empty; else, when `footer_text`
   is empty, `https://smilefx.io`; else **no link** — the text and heart print inside a `<span>`
   in the same footer (D2).
4. A link always carries `target="_blank" rel="noopener noreferrer"`; the heart icon stays in
   every visible case. Text is printed with `esc_html()`.

Backwards compatibility: a site with no saved footer keys — the option missing, or saved before
this change — gets the defaults through the renderer's existing default-filling (constructor) and
the settings page's existing hidden-field defaults (`AdminPage::render_hidden_fields_generic()`),
so its footer markup is byte-for-byte today's: same text, heart, URL, `target` and `rel`.

## Decisions

- **D1 — fields live in the existing option and tab.** No new option key, so `DataPurge`'s
  `sfx_custom_dashboard` entry already purges them. Export: the three ids join
  `ImportExport\Controller::DASHBOARD_FIELD_GROUPS['dashboard_general']` — none is a secret or
  site-local, and a group that omits them would drop them from export.
- **D2 — custom text with an empty link prints without a link.** The brief allows it "falls das
  sauber geht": it does — the `<a>` becomes a `<span>`, and the footer's existing `a` rule in
  `dashboard-style.css` (inline-flex, gap, muted colour, 13px) is extended to that span, so it looks
  the same; only the `a:hover` colour change does not apply, which a non-link should not have.
- **D3 — only http/https.** Both at save (`esc_url_raw` with the two protocols) and at output
  (`esc_url` with the two protocols), so a value that reached the option by another path (import,
  direct `update_option`) still cannot print a `javascript:` or other-scheme link; it falls back by
  rule 3.
- **D4 — field ids start `footer_`.** `register_settings()` routes ids starting `show_` to the
  Sections tab; `footer_*` falls through to the main section, where the General tab shows it.
- **D5 — capability and nonce:** unchanged save path — `options.php` with
  `settings_fields(Settings::$option_group)` (nonce `<group>-options`) and WordPress' option-page
  capability check (`manage_options` unless filtered). Invariant 2 holds through that path; this
  change adds no write path.

## Acceptance criteria

- **AC-1** No saved footer keys → footer markup equal to today's (text, heart, `href`, `target`, `rel`).
- **AC-2** `footer_enabled` = 0 → no `sfx-dashboard-footer` element.
- **AC-3** Custom text and link → both printed, text HTML-escaped, URL escaped.
- **AC-4** A `javascript:` link is neither saved (sanitize) nor printed (renderer).
- **AC-5** Custom text with empty link → text without a link.
- **AC-6** New strings use text domain `sfxtheme` and have German translations in
  `languages/de_DE.po` / `.mo`.
- **AC-7** Screenshots in a real browser on the local test site: settings, dashboard before, with
  custom text/link, switched off — in `docs/superpowers/evidence/`.

## Non-goals

Rich text or HTML in the footer; hiding the heart separately; per-role footers; a filter hook.
