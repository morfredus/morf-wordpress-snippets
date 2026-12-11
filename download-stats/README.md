# morf Download Stats

> Part of [morf-wordpress-snippets](../README.md). Français : [README.fr.md](README.fr.md)

`[mf_dl_stats]` shortcode: download statistics of a piece of software, gathered from the places where it is distributed (your own site, GitHub releases, Flathub, Microsoft Store) and shown on one WordPress page. Weekly e-mail summary and CSV export included.

## Why

I distribute a free desktop application through several channels, and the software itself sends no statistics. Each channel gives only part of the picture, in its own place and its own way:

- the logs of my site count every request, robots and resumed downloads included;
- GitHub only gives cumulative counters per file, never "downloads this week";
- Flathub and the Microsoft Store each have their own dashboard, a few days late.

I wanted one page that answers "is anyone downloading it, and where from?" without opening four tabs, honest numbers (robots filtered, one count per visitor, file and day), and a weekly e-mail so I do not have to remember to look. This snippet is that page.

## What it does

- **Site**: reads the Apache logs (format `combined`, `.gz` accepted) and counts successful downloads of the files under `MF_DL_PATH`. Robots are dropped (user-agent), and a visitor counts once per file and day. IP addresses are used only to remove duplicates: they are neither stored nor displayed.
- **GitHub**: reads the download counters of the installable packages (`.exe`, `.zip`, `.deb`, `AppImage`) by version. GitHub only provides cumulative counters, so the snippet stores one reading per day and shows the difference between two readings as "new downloads".
- **Flathub**: installations per day and per country.
- **GitHub repository** (same `MF_DL_GITHUB` setting): forks and stars with their change over 30 days, from the public API. With an optional token, also the **clones** (administrators only): clones and unique cloners per day over the last 7 days, trend, daily table. Clones are mostly developers and continuous integration, not downloads, and GitHub keeps only 14 days of them, so the snippet stores one reading per day.
- **Microsoft Store**: acquisitions per day over the last 12 months (Partner Center analytics API).
- **Overview**: last 7 days per channel against the 7 days before, and a rough Windows / Linux split.
- **Administrators only**: where the downloads come from (referring domains, top 15), a **Refresh** button, a **CSV export**, an on-demand **e-mail summary**, and a warning when the Microsoft secret is about to expire.
- **Weekly e-mail summary** to the site administrator address, Mondays at 8:00 (WP-Cron), and a daily GitHub reading even when nobody opens the page.

Every source is **off until you fill its setting**. Use only the ones you need.

## Settings

At the top of the file, in the block marked `Configuration`. Each value can also be defined in `wp-config.php` with `define()`, before the snippet runs, which keeps your values out of the code when you update it.

| Setting | Meaning | Example |
| --- | --- | --- |
| `MF_DL_NAME` | Name of the software (titles, e-mails) | `'My Software'` |
| `MF_DL_LOGS` | Apache log files (glob), `.gz` accepted. Empty = site source off | `'/home/user/logs/my-site.org*'` |
| `MF_DL_PATH` | Folder of your site that hosts the files | `'/telechargements/'` |
| `MF_DL_EXT` | The one file extension counted in the logs | `'exe'` |
| `MF_DL_GITHUB` | GitHub repository. Empty = off | `'owner/repository'` |
| `MF_DL_FLATHUB` | Application id on Flathub. Empty = off | `'org.example.MySoftware'` |
| `MF_DL_STORE` | Microsoft Store application id. Empty = off | `'9ABCDEF12345'` |
| `MF_DL_PAGE` | Page that carries the shortcode, used for the link in the e-mail. Empty = no link | `'/download-stats/'` |

The Microsoft Store also needs credentials from a Microsoft Entra application linked to Partner Center. They belong in `wp-config.php`, **never in the snippet**:

```php
define('MF_MS_TENANT', '...');
define('MF_MS_CLIENT_ID', '...');
define('MF_MS_SECRET', '...');
define('MF_MS_SECRET_EXPIRES', '2027-01-31'); // optional: warns 30 days before
```

## Use

Put the shortcode in a page:

```
[mf_dl_stats]
```

By default only administrators see it. For a public page:

```
[mf_dl_stats public="1" exclude="beta,rc" days="90"]
```

| Parameter | Meaning | Default |
| --- | --- | --- |
| `public` | `1` = visible to everyone (no origins, no exports, no refresh button) | `0` |
| `exclude` | Comma-separated words: files or versions whose name contains one are hidden | none |
| `days` | Limit the tables to the last N days | all |
| `group` | Detail rows: `day`, `month` or `none` | `day` (private), `month` (public) |
| `sources` | Sections shown: `site,github,flathub,store` | all |
| `overview` | `0` hides the overview and the platform split | `1` |

To show a chart on a public page, add [download-chart](../download-chart).

## Notes

- Texts are in French. Change the strings in the code for another language.
- Results are cached for one hour. Administrators can force a refresh with the button on the page.
- GitHub history starts at the first reading: "new downloads" appear from the second one, and only the first 100 releases are read.
- Packages are recognised by extension (`.exe`, `.zip`, `.deb`, `AppImage`). Edit the pattern in `mf_dl_github()` for other formats.
- Counting a request in the logs is not proof of a completed download, and several people behind one address count as one for the day. Treat the numbers as orders of magnitude, and remember the channels do not measure the same thing: they are shown side by side, not added up.
- The snippet reads server logs, which contain IP addresses. They are processed in memory and only aggregated counts are kept. Check what your own situation requires (information to visitors, retention of logs).

## Installation

Use it **either** way:

- **As a plugin**: put `morf-download-stats.php` in its own folder, `wp-content/plugins/morf-download-stats/morf-download-stats.php`, and activate it.
- **As a snippet** (for example with [Code Snippets](https://wordpress.org/plugins/code-snippets/)): paste the code. Code Snippets removes the opening `<?php` tag when you save (it may show a warning, which you can ignore). Make it run everywhere, not only on the front end: the e-mail and the CSV export rely on it.

Then fill the settings, create a page with the shortcode and open it while logged in as administrator.

## Requirements

- PHP 8.1 or later, WordPress 5.3 or later.
- For the site source: PHP must be allowed to read the Apache log files (not every host allows it) and the `zlib` extension must be available. The other sources work without it.
- Optional: the PHP `intl` extension, to show country names instead of codes.
- WP-Cron (or a real cron job calling it) for the e-mail and the daily GitHub reading.

Clones need a GitHub token (GitHub only gives repository traffic to people with access to the repository). Create a **fine-grained** token limited to this repository with the **Administration: Read-only** permission (Metadata is added automatically); a classic token with the `repo` scope also works but is much broader. Define it in `wp-config.php`, **never in the snippet**; without it, forks and stars still work and the clones are simply not recorded:

```php
define('MF_GH_TOKEN', 'github_pat_...'); // optional: repository traffic (clones)
```

## Uninstalling

Deactivate or delete the snippet or plugin, then clean up what it left:

- the scheduled events: `wp_clear_scheduled_hook('mf_dl_collect');` and `wp_clear_scheduled_hook('mf_dl_digest');`
- the GitHub history, if you do not want to keep it: `delete_option('mf_dl_github_hist');` (it cannot be rebuilt: GitHub only gives cumulative counters), and the forks, stars and clones history: `delete_option('mf_dl_repo_hist');` and `delete_option('mf_dl_clones');`
- the caches expire by themselves after an hour.

## License

[GPL-3.0-only](../LICENSE) © 2026 Frédéric Biron (morfredus)
