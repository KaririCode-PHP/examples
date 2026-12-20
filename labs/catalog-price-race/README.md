# Two price decisions based on the same version

Ana and Bruno each read version 1 of the same product at 3,990 cents. Ana wants to save 4,500 cents and Bruno wants to save 4,900. Both have already checked version 1 when the first write starts. Does the second editor silently replace the price?

## Run the lab

Requires PHP 8.4+, PDO SQLite and permission to start local PHP processes. No dependency install, web server or container. From the Examples root:

```sh
php labs/catalog-price-race/verify.php
```

The parent process seeds a disposable SQLite database. Two child processes use independent connections and both report version 1 before the parent releases either write. Two schedules force Ana or Bruno to write first, respectively. The third releases both without waiting for the first result; SQLite still serializes the writes, and either editor may win.

| Policy | Ana writes first | Bruno writes first | Both released with the old snapshot |
| --- | --- | --- | --- |
| Read / check, then update by ID only | Both accepted. 4,900, version 3. | Both accepted. 4,500, version 3. | Both accepted. Last writer wins, version 3. |
| Update by ID and expected version in one statement | Ana accepted, Bruno stale. 4,500, version 2. | Bruno accepted, Ana stale. 4,900, version 2. | Exactly one accepted. The winner's price remains, version 2. |

The test reads the final price and version on a separate connection. Removing the version predicate makes the protected case fail: it produces two writes instead of one.
A sample run (PHP 8.4.29, SQLite 3.46.1) is in [observations-sample.jsonl](observations-sample.jsonl). The two unforced winners are not asserted.

## Which layer owns which decision?

The [HTTP lab](https://github.com/KaririCode-PHP/examples/blob/d46b012aa5f1ce645d9fb0a4da1f9baf431ec66f/labs/catalog-conditional-edit/README.md) shows how KaririCode RestApi interprets the submitted ETag and returns 412 when the client saw an older representation. The SQL lab shows a distinct requirement: the persistence layer must still guard the write, even if both requests already passed the earlier check.

```sql
UPDATE books
SET price = :price, version = version + 1
WHERE id = :id AND version = :expected_version;
```

The outcome is one row changed or zero. In this fixed-row lab zero is stale; an application must also decide how to report a deleted record. KaririCode ORM already documents a versioned entity and its optimistic-lock failure in [ADR-011](https://github.com/KaririCode-PHP/orm/blob/53b4b062e9d85c704fc373abee9b9b028b730f50/docs/adr/ADR-011-optimistic-locking.md) and [ADR-021](https://github.com/KaririCode-PHP/orm/blob/53b4b062e9d85c704fc373abee9b9b028b730f50/docs/adr/ADR-021-optimistic-lock-is-a-conflict.md). The API boundary would need to handle a conflict arising during a conditional write according to that request's contract. Do not automatically retry the old price: show the current price and let the editor decide again.

**Scope:** this is direct PDO/SQLite evidence, not an ORM or REST integration test. The JSON-backed Books example is unchanged. No fairness, throughput, distributed consistency, or other database engine claim.
