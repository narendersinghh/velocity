# Velocity problem reports

A small Cloudflare Worker with a D1 database. Websites that agreed to it send anonymous problem reports here. The Worker puts equal problems from different websites together and opens one GitHub issue for each.

## What it does

- `POST /report` takes a report of at most 16 KB with up to 10 problems. `GET /` says what this address is. Nothing can be read from outside.
- Only real faults that somebody can fix are kept (see below). Each gets an issue right away. Everything else gets the same answer (202) and leaves nothing in the database.
- An issue has the label `conflict` when the file belongs to another plugin or a theme, otherwise `bug`. All have `velocity-report`.
- At most 10 new issues a day. The rest wait for the next day.
- An issue gets fresh numbers at 2, 5, 10, 25, 50, 100 ... websites, and when a newer Velocity version has the problem too. Nobody gets a comment for that.
- A closed issue opens again only when a newer Velocity version still has the problem, with the short comment "Still happening in X." A deleted issue stays deleted.
- If GitHub does not work or the token is missing, reports wait. The Worker tries again with later reports, after a pause of at least 30 minutes.

## What counts as real

- A PHP crash in a file of Velocity itself.
- A script error, or a fault in layout, links, menus, layout shift or loading, that a health check proved to come from one feature, with the file, style or element behind it. For script errors "Inline script" is enough.

Thrown away, also when version 0.1.0 of the plugin still sends it:

- Errors from visitors that no health check has proven.
- "Another plugin is active" notes, page freeze measurements and PHP warnings.
- Faults without a feature or without a file, style or element.
- Script errors that no code change can fix: only a failed connection ("Failed to fetch", "Load failed", "NetworkError"), stopped requests, browser extensions, sound that may not start before a click, "ResizeObserver loop", files of other websites that did not load, and messages without content ("Script error.", "[object Object]").

The rule is the function `real()` in `worker.js`. It also stops older rows of the database that still wait.

## What it stores

- For each problem: message, file, kind of page, browser, feature, counts and times.
- For each website and problem: the random-looking website code, versions of Velocity, WordPress and PHP, theme, features that are on, plugin names. Deleted after 180 days without a new report.
- A code for the network of the sender, made with a secret random key. The IP address itself is never stored or logged. Keep `invocation_logs` off, because those logs contain it.

Everything in an issue is public.

## Limits against junk

- 20 problems a minute for each IP address (counted in each Cloudflare location).
- 3 new issues a day from one network, as long as no second network has the same problem.
- 500 stored reports a day for each network. After that the answer is 429.
- Text from outside only appears in code blocks, without mentions, links or hidden characters.

Whether a fault is proven is only what the sender says. Somebody with several networks can still send false ones and use up the 10 issues of a day. To throw away everything that waits:

```
npx wrangler d1 execute velocity-reports --remote --command "UPDATE problems SET todo=0 WHERE issue=0"
```

## Deploy

It runs at `https://velocity-reports.assetsweb.workers.dev`. To put a new version online, only step 3 is needed. For another account:

1. `npx wrangler d1 create velocity-reports` and put the id into `wrangler.jsonc`.
2. `npx wrangler d1 execute velocity-reports --remote --file schema.sql`
3. `npx wrangler deploy`

If you upload it another way, set `observability.logs.invocation_logs` to `false` there as well.

## GitHub token

Make a fine-grained token for this one repository with the permission "Issues: read and write" and nothing else. Then:

```
npx wrangler secret put GITHUB_TOKEN
```

Paste the token when asked. Never put it into a file. Reports that came in before are sent with the next ones. The repository is set as `REPO` in `wrangler.jsonc`.

## Test

```
npm install --prefix /tmp/reports miniflare
MINIFLARE=/tmp/reports/node_modules/miniflare node test.mjs
```

This uses the real Workers runtime and a real D1 database on your computer, with a pretended GitHub. `PAYLOAD=/path/report.json` adds a report of your own.
