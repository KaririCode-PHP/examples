# Ligue o pedido ao catálogo

O pedido ainda cobra um preço fixo. Você entrega o catálogo e o banco à regra, e cada pedido fica guardado com o valor que teve naquele dia.

## Crie a tabela de pedidos

```bash
kcli make:migration "Create the orders table"
```

Preencha o arquivo novo em `database/migrations/`:

```diff file=database/migrations/Migration_*.php
     public function up(DatabaseConnection $connection): void
     {
-        // $connection->execute('CREATE TABLE ...');
+        $connection->execute('CREATE TABLE orders (
+            id INTEGER PRIMARY KEY AUTOINCREMENT,
+            email VARCHAR(255) NOT NULL,
+            book INTEGER NOT NULL,
+            quantity INTEGER NOT NULL,
+            total INTEGER NOT NULL
+        )');
 
     }
@@
     public function down(DatabaseConnection $connection): void
     {
-        // $connection->execute('DROP TABLE ...');
+        $connection->execute('DROP TABLE orders');
 
     }
```

```bash
kcli migrate
```

```text output
  applied  …
```

Só a migração nova foi executada. O banco se lembra da primeira.

## Transforme a resposta em uma linha

`PlacedOrder` já tem tudo de que a tabela precisa. Em `src/Flow/PlaceOrder/PlacedOrder.php`, diga onde vai cada valor e acrescente o `id`:

```php file=src/Flow/PlaceOrder/PlacedOrder.php replace
<?php

declare(strict_types=1);

namespace App\Flow\PlaceOrder;

use KaririCode\ORM\Attribute as ORM;
use KaririCode\ORM\Contract\Entity;

/** An order and what it cost, in cents: the answer to the client, and a row of the orders table. */
#[ORM\Entity(table: 'orders')]
final class PlacedOrder implements Entity
{
    #[ORM\Id(strategy: 'identity')]
    public private(set) ?int $id = null;

    public function __construct(
        #[ORM\Column]
        public readonly string $email,
        #[ORM\Column]
        public readonly int $book,
        #[ORM\Column]
        public readonly int $quantity,
        #[ORM\Column]
        public readonly int $total,
    ) {}
}
```

Um pedido feito não muda, por isso os campos são `readonly`.

## Dê à regra o que ela precisa

Em `src/Flow/PlaceOrder/PlaceOrderFlow.php`, a regra pede o catálogo e a sessão no construtor:

```php file=src/Flow/PlaceOrder/PlaceOrderFlow.php replace
<?php

declare(strict_types=1);

namespace App\Flow\PlaceOrder;

use App\Resource\Book\BookNotFoundException;
use App\Resource\Book\BookStore;
use KaririCode\DependencyInjection\Attribute\Singleton;
use KaririCode\ORM\Session;

/** Prices an order and keeps it: ten copies or more take 10% off. */
#[Singleton]
final readonly class PlaceOrderFlow
{
    public function __construct(
        private BookStore $books,
        private Session $session,
    ) {}

    public function handle(PlaceOrderInput $input): PlacedOrder
    {
        $book = $this->books->find($input->book) ?? throw BookNotFoundException::forId($input->book);
        $total = $book['price'] * $input->quantity;

        $order = new PlacedOrder(
            email: $input->email,
            book: $input->book,
            quantity: $input->quantity,
            total: $input->quantity >= 10 ? intdiv($total * 90, 100) : $total,
        );
        $this->session->persist($order);
        $this->session->flush();

        return $order;
    }
}
```

`handle()` deixa de ser estático, porque usa o que o construtor recebeu. O provedor do fluxo, `src/Flow/PlaceOrder/PlaceOrderFlowProvider.php`, pega o objeto no container:

```diff file=src/Flow/PlaceOrder/PlaceOrderFlowProvider.php
-use KaririCode\PropertyInspector\Core\ReflectionChangeApplier;
-use KaririCode\PropertyInspector\Core\ReflectionPropertyInspector;
 use KaririCode\Sanitizer\Core\AttributeSanitizer;
-use KaririCode\Sanitizer\Core\SanitizerEngine;
 use KaririCode\Validator\Core\AttributeValidator;
-use KaririCode\Validator\Core\ValidatorEngine;
@@
-        \assert($sanitizer instanceof AttributeSanitizer && $validator instanceof AttributeValidator);
+        $rule = $services->get(PlaceOrderFlow::class);
+        \assert($sanitizer instanceof AttributeSanitizer && $validator instanceof AttributeValidator && $rule instanceof PlaceOrderFlow);
 
-        return self::compose(sanitizer: $sanitizer, validator: $validator);
+        return self::compose(sanitizer: $sanitizer, validator: $validator, rule: $rule);
     }
 
-    /** Standalone composition for direct tests and the one-edge resource factory. */
-    public static function standalone(): Flow
-    {
-        $inspector = new ReflectionPropertyInspector();
-
-        return self::compose(
-            sanitizer: new AttributeSanitizer(engine: new SanitizerEngine(), inspector: $inspector, applier: new ReflectionChangeApplier()),
-            validator: new AttributeValidator(new ValidatorEngine(), $inspector),
-        );
-    }
-
-    private static function compose(AttributeSanitizer $sanitizer, AttributeValidator $validator): Flow
+    private static function compose(AttributeSanitizer $sanitizer, AttributeValidator $validator, PlaceOrderFlow $rule): Flow
@@
-            pipeline: new StatePipeline([Stage::data('handle', PlaceOrderFlow::handle(...))]),
+            pipeline: new StatePipeline([Stage::data('handle', $rule->handle(...))]),
```

