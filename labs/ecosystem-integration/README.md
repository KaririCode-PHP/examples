# Ecosystem integration lab

Boots fifteen KaririCode providers in one application, configured by one sealed
`Configuration`, and checks what they promise each other: that they install together,
load together, own their names, refuse a broken configuration and keep requests,
fibers and tenants apart.

```
config/*.php ─┐
providers  ───┤ ConfigurationBuilder → sealed Configuration
environment ──┘                              │ read once, at boot
                                             ▼
                          typed settings → ServiceProviders → Application → container
```

## Run it

```bash
composer install --working-dir=profiles/candidate
LAB_PROFILE=candidate php bin/lab.php
```

You need PHP 8.4 or 8.5 with `pdo_sqlite`. Two profiles, each with its lock file:

| Profile | Installs | Result on 2026-12-21, PHP 8.4 / 8.5 |
|---|---|---|
| `stable` | the versions on Packagist | 5 / 6 of 43 pass; the rest are in [known-failures.php](profiles/stable/known-failures.php) |
| `candidate` | the corrections merged into `main` and not released, pinned by commit | 43 of 43 pass on both |

`bin/lab.php` fails when a known failure starts to pass or fails with another message, so
the list of `stable` shrinks with each release. When the corrections are released, update `stable` and drop the pins.

## What each group checks

| File | Checks |
|---|---|
| [composition.php](checks/composition.php) | repeated types, types PHP refuses to load, copied contracts, `ConfigProvider` namespaces, container identifiers, order of registration, repeated boot |
| [failures.php](checks/failures.php) | absent, null and invalid values, secrets, wrong bindings, recovery, the seal, no connection at boot |
| [services.php](checks/services.php) | queue → ORM → SQLite, cache on disk, templates, limiter, breaker, events, locale, logs |
| [isolation.php](checks/isolation.php) | fibers, spans, requests of one worker, two applications, memory per boot |
| [recipes.php](checks/recipes.php) | the recipes `kcli add` copies, booted together |
| [infrastructure.php](checks/infrastructure.php) | PostgreSQL, MySQL, MariaDB, Redis (cache, queue, limiter, breaker) and SMTP |

### With servers

**These checks have not run yet.** Without a server they fail, as they should; a run
that passes is still to be recorded.

```bash
docker compose --profile redis up --detach --wait
docker compose run --rm php84 php bin/infrastructure.php redis
docker compose --profile redis down
```

The profiles are `postgres`, `mysql`, `mariadb`, `redis`, `smtp` and `all`. In CI, start
the workflow *Ecosystem integration lab* by hand. A check whose server is not selected is
reported as skipped, never as passed. There is no message broker and no MongoDB: no
integration tested here uses one.

## Which package declares what

- **Logging, Observability and Console** have a `ConfigProvider`: their settings are plain
  data with defaults worth merging key by key.
- **i18n and Tenancy** read their section with `fromConfig()`, which already holds the
  defaults. A `ConfigProvider` would repeat them.
- **Cache, ORM, Queue, RateLimiter, CircuitBreaker, Template and Runtime** take typed
  settings or a factory. The application names their keys
  ([app.php](config/app.php)) and states the types
  ([LabConfiguration.php](src/LabConfiguration.php)). None of them needs the Configurator.

Two rules this composition depends on:

- Register the application's logger before Observability when
  `observability.logging.application_logger` is on. The other order fails with OB_8208.
- Turn on the `sanitize` processor of Logging. Observability masks values that look like a
  secret; Logging masks keys named like one. A plain password under `password` passes the
  first and not the second.

## Benchmark

`bin/benchmark.php` prints medians. On one machine, PHP 8.4, three alternated rounds:

| Step | `stable` | `candidate` |
|---|---:|---:|
| build a configuration with one provider | 4.0 µs | 5.5 µs |
| read one setting | 0.79 µs | 0.79 µs |
| resolve a `JobQueue` | 25–27 µs | 25–27 µs |
| build the whole configuration | fails | 173 µs |
| boot fifteen providers | fails | 280 µs |

Building runs once per process; the 1.5 µs pay for the check of overlapping namespaces.
