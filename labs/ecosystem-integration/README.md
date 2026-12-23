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

Docker with Compose is all the host needs:

```bash
bin/lab build            # PHP 8.4 and 8.5 images
bin/lab test             # 44 checks that need no server, on both profiles
bin/lab up               # every server, healthy before the command returns
bin/lab infrastructure   # 58 checks against them
bin/lab outage           # stops and starts each server under a client
bin/lab soak             # persistent workers: memory and isolation
bin/lab cli              # 35 steps with the real kcli, from `new` to an HTTP request
bin/lab benchmark        # five alternated rounds of both profiles
bin/lab evidence         # build/evidence/manifest.json: results, commits, image digests
bin/lab down             # removes containers, networks and data
```

`bin/lab all` does the whole of it except `cli` and the benchmark. `LAB_PHP=84` keeps one PHP version and
`bin/lab up redis` one profile. Without Docker, PHP 8.4 or 8.5 with `pdo_sqlite`, `pcntl`, `redis` and
`mongodb` runs the first group: `composer install --working-dir=profiles/candidate`, then
`LAB_PROFILE=candidate php bin/lab.php`.

Two profiles, each with its lock file:

| Profile | Installs | Result on 2026-12-22, PHP 8.4 and 8.5 |
|---|---|---|
| `stable` | the versions on Packagist | 44 of 44 pass; before the releases of that day, 6 did |
| `candidate` | `stable`, and the corrections merged into `main` and not released, pinned by commit; none today | 44 of 44 pass |

To try a correction before its release, pin its commit in `candidate` and write what `stable` fails in
[known-failures.php](profiles/stable/known-failures.php). `bin/lab.php` fails when a known failure starts to pass or
fails with another message, so the list shrinks with each release. Then update `stable` and drop the pins.

Three kinds of evidence, and none stands for another:

| Evidence | Says | From |
|---|---|---|
| declaration | the defaults, schema and namespace of a provider agree | `kcode config:providers`, and `kcode quality` after its next release |
| composition | the packages boot and work together | `bin/lab test` |
| infrastructure | they work with real servers, and recover | `bin/lab infrastructure`, `outage`, `soak` |

## What each group checks

| File | Checks |
|---|---|
| [composition.php](checks/composition.php) | repeated types, types PHP refuses to load, copied contracts, `ConfigProvider` namespaces, container identifiers, order of registration, repeated boot |
| [failures.php](checks/failures.php) | absent, null and invalid values, secrets, wrong bindings, recovery, the seal, no connection at boot |
| [services.php](checks/services.php) | queue → ORM → SQLite, cache on disk, templates, limiter, breaker, events, locale, logs |
| [isolation.php](checks/isolation.php) | fibers, spans, requests of one worker, two applications, memory per boot |
| [recipes.php](checks/recipes.php) | the recipes `kcli add` copies, booted together |
| [infrastructure/](checks/infrastructure) | the servers below |

### With servers

58 of 58 pass on PHP 8.4 and on 8.5 with `candidate`. A check whose server is not selected is reported as
skipped, never as passed.

| Server | Consumer | Checks |
|---|---|---|
| PostgreSQL 17, MySQL 8.4, MariaDB 11.4 | orm, database, queue (PostgreSQL) | isolation of transactions, migrations, savepoints, concurrent updates, a session the server ends, a closed port, tenants |
| Redis 7.4 | cache, queue, rate-limiter, circuit-breaker, nosql | TTL, scopes, exact quota over 8 processes, shared circuit, dead letters, leases |
| Redis Sentinel | nosql | a failover, and the value after it |
| MongoDB 8 | nosql | unique index, transactions |
| Mailpit | email | the message read back |
| a PHP server | service-client, sse, webhook, websocket | timeout, retry, circuit, quota, signature, origin |
| OpenTelemetry Collector, Tempo, Loki, Prometheus | observability, logging | one trace over two services, logs by trace, exposition, no secret stored, a collector that is down |

