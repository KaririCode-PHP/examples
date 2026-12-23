# Write your first rule

The shop sells books, and ten copies or more take 10% off. You write that rule in one method, and the command line writes what goes around it.

## Generate the flow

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

Some names already say what a field is, so `email` and `quantity` came with their rules in `PlaceOrderInput.php`:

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

## Connect it

The last three lines of the output are for you. `kcli` writes new files and leaves the ones you own alone, so you say where the flow goes.

First, the service that builds it, in `config/container.php`:

```diff file=config/container.php
+use App\Flow\PlaceOrder\PlaceOrderFlowProvider;
 use App\Flow\Subscribe\SubscribeFlowProvider;
@@
-    $providers = [new SubscribeFlowProvider()];
+    $providers = [new SubscribeFlowProvider(), new PlaceOrderFlowProvider()];
```

Then the route, in `config/routes.php`:

```diff file=config/routes.php
+use App\Flow\PlaceOrder\PlaceOrderHttp;
 use App\Flow\Subscribe\SubscribeHttp;
@@
-    ->post('/subscriptions', SubscribeHttp::class);
+    ->post('/subscriptions', SubscribeHttp::class)
+    ->post('/orders', PlaceOrderHttp::class);
```

And the command, in `config/commands.php`:

```diff file=config/commands.php
+use App\Flow\PlaceOrder\PlaceOrderConsole;
 use App\Flow\Subscribe\SubscribeConsole;
@@
     SubscribeConsole::class,
+    PlaceOrderConsole::class,
```

## Write the rule

An order answers with what it costs. That is a new class, `src/Flow/PlaceOrder/PlacedOrder.php`:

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

The rule goes in `handle()`, which returned the input until now. Replace `src/Flow/PlaceOrder/PlaceOrderFlow.php` with this:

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

Prices are whole numbers, in cents, so no total ends in a fraction of a cent. The price is fixed for now: chapter 5 takes it from the catalog.

Look at what is not there. The method reads no request, checks no field and writes no JSON.

## Place an order

If you closed the server, start it again.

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

Twelve copies at 45.00 are 540.00, and 486.00 with the discount. The console gives the same answer:

```bash
php bin/console orders:place ' Maria@Example.com' 1 12
```

```json output
{"email":"maria@example.com","book":1,"quantity":12,"total":48600}
```

## Refuse what makes no sense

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

Your method did not run: a flow stops at the check. The console refuses the same input with the same two messages, and ends with exit code 65, so a script can tell a refused order from a crash.

```bash exit=65
php bin/console orders:place maria 1 0
```

## Change the test on purpose

```bash exit=1
composer test
```

```text output
…
1) App\Tests\Flow\PlaceOrderFlowTest::acceptsAValidPayload
Failed asserting that an instance of class App\Flow\PlaceOrder\PlacedOrder is an instance of class App\Flow\PlaceOrder\PlaceOrderInput.
…
```

The test that came with the flow expects the input back, and you changed that. Say in its place what the shop charges, in `tests/Flow/PlaceOrderFlowTest.php`:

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

The test found something that the shop may want to know: nine copies cost as much as ten.

## What you have

A rule in one method, called by HTTP and by the console, and a test that states its prices. The next chapter gives the shop a catalog.

[02-place-order](../../../02-place-order) takes the same idea one step further: its flow has a catalog, and refuses a product that is not in it.
