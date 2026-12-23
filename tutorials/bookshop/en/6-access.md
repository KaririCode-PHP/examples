# Decide who may change the catalog

Anyone can read the books and place an order, but only the staff may change the catalog. You give the staff keys, write who may do what in one class, and read each decision in the log.

## Add the two packages

One package answers *who is calling*, and the other *may they do this*:

```bash
kcli add authenticator
kcli add authorization
```

```text output
…
✓ kariricode/authorization: installed; it declares no recipe
```

## Make the keys a condition to start

A setting names its variable, and one without a default has to be set. Create `config/settings/books.php`:

```php file=config/settings/books.php
<?php

declare(strict_types=1);

// No default: the application does not start until both keys are set.
return [
    'books' => [
        'editor_key' => '${BOOKS_EDITOR_KEY}',
        'admin_key' => '${BOOKS_ADMIN_KEY}',
    ],
];
```

See what happens before you set them:

```bash exit=255
php bin/console list
```

```text output
…Undefined environment variable: "BOOKS_EDITOR_KEY".…
…
```

A shop that starts without its keys would refuse the whole staff, and you would learn it from them. This one tells you at once. Set the two in `.env.example`, which documents them, and copy it to `.env`, which Git ignores:

```diff file=.env.example
 DATABASE_PASSWORD=
+BOOKS_EDITOR_KEY=editor-demo-key
+BOOKS_ADMIN_KEY=admin-demo-key
```

```bash
cp .env.example .env
```

The tests have keys of their own, and a file for what they log, in `phpunit.xml.dist`:

```diff file=phpunit.xml.dist
     </testsuites>
+    <php>
+        <env name="BOOKS_EDITOR_KEY" value="editor-key"/>
+        <env name="BOOKS_ADMIN_KEY" value="admin-key"/>
+        <ini name="error_log" value="var/tests.log"/>
+    </php>
     <source>
```

## Write the policy

Who may do what fits in one class. Create `src/Auth/BookPolicy.php`:

```php file=src/Auth/BookPolicy.php
<?php

declare(strict_types=1);

namespace App\Auth;

use KaririCode\Authorization\Core\Policy\AbstractPolicy;
use KaririCode\Authorization\ValueObject\AuthorizationContext;
use KaririCode\Authorization\ValueObject\AuthorizationResult;

/** An editor adds and updates books; only an admin removes them. */
final class BookPolicy extends AbstractPolicy
{
    #[\Override]
    public function policyName(): string
    {
        return 'books';
    }

    #[\Override]
    public function appliesTo(AuthorizationContext $context): bool
    {
        return $context->resource?->type === 'book';
    }

    #[\Override]
    protected function evaluateAction(AuthorizationContext $context): AuthorizationResult
    {
        $role = match ($context->action) {
            'books.add', 'books.update' => 'editor',
            'books.remove' => 'admin',
            default => null,
        };

        return $role !== null && $context->identity->hasRole($role)
            ? $this->granted("The {$role} role allows it.", $context)
            : $this->denied('No role of the caller allows it.', $context);
    }
}
```

An action that is not in the list is denied. If somebody guards a new route tomorrow and forgets to say who may use it, the route stays closed.

## Join the two

A provider, `src/Auth/AuthServiceProvider.php`, builds both services. The first turns the key of the request into an identity with roles, and the second asks your policy:

