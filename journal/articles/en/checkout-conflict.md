## The identifier matches. Does the request?

The order is paid and the original receipt is worth R$25.00. Now the same payment ID comes with an amount of R$25.01. Reusing the identifier alone does not tell you whether the new message expresses the same intent.

## Compare identity and intent separately

One design would replay any request with the same payment ID. That would hide the changed amount; this policy is not an alternative measured in the lab. The tested policy checks both identity and intent before replaying.

| Input | Observed response | What remains |
| --- | --- | --- |
| Same payment, same amount, new delivery ID | HTTP 200 with original receipt | Stock 3, one receipt, one outbox row |
| Same payment, different amount or currency | HTTP 422, conflicting confirmation | Exact same durable state |
| Original payment for another order, or second payment for the paid order | HTTP 422, conflicting confirmation | Exact same durable state |

See the [PHP decision](https://github.com/KaririCode-PHP/examples/blob/{{examples-revision}}/field-guide/labs/checkout-recovery/src/Checkout.php), the [HTTP mapping](https://github.com/KaririCode-PHP/examples/blob/{{examples-revision}}/field-guide/labs/checkout-recovery/src/ConfirmationEndpoint.php) and the [15 observed cases](https://github.com/KaririCode-PHP/examples/blob/{{examples-revision}}/field-guide/labs/checkout-recovery/results/journal-journey-002/jornada.jsonl). The example scopes the business identity to a merchant, provider, payment and operation. It distinguishes this from the transport delivery ID.

## Why 422 and not 409

Resending the same content will never succeed, because the original confirmation is final. The IETF draft for the `Idempotency-Key` header uses 422 for a key reused with different content and keeps 409 for a request still in progress, which a client may retry later. Here the payment identity plays the role of that key. The client gets one rule: 2xx means done, 409 or 503 with `Retry-After` means try again later, and 422 means do not resend this content.

## Run it and change the question

Follow the [local setup](checkout-recovery.md) and run `composer test:journey`. Compare `different_intent` with the recovered receipt in `lost_response`. This lab does not authenticate a real provider or choose a reconciliation policy for a genuine new payment.

If the payment provider issues a genuine correction, should it be a retry or a new, traceable operation? Decide which business authorization and audit record you would require before changing the original amount.
