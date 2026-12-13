# KC-14 · PostgreSQL isolation exercise

From the repository root, install PHP 8.4+ with pdo_pgsql and Composer. Use a disposable PostgreSQL 17 cluster with a dedicated test administrator. The fixture creates and removes a randomly named schema and role. Supply credentials via the local PostgreSQL client configuration.

```sh
composer install --working-dir=framework-orders
export ORDERS_TEST_DSN='pgsql:host=/var/run/postgresql;dbname=postgres'
php starter/postgres/test.php
```

The fixture switches to a restricted role before testing. The postgres-orders policy requires manager membership. Only pass the scope received from OrderAccess to TenantOrders. Keep arbitrary SQL and access to the connection inside trusted application code. The database trusts the application to set the correct transaction-local tenant. Use a dedicated non-owner role without BYPASSRLS and an isolated search path.

One sequential worker reuses one connection. Each read checks the database version before reusing a cached projection. All writers must increment version and never reuse a deleted key. A committed update evicts only that tenant and order. Missing and stale updates both return 409. The beforeCommit hook exercises rollback and must not perform external effects.

T-14 covers two tenants with ID 1, missing scope, direct SQL under row security, rollback, conflict, selective eviction, and a second repository instance. The fixture uses PDO and process memory. It runs separately from the generated starter. No production endpoint, ORM session, distributed cache or concurrent worker is configured.

## Sequential worker exercise (T-15)

The same test command runs 10,000 requests on Linux using the fixture above. The worker consumes the generator inside the request scope, rolls back unfinished work, clears the scoped repository cache, invokes the restoration hook and ends the KaririCode DI scope. Drop caught exceptions after reporting because debug backtraces can retain request arguments. Discard the worker and its connection on cleanup failure.

The test checks alternating tenants, missing context, interrupted streams, scoped object release and retirement after a failed restore. A suspended Fiber exercises rejection of overlapping calls. Parallel serving remains disabled. RSS samples in KiB are reported every 1,000 requests without imposing an unapproved production budget. The restoration hook checks PostgreSQL state. This fixture does not certify a KaririCode ORM session or runtime sandbox.

## Idempotent creation and delivery (T-16)

Run the command above with proc_open available. The ten synthetic cases in vectors.json exercise the authorized service directly. The catalog contains LIVRO-1 at 1250 BRL cents. Each attempt, including a retry, must pass OrderAccess again. Supply a high-entropy opaque key of 1–128 bytes. The example stores SHA-256 digests of the key and actor and never logs them.

At PostgreSQL READ COMMITTED, the unique receipt reserves a tenant, actor, operation and key. The normalized SKU and quantity determine the fingerprint. Equivalent requests replay the original 201 projection. Different content returns 409. A lock wait exceeding five seconds returns a transient 409 with Retry-After. Keep receipts beyond the entire redelivery window. This fixture retains them until teardown.

The order, receipt and outbox entry commit together. Encoding happens afterwards. A separate transaction creates a fulfillment task keyed by tenant and event. Acknowledgement follows that commit. After interruption, retry deliverNext with the same authorized tenant. The durable task absorbs duplicate deliveries. To recover, pause delivery, reconcile pending event IDs against fulfillment and resume without changing IDs. External effects require their own idempotency protocol.

The race test uses a second PHP process and checks the actual PostgreSQL blocking relation before releasing the first transaction. Fault hooks simulate rollback, failed response encoding and lost acknowledgement. The test deliberately leaves tenant B pending to detect cross-tenant consumption. No HTTP server or external message broker is required.

## Remote failure containment (T-17)

The same suite requires PHP cURL and Python 3. It starts a temporary loopback HTTP service. The CI log records destination alias, terminal state, reserved attempts, reason, end-to-end milliseconds and cumulative cURL milliseconds. The stub independently counts received calls.

RemoteDispatch owns retries. Configure a stable destination alias with a trusted URL and a boolean confirming that the receiver deduplicates the supplied event ID. Default to false when this guarantee is absent. Never recycle aliases. The client sends one POST per attempt without redirects. Queue redelivery cannot create another claim for the same tenant, fulfillment event and destination.

* Allow one attempt for unsafe writes and at most three for safe writes. Retry transport failures, 429, 502, 503 and 504 with delays of 40 and 80 ms. A positive or unrecognized Retry-After defers to reconciliation because even one second exceeds the budget.
* The monotonic 800 ms retry budget starts after the durable claim. Reserve 30 ms for completion. Each cURL timeout is at most 300 ms and shrinks to fit the remaining window. Database operations and OS scheduling can delay return. The elapsed-time test allows 100 ms for this overhead.
* Three consecutive transient failures open that destination for one second in the sequential worker. The next eligible event probes recovery. Other destinations remain available. Circuit state is process-local.
* The PostgreSQL dead-letter queue consists of dispatch rows in state dead. Within the authorized tenant transaction inspect destination, event_id, reason, attempts and updated_at. Attempts are reserved before I/O. A crash can leave a sending row with an uncertain outcome. Pause dispatch, drain active workers, reconcile these rows and dead letters against the receiver by event ID. Never delete a claim to force a retry. Disable safe retries in trusted configuration to limit new events to one attempt.

This exercise uses the KC-16 fulfillment table as its source. It does not provision an external broker or a shared circuit breaker.
