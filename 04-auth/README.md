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

In another terminal, from the application directory, read the local demo keys
from `.env` rather than copying credential values into commands:

```bash
editor_header="X-API-Key: $(sed -n 's/^BOOKS_EDITOR_KEY=//p' .env)"
admin_header="X-API-Key: $(sed -n 's/^BOOKS_ADMIN_KEY=//p' .env)"

curl -s http://127.0.0.1:8000/books
# 200: the reads need no key

curl -si -X POST http://127.0.0.1:8000/books \
  -H 'Content-Type: application/json' -d '{"title": "Iracema", "price": 2500}'
# 401 {"title":"Unauthorized","detail":"The request is not authenticated.","code":"AZ_7371", ...}

curl -si -X POST http://127.0.0.1:8000/books -H "$editor_header" \
  -H 'Content-Type: application/json' -d '{"title": "Iracema", "price": 2500}'
# 201, Location: /books/1

curl -si -X DELETE http://127.0.0.1:8000/books/1 -H "$editor_header"
# 403 {"title":"Forbidden","detail":"The caller may not perform this operation.","code":"AZ_7370", ...}

curl -si -X DELETE http://127.0.0.1:8000/books/1 -H "$admin_header"
# 204
```

A wrong key answers 401 with `WWW-Authenticate: Bearer realm="books",
error="invalid_token"`.

## How it works

`config/packages/auth.php` reads the two keys from `.env` and adds tracing and the two security
middleware to the HTTP pipeline. `HttpAuthenticationMiddleware`, in its
optional mode, turns `X-API-Key` into an identity with roles and lets a
request without a key through as anonymous. `AuthorizationMiddleware` asks
`BookPolicy` about POST, PATCH and DELETE of `/books` and lets every other
request through. A denial becomes problem details: 401 for an anonymous
caller, 403 for a known one.

`POST /subscriptions` is a public input-validation demo. It returns normalized
email and name on success, or 422 Problem Details for invalid input. It does
not register a subscription, store personal data, or send email.

The Observability provider writes structured security events to the server
log. A presented key creates an authentication success or failure event;
the authorizer records the write decision using its existing logging bridge.
The two events carry the same trace and span IDs for a request that reaches
both. The configured API keys, request bodies and authentication diagnostics
are not audit fields. Public reads without a key are not login attempts;
an anonymous write is still recorded as a denial.

## How it was built

```bash
kcli new 04-auth
cd 04-auth
kcli add rest-api
kcli add authenticator
kcli add authorization
composer require "kariricode/observability:^6.1.0"
kcli make:resource Book --fields=title:string,price:int
```

Then these changes by hand, listed in [EDITED](EDITED):

| File | Change |
|---|---|
| `config/routes.php` | the five lines that `kcli make:resource` printed |
| `config/packages/auth.php` | new: the keys, Observability provider and middleware order |
| `src/Auth/AuthServiceProvider.php` | new: wires tracing, authentication and authorization |
| `src/Auth/AuditedAuthenticator.php` | new: audits the package decision without logging credential input |
| `src/Auth/BookPolicy.php`, `tests/Auth/BookPolicyTest.php` | new: who may do what, and its test |
| `.env.example` | the two demo keys |

CI runs [regenerate.sh](regenerate.sh) and compares the files kcli writes,
then checks every status above over HTTP.

## Test

```bash
composer test
```

## Security

ASVS evidence is required before release. Run `composer security` with
the trusted inputs described in [SECURITY.md](SECURITY.md). The
generated scaffold does not declare a verified ASVS level.
