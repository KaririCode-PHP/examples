## The customer needs a receipt, not just an acknowledgment

The provider has already confirmed a simulated R$25.00 payment. The order is pending and there are five units in stock. You need to record the order, reserve its two units, and return a receipt only when it agrees with durable state.

## Send the receipt before or after the commit?

A reply sent before the write commits could tell the customer that an order exists when the database has no receipt. That is a design risk, not an early-response implementation measured in this experiment. The tested design sends the receipt after the commit. Compare its normal run with a process interrupted just before the commit.

| Run | What the client sees | What survives |
| --- | --- | --- |
| Normal confirmation | HTTP 201 with receipt | Paid order, stock 3, one receipt and one outbox row |
| Process stops before commit | No HTTP bytes | Pending order, stock 5, no receipt or outbox row |
| Retry after that stop | HTTP 201, first acceptance | The order is recorded once |

[Inspect the PHP application operation](https://github.com/KaririCode-PHP/examples/blob/{{examples-revision}}/field-guide/labs/checkout-recovery/src/Checkout.php) and the [observed results](https://github.com/KaririCode-PHP/examples/blob/{{examples-revision}}/field-guide/labs/checkout-recovery/results/journal-journey-002/jornada.jsonl). KaririCode routes and composes the request; SQLite provides the transaction used by the example.

## Run it and change one condition

Use the [local setup](checkout-recovery.md), then run `composer test:journey` from the checkout recovery directory. Compare the `normal` and `before_commit` rows. The experiment uses simulated payment and no message delivery to a broker.

If the process instead stops **after** saving, will the new attempt create the order again? Predict the result, then [continue to the lost response](checkout-recovery.md).
