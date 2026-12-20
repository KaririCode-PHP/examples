## The identifier matches. Does the request?

The order is paid and the original receipt is worth BRL 25.00. Now the same payment ID comes with an amount of BRL 25.01. Reusing the identifier alone does not tell you whether the new message expresses the same intent.

## Replay by identifier, or compare the intent?

One design would replay any request with the same payment ID. It looks safe, because the client always gets a receipt back. It would also hide the changed amount; this policy is not an alternative measured in the lab. The tested policy checks both identity and intent before replaying. Predict what the message with BRL 25.01 should change in the database.

## Send the same payment with another intent

| Input | Observed response | What remains |
| --- | --- | --- |
| Same payment, same amount, new delivery ID | HTTP 200 with original receipt | Stock 3, one receipt, one outbox row |
| Same payment, different amount or currency | HTTP 422, conflicting confirmation | Exact same durable state |
| Original payment for another order, or second payment for the paid order | HTTP 422, conflicting confirmation | Exact same durable state |

Follow the [local setup](checkout-recovery.md) and run `composer test:journey`. Compare `different_intent` with the recovered receipt in `lost_response`, then inspect the [15 observed cases](https://github.com/KaririCode-PHP/examples/blob/{{examples-revision}}/field-guide/labs/checkout-recovery/results/journal-journey-002/jornada.jsonl). The example scopes the business identity to a merchant, provider, payment and operation. It distinguishes this from the transport delivery ID.

## Where intent is compared

The [application operation](https://github.com/KaririCode-PHP/examples/blob/{{examples-revision}}/field-guide/labs/checkout-recovery/src/Checkout.php) finds the receipt by business identity and replays it only when order, amount and currency match:

```php
if ($issued !== null) {
    return $this->matches($issued, $confirmation)
        ? new Decision(Outcome::Replayed, $issued)
        : new Decision(Outcome::Conflict);
}
```

The [HTTP mapping](https://github.com/KaririCode-PHP/examples/blob/{{examples-revision}}/field-guide/labs/checkout-recovery/src/ConfirmationEndpoint.php) translates that decision into a status. The rule stays in the application; HTTP only names the outcome:

```php
Outcome::Replayed => [200, $decision->receipt ?? []],
Outcome::Conflict => [422, ['error' => 'conflicting_confirmation']],
```

## Why 422 and not 409

Resending the same content will never succeed, because the original confirmation is final. The [IETF draft for the `Idempotency-Key` header](https://www.ietf.org/archive/id/draft-ietf-httpapi-idempotency-key-header-08.html) uses 422 for a key reused with different content and keeps 409 for a request still in progress, which a client may retry later. Here the payment identity plays the role of that key. The draft is not an RFC yet, and this lab sends the identity in the body, not in that header: the choice aligns the vocabulary; it does not claim conformance. The client gets one rule: 2xx means done, 409 or 503 with `Retry-After` means try again later, and 422 means do not resend this content.

## Decide what a repeated identifier means

The observed cases match the table: the same intent with a new delivery ID returned the original receipt, and a different intent returned a conflict without changing stock, receipts or outbox rows. If the same payment identity can arrive more than once, compare the intent before replaying, and reject a different intent without writing. This lab does not authenticate a real provider or choose a reconciliation policy for a genuine new payment.

If the payment provider issues a genuine correction, should it be a retry or a new, traceable operation? Decide which business authorization and audit record you would require before changing the original amount.
