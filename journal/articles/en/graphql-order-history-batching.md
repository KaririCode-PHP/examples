## Fifty orders do not need fifty shipment queries

Support opens a customer's order history. Each order shows its tracking code when a shipment exists; several orders share a shipment, and some have none. The rule: the response must stay exactly the same, with the same orders in the same order, repeated tracking codes in the right rows and `null` where there is no shipment. The symptom: the screen runs one shipment query per order.

## One query per order, or one batch?

The per-order lookup is the obvious resolver: each order asks for its own shipment. It is correct, and with one order it costs the same as a batch. Predict how many SELECTs 50 orders cost with each strategy, and whether the batched response can come back in a different order.

## Run the lab

Use PHP 8.4+ with PDO SQLite, Composer 2, curl and tar. The executor runs real resolvers on SQLite; there is no HTTP endpoint, GraphQL text parser or ORM.

```sh
(
  set -eu
  revision=2195d5a44c1ab20a6267f064b7960527187cd168
  work=$(mktemp -d)
  curl -fL "https://codeload.github.com/KaririCode-PHP/examples/tar.gz/$revision" -o "$work/examples.tar.gz"
  mkdir "$work/examples"
  tar -xzf "$work/examples.tar.gz" -C "$work/examples" --strip-components=1
  cd "$work/examples/labs/graphql-order-history"
  composer install --no-interaction --no-plugins --no-scripts
  composer test
)
```

The command stops if either strategy returns different data. Compare its output with the [sample run](https://github.com/KaririCode-PHP/examples/blob/2195d5a44c1ab20a6267f064b7960527187cd168/labs/graphql-order-history/observations-sample.jsonl):

| Orders | One lookup per order | Request-local DataLoader |
| ---: | ---: | ---: |
| 1 | 2 SELECTs | 2 SELECTs |
| 10 | 11 SELECTs | 2 SELECTs |
| 50 | 51 SELECTs | 2 SELECTs |

The count includes the initial order query, not fixture setup. With a maximum batch of 3, eight distinct shipments become batches of 3, 3 and 2: the result is unchanged and costs 4 SELECTs. Without `shipment { tracking }` in the selection, the only SELECT is the orders query. The [CI workflow](https://github.com/KaririCode-PHP/examples/blob/2195d5a44c1ab20a6267f064b7960527187cd168/.github/workflows/graphql-order-history.yml) runs the same entry point.

## Where the resolver defers

The [request context](https://github.com/KaririCode-PHP/examples/blob/2195d5a44c1ab20a6267f064b7960527187cd168/labs/graphql-order-history/OrderHistory.php) chooses between the two strategies in one method:

```php
if ($this->loader !== null) {
    return $this->loader->load($id);
}

return $this->history->shipments([$id])[$id] ?? null;
```

`load()` queues the key and returns a deferred value. The executor completes the level before it fetches the queued keys, as described in the [KaririCode GraphQL decision record](https://github.com/KaririCode-PHP/graphql/blob/9f94407fccb918427e87a8864dc473f5f47eb71d/docs/adr/ADR-006-deferred-values-and-batching.md). The batch function maps rows back by shipment ID, so SQL row order and missing IDs do not rearrange the response. The [same file](https://github.com/KaririCode-PHP/examples/blob/2195d5a44c1ab20a6267f064b7960527187cd168/labs/graphql-order-history/OrderHistory.php) creates the loader with the request, not with the worker:

```php
$this->loader = $batch ? new DataLoader($history->shipments(...), $maxBatch) : null;
```

KaririCode GraphQL provides the executor and the DataLoader; the application writes the resolver and the batch function; SQLite stores the rows. The lab reuses one executor, creates a fresh loader, updates a tracking code and checks that the next request sees the new value.

## Decide when to batch

Every case returned the same ordered data: 2 SELECTs for 10 and 50 orders instead of 11 and 51, 4 SELECTs with batches of 3, 3 and 2, and one SELECT when the client did not ask for shipments. If a list field resolves a related object for each item, return a deferred value from a loader created for the request, and map the batch back by ID. This lab does not compare a join, query plans or latency, and the counts are not a throughput benchmark or a production database claim.

If the same report always needs the same fields, would a join be simpler than a loader? Decide what you would measure before choosing; this lab does not compare them.
