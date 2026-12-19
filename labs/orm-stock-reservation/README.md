# Reserve stock without selling it twice

A customer can retry an order after a timeout. Your service must not subtract the stock twice. If the write fails after changing stock, it must not leave a reservation or an event behind. This lab shows both outcomes and a race for the last unit with KaririCode ORM 8.1.2 and a disposable PostgreSQL database.

## Make your first reservation

You need Git, Docker Engine or Docker Desktop, and Docker Compose v2.
If you already cloned the examples repository, skip the clone command.

```sh
docker compose version
git clone https://github.com/KaririCode-PHP/examples.git
cd examples/labs/orm-stock-reservation

docker compose run --build --rm -T app php bin/reservation.php init
```

`init` returns `{"outcome":"ready"}`. It creates the lab schema and seeds the
five units on the first run only. Repeating it does not reset existing reservations.

Reserve two units and inspect the committed state:

```sh
docker compose run --rm -T app php bin/reservation.php reserve order-101 2
# {"outcome":"reserved"}
docker compose run --rm -T app php bin/reservation.php status
# {"stock":3,"reservations":1,"outbox":1}
```

Now repeat the exact request and inspect the state again:

```sh
docker compose run --rm -T app php bin/reservation.php reserve order-101 2
# {"outcome":"replayed"}
docker compose run --rm -T app php bin/reservation.php status
# {"stock":3,"reservations":1,"outbox":1}
```

These outputs assume a fresh lab. On a reused lab, the first request can already
be a replay. PostgreSQL has no published port. The first run pulls images and
installs locked dependencies while building, so record download time separately
when testing onboarding.

## See a write roll back

The automatic verifier runs in a **separate, temporary schema**. It deliberately
fails after the stock, reservation and outbox have been written inside the same
transaction. It does not touch your manual inventory.

```sh
docker compose run --rm -T app
# PASS stock=1 reservations=2 outbox=2
```

When you are finished, `docker compose down` stops this lab and discards its
ephemeral database. Use it and then `init` only when you want a fresh lab.

## Follow the inventory

The verifier checks each row of this table using a separate connection. It aborts if a result or the durable database state is wrong.

| Action | Stock | Reservations | Outbox |
| --- | ---: | ---: | ---: |
| Start | 5 | 0 | 0 |
| Reserve 2 units under `order-101` | 3 | 1 | 1 |
| Repeat the same request | 3 | 1 | 1 |
| Reuse the key with a different quantity | 3 | 1 | 1 |
| Fail `order-102` after flush, before commit | 3 | 1 | 1 |
| Retry `order-102` successfully | 1 | 2 | 2 |
| Ask for 2 more units with another key | 1 | 2 | 2 |

Open [ReserveStock](src/ReserveStock.php) for the rule, transaction and request-key check. [Reservation](src/Reservation.php) records its domain event. The ORM writes it through its transactional outbox, not through a second application INSERT. Each call creates a new ORM session, so requests do not share an Identity Map. The verifier's controlled failure runs only after all three writes are visible in its transaction. The observer connection still sees the earlier committed state.

**Try changing the rule:** in `src/ReserveStock.php`, set `MAX_UNITS_PER_REQUEST` to `3` instead of `2`. The old rejection expectation in `bin/verify.php` should now fail. Change the negative test from `reserve('invalid', 3)` to `reserve('invalid', 4)`, rebuild and verify that replay and rollback still work. No database schema change is needed.

This is a single-SKU, single-warehouse learning lab, not a production API or a claim about tenant isolation or concurrent throughput. Fixture setup and its artificial failure live in the verifier, not in the business rule. Outbox rows are persisted; the lab does not publish them to a broker. PostgreSQL's unauthenticated fixture is restricted to the internal Compose network.

## Predict what happens to the last unit

Two customers each ask for one unit. The first request flushes its writes but
has not committed. What can the second request and a read-only observer see?

```sh
docker compose run --rm -T app php bin/verify-concurrency.php
# PASS wait_observed=1 first=reserved second=out_of_stock stock=0 reservations=1 outbox=1
```

This verifier creates its own schema and seeds one unit. The second request runs
in a new PHP process and connection. It does not rely on a timed sleep to prove
concurrency: the first request cannot commit until PostgreSQL reports that it
is blocking the second. Before commit the observer sees one unit and no
reservation or outbox row. After commit, the second request reads the new
state and refuses. The observer checks the winning reservation, its single
outbox record, and the payload. No request state is shared, and the verifier
does not change the manual inventory.

Now send the **same intent and quantity** twice. Should the second request be
refused for empty stock, or recognized as a replay?

```sh
docker compose run --rm -T app php bin/verify-concurrency.php --same-key
# PASS wait_observed=1 first=reserved second=replayed stock=0 reservations=1 outbox=1
```

Both runs use the same PostgreSQL lock barrier and a new schema. The same-key
request must recognize the committed reservation before evaluating available
stock. Its result is a replay, not a second reservation or outbox record.
Changing the payload under the same key is a different case; the sequential
verifier covers the conflict, but this concurrency verifier does not race it.

These are two observed schedules, on PostgreSQL with a row lock. They test neither
throughput nor optimistic locking, broker delivery, or other database engines.
For a transfer exercise, add a second SKU: what must change about the lock key,
and which invariants should stay the same?

### Native verifier for advanced use

The automatic verifier can also run without Compose. With PHP 8.4+, `pdo_pgsql`, Composer and a **dedicated disposable** local database called `orm_reservation_lab`, the same entry point is:

```sh
composer install --no-interaction --no-plugins --no-scripts
RESERVATION_LAB_HOST=127.0.0.1 RESERVATION_LAB_PORT=5432 php bin/verify.php
```

The native fixture expects the local disposable `postgres` role without a password; never enable trust on a shared or production instance. The verifier accepts only loopback or the Compose service name. It creates and drops only its own randomly named schema.

For the reviewer-led exercise, see [blind adoption rehearsal](ADOPTION.md).
