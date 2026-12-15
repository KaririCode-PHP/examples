# One quote over four transports

From this directory use PHP 8.4 or 8.5 with mbstring, Composer 2 and Python 3.12 on Linux. Keep the sibling starter directory for the shared access policy.

```sh
composer install --no-plugins --no-scripts
python3 -m venv /tmp/orders-transports
/tmp/orders-transports/bin/python -m pip install -r requirements.txt
/tmp/orders-transports/bin/python -B test.py
```

The harness creates synthetic identities in a temporary directory, starts loopback listeners on ephemeral ports and runs a real console process. It prints native outcomes, PHP and gRPC versions, executor and Composer lock digest. No database or production credentials are needed.

QuoteFields declares the SKU pattern and quantity range with KaririCode Validate. The shared Property Inspector and Validator run once per immutable input. Only a checked QuoteRules instance can price it. Run `php rules-test.php` for the boundary cases.

All adapters call quote.php. The KC-13 access gate checks bearer identity, tenant membership, role and quota before the shared KaririCode Flow validates input and executes the price stage. The catalog has one SKU, LIVRO-1, at 1250 cents per unit. Channel, phase, outcome and elapsed nanoseconds go to the error log. Never log credentials or the request.

| Case | CLI exit | HTTP | gRPC | GraphQL |
|---|---:|---:|---|---|
| Two units | 0 | 200 | OK | data.quote.totalCentavos = 2500 |
| Quantity zero | 65 | 422 | INVALID_ARGUMENT | BAD_USER_INPUT |
| Viewer | 77 | 403 | PERMISSION_DENIED | PERMISSION_DENIED |
| Missing SKU | 66 | 404 | NOT_FOUND | NOT_FOUND |
| Unknown credential | 77 | 401 | UNAUTHENTICATED | UNAUTHENTICATED |
| Wrong tenant, missing SKU | 77 | 403 | PERMISSION_DENIED | PERMISSION_DENIED |

* ConsoleServiceProvider dispatches the quote command with one JSON argument. Set ORDERS_TOKEN and ORDERS_TENANT in the process environment. Success goes to stdout and errors to stderr.
* HttpKernel handles POST /quote and POST /graphql. Send Authorization with a bearer token and X-Tenant. The quote body is a JSON object with sku and quantity.
* GraphQL accepts the exact persisted document in quote.graphql with variables. The PHP Executor executes a typed mutation. Resolver errors return HTTP 200 with a null field, path and safe category. A variable coercion failure occurs before execution. Arbitrary GraphQL documents are outside this fixture.
* The Python gRPC server handles HTTP/2 framing on /orders.Quotes/Quote. It forwards raw JSON message bytes, selected metadata and short deadlines over stdin to a PHP process. KaririCode UnaryHandler and JsonCodec handle the call. The bridge maps the returned status to gRPC trailers. The suite checks both an expired PHP request and an expired network RPC. This example uses JSON serialization, no protobuf stubs, and plaintext loopback only.

For manual use, prepare ORDERS_ACCESS_DIR with identities.json using the [protected exercise](../starter/README.md). The fixture always requires authentication. Start the web listener with `php -d display_errors=0 -S 127.0.0.1:8090 router.php` or the unary listener with `/tmp/orders-transports/bin/python -B bridge.py`. Stop the affected listener or withdraw its route to roll back one adapter. Keep the independent starter unchanged.
