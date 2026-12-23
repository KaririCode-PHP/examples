# Keep the books in a database

You move the catalog from a JSON file to a table. The requests of the last chapter answer the same afterwards, down to the ETag, because only the store changes.

## Add the ORM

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

There is no server to install. Until `DATABASE_URL` names another database, the application uses SQLite, in `var/app.sqlite`.

## Create the table

```bash
kcli make:migration "Create the books table"
```

The command prints the file it created in `database/migrations/`, with a place for each direction. Fill in both:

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

Ask what would run, and then run it:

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

## Describe a row

The ORM needs to know which class is a row of the table. Create `src/Resource/Book/BookRecord.php`:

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

It is a plain class. The database gives the `id` on the first write, and nothing else can set it.

## Change what is inside the store

`BookResource` calls five methods of `BookStore`. Keep the five and write them on the ORM session, in `src/Resource/Book/BookStore.php`:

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

`#[Singleton]` makes the class a service. The container finds it in `src/` and gives its constructor the session, so there is nothing to register. `flush()` writes what changed: in `replace()`, one `UPDATE` of the book that was read.

## Let the container build the resource

`src/Resource/Book/BookResource.php` built its own store. Now it receives one:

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

The application has three flows by now, so `#[Inject]` says which one. Its provider joins the others in `config/container.php`:

```diff file=config/container.php
 use App\Flow\Subscribe\SubscribeFlowProvider;
+use App\Resource\Book\BookFlowProvider;
@@
-    $providers = [new SubscribeFlowProvider(), new PlaceOrderFlowProvider()];
+    $providers = [new SubscribeFlowProvider(), new PlaceOrderFlowProvider(), new BookFlowProvider()];
```

## Repeat the requests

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

It is the answer of chapter 3, with the same ETag. A client of this API cannot tell that the books moved.

## Test the whole application

The tests that came with the resource used the JSON file. Write a helper, `tests/Support/Shop.php`, that starts the application as it runs, over an empty database of its own:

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

With it, a test reads like the use of the shop. Replace `tests/Resource/BookResourceTest.php`:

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

## What you have

A catalog in a database, behind the same API, and tests that go through the whole application. The order does not know the catalog yet: that is the next chapter.

Two edits that arrive in the same instant can both pass the check of the ETag. The [price race lab](../../../labs/catalog-price-race) forces that moment, and shows the `UPDATE` that lets only one of them through. [05-data](../../../05-data) is the catalog by itself on the ORM.
