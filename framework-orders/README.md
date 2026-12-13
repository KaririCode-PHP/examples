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

Decode checks types and selects only the two allowed fields. Preparation trims once, validates the cleaned object in the quote group and gives that same object to the transformer. The command contains only the normalized reference and quantity. The price comes from the application. Invalid fields stop the flow before transformation, construction or pricing. This example performs no write.

## Failure policy before persistence

Run `php outcomes-test.php` to exercise a separate, in-memory write probe. It does not expose a public write route. The probe counts calls at the point where a real application would commit a transaction.

- A rejected preparation becomes a 422 response with public field pointers. A successful run must also have no accumulated errors and no failed or skipped mandatory stage.
- Only a direct MissingOrder or StaleOrder cause of a stage failure is translated by the application. MissingOrder supplies an explicit public message through ClientSafe. Unrecognized wrappers propagate intact to the HTTP middleware. Do not walk the entire chain of previous exceptions.
- The middleware handles direct exceptions, preserves retry delays and reports server failures once. The error report may contain private state. Redact it before exporting logs.

All stages in this example are mandatory. Define a separate policy if a real flow allows optional stages. The existing read-only kernel still returns its own 405 with Allow.
