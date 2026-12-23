# Build a bookshop

You start from an empty folder and end with a shop that sells books: a catalog that other systems read and change, orders with a discount, keys for the staff, and a release ready for a server. You write the two rules of the shop, and the command line writes the code around them.

## What you build

| Call | Answer |
|---|---|
| `POST /orders`, or `php bin/console orders:place` | The order and what it cost. Ten copies or more take 10% off |
| `GET /books` | The catalog, a page at a time |
| `POST /books` with the key of an editor | The new book, its address and its version |
| `PATCH /books/1` with the version you read | The new price, or 412 when somebody changed the book before you |
| `DELETE /books/1` with the key of an admin | 204. Without a key it is 401, and with the wrong role 403 |

## What you need

PHP 8.4 or newer with `mbstring`, `dom` and `pdo_sqlite`, Composer 2, curl and a POSIX shell. The database is SQLite, so there is no server to install.

## Chapters

1. [Create the application](1-create.md)
2. [Write your first rule](2-first-rule.md)
3. [Publish a REST resource](3-rest-resource.md)
4. [Keep the books in a database](4-database.md)
5. [Connect the order to the catalog](5-orders.md)
6. [Decide who may change the catalog](6-access.md)
7. [Take it to production](7-production.md)

Each chapter ends with the tests passing, so you can stop after any of them and go on another day.

## Why the outputs are right

CI follows these chapters from an empty folder. It runs each command, writes each file, and compares what it sees with what the text shows. When something differs, the build fails. The finished application is in [06-bookshop](../../../06-bookshop).
