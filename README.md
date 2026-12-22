# Velocity

A light, free performance plugin for WordPress. Every feature is included. There are no plans to buy, licence keys, accounts or outside services.

## What it does

| Group | Features |
| --- | --- |
| Caching | Page caching, rebuild after edits, browser caching and compression, separate mobile cache |
| CSS and fonts | Minify CSS, remove unused CSS, host Google Fonts locally |
| JavaScript | Minify, load after the page, delay third-party scripts, remove jQuery Migrate |
| Images and video | Lazy loading, main image first, missing image sizes, click-to-play YouTube (also for Elementor videos), WebP for new uploads |
| Navigation and cleanup | Faster next page, remove emoji script, slow down Heartbeat |

Everything is off after activation. Open **Velocity** in the admin menu, click **Analyze my site**, then choose a plan: Safe, Balanced or Maximum.

## How it stays light

- No cron jobs, no database tables, one autoloaded option.
- A cached page is served before WordPress loads.
- Pages are optimized once, when they are built, in a single pass over the HTML.
- An expired page is still served at once while a new copy is built behind it.

## How the analysis works

It runs in the administrator's browser. It opens the home page and one other page as a logged-out visitor, measures them, then opens them again with each riskier feature switched on and compares script errors and layout at desktop and phone size. Visitors never see these tests. Time savings are estimates for a phone on a slow 4G connection.

## If something looks wrong

Turn the last feature off, or add the file to **Never touch these files or scripts**. Add `?velocity_off=1` to any address to see that page without Velocity.

## Development

Edit the files in `src/`, then run:

    php bin/build.php
    php tests/run.php

Requires WordPress 6.2 and PHP 7.4 or newer. Licensed under GPL-2.0-or-later.
