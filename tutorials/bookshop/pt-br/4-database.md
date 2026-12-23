# Guarde os livros em um banco de dados

Você leva o catálogo de um arquivo JSON para uma tabela. Depois disso, as requisições do capítulo anterior respondem a mesma coisa, até no ETag, porque só muda onde os livros ficam.

## Inclua o ORM

```bash
kcli add orm
```

```text output
…
  wrote  config/packages/orm.php
  created  database/migrations/
  documented  DATABASE_URL in .env.example
  documented  DATABASE_USER in .env.example
  documented  DATABASE_PASSWORD in .env.example
✓ kariricode/orm: installed and its recipe applied
```

Não há servidor para instalar. Enquanto `DATABASE_URL` não indicar outro banco, a aplicação usa SQLite, em `var/app.sqlite`.

## Crie a tabela

```bash
kcli make:migration "Create the books table"
```

O comando mostra o arquivo que criou em `database/migrations/`, com um lugar para a ida e outro para a volta. Preencha os dois:

```diff file=database/migrations/Migration_*.php
     public function up(DatabaseConnection $connection): void
     {
-        // $connection->execute('CREATE TABLE ...');
+        $connection->execute('CREATE TABLE books (
+            id INTEGER PRIMARY KEY AUTOINCREMENT,
+            title VARCHAR(255) NOT NULL,
+            price INTEGER NOT NULL
+        )');
 
     }
@@
     public function down(DatabaseConnection $connection): void
     {
-        // $connection->execute('DROP TABLE ...');
+        $connection->execute('DROP TABLE books');
 
     }
```

Pergunte o que seria executado, e depois execute:

```bash
kcli migrate --dry-run
```

```text output
  pending  …
```

```bash
kcli migrate
```

```text output
  applied  …
```

## Descreva uma linha

O ORM precisa saber que classe é uma linha da tabela. Crie `src/Resource/Book/BookRecord.php`:

```php file=src/Resource/Book/BookRecord.php
<?php

declare(strict_types=1);

namespace App\Resource\Book;

use KaririCode\ORM\Attribute as ORM;
use KaririCode\ORM\Contract\Entity;

/** A row of the books table. */
#[ORM\Entity(table: 'books')]
final class BookRecord implements Entity
{
    #[ORM\Id(strategy: 'identity')]
    public private(set) ?int $id = null;

    public function __construct(
        #[ORM\Column]
        public string $title,
        #[ORM\Column]
        public int $price,
    ) {}
}
```

É uma classe comum. O banco dá o `id` na primeira gravação, e nada mais pode alterá-lo.

## Troque o que há dentro de BookStore

`BookResource` chama cinco métodos de `BookStore`. Mantenha os cinco e escreva-os sobre a sessão do ORM, em `src/Resource/Book/BookStore.php`:

```php file=src/Resource/Book/BookStore.php replace
<?php

declare(strict_types=1);

namespace App\Resource\Book;

use KaririCode\DependencyInjection\Attribute\Singleton;
use KaririCode\ORM\Session;

/** The books, in the books table. */
#[Singleton]
final readonly class BookStore
{
    public function __construct(
        private Session $session,
    ) {}

    /** @return array<int, array{title: string, price: int}> every book by id, oldest first */
    public function all(): array
    {
        $books = [];
        foreach ($this->session->getRepository(BookRecord::class)->findAll() as $book) {
            $books[(int) $book->id] = ['title' => $book->title, 'price' => $book->price];
        }
        ksort($books);

        return $books;
    }

    /** @return array{title: string, price: int}|null */
    public function find(int $id): ?array
    {
        $book = $this->session->getRepository(BookRecord::class)->find($id);

        return $book === null ? null : ['title' => $book->title, 'price' => $book->price];
    }

    /** @param array{title: string, price: int} $fields */
    public function add(array $fields): int
    {
        $book = new BookRecord($fields['title'], $fields['price']);
        $this->session->persist($book);
        $this->session->flush();

        return (int) $book->id;
    }

    /** @param array{title: string, price: int} $fields */
    public function replace(int $id, array $fields): void
    {
        $book = $this->session->getRepository(BookRecord::class)->find($id);
        if ($book !== null) {
            ['title' => $book->title, 'price' => $book->price] = $fields;
            $this->session->flush();
        }
    }

    public function remove(int $id): void
    {
        $book = $this->session->getRepository(BookRecord::class)->find($id);
        if ($book !== null) {
            $this->session->remove($book);
            $this->session->flush();
        }
    }
}
```