```php file=src/Auth/AuthServiceProvider.php
<?php

declare(strict_types=1);

namespace App\Auth;

use KaririCode\Authenticator\AuthenticationPipeline;
use KaririCode\Authenticator\Core\Extractor\HttpCredentialExtractor;
use KaririCode\Authenticator\Core\Identity\ClaimsIdentityProvider;
use KaririCode\Authenticator\Core\Validator\ApiKeyValidator;
use KaririCode\Authenticator\Integration\HttpAuthenticationMiddleware;
use KaririCode\Authorization\Core\LayeredAuthorizer;
use KaririCode\Authorization\Core\PolicyRegistry;
use KaririCode\Authorization\Integration\Http\AuthorizationMiddleware;
use KaririCode\Authorization\Integration\LoggingBridge;
use KaririCode\Authorization\ValueObject\AuthorizationContext;
use KaririCode\Authorization\ValueObject\ResourceIdentifier;
use KaririCode\Contract\DI\BindableContainer;
use KaririCode\Contract\DI\ServiceProvider;
use KaririCode\Contract\Security\Identity;
use KaririCode\Http\Core\Factory\HttpFactory;
use Psr\Http\Message\ServerRequestInterface;

/** Who is calling, by the key in X-API-Key, and whether BookPolicy lets them do what the route does. */
final readonly class AuthServiceProvider implements ServiceProvider
{
    /** @param array<string, array{key: string, roles: list<string>}> $clients */
    public function __construct(
        private array $clients,
    ) {}

    #[\Override]
    public function register(BindableContainer $container): void
    {
        $container->instance(HttpAuthenticationMiddleware::class, new HttpAuthenticationMiddleware(
            authenticator: new AuthenticationPipeline(
                extractor: new HttpCredentialExtractor(),
                validator: ApiKeyValidator::fromPlaintext($this->clients),
                identityProvider: new ClaimsIdentityProvider(),
            ),
            responseFactory: new HttpFactory(),
            optional: true,
            realm: 'books',
        ));
        $container->instance(AuthorizationMiddleware::class, new AuthorizationMiddleware(
            authorizer: new LayeredAuthorizer(
                policies: new PolicyRegistry()->withTypePolicy('book', new BookPolicy()),
                audit: new LoggingBridge(info: self::log(...), warning: self::log(...)),
            ),
            context: self::context(...),
        ));
    }

    #[\Override]
    public function boot(): void {}

    /** The name of the route is the action: books.add, books.update or books.remove. */
    private static function context(ServerRequestInterface $request, Identity $identity): AuthorizationContext
    {
        ['_route' => $route, 'id' => $id] = $request->getAttributes() + ['_route' => null, 'id' => null];

        return new AuthorizationContext(
            identity: $identity,
            action: \is_string($route) ? $route : 'unknown',
            resource: ResourceIdentifier::of('book', \is_scalar($id) ? (string) $id : ''),
        );
    }

    /** @param array<string, mixed> $context */
    private static function log(string $message, array $context): void
    {
        error_log($message . ' ' . json_encode($context, JSON_THROW_ON_ERROR));
    }
}
```

`optional: true` lets a request without a key go on as an anonymous caller, because reading is open to all.

The file that starts it, `config/packages/auth.php`, takes the keys from the settings and says what each one is for:

```php file=config/packages/auth.php
<?php

declare(strict_types=1);

use App\Auth\AuthServiceProvider;
use KaririCode\Authenticator\Integration\HttpAuthenticationMiddleware;
use KaririCode\Configurator\Configuration;
use KaririCode\Contract\Environment\EnvironmentResolver;

return static fn (EnvironmentResolver $environment, Configuration $settings): array => [
    'providers' => [
        new AuthServiceProvider([
            'editor' => ['key' => $settings->getString('books.editor_key'), 'roles' => ['editor']],
            'admin' => ['key' => $settings->getString('books.admin_key'), 'roles' => ['editor', 'admin']],
        ]),
    ],
    'middleware' => [HttpAuthenticationMiddleware::class],
];
```

## Guard the routes that write

Name the guard in the three routes that write, in `config/routes.php`:

```diff file=config/routes.php
+use KaririCode\Authorization\Integration\Http\AuthorizationMiddleware;
 use KaririCode\Http\Core\Message\Response;
@@
-    ->post('/books', [BookResource::class, 'add'], 'books.add')
+    ->post('/books', [BookResource::class, 'add'], 'books.add', [AuthorizationMiddleware::class])
@@
-    ->patch('/books/{id:int}', [BookResource::class, 'update'], 'books.update')
-    ->delete('/books/{id:int}', [BookResource::class, 'remove'], 'books.remove');
+    ->patch('/books/{id:int}', [BookResource::class, 'update'], 'books.update', [AuthorizationMiddleware::class])
+    ->delete('/books/{id:int}', [BookResource::class, 'remove'], 'books.remove', [AuthorizationMiddleware::class]);
```

The guard belongs to the route, so it decides by what will run and not by how somebody wrote the address. The router reads `//books` as `/books`, and a guard that compared addresses would miss it.

## Try the doors

```bash server
kcli serve
```

Without a key, the catalog is still open to readers and closed to changes:

```bash
curl -i http://127.0.0.1:8000/books \
  -H 'Content-Type: application/json' \
  -d '{"title": "vidas secas", "price": 4500}'
```