`standalone()` sai junto com os imports que só ele usava. Ele montava o fluxo sem o container para os testes antigos, e esta regra precisa de um banco.

## Faça um pedido

```bash server
kcli serve
```

O catálogo tem um livro desde o capítulo anterior, a 69,90. Peça doze:

```bash
curl -i http://127.0.0.1:8000/orders \
  -H 'Content-Type: application/json' \
  -d '{"email": "maria@example.com", "book": 1, "quantity": 12}'
```

```http output
HTTP/1.1 200 OK
Content-Type: application/json; charset=utf-8

{"id":1,"email":"maria@example.com","book":1,"quantity":12,"total":75492}
```

Baixe o preço e peça de novo, desta vez no console:

```bash
curl -X PATCH http://127.0.0.1:8000/books/1 \
  -H 'Content-Type: application/merge-patch+json' \
  -d '{"price": 5990}'
```

```json output
{"title":"Grande Sertão: Veredas","price":5990,"_links":{"self":{"href":"/books/1"}}}
```

```bash
php bin/console orders:place maria@example.com 1 1
```

```json output
{"id":2,"email":"maria@example.com","book":1,"quantity":1,"total":5990}
```

O segundo pedido usou o preço novo. O primeiro guarda 754,92 na linha dele, não importa o que o catálogo diga daqui em diante.

## Peça um livro que não existe

```bash
curl -i http://127.0.0.1:8000/orders \
  -H 'Content-Type: application/json' \
  -d '{"email": "maria@example.com", "book": 99, "quantity": 1}'
```

```http output
HTTP/1.1 404 Not Found
Content-Type: application/problem+json

{"type":"about:blank","title":"Not Found","status":404,"detail":"No book has the id 99."}
```

A regra avisou que o livro não está lá, lançando uma exceção que significa *não encontrado*. A ponta HTTP transformou isso em 404. A regra continua sem saber nada de HTTP.

## Teste os preços de novo

Os pedidos também passam pelo auxiliar do capítulo anterior. Troque o conteúdo de `tests/Flow/PlaceOrderFlowTest.php`:

```php file=tests/Flow/PlaceOrderFlowTest.php replace
<?php

declare(strict_types=1);

namespace App\Tests\Flow;

use App\Tests\Support\Shop;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class PlaceOrderFlowTest extends TestCase
{
    #[Test]
    #[TestWith([1, 4500])]
    #[TestWith([9, 40500])]
    #[TestWith([10, 40500])]
    public function takesThePriceOfTheBook(int $quantity, int $total): void
    {
        $shop = new Shop();
        $shop->send('POST', '/books', ['title' => 'Vidas Secas', 'price' => 4500]);

        $order = $shop->send('POST', '/orders', ['email' => 'ana@example.com', 'book' => 1, 'quantity' => $quantity]);

        self::assertSame(200, $order->getStatusCode());
        self::assertSame(
            ['id' => 1, 'email' => 'ana@example.com', 'book' => 1, 'quantity' => $quantity, 'total' => $total],
            json_decode((string) $order->getBody(), true, flags: JSON_THROW_ON_ERROR),
        );
    }

    #[Test]
    public function theConsoleGivesTheAnswerOfHttp(): void
    {
        $shop = new Shop();
        $shop->send('POST', '/books', ['title' => 'Vidas Secas', 'price' => 4500]);

        self::assertSame(
            '{"id":1,"email":"ana@example.com","book":1,"quantity":2,"total":9000}',
            $shop->run('orders:place', ['email' => 'ana@example.com', 'book' => '1', 'quantity' => '2']),
        );
    }

    #[Test]
    public function refusesABookThatIsNotInTheCatalog(): void
    {
        self::assertSame(404, new Shop()->send('POST', '/orders', ['email' => 'ana@example.com', 'book' => 99, 'quantity' => 1])->getStatusCode());
    }

    #[Test]
    public function namesEveryInvalidField(): void
    {
        $refused = new Shop()->send('POST', '/orders', ['email' => 'ana', 'book' => 1, 'quantity' => 0]);

        self::assertSame(422, $refused->getStatusCode());
        self::assertStringContainsString('"pointer":"#/email"', (string) $refused->getBody());
        self::assertStringContainsString('"pointer":"#/quantity"', (string) $refused->getBody());
    }
}
```

```bash
composer test
```

```text output
…
OK (24 tests, 75 assertions)
```

## O que você tem

Uma loja que vende do próprio catálogo e guarda os pedidos. Qualquer pessoa ainda pode mudar o catálogo, e o próximo capítulo resolve quem pode.

Esta loja vende sem contar exemplares. [Dois pedidos pela última unidade](../../../journal/articles/pt-br/stock-last-unit.md) mostra o que muda quando o estoque entra na história.
