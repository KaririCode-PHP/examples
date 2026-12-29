# Optional orders exercises (KC-21)

Each subdirectory owns its Composer manifest, lock and test. Keep the repository layout. The examples share the attribute-driven quote rules from transports/QuoteRules.php. Streaming also loads the KC-13 access policy from starter/runtime/Access.php. Neither sibling requires a vendor install. None of the optional packages is installed by the basic starter.

Use Linux, PHP 8.4 or 8.5 with mbstring, Composer 2 and Python 3.12. Batch uses pdo_sqlite. From one example directory run

```sh
composer install --no-plugins --no-scripts
python3 -m venv /tmp/orders-optional
if test -f requirements.txt; then
  /tmp/orders-optional/bin/python -m pip install -r requirements.txt
fi
/tmp/orders-optional/bin/python -B test.py
```

CI runs each directory independently, records the PHP version, OS, lock digest and PHP peak allocated bytes. The network tests create temporary identities and bind only to loopback. Use synthetic data. For manual streaming prepare ORDERS_ACCESS_DIR as in the [starter](../starter/README.md) and supply Authorization with a bearer token and X-Tenant. Clients need header support.

## SSE

In sse run `php -d display_errors=0 -S 127.0.0.1:8091 router.php` and request GET /events. The six synthetic events are deterministic. Only one frame is built at a time. The client checkpoints a fully received event ID and reconnects with Last-Event-ID. IDs outside 0–6 return 400. ID 6 ends replay with 204. A write may complete after the peer disconnects, so resume from the client cursor. The emitter closes in finally. No durable history or external effects are involved.

## WebSocket

In websocket run `php server.php` and use the printed address with Origin set to http://127.0.0.1. Send a text frame such as `{"sku":"LIVRO-1","quantity":2}`. The server checks current membership on every message using the handshake credentials. Message data cannot select another tenant. Limits are 1 KiB per frame and assembled message and 4 KiB queued output per connection. Type stop and press Enter to cancel the tick timer and stop the server. The test keeps two clients connected, revokes one buyer and verifies oversized input closes with 1009.

## HTML

In html run `php render.php 'Book & gift'`. The template escapes the label in text and a quoted attribute. Input is capped at 256 bytes because the template engine buffers the rendered document internally. Do not reuse these contexts for JavaScript or URLs.

The other examples here install `kariricode/exception` 3. This one still installs 2.2.2, because no release of `kariricode/template` accepts version 3 yet.

## Batch

In batch run `php import.php orders.csv results.sqlite`. Use a trusted input file with header sku,quantity and simple unquoted rows such as LIVRO-1,2. Each physical line is limited to 4096 bytes including its newline. Blank, quoted and multiline input are unsupported. The importer snapshots the input to temporary disk, then streams records with DataFlow and applies the shared rules via ProcessorPipeline. Allow disk space for the file and SQLite results.

A transaction commits up to 100 outcomes. A null total marks a rejected record. The file digest and zero-based record index identify the outcome. Resume the identical file against the same database to skip committed records. An edited file is a new import. Keep the results table intact. The test stops after 153 writes, resumes with 100 committed records and repeats the entire input to verify zero new writes. SQLite here demonstrates single-process resume only.

To withdraw an example, stop its process and remove its catalog link. Keep any batch results until reconciliation.

## Experimental tools

The [local flow viewer study](panel/README.md) is opt-in. Terminal inspection remains the default pending human evaluation.
