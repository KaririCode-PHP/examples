## I saved my address. Why did checkout show the old one?

A customer changes the delivery address from 10 Grove Street to 28 Lake Street. The database confirms the update, and then the next screen shows the old address. The rule: the screen that confirms the change must show the committed address. Ordinary reads after it may lag, if the business accepts that.

## Every read on the primary, or only the confirmation?

Sending every read to the primary is the simplest guarantee, and it removes the symptom. It also takes every read away from the replica. Predict which reads must reach the primary: the confirmation in the writer's request, the confirmation in a new request, and the ordinary read that follows.

## Run the controlled example

Use PHP 8.4+ with PDO SQLite, Composer 2, curl and tar. Two independent in-memory SQLite connections play the primary and the replica, and each result names the copy it came from. A fixture holds the replica at the old address until an explicit catch-up step: the SQL is real, the replication delay is simulated.

```sh
(
  set -eu
  revision=99fcb8c86f22583fb02bdb641fe223c52cd9b6f3
  work=$(mktemp -d)
  curl -fL "https://codeload.github.com/KaririCode-PHP/examples/tar.gz/$revision" -o "$work/examples.tar.gz"
  mkdir "$work/examples"
  tar -xzf "$work/examples.tar.gz" -C "$work/examples" --strip-components=1
  cd "$work/examples/labs/address-read-after-write"
  composer install --no-interaction --no-plugins --no-scripts
  composer test
)
```

Compare the output with the [sample run](https://github.com/KaririCode-PHP/examples/blob/99fcb8c86f22583fb02bdb641fe223c52cd9b6f3/labs/address-read-after-write/observations-sample.jsonl):

| Policy | Confirmation while the replica is behind | Ordinary read in the following request | Primary reads out of four inspected |
| --- | --- | --- | ---: |
| All reads on the primary | New address | New address | 4 |
| Unscoped replica reads, sticky disabled | Old address | Old address | 0 |
| Default sticky router, confirmation in the writer's request | New address | Old address | 1 |
| New request pins only the confirmation | New address | Old address after the reset | 1 |

After the catch-up, ordinary replica reads return the new address. The test also writes inside a transaction with sticky disabled, checks that the replica cannot take reads out of the transaction, and rolls back; an independent read confirms the new address was never committed. The [CI workflow](https://github.com/KaririCode-PHP/examples/blob/99fcb8c86f22583fb02bdb641fe223c52cd9b6f3/.github/workflows/address-read-after-write.yml) runs the same entry point.

## Where the read is routed

The first three policies differ only in how the [verifier](https://github.com/KaririCode-PHP/examples/blob/99fcb8c86f22583fb02bdb641fe223c52cd9b6f3/labs/address-read-after-write/verify.php) builds the router for the request:

```php
$request = new ReadWriteConnection(
    $primary,
    $policy === 'primary_only' ? [] : [$replica],
    sticky: $policy !== 'unscoped_replica',
);
```

In a new request, the [same verifier](https://github.com/KaririCode-PHP/examples/blob/99fcb8c86f22583fb02bdb641fe223c52cd9b6f3/labs/address-read-after-write/verify.php) pins only the confirmation to the primary and releases the pin in `finally`:

```php
if ($policy === 'explicit_confirmation') {
    $next->ensureConnectedToPrimary();
}
try {
    $confirmation = address($policy === 'explicit_confirmation' ? $next : $request);
} finally {
    if ($policy === 'explicit_confirmation') {
        $next->ensureConnectedToReplica();
    }
}
```

The `ReadWriteConnection` of [KaririCode Database 5.1.0](https://github.com/KaririCode-PHP/database/tree/4e4b98909aa8d56348f83d7bdc68722daf6115a7) routes the reads. With sticky routing, a read after a write on the same router goes to the primary; a router created for a new request knows nothing about the previous write. Use a router per request, not one shared by a persistent worker. This is a routing policy, not a causal token, a lag detector or a guarantee for a shared result cache or an ORM identity map.

## Decide where the confirmation reads

Every policy produced the expected addresses. Primary-only reads showed the new address everywhere, at the cost of four primary reads; unscoped replica reads showed the old address on the confirmation itself; the sticky router and the explicit pin each showed the new address on the confirmation with one primary read, and the next ordinary read stayed old until the catch-up; the rolled-back transaction left the old address. If the customer must see the address they just saved, route that confirmation to the primary: sticky routing covers the writer's own request, and a confirmation in a new request needs an explicit pin. Read counts describe the fixture; they are not timings or performance claims.

During the confirmation, the primary is unavailable. Would you show the replica's old address, reject the confirmation or delay it? Each is a different business contract, and none was tested here.
