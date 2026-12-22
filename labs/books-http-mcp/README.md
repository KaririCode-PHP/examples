# A model repeated the call. Did the shop add the book twice?

A client sends "add this book", the server commits, and the connection dies
before the answer. The client cannot know, so it sends the call again. With a
person that is a second click. With a model behind MCP it is the normal path: a
server over stdio is restarted, and the calls in flight are sent again.

This lab joins two examples that stay as they are. The authorization is the
`BookPolicy` of [04-auth](../../04-auth), and the input is the `BookInput` and
the `BookFlow` of [05-data](../../05-data): Composer loads them from there. The
lab adds what neither has: an authenticated tenant, and a key that commits with
the book and its result, over kariricode/orm.

## Run the lab

Requires PHP 8.4+ with `pdo_sqlite` and `posix`, and Composer 2. From this
directory:

```sh
composer install --no-interaction --no-plugins --no-scripts
composer test
```

Each test has a database of its own, a temporary file of SQLite. With
`BOOKS_TEST_DSN` and `BOOKS_TEST_USER` it is a schema of a PostgreSQL.

To call it by hand, run `composer init-database` once and `composer serve`.
Then, in another terminal, send this twice:

```sh
curl -si -X POST http://127.0.0.1:8000/books -H 'X-API-Key: crato-editor-demo-key' \
  -H 'Idempotency-Key: "8e03978e-40d5-43e8-bc93-6894a57f9324"' \
  -d '{"title": "Iracema", "price": 2500}'
# 201 {"id":1,"title":"Iracema","price":2500}, both times
```

## What happens under one key

[AddBook](src/AddBook.php) is the whole rule, and no door adds to it:

```text
HTTP ──┐                  1. authority, on every call and every repeated one
       ├─► AddBook ─────► 2. the arguments, closed and without coercion
MCP ───┘                  3. one transaction: the key, the book, the result
```

| Question | Observed |
| --- | --- |
| The same call again, with the JSON written another way? | The same book. One is stored |
| The same key with another price? | 409, and nothing runs |
| The same key in another tenant? | Another operation, with its own book |
| A tenant written in the arguments? | 422: the operation has no such field. It is not ignored |
| The editor lost the right, and repeats the call? | 403, and not the stored result |
| The process is killed before the commit? | No book and no key. The same call runs for the first time |
| The process is killed after the commit, before the answer? | The same call gets the stored result. One book |
| The key is lost after the book was written? | 500, and the book is rolled back with it |
| Eight processes send one call at the same moment? | One book, and eight equal answers |
| Ten years later, when the result is gone? | 409: it already ran, and does not run again |

The processes that die are real ones. They send themselves SIGKILL, so no
`finally` and no shutdown function runs ([CrashTest](tests/Process/CrashTest.php)).

**Predict first:** in `AddBook`, move the authorization into the branch of
`Outcome::Acquired`. The book is still added only by editors. Which test fails?
The one about the editor who lost the right: a stored result is data too, and it
would leave without anybody being asked.

## A call that was cut off

Here the book and its key commit together, so a crash never leaves one without
the other. A call to another system cannot do that. It commits the key first,
asks, and may die before the result. What it held in memory is gone.

After its lock such a call answers 409, `nobody knows yet whether it ran`. No
time frees its key, and no repeated call does. Somebody finds out what happened,
and says so from any process, with the call and nothing else:

```sh
php bin/settle.php crato-editor 8e03978e-40d5-43e8-bc93-6894a57f9324 \
  '{"title": "Iracema", "price": 2500}' did-not-run
# Settled: the next call like it runs.
```

With `ran` and the book instead, the next call like it gets that book. The tests
kill the first process, settle the call in a second one, and repeat it in a
third. [Reconciliation](src/Reconciliation.php) is the whole of it.

## Why it holds

- **One connection.** The ORM and `PdoStore` get the same `PDO`, so the key, the
  book and the result are in one transaction. `PdoStore` refuses a claim outside
  a transaction, and gives no key back inside one.
- **Time ends the result, not the key.** After its time to live a result can be
  erased. The key stays and says that the operation ran.
- **The tenant comes from the credential.** The deployment gives each API key its
  tenant, in [config/clients.php](config/clients.php). The ORM filters every read
  by it and refuses a row of another.
- **Each call starts clean.** A server over stdio lives longer than a call. The
  ORM refuses a session that changes tenant halfway, so
  [TenantSession](src/TenantSession.php) resets it at the start of each one.
- **The digest is of the book, not of the bytes.** It is taken over the canonical
  JSON of RFC 8785, so two doors that write the same book differently agree.
- **A failure has a family and a code.** The exceptions extend the families of
  kariricode/exception, with named constructors and codes of the block 7200–7299,
  which it keeps for examples. The door turns the family into a status.

## What is not here yet

- **The MCP door.** `kariricode/mcp` has no runtime. A test calls the use case
  without HTTP, with the key of a call that HTTP made, and gets the same book. The
  door comes with slice M1 of that package, and with a supervisor that limits the
  time, the memory, the writing and the child processes of the server.
- **A release.** `PdoStore` is on `main` of `kariricode/idempotency` and in no
  release. The lab pins its commit until 1.1.0.
- **A level.** The lab declares no ARFA and no ASVS level.

The column of the title has the 255 characters that `BookInput` accepts. The one
of 05-data has 200, and this lab does not change it.

## Work on the lab

With [DevKit](https://github.com/KaririCode-PHP/devkit) 1.12.1, `kcode init`
installs the tools of `devkit.lock`, and `composer check` runs the gates that CI
runs: style, PHPStan at its maximum, Psalm at level 1, complexity, the scan of
loops, the tests, mutation and the documents. `composer security` audits the
dependencies and looks for secrets.
