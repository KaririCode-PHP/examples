# Orders • framework example

Run from this directory with PHP 8.4 or 8.5 and Composer 2. The committed lock uses published packages. No sibling checkout, database or Docker is required.

```sh
composer install
composer test
php -S 127.0.0.1:8000 app.php
```

In a second terminal, try `curl -i http://127.0.0.1:8000/orders/1`. Expect HTTP 200 and `{"id":1,"totalCentavos":1250,"moeda":"BRL"}`. The read-only catalog is synthetic. Use the built-in server only on localhost.

The test boots one application on the real DI container, sends four PSR-7 requests through HttpKernel and prints its BootReport. It checks health, lookup, a missing order and an unsupported method. This exercises a single boot in memory. The built-in server boots separately per request. CI also resolves minimum versions in disposable checkouts.

## Quote a single catalog item

The second test exercises the synchronous ARFA flow in [quote.php](quote.php). Run it with `php quote-test.php` or `composer test`. No new HTTP route is required.

```php
require 'vendor/autoload.php';
require 'quote.php';

$input = QuoteInput::decode(['label' => '  Order One  ', 'quantity' => 2]);
$result = quoteFlow()->run($input);
assert($result->run?->state->data['totalCentavos'] === 2500);
```

The attributes on QuoteInput own the field rules. PrepareQuote adapts the ecosystem engines to each ARFA phase with first-class method references. PriceQuote handles the typed command.

Decode checks types and selects only the two allowed fields. Preparation trims once, validates the cleaned object in the quote group and gives that same object to the transformer. The command contains only the normalized reference and quantity. The price comes from the application. Invalid fields stop the flow before transformation, construction or pricing. This example performs no write.

## Failure policy before persistence

Run `php outcomes-test.php` to exercise a separate, in-memory write probe. It does not expose a public write route. The probe counts calls at the point where a real application would commit a transaction.

- A rejected preparation becomes a 422 response with public field pointers. A successful run must also have no accumulated errors and no failed or skipped mandatory stage.
- A stage refuses an order with an exception whose family says what is wrong. The framework gives such a refusal to the middleware as the stage threw it, so MissingOrder answers 404 and StaleOrder 409 without code in the application. MissingOrder supplies an explicit public message through ClientSafe.
- Any other exception of a stage arrives inside the framework's FlowException, with its state and cause, and answers 500, even when a refusal is the cause of that exception. Do not walk the chain of previous exceptions to find one.
- The middleware preserves retry delays and reports server failures once. The error report may contain private state. Redact it before exporting logs.

All stages in this example are mandatory. Define a separate policy if a real flow allows optional stages. The existing read-only kernel still returns its own 405 with Allow.

## Reproduce the local baseline

From this directory after composer install, use Python 3.10+, Git and PHP CLI with pdo_sqlite. The SQL extension is optional outside the benchmark.

```sh
python3 benchmarks/baseline.py > results.json
```

This starts a temporary loopback-only PHP server on an available port. The default run takes about 5½ minutes. The workflow uses a one-second smoke configuration to check correctness only. Run on an idle host for comparisons and keep CPU, PHP build, environment and lock fixed. PCOV and CLI OPcache are disabled. The tool records the Git revision, SHA-256 of the inputs, durations in nanoseconds, nearest-rank percentiles, counts and microsecond histograms. A failed request invalidates the series. Do not average p95 values to estimate a combined percentile.

| Key | Scope per round |
|---|---|
| cold | One new PHP process including autoload, boot, one in-memory request, serialization and process exit |
| warm | 1,000 PSR-7 requests through a single kernel after 100 warmups, including response checks |
| sql | 1,000 prepared SQLite in-memory lookups after 100 warmups, excluding setup |
| http | One client issuing sequential GET requests with new loopback connections for 60 seconds after a separate 30-second warmup |

Each series has five rounds. HTTP uses PHP's development server, which boots the application for every request. This is a reference for the example only. SQLite measures a lookup in isolation. It does not simulate PostgreSQL, multi-tenancy or a production worker. The separate ARFA microbenchmark lives in [framework](https://github.com/KaririCode-PHP/framework/blob/main/benchmarks/arfa-core.php).
