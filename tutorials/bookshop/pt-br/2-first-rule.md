# Escreva sua primeira regra

A loja vende livros, e dez exemplares ou mais têm 10% de desconto. Você escreve essa regra em um método, e a linha de comando escreve o que fica em volta dele.

## Gere o fluxo

```bash
kcli make:flow PlaceOrder \
  --fields=email:string,book:int,quantity:int \
  --http=POST:/orders \
  --console=orders:place
```

```text output
  CREATED  …/src/Flow/PlaceOrder/PlaceOrderInput.php (40 lines)
  CREATED  …/src/Flow/PlaceOrder/PlaceOrderFlow.php (15 lines)
  CREATED  …/src/Flow/PlaceOrder/PlaceOrderFlowProvider.php (116 lines)
  CREATED  …/src/Flow/PlaceOrder/PlaceOrderHttp.php (65 lines)
  CREATED  …/src/Flow/PlaceOrder/PlaceOrderConsole.php (63 lines)
  CREATED  …/tests/Flow/PlaceOrderFlowTest.php (61 lines)

✓ Flow: App\Flow\PlaceOrder
Add new \App\Flow\PlaceOrder\PlaceOrderFlowProvider() to $providers in config/container.php for the application's providers.
Add to config/routes.php: ->post('/orders', \App\Flow\PlaceOrder\PlaceOrderHttp::class)
Add to config/commands.php: \App\Flow\PlaceOrder\PlaceOrderConsole::class
```

Alguns nomes já dizem o que o campo é, por isso `email` e `quantity` vieram com suas regras em `PlaceOrderInput.php`:

```php look=src/Flow/PlaceOrder/PlaceOrderInput.php
public function __construct(
    #[Validate('required', 'email')]
    #[Sanitize('trim', 'lower_case')]
    public string $email,
    public int $book,
    #[Validate('required', 'positive')]
    public int $quantity,
) {}
```

## Ligue o fluxo

As três últimas linhas da saída são para você. O `kcli` escreve arquivos novos e não mexe nos que são seus, então é você quem diz onde o fluxo entra.

Primeiro, o serviço que o monta, em `config/container.php`:

```diff file=config/container.php
+use App\Flow\PlaceOrder\PlaceOrderFlowProvider;
 use App\Flow\Subscribe\SubscribeFlowProvider;
@@
-    $providers = [new SubscribeFlowProvider()];
+    $providers = [new SubscribeFlowProvider(), new PlaceOrderFlowProvider()];
```

Depois a rota, em `config/routes.php`:

```diff file=config/routes.php
+use App\Flow\PlaceOrder\PlaceOrderHttp;
 use App\Flow\Subscribe\SubscribeHttp;
@@
-    ->post('/subscriptions', SubscribeHttp::class);
+    ->post('/subscriptions', SubscribeHttp::class)
+    ->post('/orders', PlaceOrderHttp::class);
```

E o comando, em `config/commands.php`:

```diff file=config/commands.php
+use App\Flow\PlaceOrder\PlaceOrderConsole;
 use App\Flow\Subscribe\SubscribeConsole;
@@
     SubscribeConsole::class,
+    PlaceOrderConsole::class,
```

## Escreva a regra

A resposta de um pedido diz quanto ele custa. É uma classe nova, `src/Flow/PlaceOrder/PlacedOrder.php`:

```php file=src/Flow/PlaceOrder/PlacedOrder.php
<?php

declare(strict_types=1);

namespace App\Flow\PlaceOrder;

/** An order and what it cost, in cents. */
final readonly class PlacedOrder
{
    public function __construct(
        public string $email,
        public int $book,
        public int $quantity,
        public int $total,
    ) {}
}
```

A regra fica em `handle()`, que até agora devolvia a entrada. Troque o conteúdo de `src/Flow/PlaceOrder/PlaceOrderFlow.php` por este:

```php file=src/Flow/PlaceOrder/PlaceOrderFlow.php replace
<?php

declare(strict_types=1);

namespace App\Flow\PlaceOrder;

/** Prices an order: ten copies or more take 10% off. */
final readonly class PlaceOrderFlow
{
    private const int PRICE = 4500;

    public static function handle(PlaceOrderInput $input): PlacedOrder
    {
        $total = self::PRICE * $input->quantity;

        return new PlacedOrder(
            email: $input->email,
            book: $input->book,
            quantity: $input->quantity,
            total: $input->quantity >= 10 ? intdiv($total * 90, 100) : $total,
        );
    }
}
```

