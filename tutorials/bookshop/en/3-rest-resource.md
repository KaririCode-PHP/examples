# Publish a REST resource

The shop needs a catalog that other systems can read and change. One command writes the five operations, and you see what they do when two people edit the same price.

## Generate the resource

`kcli add` installs a package with Composer and applies its recipe, which here is one file in `config/packages/`. `kcli remove rest-api` would take both back out.

```bash
kcli add rest-api
```

```text output
…
  wrote  config/packages/rest-api.php
✓ kariricode/rest-api: installed and its recipe applied
```

Now the books, each with a title and a price in cents:

```bash
kcli make:resource Book --fields=title:string,price:int
```

```text output
  CREATED  …/src/Resource/Book/BookInput.php (39 lines)
  CREATED  …/src/Resource/Book/BookFlow.php (15 lines)
  CREATED  …/src/Resource/Book/BookFlowProvider.php (104 lines)
  CREATED  …/src/Resource/Book/BookStore.php (114 lines)
  CREATED  …/src/Resource/Book/BookNotFoundException.php (18 lines)
  CREATED  …/src/Resource/Book/BookResource.php (182 lines)
  CREATED  …/tests/Resource/BookFlowTest.php (32 lines)
  CREATED  …/tests/Resource/BookResourceTest.php (85 lines)

✓ Resource: App\Resource\Book

Add these lines to config/routes.php:
    ->get('/books', [BookResource::class, 'list'], 'books.list')
    ->post('/books', [BookResource::class, 'add'], 'books.add')
    ->get('/books/{id:int}', [BookResource::class, 'show'], 'books.show')
    ->patch('/books/{id:int}', [BookResource::class, 'update'], 'books.update')
    ->delete('/books/{id:int}', [BookResource::class, 'remove'], 'books.remove')
```

`BookResource` has the five operations, `BookStore` keeps the books in a JSON file for now, and each body goes through a flow, as the orders do.

## Add the routes

The five lines of the output go to `config/routes.php`:

```diff file=config/routes.php
 use App\Flow\Subscribe\SubscribeHttp;
+use App\Resource\Book\BookResource;
@@
-    ->post('/orders', PlaceOrderHttp::class);
+    ->post('/orders', PlaceOrderHttp::class)
+    ->get('/books', [BookResource::class, 'list'], 'books.list')
+    ->post('/books', [BookResource::class, 'add'], 'books.add')
+    ->get('/books/{id:int}', [BookResource::class, 'show'], 'books.show')
+    ->patch('/books/{id:int}', [BookResource::class, 'update'], 'books.update')
+    ->delete('/books/{id:int}', [BookResource::class, 'remove'], 'books.remove');
```

## Add a book

```bash server
kcli serve
```

```bash
curl -i http://127.0.0.1:8000/books \
  -H 'Content-Type: application/json' \
  -d '{"title": "  grande sertão: veredas ", "price": 6990}'
```

```http output
HTTP/1.1 201 Created
Content-Type: application/hal+json
ETag: "8b2HcRMfJWgHtIXdoUkqImmPHHh_KER3UPriwrUg_Uk"
Location: /books/1

{"title":"Grande Sertão: Veredas","price":6990,"_links":{"self":{"href":"/books/1"}}}
```

`Location` says where the new book is. `ETag` names this version of it, and is computed from the content: you get the same one.

## Read it only when it changed

A client that kept the answer sends the version back and asks whether it is still good:

```bash
curl -i http://127.0.0.1:8000/books/1 \
  -H 'If-None-Match: "8b2HcRMfJWgHtIXdoUkqImmPHHh_KER3UPriwrUg_Uk"'
```

```http output
HTTP/1.1 304 Not Modified
ETag: "8b2HcRMfJWgHtIXdoUkqImmPHHh_KER3UPriwrUg_Uk"
```

No body travels. The client uses the copy it has.

## Change the price without erasing another change

You read the book, somebody else changes the price, and then you save yours. Without a check, their change disappears and nobody is told. Say which version you edited:

```bash
curl -i -X PATCH http://127.0.0.1:8000/books/1 \
  -H 'Content-Type: application/merge-patch+json' \
  -H 'If-Match: "8b2HcRMfJWgHtIXdoUkqImmPHHh_KER3UPriwrUg_Uk"' \
  -d '{"price": 5990}'
```

```http output
HTTP/1.1 200 OK
ETag: "mWKeLoybubAZJ12waNnSYeCGTvkX_q_LQEG483xmsww"

{"title":"Grande Sertão: Veredas","price":5990,"_links":{"self":{"href":"/books/1"}}}
```

The price changed, and so did the version. Now be the second person, who still has the old one:

```bash
curl -i -X PATCH http://127.0.0.1:8000/books/1 \
  -H 'Content-Type: application/merge-patch+json' \
  -H 'If-Match: "8b2HcRMfJWgHtIXdoUkqImmPHHh_KER3UPriwrUg_Uk"' \
  -d '{"price": 4990}'
```

```http output
HTTP/1.1 412 Precondition Failed
Content-Type: application/problem+json

{
  "type": "about:blank",
  "title": "Precondition Failed",
  "status": 412,
  "detail": "The resource changed after it was read; read it again and retry.",
  "code": "REST_4520"
}
```

Nothing was written. The book still costs 59.90, and the second person knows that they have to look again.

## Ask for another format

The answers so far were [HAL](https://datatracker.ietf.org/doc/html/draft-kelly-json-hal). A client that prefers [JSON:API](https://jsonapi.org) asks for it:

```bash
curl http://127.0.0.1:8000/books/1 -H 'Accept: application/vnd.api+json'
```

```json output
{
  "jsonapi": {"version": "1.1"},
  "data": {
    "type": "books",
    "id": "1",
    "attributes": {"title": "Grande Sertão: Veredas", "price": 5990},
    "links": {"self": "/books/1"}
  }
}
```

You wrote neither format. This is what the five operations answer:

| Request | Done | Refused |
|---|---|---|
| `GET /books` | 200, a page with its links | |
| `POST /books` | 201 and `Location` | 422, each invalid field |
| `GET /books/1` | 200, or 304 with `If-None-Match` | 404 |
| `PATCH /books/1` | 200 | 404, 412, 422 |
| `DELETE /books/1` | 204 | 404, 412 |

## Run the tests

The resource came with its own:

```bash
composer test
```

```text output
…
OK (24 tests, 72 assertions)
```

## What you have

A catalog with pages, two formats, caching and protection against lost edits. The books are in a JSON file, which can lose a change when two processes write at the same time. The next chapter moves them to a database.

[03-rest-api](../../../03-rest-api) has this resource and publishes its contract as an OpenAPI document.
