# Custom Dashboard colours — measured before and after

Local DDEV site, WordPress admin, real Chrome, 2026-12-28. Before: theme 0.48.0 (`main` at 2c51cb7). After: branch
`fix/dashboard-colours`. A script read the computed colour of every visible text in the dashboard, blended the
translucent backgrounds under it and calculated the WCAG contrast (for a gradient: the worse end). Target 4.5:1,
3:1 for large text. The palettes other than the site's own were put into the page as the theme's generated CSS; no
setting of the site was changed.

| Palette and mode | Below target, before | after |
|---|---|---|
| Site's saved colours (theme defaults, gradient on), light | 23 of 43 | 1 (quick action cards, 4.42:1, spec D1) |
| same, dark | 3 of 43 | 0 |
| Settings never saved, light | 23 of 43 | 1 (the same cards) |
| same, dark | 6 of 43 | 0 |
| Navy `#1e3a8a`, light / dark | 10 / 7 | 0 / 0 |
| WordPress blue to light grey gradient, light / dark | 12 / 4 | 2 (header 4.06:1, was 1.24:1) / 1 (white button on light blue, 3.25:1, D1) |
| Orange to navy gradient, light / dark | 19 / 6 | 3 / 2 (header; neither black nor white reads on both ends) |

"View Details" (Site Health), default colours, identical in light and dark:

| State | before | after | after, hover and focus |
|---|---|---|---|
| Good | 2.28 | 9.22 | 9.22 |
| Should be improved | 2.15 | 9.78 | 9.78 |
| Critical | 3.61 | 5.58 | 5.58 |

- The "critical" state was set by hand in the page; the theme never sets it (spec D5).
- Hover and keyboard focus of every link and button: all at 4.5:1 or more, except the footer link's pink hover
  colour (4.35:1 light, 4.25:1 dark, unchanged) and the cards. Before, WordPress' focus blue replaced the text colour
  of the updates button, the update items, the contact links and the home button.
- Form submissions list, section button, role badges, statistics label, widget button and note placeholder are not
  shown on this site; they were measured as sample markup with the real stylesheet: all text at 4.5:1 or more, except
  the section button's hover on a navy palette in dark mode (4.36:1, a brand colour, D1).
- Measured the same way after the first review pass: links in the note editor 6.38:1 light, 12.7:1 dark (default
  turquoise was 1.75:1); "Contact Admin" for users without update rights on focus 11.04:1 light, 9.62:1 dark; plugin
  badge in the red box of a pending WordPress update, on hover 4.69:1 light, 5.35:1 dark.
- The status button has no brightness filter on hover any more (it lifts by one pixel), so its contrast is the same
  in every state.
- Cache: the dashboard was opened with 0.48.0 (old CSS, cached), then the theme copy was updated. The next page
  load delivered the new CSS.
- Settings page: the ten colour previews measured 0×17 px before and 30×30 px after, automatic colours included. The previews of
  the automatic text picks show the light-mode result for the saved background, like the dashboard.

Screenshots: [before, light](2026-12-28-dashboard-colours-before-light.jpg) ·
[after, light](2026-12-28-dashboard-colours-after-light.jpg) ·
[after, dark](2026-12-28-dashboard-colours-after-dark.jpg) ·
[settings, after](2026-12-28-dashboard-colours-settings-after.jpg)

The dashboard shots show the site's settings, "after" with the new default header (gradient off). Phone number and
address in the contact box are covered or replaced by sample data.