`#[Singleton]` faz da classe um serviço. O container a encontra em `src/` e entrega a sessão ao construtor, então não há nada para registrar. O `flush()` grava o que mudou: em `replace()`, um `UPDATE` do livro que foi lido.

## Deixe o container montar o recurso

`src/Resource/Book/BookResource.php` criava o próprio `BookStore`. Agora ele recebe um:

```diff file=src/Resource/Book/BookResource.php
+use KaririCode\DependencyInjection\Attribute\Inject;
 use KaririCode\Exception\Failure;
@@
-    private function __construct(
+    public function __construct(
         private BookStore $store,
+        #[Inject(BookFlowProvider::FLOW)]
         private Flow $flow,
@@
-    public static function create(?BookStore $store = null): self
-    {
-        return new self(store: $store ?? BookStore::create(), flow: BookFlowProvider::standalone());
-    }
-
@@
-    /** @return array<string, mixed>|null the fields that the flow accepted, or null when it rejected them */
+    /** @return array{title: string, price: int}|null the fields that the flow accepted, or null when it rejected them */
```

A aplicação já tem três fluxos, por isso `#[Inject]` diz qual deles usar. O provedor desse fluxo se junta aos outros em `config/container.php`:

```diff file=config/container.php
 use App\Flow\Subscribe\SubscribeFlowProvider;
+use App\Resource\Book\BookFlowProvider;
@@
-    $providers = [new SubscribeFlowProvider(), new PlaceOrderFlowProvider()];
+    $providers = [new SubscribeFlowProvider(), new PlaceOrderFlowProvider(), new BookFlowProvider()];
```

## Repita as requisições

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

É a resposta do capítulo 3, com o mesmo ETag. Quem usa esta API não percebe que os livros mudaram de lugar.

## Teste a aplicação inteira

Os testes que vieram com o recurso usavam o arquivo JSON. Escreva um auxiliar, `tests/Support/Shop.php`, que inicia a aplicação do jeito que ela roda, sobre um banco vazio só dele:

```php file=tests/Support/Shop.php
<?php

declare(strict_types=1);

namespace App\Tests\Support;

use KaririCode\Console\Contract\Command;
use KaririCode\Console\Core\Input\ArrayInput;
use KaririCode\Console\Core\Output\BufferedOutput;
use KaririCode\Console\Provider\ConsoleServiceProvider;
use KaririCode\DependencyInjection\Core\Container;
use KaririCode\Http\Core\Message\ServerRequest;
use KaririCode\Http\Core\Message\Stream;
use KaririCode\Http\Core\Message\Uri;
use KaririCode\ORM\Core\Migration\MigrationDirectory;
use KaririCode\ORM\Core\Migration\MigrationExecutor;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Server\RequestHandlerInterface;

/** The application as it runs, over a database of its own. */
final readonly class Shop
{
    private string $database;

    private Container $services;

    private RequestHandlerInterface $http;

    public function __construct()
    {
        $this->database = (string) tempnam(sys_get_temp_dir(), 'bookshop');
        putenv('DATABASE_URL=sqlite:' . $this->database);

        /** @var array{container: Container} $application */
        $application = require \dirname(__DIR__, 2) . '/config/container.php';
        $this->services = $application['container'];
        $this->service(MigrationExecutor::class)->migrate($this->service(MigrationDirectory::class)->migrations());

        /** @var RequestHandlerInterface $http */
        $http = require \dirname(__DIR__, 2) . '/config/http.php';
        $this->http = $http;
    }

    public function __destruct()
    {
        putenv('DATABASE_URL');
        unlink($this->database);
    }

    /**
     * One request through the whole HTTP pipeline.
     *
     * @param array<string, mixed>  $fields
     * @param array<string, string> $headers
     */
    public function send(string $method, string $path, array $fields = [], array $headers = []): ResponseInterface
    {
        $headers += ['Content-Type' => $method === 'PATCH' ? 'application/merge-patch+json' : 'application/json'];

        return $this->http->handle(new ServerRequest($method, new Uri()->withPath($path), $headers, Stream::fromString(json_encode($fields, JSON_THROW_ON_ERROR))));
    }

    /**
     * One console command, and what it printed.
     *
     * @param array<string, string> $arguments
     */
    public function run(string $name, array $arguments): string
    {
        $console = ConsoleServiceProvider::buildApplication();
        /** @var list<class-string> $commands */
        $commands = require \dirname(__DIR__, 2) . '/config/commands.php';
        foreach ($commands as $command) {
            $console->add($this->service(Command::class, $command));
        }

        $output = new BufferedOutput();
        $console->run($name, new ArrayInput($arguments), $output);

        return trim($output->fetch());
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $type
     *
     * @return T
     */
    private function service(string $type, ?string $id = null): object
    {
        $service = $this->services->get($id ?? $type);
        \assert($service instanceof $type);

        return $service;
    }
}
```

