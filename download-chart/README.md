# morf Download Chart

> Part of [morf-wordpress-snippets](../README.md). Français : [README.fr.md](README.fr.md)

`[mf_dl_graph]` shortcode: a public chart of the downloads of a piece of software, per version, with three donut charts (package type, country, platform). Companion of [download-stats](../download-stats), which provides the data.

## Why

[download-stats](../download-stats) is a private dashboard: it is full of tables, and its detail (where the downloads come from, exports) is meant for the site owner. For the public, on a download or "about" page, I wanted something that shows at a glance that the software is used, without tables, without anything private, and that follows the theme (light or dark). This chart is that: one block, no JavaScript, no library.

## What it does

- **Bars**: cumulative downloads per version (GitHub), from the oldest to the newest. Pre-releases are included by default; hide them with `exclude`.
- **Three donuts**: by package type (`.exe`, `.zip`, `.deb`, `AppImage`), by country (Flathub), by platform (Windows or Linux, all channels together).
- The whole block can link to a detail page (for example your [download-stats](../download-stats) page).
- French or English labels.
- Plain SVG that takes the text colour of your theme, so it works in light and dark mode. No script, no external request from the visitor's browser.

## Use

```
[mf_dl_graph]
```

```
[mf_dl_graph lang="en" url="/download-stats/" exclude="beta,rc,dev" title="Downloads by version"]
```

| Parameter | Meaning | Default |
| --- | --- | --- |
| `lang` | `fr` or `en` (labels and number format) | `fr` |
| `url` | Page opened when the chart is clicked, relative to the site. Empty = not clickable | `MF_DL_PUBLIC_PAGE` (empty) |
| `exclude` | Comma-separated words: versions whose name contains one are hidden, and so are site files that contain one. Example: `beta,rc,dev` to keep stable versions only | empty (everything shown) |
| `title` | Title of the block | translated default |
| `note` | Optional extra line shown last in the footer, for example a statement about how the figures are collected | empty |

To set the link once for the whole site, define it before the snippet, for example in `wp-config.php`:

```php
define('MF_DL_PUBLIC_PAGE', '/download-stats/');
```

## Notes

- **The chart needs [download-stats](../download-stats)** to be active and configured, with at least `MF_DL_GITHUB`: the bars come from the GitHub releases. Without it, the shortcode shows nothing. The country donut needs `MF_DL_FLATHUB`; the platform donut adds the site logs and the Microsoft Store when they are configured.
- Cumulative figures since release: the numbers are low estimates, because third-party platforms are not counted. The footer of the block says so, one sentence per line, and its first sentence follows `exclude`: "stable versions" when no pre-release is shown, "all versions (betas and release candidates included)" when nothing is excluded, "selected versions" otherwise.
- The colours of the bars and the donuts are fixed in the code (`#4e79a7` and a palette of 8). Change them there.
- The donuts keep 8 entries at most: the 7 largest, then "Other".

## Installation

Install [download-stats](../download-stats) first, then use this one **either** way:

- **As a plugin**: put `morf-download-chart.php` in its own folder, `wp-content/plugins/morf-download-chart/morf-download-chart.php`, and activate it.
- **As a snippet** (for example with [Code Snippets](https://wordpress.org/plugins/code-snippets/)): paste the code. Code Snippets removes the opening `<?php` tag when you save (it may show a warning, which you can ignore).

## Requirements

- [download-stats](../download-stats) active, with a GitHub repository set.
- PHP 8.1 or later, WordPress 5.3 or later. The PHP `intl` extension is optional (country names instead of codes).

## Uninstalling

Deactivate or delete the snippet or plugin. Nothing is stored in the database.

## License

[GPL-3.0-only](../LICENSE) © 2026 Frédéric Biron (morfredus)
