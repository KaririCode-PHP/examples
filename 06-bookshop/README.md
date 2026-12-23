# 06-bookshop

A small shop: a catalog that other systems read and change, orders priced from it, and keys for
the staff. It is the application that [Build a bookshop](../tutorials/bookshop/en/README.md)
writes from an empty folder, chapter by chapter, and the tutorial is also
[in Portuguese](../tutorials/bookshop/pt-br/README.md).

## Run

Run these commands from `06-bookshop/`.

```bash
composer install
cp .env.example .env    # two demo keys; the application does not start without them
kcli migrate            # creates var/app.sqlite with the books and the orders
kcli serve
```

In another terminal:

```bash
curl -s http://127.0.0.1:8000/books \
  -H 'Content-Type: application/json' -H 'X-API-Key: editor-demo-key' \
  -d '{"title": "vidas secas", "price": 4500}'
# 201 {"title":"Vidas Secas","price":4500,"_links":{"self":{"href":"/books/1"}}}

curl -s http://127.0.0.1:8000/orders \
  -H 'Content-Type: application/json' \
  -d '{"email": "maria@example.com", "book": 1, "quantity": 12}'
# 200 {"id":1,"email":"maria@example.com","book":1,"quantity":12,"total":48600}

php bin/console orders:place maria@example.com 1 1
# {"id":2,"email":"maria@example.com","book":1,"quantity":1,"total":4500}
```

| Request | Answer | Refused |
|---|---|---|
| `GET /books`, `GET /books/1` | 200, or 304 with `If-None-Match` | 404 |
| `POST /books` | 201 | 401 without a key, 422 |
| `PATCH /books/1` | 200 | 401, 404, 412 when the book changed after it was read, 422 |
| `DELETE /books/1` | 204 with the key of an admin | 401, 403 with the key of an editor, 404, 412 |
| `POST /orders` | 200 | 404 when the book is not in the catalog, 422 |

## Where to look

| File | What it decides | Chapter |
|---|---|---|
| `src/Flow/PlaceOrder/PlaceOrderFlow.php` | What an order costs | [2](../tutorials/bookshop/en/2-first-rule.md), [5](../tutorials/bookshop/en/5-orders.md) |
| `src/Resource/Book/BookStore.php` | Where the books are | [4](../tutorials/bookshop/en/4-database.md) |
| `src/Auth/BookPolicy.php` | Who may change the catalog | [6](../tutorials/bookshop/en/6-access.md) |
| `config/routes.php` | The routes, and which ones are guarded | [6](../tutorials/bookshop/en/6-access.md) |

The other examples show one of these ideas each. [03-rest-api](../03-rest-api) publishes the resource with its
OpenAPI document, [04-auth](../04-auth) guards it, and [05-data](../05-data) puts it on the ORM.

## Test

```bash
composer test
```

[CI](../.github/workflows/tutorials.yml) follows the tutorial from an empty folder with PHP 8.4 and 8.5, compares the
result with this directory, and tests this directory from its `composer.lock`.
