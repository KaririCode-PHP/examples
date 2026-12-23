# Decida quem pode mudar o catálogo

Qualquer pessoa pode ler os livros e fazer um pedido, mas só a equipe pode mudar o catálogo. Você dá chaves à equipe, escreve em uma classe quem pode fazer o quê e lê cada decisão no log.

## Inclua os dois pacotes

Um pacote responde *quem está chamando*, e o outro responde *se essa pessoa pode fazer isso*:

```bash
kcli add authenticator
kcli add authorization
```

```text output
…
✓ kariricode/authorization: installed; it declares no recipe
```

## Faça das chaves uma condição para iniciar

Uma configuração diz o nome da variável que usa, e a que não tem valor padrão precisa ser definida. Crie `config/settings/books.php`:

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

Veja o que acontece antes de você definir as duas:

```bash exit=255
php bin/console list
```

```text output
…Undefined environment variable: "BOOKS_EDITOR_KEY".…
…
```

Uma loja que iniciasse sem as chaves recusaria a equipe inteira, e seria a equipe quem avisaria você. Esta avisa na hora. Defina as duas em `.env.example`, que serve de documentação, e copie o arquivo para `.env`, que o Git ignora:

```diff file=.env.example
 DATABASE_PASSWORD=
+BOOKS_EDITOR_KEY=editor-demo-key
+BOOKS_ADMIN_KEY=admin-demo-key
```

```bash
cp .env.example .env
```

Os testes têm chaves próprias, e um arquivo para o que eles registram, em `phpunit.xml.dist`:

```diff file=phpunit.xml.dist
     </testsuites>
+    <php>
+        <env name="BOOKS_EDITOR_KEY" value="editor-key"/>
+        <env name="BOOKS_ADMIN_KEY" value="admin-key"/>
+        <ini name="error_log" value="var/tests.log"/>
+    </php>
     <source>
```

## Escreva a política

Quem pode fazer o quê cabe em uma classe. Crie `src/Auth/BookPolicy.php`:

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

Uma ação que não está na lista é negada. Se amanhã alguém proteger uma rota nova e esquecer de dizer quem pode usá-la, a rota continua fechada.

## Junte as duas partes

Um provedor, `src/Auth/AuthServiceProvider.php`, monta os dois serviços. O primeiro transforma a chave da requisição em uma identidade com papéis, e o segundo consulta a sua política:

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

`optional: true` deixa uma requisição sem chave seguir como anônima, porque a leitura é aberta a todos.

O arquivo que inicia o provedor, `config/packages/auth.php`, pega as chaves nas configurações e diz para que serve cada uma:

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

## Proteja as rotas que escrevem

Diga o nome da proteção nas três rotas que escrevem, em `config/routes.php`:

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

A proteção pertence à rota, então ela decide pelo que vai ser executado, e não pelo jeito como alguém escreveu o endereço. O roteador lê `//books` como `/books`, e uma proteção que comparasse endereços não perceberia.

## Experimente as portas

```bash server
kcli serve
```

Sem uma chave, o catálogo continua aberto a quem lê e fechado a quem muda:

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

Um editor cadastra o livro:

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

Mas não consegue removê-lo:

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

Um administrador consegue:

```bash
curl -i -X DELETE http://127.0.0.1:8000/books/2 -H 'X-API-Key: admin-demo-key'
```

```http output
HTTP/1.1 204 No Content
```

Olhe o terminal do servidor. Cada decisão deixou uma linha, com quem pediu, o que pediu e por que a resposta foi sim ou não. A recusa do editor diz, entre outros campos:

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

## Teste as recusas

Uma recusa só vale se nada mudou. Daqui em diante os outros testes agem como administrador, então mude o auxiliar, `tests/Support/Shop.php`:

```diff file=tests/Support/Shop.php
-        $headers += ['Content-Type' => $method === 'PATCH' ? 'application/merge-patch+json' : 'application/json'];
+        $headers += ['Content-Type' => $method === 'PATCH' ? 'application/merge-patch+json' : 'application/json', 'X-API-Key' => 'admin-key'];
```

O teste novo, `tests/Auth/GuardedWritesTest.php`, tenta cada porta e olha o catálogo antes e depois:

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

## O que você tem

Um catálogo que qualquer pessoa lê e só a equipe muda, com a regra em uma classe e um registro de cada decisão. O último capítulo prepara a loja para a produção.

[04-auth](../../../04-auth) é só esta proteção. A [reserva de estoque](../../../labs/ecosystem-integration/README.md#a-stock-reservation) vai além: cada cliente pertence a uma empresa e vê apenas o estoque dela.
