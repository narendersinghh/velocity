# Velocity

A light, free performance plugin for WordPress. Every feature is included. There is nothing to buy, no licence key and no account, and no outside service is needed.

## What it does

| Group | Features |
| --- | --- |
| Caching | Page caching, rebuild after edits, browser caching and compression, separate mobile cache |
| CSS and fonts | Minify CSS, remove unused CSS, host Google Fonts locally |
| JavaScript | Minify, load after the page, delay third-party scripts, remove jQuery Migrate |
| Images and video | Lazy loading, main image first, missing image sizes, click-to-play YouTube (also for Elementor videos), WebP for new uploads and for the media library |
| Navigation and cleanup | Faster next page, remove emoji script, slow down Heartbeat, watch for problems |

Everything is off after activation. Open **Velocity** in the admin menu, click **Analyze my site**, then choose an optimization mode: Safe, Balanced, Maximum, or Custom to pick the features yourself.

Every feature has options, such as how long cached pages are kept or which files are left alone. The defaults suit most sites.

## How it stays light

- No cron jobs, no database tables, one autoloaded option.
- A cached page is served before WordPress loads.
- Pages are optimized once, when they are built, in a single pass over the HTML.
- An expired page is still served at once while a new copy is built behind it.

## How the analysis works

It runs in the administrator's browser. It opens the home page and one other page as a logged-out visitor, measures them, then opens them again with each riskier feature switched on and compares script errors and layout at desktop and phone size. Visitors never see these tests. Time savings are estimates for a phone on a slow 4G connection.

## Health check and automatic fixes

After you turn a feature or mode on, Velocity opens up to three pages with and without it at desktop and phone size. It compares script errors, visible texts and pictures, layout, layout shift, page width, fonts, links, menus and blocked time. **Run health check** starts it by hand.

- A difference must show up twice. Then the check finds the feature behind it, and usually the one script or style.
- Each problem comes with pictures from both versions, the exact place on the page, what visitors notice and what to do.
- **Download issue list** saves everything a developer can fix as a text file: where it is, the cause, the repair and how to test it. This includes problems the site has without Velocity. The file starts with safety rules, so it can also be given to an AI agent. It is made in your browser and sent nowhere.
- With **Fix problems automatically** on, Velocity leaves only that script or style alone and tests again. If that is not enough, the feature is turned off.
- It also checks the setup: whether the cache answers, compression, browser caching, PHP version, OPcache, size of the settings and other cache plugins.

With **Watch for problems** on, script errors from real visits and PHP crashes are listed too. New ones are checked when you open the dashboard. Forms, payments, hover menus and logged-in pages are not tested. Carousels are compared as a whole, not slide by slide.

The pictures are drawn in the administrator's browser and stored in `wp-content/cache/velocity/shots`. They never leave the site.

## WebP for the media library

**Images and video → WebP settings** converts JPEG and PNG files in all their sizes. `photo.jpg` gets a neighbour `photo.jpg.webp`. Originals are never changed.

- **Keep the same addresses:** the server sends the WebP file behind the old address. Apache and LiteSpeed get the rules automatically. For Nginx the dashboard shows the lines to add.
- **Change to the new WebP addresses:** every link in posts, page builders, widgets, menus and settings is updated, also inside serialized data. Works on every server. Make a database backup first.

Undo restores the links and deletes the WebP files. Not available on multisite networks. If you delete the plugin, the WebP files stay, because pages can link to them.

## Anonymous problem reports

Velocity asks once whether it may send problem reports to its developers. Nothing is sent before the answer is yes. Only faults that a health check has proven to come from Velocity are sent: script errors, crashes, broken layout, links or menus, with the script, style or element behind them. Warnings, measurements, errors of the site itself and other active plugins are never sent.

A report contains the error text, the file or page element, the feature and the versions of WordPress, PHP, theme and plugins. The site address, page addresses, visitor data and the names of custom themes and plugins are left out, and the site is shown as a code. The collector that receives them is in `collector/`. It joins the same problem from many sites into one issue in this repository.

To answer for a site in `wp-config.php`, so nobody is asked:

    define('VELOCITY_REPORTS',true);

## Updates

New versions appear on the Plugins page and in the Velocity dashboard, and automatic updates work like for any other plugin. WordPress asks GitHub for the latest release during its normal update check. No token is needed, but the repository must be public.

To publish a version:

1. Change the version in `velocity.php` (twice) and the stable tag in `readme.txt`, and add the changes under `== Changelog ==`.
2. Publish a GitHub release with the tag `v` plus the version, for example `v0.2.0`.

The release workflow checks the versions, builds `velocity.zip` and attaches it. If the tag and the version differ it stops, and no site is offered the update. Drafts and pre-releases are never offered.

## If something looks wrong

Turn the last feature off, or exclude the file in the options of that feature. Add `?velocity_off=1` to any address to see that page without Velocity.

## Development

Edit the files in `src/`, then run:

    php bin/build.php
    php tests/run.php

Requires WordPress 6.2 and PHP 7.4 or newer. Licensed under GPL-2.0-or-later.
