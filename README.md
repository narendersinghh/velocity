# Velocity

A light, free performance plugin for WordPress. Every feature is included. There is nothing to buy, no licence key and no account, and no outside service is needed.

## What it does

| Group | Features |
| --- | --- |
| Caching | Page caching, rebuild after edits, browser caching and compression, separate mobile cache |
| CSS and fonts | Minify CSS, remove unused CSS, host Google Fonts locally |
| JavaScript | Minify, load after the page, delay third-party scripts, remove jQuery Migrate |
| Images and video | Lazy loading, main image first, missing image sizes, click-to-play YouTube (also for Elementor videos), WebP for new uploads |
| Navigation and cleanup | Faster next page, remove emoji script, slow down Heartbeat, watch for problems |

Everything is off after activation. Open **Velocity** in the admin menu, click **Analyze my site**, then choose a plan: Safe, Balanced or Maximum.

## How it stays light

- No cron jobs, no database tables, one autoloaded option.
- A cached page is served before WordPress loads.
- Pages are optimized once, when they are built, in a single pass over the HTML.
- An expired page is still served at once while a new copy is built behind it.

## How the analysis works

It runs in the administrator's browser. It opens the home page and one other page as a logged-out visitor, measures them, then opens them again with each riskier feature switched on and compares script errors and layout at desktop and phone size. Visitors never see these tests. Time savings are estimates for a phone on a slow 4G connection.

## Health check and automatic fixes

After you turn a feature or plan on, Velocity opens your pages with and without it at desktop and phone size and compares script errors, layout, layout shift, clickable links, menus and blocked time. **Check my site** starts it by hand. A difference must show up twice. Velocity then finds the feature behind it and turns it off. You can switch that off under **Automatic fixes and problem reports**.

With **Watch for problems** on, script errors from real visits and PHP crashes are listed under **Problems**. New ones are checked when you open the dashboard. Forms, payments, hover menus and logged-in pages are not tested.

## Anonymous problem reports

Velocity asks once whether it may send problem reports to its developers. Nothing is sent before the answer is yes. Reports contain the error text, the feature behind it and the versions of WordPress, PHP, theme and plugins. The site address, page addresses, visitor data and the names of custom themes and plugins are left out, and the site is shown as a code. The collector that receives them is in `collector/`. It joins the same problem from many sites into one issue in this repository.

To answer for a site in `wp-config.php`, so nobody is asked:

    define('VELOCITY_REPORTS',true);

## GitHub issues in your own repository

Enter a repository and a fine-grained token with only the permission "Issues: read and write". Each distinct problem becomes one issue. The same problem on another site becomes a comment. For many sites, set both in `wp-config.php`:

    define('VELOCITY_GITHUB_REPO','owner/name');
    define('VELOCITY_GITHUB_TOKEN','github_pat_…');

If the repository is public, the site address, page, link names and the names of custom themes and plugins are left out, and the site is shown as a code.

Never put a token in the plugin itself. Anyone who downloads the plugin could read it.

## Updates

New versions appear on the Plugins page and in the Velocity dashboard, and automatic updates work like for any other plugin. WordPress asks GitHub for the latest release during its normal update check. No token is needed, but the repository must be public.

To publish a version:

1. Change the version in `velocity.php` (twice) and the stable tag in `readme.txt`, and add the changes under `== Changelog ==`.
2. Publish a GitHub release with the tag `v` plus the version, for example `v0.2.0`.

The release workflow checks the versions, builds `velocity.zip` and attaches it. If the tag and the version differ it stops, and no site is offered the update. Drafts and pre-releases are never offered.

## If something looks wrong

Turn the last feature off, or add the file to **Never touch these files or scripts**. Add `?velocity_off=1` to any address to see that page without Velocity.

## Development

Edit the files in `src/`, then run:

    php bin/build.php
    php tests/run.php

Requires WordPress 6.2 and PHP 7.4 or newer. Licensed under GPL-2.0-or-later.
