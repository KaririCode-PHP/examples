## Only one unit is left

The store has one unit left, and two requests ask for it. The rule: one unit can back only one reservation, and an identical retry must not count as a second purchase. The first request has flushed its reservation but has not committed. Would another connection already see it? Once the first commits, does a retry of that same request count as another purchase?

## A new order or the same retry?

**Make a prediction before stepping through the diagram.** Refusing every second attempt as out of stock looks safe, but it would also refuse a retry whose first response was lost. Compare a new order key with an identical retry. Write down whether the second attempt should be refused or recognized.

## Run the two schedules without cloning

Start in a terminal with Docker Compose v2, curl and tar. This uses the reviewed archive, locked Composer dependencies and an isolated database. The first run pulls images; the command stops only its own Compose project when it exits.

```sh
(
  set -eu
  revision=db0f0431a8b4d5af0d26604e52e042be1da5bda6
  work=$(mktemp -d)
  project=journal-stock-$(basename "$work" | tr '[:upper:]' '[:lower:]' | tr -cd 'a-z0-9')
  curl -fL "https://codeload.github.com/KaririCode-PHP/examples/tar.gz/$revision" -o "$work/examples.tar.gz"
  mkdir "$work/examples"
  tar -xzf "$work/examples.tar.gz" -C "$work/examples" --strip-components=1
  cd "$work/examples/labs/orm-stock-reservation"
  trap 'docker compose -p "$project" down' EXIT
  docker compose -p "$project" run --build --rm -T app php bin/verify-concurrency.php
  docker compose -p "$project" run --rm -T app php bin/verify-concurrency.php --same-key
)
```

Look for `wait_observed=1`, followed by `second=out_of_stock` in one run and `second=replayed` in the other. Each ends with `stock=0 reservations=1 outbox=1`. The [PostgreSQL CI log](https://github.com/KaririCode-PHP/examples/actions/runs/50542797726/job/155954201922) records both results. PostgreSQL reports that the second process is actually blocked; a fixed sleep is not used as proof of overlap.

| Moment | What the process does | Committed state seen by a separate connection |
| --- | --- | --- |
| Before either request | Start with one unit | 1 unit, 0 reservations, 0 outbox rows |
| First request flushes | Writes are sent to PostgreSQL but remain inside the open transaction. B waits on A's row lock. | 1 unit, 0 reservations, 0 outbox rows |
| First request commits | The reservation and its outbox record become visible. B can now check the committed state. | 0 units, 1 reservation, 1 outbox row |

The second request returns **`out_of_stock`** with a **different key**, but **`replayed`** with the **same key and quantity**. Neither creates another reservation or event.

## Put the checks in the right order

The service uses a KaririCode ORM session and a PostgreSQL row lock. Inside the ORM transaction, `ReserveStock::reserve()` looks up the request key before it checks the available stock, in [the reservation service](https://github.com/KaririCode-PHP/examples/blob/db0f0431a8b4d5af0d26604e52e042be1da5bda6/labs/orm-stock-reservation/src/ReserveStock.php):

```php
$this->connection->fetchOne('SELECT id FROM stock WHERE id = :id FOR UPDATE', ['id' => 1]);
$previous = $session->getRepository(Reservation::class)->find($requestId);
if ($previous instanceof Reservation) {
    return $previous->quantity === $quantity ? 'replayed' : 'conflict';
}
```

A new valid intent reserves stock and persists an entity. KaririCode ORM writes its outbox record within the same transaction. The [verifier](https://github.com/KaririCode-PHP/examples/blob/db0f0431a8b4d5af0d26604e52e042be1da5bda6/labs/orm-stock-reservation/bin/verify-concurrency.php) checks final state and the winning event payload from a separate connection.

## Decide what the second request means

Both schedules ended with `stock=0 reservations=1 outbox=1`: a new key got `out_of_stock`, and the identical retry got `replayed`. If two requests can compete for the last unit, look up the request key before the stock, inside the same locked transaction, and record the outbox entry with the reservation. This is evidence for two schedules on PostgreSQL with one SKU. The diagram explains order and visibility; the browser does not run PHP. No throughput, broker delivery, optimistic locking or other database engine was tested.

**Change one condition:** keep the key but request two units. The [sequential verifier](https://github.com/KaririCode-PHP/examples/blob/db0f0431a8b4d5af0d26604e52e042be1da5bda6/labs/orm-stock-reservation/bin/verify.php) expects a conflict, because the intent changed; we did not race a changed quantity. With a second SKU, which row would the business rule need to lock?
