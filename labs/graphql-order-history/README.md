# Fifty orders do not need fifty shipment queries

Support opens a customer's order history. The screen includes a tracking code when a shipment exists. Several orders can share a shipment, and some orders do not have one. Do we need one SQL query per shipment field, or can we keep exactly the same response with one batch?

## Run the lab

Use PHP 8.4+ with PDO SQLite and Composer 2. From this directory:

```sh
composer install --no-interaction --no-plugins --no-scripts
composer test
```

In GraphQL notation the selection is:

```graphql
query {
  orders {
    id
    shipment { tracking }
  }
}
```

The code constructs that selection using KaririCode GraphQL's typed operation model. The Executor runs real resolvers on SQLite. There is no HTTP endpoint, GraphQL text parser or ORM in the test.

| Orders | One lookup per order | Request-local DataLoader |
| --- | ---: | ---: |
| 1 | 2 SELECTs | 2 SELECTs |
| 10 | 11 SELECTs | 2 SELECTs |
| 50 | 51 SELECTs | 2 SELECTs |

The count includes the initial order query, not fixture setup. Both implementations must return identical ordered data with no error, repeated tracking codes in the right rows and `null` for missing shipments. With a max batch size of 3, 8 distinct keys become batches of 3, 3 and 2; the result is unchanged and costs 4 SELECTs. If the client does not request shipment, the only SELECT is the orders query.

## Why the resolver returns a deferred value

The [KaririCode DataLoader](https://github.com/KaririCode-PHP/graphql/blob/9f94407fccb918427e87a8864dc473f5f47eb71d/docs/adr/ADR-006-deferred-values-and-batching.md) queues the key when the resolver calls `load()`. The GraphQL executor completes the level before fetching the queued keys. The batch function maps rows back by shipment ID, so SQL row order and missing IDs do not rearrange the response.

```php
// illustrative
// Build the context once, before executing the operation.
$request = new OrderHistoryRequest($history, size: 50, batch: true);
$response = $executor->execute($operation, context: $request)->toResponse();
```

Create the loader once **per request**, not once per persistent worker or per resolver call. The lab reuses an Executor but creates a fresh loader, updates a tracking code in SQLite, and verifies the next request sees the new value.

**Predict before running:** removing `shipment { tracking }` from the selection should eliminate the shipment query entirely. A join is another option, especially for a fixed report that always needs the same fields; this lab does not compare query plans or latency with a join. The observed counts are not a throughput benchmark or a production database claim. The [sample output](observations-sample.jsonl) records the controls.
