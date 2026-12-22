=== Velocity ===
Contributors: digitalnil
Tags: cache, performance, minify, lazy load, page speed
Requires at least: 6.2
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 0.1.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Light, free performance plugin. Analyze your site, choose a plan, done.

== Description ==

Page caching, unused CSS removal, JavaScript optimization, lazy loading and more, all included. No licence, no account, no cron jobs, no database tables.

The analysis shows what each feature is worth on your own site and tests whether it would break anything before you switch it on.

== External services ==

If you turn on "Host Google Fonts here", your server downloads the fonts your site already uses from fonts.googleapis.com and fonts.gstatic.com once. If you turn on "Click-to-play YouTube", video thumbnails load from i.ytimg.com.

If you agree to send anonymous problem reports, they go to velocity-reports.assetsweb.workers.dev, a service run by the Velocity Team (digitalnil.com) on Cloudflare. They contain the error text, the feature behind it, the browser name and version, and the versions of WordPress, PHP, theme and plugins from WordPress.org. The site is shown as a code. Reports can appear in the public issues of the Velocity repository on GitHub. Nothing is sent unless you say yes, and you can turn it off at any time.

If you enter a GitHub repository and token, problems are sent to api.github.com as issues in that repository. They contain the error text and the versions of WordPress, PHP, theme and plugins. The site address and page are added only if the repository is private. Nothing is sent unless you set this up.

When WordPress checks for plugin updates, Velocity asks github.com for its latest release. No information about your site is included.

== Changelog ==

= 0.1.0 =
* First version.
