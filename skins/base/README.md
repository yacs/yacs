# Base skin

A simple and accessible skin (RGAA 4.1 / WCAG 2.2 AA), proposed at installation,
made to be adapted.

## Files

| File | Role |
|---|---|
| `tune.scss` | Settings: colors, fonts, widths, side of the column. Start here. |
| `base.scss` | Style sheet, compiled after yacss (knacss is not loaded). |
| `template.php` | Page structure. |
| `skin.php` | Main menu, bread crumbs, search form and footer. |
| `base-menu.js` | Menu button on small screens. Without javascript the menu stays visible. |

## Layout

- Main content first, then one side column with the navigation and extra components.
- The side column is rendered only if it has content: two columns on large screens, else one.
- On small screens everything is stacked, main content first.
- `$base-aside-position: left;` in `tune.scss` puts the column on the left.

## Accessibility

- Quick access links: main content, main menu, search.
- Landmarks: one `header`, one `nav` for the menu, one for the bread crumbs, one `main`, one `footer`.
- Current section flagged with `aria-current`, and shown by a line, not only a color.
- Visible focus, contrasts checked in `tune.scss`, text resizable, no horizontal scroll at 320px.
- Footer: about (legal notice), privacy statement, site map, and the accessibility statement
  if an article has the nick name `accessibility`. Set its compliance level with
  `define('BASE_ACCESSIBILITY', 'partial');` (`none`, `partial` or `full`) before `Skin::initialize()`.

## Make your own skin

Use `skins/derive.php` to copy this skin under a new name, then change `tune.scss`.
Add rules at the end of the main `.scss` sheet of the new skin.
