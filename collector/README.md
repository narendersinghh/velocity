# Velocity problem reports

A small Cloudflare Worker with a D1 database. Websites that agreed to it send anonymous problem reports here. The Worker puts equal problems from different websites together and opens one GitHub issue for each.

## What it does

- `POST /report` takes a report of at most 16 KB with up to 10 problems. `GET /` says what this address is. Nothing can be read from outside.
- A problem that a health check proved gets an issue right away. Any other problem, and every plugin conflict, needs 3 websites in 3 different networks first.
- At most 10 new issues a day. The rest wait for the next day.
- An issue gets fresh numbers at 2, 5, 10, 25, 50, 100 ... websites, when the problem is proven, and when a newer Velocity version has it too.
- A closed issue opens again only when a newer Velocity version still has the problem (proven, or seen in 2 networks). A deleted issue stays deleted.
- If GitHub does not work or the token is missing, reports wait. The Worker tries again with later reports, after a pause of at least 30 minutes.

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

Somebody with several networks can still send false "proven" problems and use up the 10 issues of a day. To throw away everything that waits:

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
