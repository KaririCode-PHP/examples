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
# PASS books=5 keys=6 policy=04-auth
```

The verifier uses a temporary file of SQLite. With `BOOKS_DSN`, `BOOKS_DB_USER`
and `BOOKS_DB_PASSWORD` it runs on an empty PostgreSQL database.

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
| Eight processes send one call at the same moment? | One book, and eight equal answers |
| Ten years later, when the result is gone? | 409: it already ran, and does not run again |
| A key that was committed without a result? | 409: nobody knows what happened. Nothing runs until the application settles it |

The two killed processes are real ones: [tests/request.php](tests/request.php)
sends itself SIGKILL, so no `finally` and no shutdown function runs.

**Predict first:** in `AddBook`, move the authorization into the branch of
`Outcome::Acquired`. The book is still added only by editors. Which line of the
verifier fails? The one about the editor who lost the right: a stored result is
data too, and it would leave without anybody being asked.

## Why it holds

- **One connection.** The ORM and `PdoStore` get the same `PDO`, so the key, the
  book and the result are in one transaction. `PdoStore` refuses a claim outside
  a transaction.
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

## What is not here yet

- **The MCP door.** `kariricode/mcp` has no runtime. The verifier calls the use
  case without HTTP, with the key of a call that HTTP made, and gets the same
  book. The door comes with slice M1 of that package, and with a supervisor that
  limits the time, the memory, the writing and the child processes of the server.
- **Releases.** `PdoStore` is not in a release of `kariricode/idempotency`. The
  lab pins it by commit until 1.1.0.

The column of the title has the 255 characters that `BookInput` accepts. The one
of 05-data has 200, and this lab does not change it.
