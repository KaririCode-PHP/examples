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
base=http://127.0.0.1:8000
headers="$(mktemp)"
curl -si -D "$headers" -X POST "$base/books" \
  -H 'Content-Type: application/json' -d '{"title": " Dom Casmurro ", "price": 3990}'
# 201 with Location and ETag; the title is trimmed.

book="$(tr -d '\r' <"$headers" | awk 'tolower($1) == "location:" {print $2}')"
curl -sS -D "$headers" -o /dev/null "$base$book"
etag="$(tr -d '\r' <"$headers" | awk 'tolower($1) == "etag:" {print $2}')"
rm "$headers"

curl -si "$base$book" -H "If-None-Match: $etag"
# 304 Not Modified

curl -si -X PATCH "$base$book" -H "If-Match: $etag" \
  -H 'Content-Type: application/merge-patch+json' -d '{"price": 4500}'
# 200 with a new ETag.

curl -si -X PATCH "$base$book" -H "If-Match: $etag" \
  -H 'Content-Type: application/merge-patch+json' -d '{"price": 4900}'
# 412 Precondition Failed: the old ETag no longer matches.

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

## Choose how to handle an older edit

The two PATCH calls above use the same ETag. The first changes the price and
the second returns 412 without changing it. Read the current price before
deciding whether to send another edit with the new ETag. Keep the same
`Accept` header on GET and PATCH: the ETag represents the negotiated response.

Without `If-Match`, this example accepts the edit unconditionally. Run the
[catalog edit probe](../labs/catalog-conditional-edit/) to compare the two
policies and check the saved price after each. The file-backed demo is not a
promise of atomic writes when requests overlap.

## How it was built

```bash
kcli new 03-rest-api
cd 03-rest-api
kcli add rest-api
kcli add 'openapi:^3.1.4'
kcli make:resource Book --fields=title:string,price:int
```

Then these changes by hand, listed in [EDITED](EDITED):

| File | Change |
|---|---|
| `config/routes.php` | the five lines that `kcli make:resource` printed |
| `src/Console/OpenApiExportCommand.php` | the title and version of the API |
| `src/Resource/Book/BookResource.php` | PATCH attributes for `If-Match` and its responses; the generated handler behavior is unchanged |
| `public/openapi.json` | written by `kcli openapi:export` |

The OpenAPI recipe requires at least 3.1.4; the checked-in lock selects the
released 3.1.4 artifacts, including the export contract tests.

CI runs [regenerate.sh](regenerate.sh) in an empty directory and checks
that every file kcli writes, except those in `EDITED`, matches this one. It
also calls `kcli openapi:export` and compares its output with the committed
contract. This command comes from the OpenAPI recipe; without it, the CLI
has no project export command to delegate to.

## Test

```bash
composer test
```

## Security

ASVS evidence is required before release. Run `composer security` with
the trusted inputs described in [SECURITY.md](SECURITY.md). The
generated scaffold does not declare a verified ASVS level.
