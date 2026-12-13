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
