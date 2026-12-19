# I saved my address. Why did checkout show the old one?

A customer changes a delivery address from 10 Grove Street to 28 Lake Street. The database confirms the update, then the customer sees the old address on the next screen. Should checkout use the primary for every read, or just the reads where the customer needs to see a confirmed write?

## Run the controlled example

Requires PHP 8.4+ with PDO SQLite and Composer 2. From this directory:

```sh
composer install --no-interaction --no-plugins --no-scripts
composer test
```

The lab uses the locked [KaririCode Database 5.1.0](https://github.com/KaririCode-PHP/database/tree/4e4b98909aa8d56348f83d7bdc68722daf6115a7) and two independent in-memory SQLite connections. Each copy identifies itself in the result. A fixture holds the replica at the old address until an explicit catch-up step. These are real SQL reads and writes, but **the replication delay is simulated**; this is not a PostgreSQL/MySQL topology or failover test.

| Policy | Confirmation while the replica is behind | Ordinary read in the following request | Primary reads out of four inspected reads |
| --- | --- | --- | --- |
| All reads on primary | New address | New address | 4 |
| Unscoped replica reads, sticky disabled | Old address | Old address | 0 |
| Default sticky router, confirm within the writer's request | New address | Old address | 1 |
| New request explicitly pins only the confirmation | New address | Old address after reset | 1 |

After the fixture catches up, ordinary replica reads return the new address. The test also writes inside a transaction with sticky disabled, verifies that an attempt to use the replica cannot move in-transaction reads off the primary, then rolls back. An independent read confirms the new address was never committed. See [sample results](observations-sample.jsonl).

## Pick the consistency boundary

Within the same request, a shared request-local router naturally routes reads after the write to the primary. For a confirmation in a **new** request, default stickiness has no knowledge of the previous write. Pin that confirmation explicitly if the business requires the latest committed address:

```php
// illustrative
$connection->ensureConnectedToPrimary();
try {
    $confirmation = address($connection);
} finally {
    $connection->ensureConnectedToReplica();
}
```

Use a request-local router, not a global shared instance in a persistent worker. Do not infer that reading via another router automatically sees the previous request's write. The mechanism here is a routing policy, not a causal token protocol, replica lag detector, shared-result-cache guarantee, or ORM identity-map guarantee. Read counts describe the fixture; they are not timings or performance claims.

**Predict first:** what would you send back to the customer if the primary were unavailable during confirmation? Serving a stale address, rejecting confirmation or delaying it are different business contracts. None was tested here.