What is left out, and why:

| Left out | Reason |
|---|---|
| RabbitMQ, Kafka | kariricode/queue has drivers for Redis, PostgreSQL and memory only |
| Redis Cluster | no released client: it is milestone M4 of kariricode/redis, which has no release yet |
| a gRPC server | kariricode/grpc starts at the request a server already read ("There is no HTTP/2 server here") |
| Grafana | it draws what Tempo, Loki and Prometheus answer, and the checks ask them directly |
| connection pools | orm and database open one connection for each object |

### With kcli

`bin/lab cli` passes 35 of 35 steps on PHP 8.4 and 8.5 with the released kariricode/cli 5.5.0. Up to 5.3.1,
`kcli new <directory> --preset=api --install` fails with `CLI_8921`: it does not know the format of a recipe that
a package published since. `LAB_KCLI=5.3.1 bin/lab cli` shows it.

What a persistent worker must know:

- After a statement whose result is unknown, orm refuses the connection for good (`ORM_5282`, its ADR-025).
  The worker boots a new application, or ends and is replaced. `ensureConnected()` before a request
  replaces a session that died idle.
- A queue delivers at least once. A handler that must act once uses the `Inbox` contract of kariricode/queue.
- Observability flushes at the end of the process, so each application booted in it keeps about 7 KiB until then.
- A metric label is not bounded by itself. Declare a `MetricView`; its pattern is a name, `prefix.*` or `*`,
  and any other pattern matches nothing without a warning.

## Which package declares what

- **Logging, Observability and Console** have a `ConfigProvider`: their settings are plain
  data with defaults worth merging key by key.
- **i18n and Tenancy** read their section with `fromConfig()`, which already holds the
  defaults. A `ConfigProvider` would repeat them.
- **Cache, ORM, Queue, RateLimiter, CircuitBreaker, Template and Runtime** take typed
  settings or a factory. The application names their keys
  ([app.php](config/app.php)) and states the types
  ([LabConfiguration.php](src/LabConfiguration.php)). None of them needs the Configurator.

Two things this composition depends on:

- Register the application's logger before Observability when
  `observability.logging.application_logger` is on. The other order fails with OB_8208, at boot.
- Secrets need no setting. Logging redacts every channel built from configuration (its ADR-009) and
  Observability redacts logs and spans (its ADR-025), each without the other. Before logging 5.2 and
  observability 7.0, name the `sanitize` processor in every channel.

## Benchmark

`bin/lab benchmark` alternates the profiles and writes every round to `build/evidence`. With nothing pinned both
are the same code, so this table compares the versions published before and after the releases of 2026-12-22, with
the same script: medians of five alternated rounds, VM of 2 vCPU, PHP 8.4.28, OPcache off.

| Step | before (configurator 6.0.1) | after (configurator 7.0.0) |
|---|---:|---:|
| build a configuration with one provider | 2.2 µs | 5.9 µs |
| read one setting | 0.35 µs | 0.36 µs |
| resolve a `JobQueue` | 19.8 µs | 13.2 µs |
| build the whole configuration | fails | 143 µs |
| boot fifteen providers | fails | 229 µs |

Building a configuration costs more in configurator 7 and reading it does not. The seal now copies the settings:
1.8 µs for those of one provider, about 35 µs for 400 plain ones. It is paid once for each boot and is what keeps
a sealed configuration from changing through a reference
([ADR-015](https://github.com/KaririCode-PHP/configurator/blob/main/docs/adr/ADR-015-sealed-snapshots-hold-plain-data.md)).
No limit is gated here: the packages count instructions with `kcode perf:cachegrind`.

[skeletons/](skeletons/README.md) compares the application of `kcli new` with the skeletons of Symfony and Laravel,
with the same two endpoints under PHP-FPM.

`bin/lab soak` ran 200,000 requests of 50 tenants in one process, one in seven failing: no request saw the state
of another, and memory grew by 118 KiB between the third and the tenth stage.
