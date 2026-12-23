# 04-auth

The books API of [03-rest-api](../03-rest-api), with its writes guarded by
[kariricode/authenticator](https://github.com/KaririCode-PHP/authenticator)
and [kariricode/authorization](https://github.com/KaririCode-PHP/authorization):
anyone reads, an editor key adds and updates, only an admin key removes.

## Run

```bash
composer install
cp .env.example .env   # BOOKS_EDITOR_KEY and BOOKS_ADMIN_KEY, demo values
kcli serve
```

In another terminal:

```bash
curl -s http://127.0.0.1:8000/books
# 200: the reads need no key

curl -si -X POST http://127.0.0.1:8000/books \
  -H 'Content-Type: application/json' -d '{"title": "Iracema", "price": 2500}'
# 401 {"title":"Unauthorized","detail":"The request is not authenticated.","code":"AZ_7371", ...}

curl -si -X POST http://127.0.0.1:8000/books -H 'X-API-Key: editor-demo-key' \
  -H 'Content-Type: application/json' -d '{"title": "Iracema", "price": 2500}'
# 201, Location: /books/1

curl -si -X DELETE http://127.0.0.1:8000/books/1 -H 'X-API-Key: editor-demo-key'
# 403 {"title":"Forbidden","detail":"The caller may not perform this operation.","code":"AZ_7370", ...}

curl -si -X DELETE http://127.0.0.1:8000/books/1 -H 'X-API-Key: admin-demo-key'
# 204
```

A wrong key answers 401 with `WWW-Authenticate: Bearer realm="books",
error="invalid_token"`.

## How it works

`config/packages/auth.php` reads the two keys from `.env` and adds
`HttpAuthenticationMiddleware` to the HTTP pipeline. In its optional mode it
turns `X-API-Key` into an identity with roles, and lets a request without a
key through as anonymous.

The three routes that write name `AuthorizationMiddleware` in
`config/routes.php`, and it asks `BookPolicy` whether the caller may do what
the route does. A denial becomes problem details: 401 for an anonymous
caller, 403 for a known one.

It runs after the router on purpose. The router reads `//books` as `/books`,
so a middleware that looked for `/books` in the path before it would let
`POST //books` through without a key.

## How it was built

```bash
kcli new 04-auth
cd 04-auth
kcli add rest-api
kcli add authenticator
kcli add authorization
kcli make:resource Book --fields=title:string,price:int
```

Then these changes by hand, listed in [EDITED](EDITED):

| File | Change |
|---|---|
| `config/routes.php` | the five lines that `kcli make:resource` printed, with `AuthorizationMiddleware` in the three that write |
| `config/packages/auth.php` | new: the keys and the authentication middleware |
| `src/Auth/AuthServiceProvider.php` | new: builds the two middleware |
| `src/Auth/BookPolicy.php`, `tests/Auth/BookPolicyTest.php` | new: who may do what, and its test |
| `tests/Auth/GuardedWritesTest.php` | new: the refused writes over HTTP, each of which leaves the store as it was |
| `.env.example` | the two demo keys |

CI runs [regenerate.sh](regenerate.sh) and compares the files kcli writes,
then checks every status above over HTTP.

## Test

```bash
composer test
```
