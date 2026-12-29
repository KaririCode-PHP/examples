# ARFA field guide · FL-11

Run three ARFA workflows and check what the application actually commits:
one debit for repeated checkout, no checkpoint advance across a gap,
and no write from a stale or unauthorized edit. The workflows use the
released KaririCode Framework and an experimental compiler scoped to this
guide. The compiler does not add a public framework API.

| Read in Portuguese | Run | Check |
| --- | --- | --- |
| [A compra deu certo](articles/checkout.md) | `php demo/checkout.php` | One debit for two identical requests |
| [O forno pulou uma leitura](articles/telemetry.md) | `php demo/telemetry.php` | A gap leaves the checkpoint unchanged |
| [Duas empresas, um projeto 7](articles/workspace.md) | `php demo/workspace.php` | The other tenant retains its original slug |

## Run the guide

From the repository root, use PHP 8.4 or 8.5 with mbstring, PDO SQLite
and Composer 2. No credentials or network services are needed after install.

```sh
cd field-guide
composer install --no-plugins --no-scripts
composer test
php demo/checkout.php
php demo/telemetry.php
php demo/workspace.php
```

Each demo creates a fresh SQLite database in memory. Inspect
[schema.sql](schema.sql) to see exactly which rows exist at startup.
Use `composer build` after changing the flow declarations or type signatures.
The generated PHP is committed for review. The test command fails on drift.

## Trace a single input

1. [flows.php](flows.php) gives each operation an ordered list of named
   stages. [Compiler](src/Arfa/Compiler.php) checks the chain and emits a
   typed factory and strict decoder per flow. No domain names appear in
   the compiler. [Flows.php](generated/Flows.php) is the inspectable output.
2. [Prepare](src/Arfa/Prepare.php) checks shape before constructing typed
   fields. It runs the ecosystem sanitizer, validator and transformer, in
   order. A rejection returns field errors before state creation. Reusing
   a flow reuses its inspector's metadata cache. Attribute processing
   still runs for each valid input.
3. [PriceBasket](src/Commerce/PriceBasket.php) computes integer cents
   from a trusted catalog. [Settle](src/Commerce/Settle.php) receives a
   settlement port and a trusted buyer. The [wallet](src/Sqlite/Wallet.php)
   owns the transaction. The final stage returns a [Decision](src/Arfa/Decision.php).
4. The decision value is cents, the last committed sequence or the current
   project version, respectively. A business refusal is a completed decision.
   Infrastructure exceptions propagate. The framework reports stage names,
   durations and state versions. History is disabled to avoid retaining
   payload snapshots. Never log unfiltered state or raw credentials.

## Change one assumption

- Remove the payment stage. The compiler rejects a chain that cannot
  produce a decision. Swap the two checkout stages and the type check fails.
- Force the receipt or alert insert to fail. [The tests](tests/run.php)
  inject SQLite triggers and check that the earlier write rolled back.
- Bind a different Journal. The tests stream 10,000 readings from an
  unbounded generator into a counting implementation without SQLite.
- Revoke an editor after binding. The SQL statement checks current grants
  and the expected version together. Avoid sharing a scoped instance
  between buyers, devices or tenants.

## Limits and evidence

The compiler accepts final readonly handlers with one typed handle method
and exact class matches. Wire fields are promoted public integers or
strings with validation attributes. It verifies the structure of the
declarations. Rule semantics belong to the installed engines. Only the
terminal handler should write. The compiler cannot prove absence of side
effects in PHP. Each demo uses one process and a trusted identity set by
the caller. The following experiment covers specific lock interleavings.

### What survives a failed commit?

Run `composer test` and look for `SQLite contention and recovery passed`.
The [contention test](tests/contention.php) uses the generated flows, the
demo schema and two independent connections to one temporary database.
The test selects SQLite rollback journaling and zero busy timeout so a
held lock produces a deterministic failure without sleeps.

| Operation | Failure point | State after release | Explicit retry on the same flow |
| --- | --- | --- | --- |
| Checkout | Reader blocks commit after three writes | Five books, 5,000 cents, zero receipts | Paid then replayed, one receipt |
| Telemetry | Reader blocks commit after two writes | Checkpoint 1, no alerts | One alert at 2 then duplicate |
| Rename | Revocation holds the writer lock | Revocation commits before retry | Unchanged, both tenants keep version 1 |

The test observes the original PDO error through the ARFA flow exception.
SQLite’s connection-local `total_changes()` counts completed writes even
after rollback. A second connection reads a fresh snapshot to verify what
actually persisted. A lock failure must stay distinguishable from a rejected
input or a business refusal. Retrying a rename must recheck permission.

