# 03-rest-api

A REST resource on [kariricode/rest-api](https://github.com/KaririCode-PHP/rest-api):
`/books` lists and adds, `/books/{id}` shows, updates and removes. Each body
goes through a flow, so an invalid field answers 422; GET answers HAL,
JSON:API or JSON with an ETag; PATCH with a stale `If-Match` answers 412.
The OpenAPI document of every route is [public/openapi.json](public/openapi.json).

## Run

```bash
composer install
kcli serve
```

In another terminal:

```bash
curl -si -X POST http://127.0.0.1:8000/books \
  -H 'Content-Type: application/json' -d '{"title": " Dom Casmurro ", "price": 3990}'
# 201, Location: /books/1, ETag: "QOZYPP7u..."
# {"title":"Dom Casmurro","price":3990,"_links":{"self":{"href":"/books/1"}}}

curl -si http://127.0.0.1:8000/books/1 -H 'If-None-Match: "QOZYPP7u..."'
# 304 Not Modified

curl -si -X PATCH http://127.0.0.1:8000/books/1 -H 'If-Match: "QOZYPP7u..."' \
  -H 'Content-Type: application/merge-patch+json' -d '{"price": 4500}'
# 200 with a new ETag; the same request again answers 412, REST_4520

curl -s -X POST http://127.0.0.1:8000/books \
  -H 'Content-Type: application/json' -d '{"title": "Iracema", "price": "free"}'
# 422 {"errors":[{"detail":"The price must be a whole number.","pointer":"#/price","code":"type"}], ...}

curl -gs 'http://127.0.0.1:8000/books?page[size]=1' -H 'Accept: application/vnd.api+json'
# JSON:API: the page of books with its self, first and last links

kcli openapi:export --output=public/openapi.json
# Regenerates the OpenAPI contract from the application routes.
```

The books are kept in `var/data/books.json`; `BookStore` says how to move
them to [kariricode/orm](https://github.com/KaririCode-PHP/orm).

## How it was built

```bash
kcli new 03-rest-api
cd 03-rest-api
kcli add rest-api
kcli add openapi
kcli make:resource Book --fields=title:string,price:int
```

Then these changes by hand, listed in [EDITED](EDITED):

| File | Change |
|---|---|
| `config/routes.php` | the five lines that `kcli make:resource` printed |
| `src/Console/OpenApiExportCommand.php` | the title and version of the API |
| `public/openapi.json` | written by `kcli openapi:export` |

CI runs [regenerate.sh](regenerate.sh) in an empty directory and checks
that every file kcli writes, except those in `EDITED`, matches this one. It
also calls `kcli openapi:export` and compares its output with the committed
contract. This command comes from the OpenAPI recipe; without it, the CLI
has no project export command to delegate to.

## Test

```bash
composer test
```