```http output
HTTP/1.1 401 Unauthorized
Content-Type: application/problem+json
WWW-Authenticate: Bearer

{
  "type": "about:blank",
  "title": "Unauthorized",
  "status": 401,
  "detail": "The request is not authenticated.",
  "code": "AZ_7371"
}
```

An editor adds the book:

```bash
curl -i http://127.0.0.1:8000/books \
  -H 'Content-Type: application/json' \
  -H 'X-API-Key: editor-demo-key' \
  -d '{"title": "vidas secas", "price": 4500}'
```

```http output
HTTP/1.1 201 Created
Location: /books/2

{"title":"Vidas Secas","price":4500,"_links":{"self":{"href":"/books/2"}}}
```

But does not remove it:

```bash
curl -i -X DELETE http://127.0.0.1:8000/books/2 -H 'X-API-Key: editor-demo-key'
```

```http output
HTTP/1.1 403 Forbidden
Content-Type: application/problem+json

{
  "type": "about:blank",
  "title": "Forbidden",
  "status": 403,
  "detail": "The caller may not perform this operation.",
  "code": "AZ_7370"
}
```

An admin does:

```bash
curl -i -X DELETE http://127.0.0.1:8000/books/2 -H 'X-API-Key: admin-demo-key'
```

```http output
HTTP/1.1 204 No Content
```

Look at the terminal of the server. Each decision left a line, with who asked, for what, and why the answer was yes or no. The refusal of the editor says, among other fields:

```json log
{
  "event.type": "authz.decision",
  "actor.id": "editor",
  "authz.action": "books.remove",
  "authz.resource_id": "2",
  "authz.decision": "Denied",
  "authz.reason": "No role of the caller allows it."
}
```

## Test the refusals

A refusal only counts if nothing changed. The other tests act as the admin from now on, so change the helper, `tests/Support/Shop.php`:

```diff file=tests/Support/Shop.php
-        $headers += ['Content-Type' => $method === 'PATCH' ? 'application/merge-patch+json' : 'application/json'];
+        $headers += ['Content-Type' => $method === 'PATCH' ? 'application/merge-patch+json' : 'application/json', 'X-API-Key' => 'admin-key'];
```

The new test, `tests/Auth/GuardedWritesTest.php`, tries each door and looks at the catalog before and after:

```php file=tests/Auth/GuardedWritesTest.php
<?php

declare(strict_types=1);

namespace App\Tests\Auth;

use App\Tests\Support\Shop;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class GuardedWritesTest extends TestCase
{
    #[Test]
    #[TestWith(['POST', '/books', '', 401])]
    #[TestWith(['POST', '/books', 'guess', 401])]
    #[TestWith(['PATCH', '/books/1', '', 401])]
    #[TestWith(['DELETE', '/books/1', '', 401])]
    #[TestWith(['DELETE', '//books/1', '', 401])]
    #[TestWith(['DELETE', '/books/1', 'editor-key', 403])]
    public function aRefusedWriteChangesNothing(string $method, string $path, string $key, int $status): void
    {
        $shop = new Shop();
        $shop->send('POST', '/books', ['title' => 'Vidas Secas', 'price' => 4500]);
        $before = (string) $shop->send('GET', '/books')->getBody();

        $refused = $shop->send($method, $path, ['title' => 'Refused', 'price' => 1], ['X-API-Key' => $key]);

        self::assertSame($status, $refused->getStatusCode());
        self::assertSame($before, (string) $shop->send('GET', '/books')->getBody());
    }

    #[Test]
    public function anEditorAddsAndUpdates(): void
    {
        $shop = new Shop();
        $editor = ['X-API-Key' => 'editor-key'];

        self::assertSame(201, $shop->send('POST', '/books', ['title' => 'Vidas Secas', 'price' => 4500], $editor)->getStatusCode());
        self::assertSame(200, $shop->send('PATCH', '/books/1', ['price' => 3900], $editor)->getStatusCode());
    }
}
```

```bash
composer test
```

```text output
…
OK (31 tests, 89 assertions)
```

## What you have

A catalog that anyone reads and only the staff changes, with the rule in one class and a record of each decision. The last chapter prepares the shop for production.

[04-auth](../../../04-auth) is this guard by itself. The [stock reservation](../../../labs/ecosystem-integration/README.md#a-stock-reservation) goes further: each client belongs to a company, and sees only the stock of its own.
