# 05-data

The books API of [03-rest-api](../03-rest-api) on a database, with
[kariricode/orm](https://github.com/KaririCode-PHP/orm): a migration
creates the `books` table, `BookRecord` maps a row, and `BookStore`
reads and writes through the ORM session. The resource itself is the one
`kcli make:resource` writes; the container now builds it with that store.

## Run

Use KaririCode CLI 5.4.0 or newer. The checked-in lock installs ORM 8.1.2.
Run these commands from `05-data/`; leave the database options in
`.env.example` empty to use SQLite.

```bash
composer install
kcli migrate --dry-run  # preview pending migrations
kcli migrate   # creates var/app.sqlite and the books table
kcli serve
```

In another terminal, the requests of 03-rest-api answer the same, and the
books stay in the database:

```bash
curl -s -X POST http://127.0.0.1:8000/books \
  -H 'Content-Type: application/json' -d '{"title": "Dom Casmurro", "price": 3990}'
# 201 {"title":"Dom Casmurro","price":3990,"_links":{"self":{"href":"/books/1"}}}

kcli migrate:status     # nothing left to apply
```

Use `kcli migrate --dry-run` to preview a fresh schema without creating the
migration history table. `kcli migrate:status` may initialize that table.

On a disposable database, `kcli migrate:rollback` reverts the most recent
migration. Here it drops the books table and any books stored in it.

`DATABASE_URL`, `DATABASE_USER` and `DATABASE_PASSWORD` in `.env` choose
another database. The migration uses SQLite's `AUTOINCREMENT`; adjust its
SQL for MySQL or PostgreSQL.

## How it was built

```bash
kcli new 05-data
cd 05-data
kcli add rest-api
kcli add orm:^8.1.1
kcli make:resource Book --fields=title:string,price:int
kcli make:migration "Create the books table"
```

Then these changes by hand, listed in [EDITED](EDITED):

| File | Change |
|---|---|
| `config/routes.php` | the five lines that `kcli make:resource` printed |
| `database/migrations/Migration_20261219_092433_884207.php` | the CREATE TABLE and DROP TABLE |
| `src/Resource/Book/BookRecord.php` | new: the ORM entity of a row |
| `src/Resource/Book/BookStore.php` | the same five methods, on the ORM session instead of a JSON file |
| `src/Resource/Book/BookResource.php` | a public constructor in place of `create()`, so the container builds it |
| `tests/Resource/BookResourceTest.php` | each test migrates its own SQLite file |

A route that points to a class without `create()` takes it from the
container, which builds `BookStore` with the session that
`config/packages/orm.php` binds.

CI runs [regenerate.sh](regenerate.sh) and compares the files kcli writes,
then migrates and checks the requests of 03-rest-api over HTTP. It also uses
an older ETag to reject both an edit and a deletion, reads SQLite directly
to verify the newer row remains intact, then checks that an unconditional
delete still succeeds. This demonstrates version preconditions, not caller
authorization or simultaneous-writer isolation.

## Test

```bash
composer test
```

## Security

ASVS evidence is required before release. Run `composer security` with
the trusted inputs described in [SECURITY.md](SECURITY.md). The
generated scaffold does not declare a verified ASVS level.
