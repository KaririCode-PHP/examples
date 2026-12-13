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
