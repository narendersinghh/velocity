=== Velocity ===
Contributors: digitalnil
Tags: cache, performance, minify, lazy load, page speed
Requires at least: 6.2
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 0.2.1
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Light, free performance plugin. Analyze your site, choose a mode, done.

== Description ==

Page caching, unused CSS removal, JavaScript optimization, lazy loading and more, all included. No licence, no account, no cron jobs, no database tables.

The analysis shows what each feature is worth on your own site and tests whether it would break anything before you switch it on. The health check compares your pages with and without Velocity, shows pictures of what changed and usually finds the exact script behind a problem.

Every feature has its own options. Images that are already in your media library can be converted to WebP, with the same addresses or with new ones, and it can be undone.

== External services ==

If you turn on "Host Google Fonts here", your server downloads the fonts your site already uses from fonts.googleapis.com and fonts.gstatic.com once. If you turn on "Click-to-play YouTube", video thumbnails load from i.ytimg.com.

If you agree to send anonymous problem reports, they go to velocity-reports.assetsweb.workers.dev, a service run by the Velocity Team (digitalnil.com) on Cloudflare. Only faults that a health check has proven to come from Velocity are sent, never warnings or measurements. They contain the error text, the file or the page element (its tag, id and classes), the feature behind it, and the versions of WordPress, PHP, theme and plugins. Only products that anybody can get are named, not themes and plugins made for one site. The site is shown as a code. Reports appear in the public issues of the Velocity repository on GitHub. Nothing is sent unless you say yes, and you can turn it off at any time.

When WordPress checks for plugin updates, Velocity asks github.com for its latest release. No information about your site is included.

== Changelog ==

= 0.2.1 =
* New: download all issues a developer can fix as a text file. For each issue it says where it is, what causes it, how to fix it and how to test the fix. It can be given to a developer or to an AI agent and starts with safety rules, so a repair does not break something else.
* The health check now also shows the file, line and element of problems the site has without Velocity, such as script errors, missing images and pages that are too wide for a phone.
* Fixed: links to a place on the same page were reported as "leads to a different address". Because of this, a health check could turn off features that worked well.
* More space and even distances on every screen of the dashboard. On low screens the menu scrolls on its own, so every item can be reached.

= 0.2.0 =
* New dashboard: centered, with categories, a search for features and one clear action on every screen.
* "Plans" are now called optimization modes. New mode "Custom": choose exactly the features you want.
* Options for every feature, for example how long cached pages are kept, which pages, files or images are left alone, and when delayed scripts start.
* WebP: quality, maximum width and height, and conversion of the images already in the media library. Keep the same addresses or change all links to the new files. Both can be undone.
* Health check: pictures of the page with and without Velocity, the cause, the exact place, what visitors notice and what to do. Also checks the setup of the server.
* Fixes are smaller: Velocity finds the one script or style behind a problem and leaves only that alone, so the feature can stay on.
* Carousels no longer cause false alarms about links.
* Problem reports contain only proven faults of Velocity. The option to use your own GitHub repository and token is gone, and a stored token is deleted.

= 0.1.0 =
* First version.
