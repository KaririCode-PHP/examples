## Before you hit Enter: the payment already happened

A provider confirms an order payment. Your application records it, but the process dies **before sending a response**. The same confirmation arrives again. This time, your application needs to return the original receipt without decrementing inventory again.

This lab applies an **already-issued, simulated confirmation**. It charges no money. The outbox row stays in SQLite; nothing is published to a broker.

## Three responses to the same retry

Choose a strategy in the diagram and advance to its last step. Before switching, explain what survived in the database and what the person on the other end received. All three choices start with the same recorded payment and lost response.

| Strategy | Who recovers the receipt? | Stock, receipts, and outbox rows |
| --- | --- | --- |
| A · Reject the repeat | Nobody in the tested flow. The client gets HTTP 409. | 3 units, 1 receipt, 1 row |
| B · Return the original | The client gets HTTP 200 and the same receipt from the POST. | 3 units, 1 receipt, 1 row |
| C · Look up through the CLI | The client gets HTTP 409. An operator recovers the receipt in the terminal. | 3 units, 1 receipt, 1 row |

[Inspect all 15 raw results](https://github.com/KaririCode-PHP/examples/blob/{{examples-revision}}/field-guide/labs/checkout-recovery/results/journal-journey-002/jornada.jsonl). Before you switch strategies, predict which one lets the client finish without help.

## Run it and get the same receipt back

You need Git, PHP 8.4+, PDO SQLite, Composer 2, and a Linux terminal for the tests that terminate worker processes. Check the extension with `php --ri pdo_sqlite`. The server is for local use only.

```sh
git clone https://github.com/KaririCode-PHP/examples.git kariricode-examples
cd kariricode-examples
git checkout --detach {{examples-revision}}
cd field-guide/labs/checkout-recovery
composer install --no-interaction --no-plugins --no-scripts
php demo.php init checkout.sqlite
php -S 127.0.0.1:8080 index.php
```

In a second terminal, from the same directory:

```sh
confirm() {
  curl -i -w '\n' http://127.0.0.1:8080/confirmations \
    -H 'Content-Type: application/json' \
    --data "{\"event_id\":\"$1\",\"payment_id\":\"payment-01\",\"order_id\":\"ORDER-01\",\"amount_cents\":$2,\"currency\":\"BRL\"}"
}
confirm delivery-01 2500
confirm delivery-02 2500
confirm delivery-03 2501
php demo.php receipt checkout.sqlite ORDER-01
```

The first delivery returns **201**. The second returns **200 with the same receipt**. The delivery ID changed, but the payment did not. The third returns **422** because it tries to apply the same operation with a different amount; resending it unchanged would never succeed. The operator can look up the original BRL 25.00 receipt. Stock drops from five to three just once. To start again, choose a new database file: the initialization command will not overwrite the old one.

## See what happens when the process dies

```sh
composer test
composer test:journey
php tests/busy.php kariri
```

The suite creates its own workers and disposable database. **In P02**, a barrier stops a worker after commit. The suite kills it and verifies that the connection received no HTTP bytes. A fresh process then handles the retry, returns 200, and sends back the original receipt. **In P06**, the worker dies before commit. The order and stock are unchanged, so the retry becomes the first valid confirmation. An additional test forces a real wait for the SQLite lock. It receives **503** with `Retry-After: 1`; once the lock is released, another HTTP request gets the original receipt.

## Where the rule lives

KaririCode boots the application, resolves the handler, and routes the HTTP request. [The use case](https://github.com/KaririCode-PHP/examples/blob/{{examples-revision}}/field-guide/labs/checkout-recovery/src/Checkout.php) makes its decision using a stable payment ID, not the delivery ID. Merchant, provider, and operation type come from the server fixture, and the amount is an integer in cents. The order, stock, receipt, and outbox commit in one transaction. HTTP acknowledges only after that commit.

The [PHP test adapter](https://github.com/KaririCode-PHP/examples/blob/{{examples-revision}}/field-guide/labs/checkout-recovery/tests/JourneyHttp.php) holds the only code that differs between the strategies. A and C turn the replayed 200 into 409 `already_confirmed`; B passes the original receipt through:

```php
return $status === 200 && $this->variant !== 'B'
    ? [409, ['error' => 'already_confirmed']]
    : [$status, $body];
```

Application code and the transaction are shared across all three alternatives.

Production still requires provider authentication, verification that the payment belongs to the merchant, outbox publication, and validation in the real environment. The operator lookup blocks writes on its SQLite connection; it is not file-level isolation or an operator access policy.

[Play the checkout animation](checkout.md) to visualize the lost response. The animation illustrates the idea; the tests provide the evidence for this case. [Read the protocol and raw results](https://github.com/KaririCode-PHP/examples/tree/{{examples-revision}}/field-guide/labs/checkout-recovery/results): KaririCode, Laravel, and Symfony all recovered the receipt with the same business logic.

## Decide who recovers the receipt

The three strategies ended with the same durable state: three units, one receipt and one outbox row. Only the client's path to the receipt changed. If the requirement is **for the client to recover the receipt without help**, choose B. C can serve as a fallback for an operator with local database access, not as a substitute for the POST. A and C use the same write and HTTP rejection; only the operator workflow differs. None of these results measures latency, and the local sequential trial **does not measure production capacity**.

**Change one condition:** the second delivery changes the amount but keeps the payment identity. Would you still replay the receipt? Predict it, then [check the conflict](checkout-conflict.md).
