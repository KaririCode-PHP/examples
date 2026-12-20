## The customer needs a receipt, not just an acknowledgment

The provider has already confirmed a simulated BRL 25.00 payment. The order is pending and there are five units in stock. You need to record the order, deduct its two units from stock, and return a receipt only when it agrees with durable state.

## Send the receipt before or after the commit?

Replying first is tempting: the customer waits less. But a reply sent before the write commits could tell the customer that an order exists when the database has no receipt. That is a design risk, not an early-response implementation measured in this experiment. The tested design sends the receipt after the commit. Before you run it, predict what survives if the process stops just before the commit.

## Stop the process before the commit

| Run | What the client sees | What survives |
| --- | --- | --- |
| Normal confirmation | HTTP 201 with receipt | Paid order, stock 3, one receipt and one outbox row |
| Process stops before commit | No HTTP bytes | Pending order, stock 5, no receipt or outbox row |
| Retry after that stop | HTTP 201, first acceptance | The order is recorded once |

Use the [local setup](checkout-recovery.md), then run `composer test:journey` from the checkout recovery directory. Compare the `normal` and `before_commit` rows in the [observed results](https://github.com/KaririCode-PHP/examples/blob/{{examples-revision}}/field-guide/labs/checkout-recovery/results/journal-journey-002/jornada.jsonl). The experiment uses a simulated payment and no message delivery to a broker.

## Where the receipt waits for the commit

The [application operation](https://github.com/KaririCode-PHP/examples/blob/{{examples-revision}}/field-guide/labs/checkout-recovery/src/Checkout.php) decides inside the transaction and commits before it returns:

```php
try {
    $decision = $this->decide($confirmation);
    if ($decision->outcome === Outcome::Accepted) {
        $this->signal('before_commit');
    }
    $this->db->exec('COMMIT');
} catch (Throwable $error) {
    $this->db->exec('ROLLBACK');
    throw $error;
}
```

`signal('before_commit')` is where the test stops the process. If anything fails before `COMMIT`, the rollback keeps the order pending and the stock at five. The HTTP layer receives the decision only after this method returns. KaririCode routes the request and composes the handler; SQLite provides the transaction used by the example.

## Decide when to send the receipt

Both cases were observed as expected: the normal confirmation returned one receipt with one stock deduction, and the stop before the commit left no receipt or outbox row and kept the stock, so the retry became the first acceptance. If the receipt must match durable state, send it only after the commit. This lab did not implement or measure an early response, latency, or a real payment capture.

If the process instead stops **after** saving, will the new attempt create the order again? Predict the result, then [continue to the lost response](checkout-recovery.md).