This schedule covers a known rollback in a single process. Production retry
budgets, ambiguous remote commits, WAL mode, crash recovery, network delivery
and contention under load require separate evidence. No retry policy is
added to the domain or the framework.

**Em português.** Execute `composer test`. Um leitor impede a confirmação
da compra e da telemetria. Após a reversão, outra conexão confere os dados
antes da nova tentativa. Na edição, um segundo escritor revoga a permissão.
A mesma operação reavalia o acesso e preserva os dois projetos.

### Timing the telemetry flow

```sh
php -d opcache.enable_cli=1 -d opcache.jit=off benchmark.php > /tmp/field-guide.csv
```

[Benchmark](benchmark.php) compares the generated flow with a handwritten
one using the same engines, classifiers and in-memory probe. One PHP 8.4.27
CLI process on Linux alternated order over twelve pairs. Each batch warms
500 calls and times 5,000 individually, including 20% range rejections.
The benchmark checks every outcome outside the timed interval.

| Median across batches | Mean µs | p95 µs | p99 µs |
| --- | ---: | ---: | ---: |
| Handwritten | 16.31 | 17.34 | 39.90 |
| Generated | 16.23 | 17.14 | 37.77 |

The table is from 2026-12-15, with KaririCode Framework 4.4.0 and the libraries
of [that day's lock](https://github.com/KaririCode-PHP/examples/blob/b3897358a8dd33b965db7d6a16357ad845cce268/field-guide/composer.lock).
It says nothing about the versions in the current lock.

[Raw samples](samples.csv) exclude binding, SQLite, transport and queueing.
The small difference does not establish a speed advantage. No competitor
or end-to-end throughput was measured.

### Review exercise for readers and agents

In separate clean checkouts, ask a reviewer to locate the duplicate debit
guard, predict the result of sequence 4 arriving before 3 and change the
threshold to 85 °C. Ask a second reviewer to repeat the tasks with the
manual assembly in benchmark.php. Alternate order across sessions.
Record first correct answer, time, files opened, incorrect assumptions and
test results separately for human and agent sessions. These are proposed
tasks. Automated parity tests alone cannot establish readability.

### Publishing

The Portuguese articles feed the Engineering Journal. The version shown
on kariricode.org comes from the revision pinned by the Documentation portal. Each has
a runnable source block and its exact output. [The article checks](tests/articles.php)
compare these with the demos, execute the PHP in separate processes and
verify local paths. Before publication, pin source links to the reviewed
commit and repeat the tests. Keep the failure case and the limits with
each example.

### Editorial checklist

Use the KaririCode Documentation standard: put the behavior first and
give readers a way to verify it. Each study should make these distinctions
explicit:

- **Setup:** name the working directory, dependencies and disposable data.
- **Observation:** show the real output and explain what each relevant
  line means for stored state.
- **Counterexample:** identify the test or give a small change that exercises
  failure, then say what must remain unchanged.
- **Scope:** separate the runnable PHP, controlled tests and illustrative
  transport steps. Link the evidence; do not generalize a fixture into a
  production guarantee.
- **English and Portuguese:** keep contracts, results and limitations
  equivalent. Keep executable snippets and their output identical to the
  verified PHP source.

## Inspect and run the telemetry application

Use the repository checkout and run these commands from `field-guide/`
after `composer install`. Use a private local SQLite file and synthetic
readings; this is not a production listener.

```sh
composer kariri -- doctor --declared
composer kariri -- doctor
composer kariri -- inspect:container
work="$(mktemp -d)"
composer kariri -- init "$work/telemetry.sqlite"
composer kariri -- run RecordReading '{"sequence":1,"tenthsC":801}' "$work/telemetry.sqlite"
composer kariri -- run RecordReading '{"sequence":1,"tenthsC":801}' "$work/telemetry.sqlite"
```

The declared check does not load the application. The effective check boots
the telemetry provider but does not open SQLite. The bindings report shows
registered factories, not storage paths or values. The two run commands
return `alert` and then `duplicate`, both at checkpoint 1. The checkpoint
and one alert survive process exit; a conflicting reading or a sequence gap
does not advance them. An invalid reading exits nonzero. Initialization uses
the field-guide fixture schema and refuses to replace an existing file.

Telemetry shares the Orders starter's registration observer but is
console-only. Asking for the router, OpenAPI contract check or build
verification returns a nonzero unsupported-capability result. It does not
create an HTTP layer, use Orders' build format or change the global `kcli`.

## Resumable settlement reconciliation

[Run the settlement lab](labs/settlement-reconciliation/README.md) to import a
synthetic report, inspect review items and prove that a crash does not double
count settlement entries. It uses KaririCode DataFlow for CSV and a
transactional checkpoint shared with SQLite results.
