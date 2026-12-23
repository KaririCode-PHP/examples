# The application of kcli new, homologated — 2026-12-23

What was run on the application that `kcli new` writes, what failed, and where each correction is. The results are
of the commits below. Laboratory: [labs/ecosystem-integration](../labs/ecosystem-integration/README.md).

The commits are in releases of the same day: cli 5.6.0, framework 6.5.0, queue 6.3.0, orm 8.2.1 and
dependency-injection 5.3.2. `bin/lab cli`, `bin/lab recipes` and `bin/lab reservation` ran again with those
releases, on PHP 8.4 and 8.5, with the same results.

## Corrections

Merge order inside a repository is top to bottom; each pull request is on top of the one before it.

| Pull request | Commit | What failed | Kept by |
|---|---|---|---|
| cli #53 | 6415def | the variables of the process were ignored, `APP_ENV` and `DATABASE_URL` among them | `verify-environment.php`, nine environments, two boots each |
| cli #56 | 37b4ece | with the database away no command worked, not even `list` | `verifyConsole()` |
| cli #57 | b25a471 | a setting had no place, no type and no seal | `verify-environment.php`, `verify-boot.php` |
| cli #58 | befc4a0 | the bootstrap wrote over the variables of who required it | `verify-boot.php` |
| cli #59 | a1aea62 | after `kcli add cache` and `kcli add orm`, a clone had no `var/` | snapshot, `bin/lab cli` |
| cli #60 | 7463928 | every request read `installed.json` | `verify-boot.php`; [the comparison](https://github.com/KaririCode-PHP/examples/pull/121) |
| cli #54 | f49776c | `kcli add` stopped halfway, with composer.json and vendor/ changed | `verify-packages.php` |
| cli #55 | 499c6eb | `kcli remove` took away a package that the application used | `verify-packages.php` |
| cli #61 | f27d2cf | (documentation) the tree of the README is drawn from the generator | unit test |
| framework #41 | 94dbc47 | 403, 404 and 409 of a stage were 500, and the queue tried them again | pipeline and queue tests |
| queue #25 | 4f77a83 | the recipe took a wrong port for another, and connected on every HTTP request | `RecipeTest` |
| queue #26 | e6b3aa9 | the recipe unserialized unsigned jobs (CWE-502) | `RecipeTest`, with a real Redis |
| orm #33 | 2a992e4 | resolving a service of the ORM opened the connection | unit test |
| dependency-injection #24 | aae3e23 | a decorator added while its service is built | 40,000 random graphs |
| dependency-injection #25 | d85cc30 | a constructor that asks the container cost 53% more | cachegrind |

## The sequence of a boot

Composer → environment → sealed settings → discovery → container → manifest → register → boot, on the application
of both presets:

| Question | Answer | Where |
|---|---|---|
| Order of the providers | the manifest, `$providers`, `config/packages/` by name; every `register` before any `boot` | `verify-boot.php` |
| A second `bind()` of one identifier | refused (DI_3100); `replace()` after the boot is the way | the reservation |
| A provider that fails to boot | nothing boots after it, and the failed application is not used again (FW_9310) | `verify-boot.php` |
| The next boot in the process | works, and shares no service | `verify-boot.php` |
| Compiled and scanned containers | the same objects with the same sharing; the same bytes when compiled again | `verify-boot.php` |
| Compiling while others boot | 10 compilations under 50 boots, none failed | `verify-boot.php` |
| Invalidation | the compiled container is not compared with the code: compile on each deployment (ADR-014 of dependency-injection). The manifest is written again when Composer installs | |

No component was given a `ConfigProvider`. Logging, Observability and Console have one.

## The application as a product

| What | Result | Command |
|---|---|---|
| Six recipes, alone and together, in both presets | 12 of 12 | `bin/lab recipes` |
| Seven packages without a recipe, one at a time: logging, observability, authenticator, authorization, tenancy, idempotency, database | installed, tested, compiled, removed | by hand, with the steps of `bin/lab recipes` |
| PHPStan maximum, Psalm 1, style and tests with every recipe | nothing found, both presets | `kcode` in the application |
| From `new` to an HTTP request | 35 of 35 | `bin/lab cli` |
| A stock reservation on HTTP, console and queue | 29 tests, 18 checks, PHP 8.4 and 8.5, in containers | `bin/lab reservation` |

## Not covered

- `security:scan`, `security:dast` and `assure` of the DevKit need the providers and the policy of the owner. Nothing
  here is an ARFA or ASVS attestation.
- kariricode/redis has no release, so the reservation reaches Redis through kariricode/queue.
- The reservation has no telemetry; Observability is in the infrastructure checks of the laboratory.
- The outbox relay works on PostgreSQL and MySQL. The reservation ran on PostgreSQL.
