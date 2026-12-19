# Reserve stock without selling it twice

A customer can retry an order after a timeout. Your service must not subtract the stock twice. If the write fails after changing stock, it must not leave a reservation or an event behind. This lab shows both outcomes with KaririCode ORM 8.1.2 and a disposable PostgreSQL database.

## Run it

You need Git, Docker Engine or Docker Desktop, and Docker Compose v2. In a fresh terminal (skip the clone if you already have the repository):

```sh
docker compose version
git clone https://github.com/KaririCode-PHP/examples.git
cd examples/labs/orm-stock-reservation
docker compose run --build --rm -T app
```

Success prints:

```text
PASS stock=1 reservations=2 outbox=2
```

The first run pulls images and installs the locked dependencies while building. Those downloads can dominate setup time. Docker starts the disposable database for you; no database port is published. To stop it and discard its contents:

```sh
docker compose down
```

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

Open [ReserveStock](src/ReserveStock.php) for the rule, transaction and request-key check. [Reservation](src/Reservation.php) records its domain event. The ORM writes it through its transactional outbox, not through a second application INSERT. Each call creates a new ORM session, so requests do not share an Identity Map. The verifier's controlled failure runs only after all three writes are visible in its transaction. The observer connection still sees the earlier committed state.

**Try changing the rule:** in `src/ReserveStock.php`, set `MAX_UNITS_PER_REQUEST` to `3` instead of `2`. The old rejection expectation in `bin/verify.php` should now fail. Change the negative test from `reserve('invalid', 3)` to `reserve('invalid', 4)`, rebuild and verify that replay and rollback still work. No database schema change is needed.

This is a single-SKU, single-warehouse learning lab, not a production API or a claim about tenant isolation or concurrent throughput. Fixture setup and its artificial failure live in the verifier, not in the business rule. Outbox rows are persisted; the lab does not publish them to a broker. PostgreSQL's unauthenticated fixture is restricted to the internal Compose network.

### Native verifier for CI

With PHP 8.4+, `pdo_pgsql`, Composer and a **dedicated disposable** local database called `orm_reservation_lab`, the same entry point is:

```sh
composer install --no-interaction --no-plugins --no-scripts
RESERVATION_LAB_HOST=127.0.0.1 RESERVATION_LAB_PORT=5432 php bin/verify.php
```

The native fixture expects the local disposable `postgres` role without a password; never enable trust on a shared or production instance. The verifier accepts only loopback or the Compose service name. It creates and drops only its own randomly named schema.

For the reviewer-led exercise, see [blind adoption rehearsal](ADOPTION.md).