Os preços são números inteiros, em centavos, então nenhum total termina em fração de centavo. Por enquanto o preço é fixo: no capítulo 5 ele vem do catálogo.

Veja o que não está ali. O método não lê requisição, não confere campo e não escreve JSON.

## Faça um pedido

Se você fechou o servidor, inicie de novo.

```bash server
kcli serve
```

```bash
curl -i http://127.0.0.1:8000/orders \
  -H 'Content-Type: application/json' \
  -d '{"email": " Maria@Example.com", "book": 1, "quantity": 12}'
```

```http output
HTTP/1.1 200 OK
Content-Type: application/json; charset=utf-8

{"email":"maria@example.com","book":1,"quantity":12,"total":48600}
```

Doze exemplares a 45,00 dão 540,00, e 486,00 com o desconto. O console dá a mesma resposta:

```bash
php bin/console orders:place ' Maria@Example.com' 1 12
```

```json output
{"email":"maria@example.com","book":1,"quantity":12,"total":48600}
```

## Recuse o que não faz sentido

```bash
curl -i http://127.0.0.1:8000/orders \
  -H 'Content-Type: application/json' \
  -d '{"email": "maria", "book": 1, "quantity": 0}'
```

```http output
HTTP/1.1 422 Unprocessable Content
Content-Type: application/problem+json

{
  "type": "about:blank",
  "title": "Unprocessable Content",
  "status": 422,
  "detail": "The request content is invalid.",
  "errors": [
    {"detail": "The email must be a valid email address.", "pointer": "#/email", "code": "string.email"},
    {"detail": "The quantity must be a positive number.", "pointer": "#/quantity", "code": "numeric.positive"}
  ]
}
```

O seu método não chegou a rodar: o fluxo para na conferência. O console recusa a mesma entrada com as mesmas duas mensagens e termina com o código de saída 65, para que um script saiba distinguir um pedido recusado de uma falha.

```bash exit=65
php bin/console orders:place maria 1 0
```

## Mude o teste de propósito

```bash exit=1
composer test
```

```text output
…
1) App\Tests\Flow\PlaceOrderFlowTest::acceptsAValidPayload
Failed asserting that an instance of class App\Flow\PlaceOrder\PlacedOrder is an instance of class App\Flow\PlaceOrder\PlaceOrderInput.
…
```

O teste que veio com o fluxo espera a entrada de volta, e você mudou isso. Diga no lugar dele quanto a loja cobra, em `tests/Flow/PlaceOrderFlowTest.php`:

```diff file=tests/Flow/PlaceOrderFlowTest.php
-use App\Flow\PlaceOrder\PlaceOrderInput;
+use App\Flow\PlaceOrder\PlacedOrder;
@@
 use PHPUnit\Framework\Attributes\Test;
+use PHPUnit\Framework\Attributes\TestWith;
@@
     #[Test]
-    public function acceptsAValidPayload(): void
+    #[TestWith([1, 4500])]
+    #[TestWith([9, 40500])]
+    #[TestWith([10, 40500])]
+    public function tenCopiesOrMoreTakeTenPercentOff(int $quantity, int $total): void
     {
-        $result = PlaceOrderFlowProvider::standalone()->run(['email' => 'ana@example.com', 'book' => 1, 'quantity' => 1]);
+        $result = PlaceOrderFlowProvider::standalone()->run(['email' => 'ana@example.com', 'book' => 1, 'quantity' => $quantity]);
 
-        self::assertFalse($result->isRejected());
-        self::assertInstanceOf(PlaceOrderInput::class, $result->run?->state->data);
+        self::assertEquals(new PlacedOrder(email: 'ana@example.com', book: 1, quantity: $quantity, total: $total), $result->run?->state->data);
     }
```

```bash
composer test
```

```text output
…
OK (19 tests, 57 assertions)
```

O teste mostrou algo que a loja talvez queira saber: nove exemplares custam o mesmo que dez.

## O que você tem

Uma regra em um método, chamada por HTTP e pelo console, e um teste que diz os preços. O próximo capítulo dá um catálogo à loja.

[02-place-order](../../../02-place-order) leva a mesma ideia um passo adiante: o fluxo tem um catálogo e recusa um produto que não está nele.
