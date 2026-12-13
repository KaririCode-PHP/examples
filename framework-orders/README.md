# Orders • framework example

Run from this directory with PHP 8.4 or 8.5 and Composer 2. The committed lock uses published packages. No sibling checkout, database or Docker is required.

```sh
composer install
composer test
php -S 127.0.0.1:8000 app.php
```

In a second terminal, try `curl -i http://127.0.0.1:8000/orders/1`. Expect HTTP 200 and `{"id":1,"totalCentavos":1250,"moeda":"BRL"}`. The read-only catalog is synthetic. Use the built-in server only on localhost.

The test boots one application on the real DI container, sends four PSR-7 requests through HttpKernel and prints its BootReport. It checks health, lookup, a missing order and an unsupported method. This exercises a single boot in memory. The built-in server boots separately per request. CI also resolves minimum versions in disposable checkouts.
