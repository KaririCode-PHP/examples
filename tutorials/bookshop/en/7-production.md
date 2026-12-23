# Take it to production

The shop works on your machine. You check the code with four tools at their strictest, build what the server runs, and see what a request costs.

## Check the code

[DevKit](https://github.com/KaririCode-PHP/devkit) brings the tools and their versions, so your project does not carry them:

```bash
composer global require kariricode/devkit
kcode --no-docker init
```

```bash
kcode --no-docker quality
```

```text output
…
✓ cs-fixer passed (…)
…
✓ phpstan passed (…)
…
✓ psalm passed (…)
…
✓ phpunit passed (…)
…
✓ All 4 tool(s) passed (…)
```

PHPStan ran at its highest level and Psalm at its strictest, over the code and the tests. That covers what the command line wrote and what you wrote in these chapters. When a check fails, the output names the file and the line.

## Build the release

Do this where you prepare the release, before the first request:

```bash
composer install --no-dev --classmap-authoritative
php bin/console container:compile
```

```text output
…
  compiled  …/var/cache/container.php
```

In development the container looks through `src/` for services on each request. The compiled one already knows them. The command fails when a service asks for something that nobody provides, so a broken release stops here and not in front of a customer.

## Start it as the server does

A server has no `.env`. Its variables come from the process, and without `APP_ENV` the application runs in production:

| On the server | Why |
|---|---|
| `DATABASE_URL`, `BOOKS_EDITOR_KEY` and `BOOKS_ADMIN_KEY` in the process | They are secrets, and Git never sees them |
| `php bin/console migrate` in each release | Applies only the migrations that are missing |
| `public/` as the document root | Nothing outside it can be downloaded |
| PHP-FPM with OPcache | PHP does not read and compile the files again |

Try the build with the environment of production:

```bash
APP_ENV=production php bin/console migrate
```

```text output
Nothing to migrate.
```

```bash
APP_ENV=production php bin/console orders:place maria@example.com 1 10
```

```json output
{"id":3,"email":"maria@example.com","book":1,"quantity":10,"total":53910}
```

To go on developing, bring the test tools back and delete the compiled container:

```bash
composer install
rm var/cache/container.php
```

## See what a request costs

The [skeleton lab](../../../labs/ecosystem-integration/skeletons) puts the application of `kcli new` next to the skeletons of Symfony and Laravel, with the same two endpoints, each prepared for production as its own guide says:

| PHP-FPM 8.4, 23 December 2026 | KaririCode | Symfony | Laravel |
|---|---:|---:|---:|
| Instructions of `GET /health` | 1,382,523 | 1,799,469 | 4,900,558 |
| Instructions of a `POST` that is accepted | 2,421,851 | 3,392,233 | 6,039,969 |
| Instructions of a `POST` that is refused | 2,394,890 | 4,204,505 | 6,715,367 |
| Peak memory of a worker, in MiB | 23.3 | 28.4 | 39.8 |

These are floors, before a database, a session or a template. Symfony and Laravel bring services that this skeleton adds with `kcli add`, and an application that uses them pays for them in the three. The lab has the method, the versions, the times and the raw results, and you can run it yourself.

## What you have

An empty folder became a shop with a catalog, orders, keys and a release that stops when something is missing. The finished application is [06-bookshop](../../../06-bookshop).

From here:

- **Publish the contract.** `kcli add openapi` adds a command that writes an OpenAPI document from your routes. [03-rest-api](../../../03-rest-api) shows how to describe each answer.
- **Work outside the request.** The [stock reservation](../../../labs/ecosystem-integration/README.md#a-stock-reservation) starts from the same command and adds a queue, idempotent retries and one tenant per company.
- **Think through the hard cases.** [When can you issue a checkout receipt?](../../../journal/articles/en/checkout-confirmation.md) asks what a customer may be told before the order is safe in the database.