Com ele, um teste descreve o uso da loja. Troque o conteúdo de `tests/Resource/BookResourceTest.php`:

```php file=tests/Resource/BookResourceTest.php replace
<?php

declare(strict_types=1);

namespace App\Tests\Resource;

use App\Tests\Support\Shop;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class BookResourceTest extends TestCase
{
    #[Test]
    public function addsShowsUpdatesListsAndRemovesABook(): void
    {
        $shop = new Shop();

        $added = $shop->send('POST', '/books', ['title' => ' vidas secas ', 'price' => 4500]);
        self::assertSame(201, $added->getStatusCode());
        self::assertSame('/books/1', $added->getHeaderLine('Location'));

        $updated = $shop->send('PATCH', '/books/1', ['price' => 3900], ['If-Match' => $added->getHeaderLine('ETag')]);
        self::assertSame(200, $updated->getStatusCode());
        self::assertStringContainsString('{"title":"Vidas Secas","price":3900', (string) $updated->getBody());

        self::assertSame((string) $updated->getBody(), (string) $shop->send('GET', '/books/1')->getBody());
        self::assertStringContainsString('"Vidas Secas"', (string) $shop->send('GET', '/books')->getBody());
        self::assertSame(204, $shop->send('DELETE', '/books/1')->getStatusCode());
        self::assertSame(404, $shop->send('GET', '/books/1')->getStatusCode());
    }

    #[Test]
    public function answersAnInvalidBookWith422(): void
    {
        $refused = new Shop()->send('POST', '/books', ['title' => '', 'price' => 0]);

        self::assertSame(422, $refused->getStatusCode());
        self::assertSame('application/problem+json', $refused->getHeaderLine('Content-Type'));
    }

    #[Test]
    public function refusesAChangeToAnOlderVersion(): void
    {
        $shop = new Shop();
        $first = $shop->send('POST', '/books', ['title' => 'Vidas Secas', 'price' => 4500])->getHeaderLine('ETag');
        $shop->send('PATCH', '/books/1', ['price' => 3900]);

        self::assertSame(412, $shop->send('PATCH', '/books/1', ['price' => 5200], ['If-Match' => $first])->getStatusCode());
        self::assertStringContainsString('"price":3900', (string) $shop->send('GET', '/books/1')->getBody());
    }
}
```

```bash
composer test
```

```text output
…
OK (24 tests, 73 assertions)
```

## O que você tem

Um catálogo em um banco de dados, atrás da mesma API, e testes que passam pela aplicação inteira. O pedido ainda não conhece o catálogo: é o assunto do próximo capítulo.

Duas edições que chegam no mesmo instante podem passar, as duas, pela verificação do ETag. O [laboratório da disputa de preço](../../../labs/catalog-price-race) força esse momento e mostra o `UPDATE` que deixa passar só uma delas. [05-data](../../../05-data) é só o catálogo, sobre o ORM.
