A repeated purchase returns the original receipt without charging the buyer again. A different quantity under the same purchase key returns `conflict` and leaves the ledger unchanged.

Ana buys two books at BRL 12.50 each. If the commit succeeds but the response goes missing, the replay returns BRL 25 even if the books later cost BRL 20 each. The trusted buyer and purchase key identify the receipt.

## Start with a disposable database

Ana starts with BRL 50 and the store has five books. All three calls share one database.

<!-- verified-sample -->

## Check all three decisions

| Output | Meaning | Ledger effect |
| --- | --- | --- |
| `paid 2500` | The first attempt records a BRL 25 receipt. | Debit BRL 25 and reserve two books. |
| `replayed 2500` | Buyer, purchase key, normalized SKU and quantity match. | Return the receipt without another write. |
| `conflict -` | The third attempt changes the quantity under the same key. | Keep the receipt and leave the ledger unchanged. |

[Checkout](../src/Commerce/Checkout.php) returns `null` for invalid input or a purchase decision. A conflict is a decision, not invalid input. The demo reads the status and amount without reaching into pipeline state.

[Basket](../src/Commerce/Basket.php) accepts the purchase key, SKU and units. Input preparation turns `" book "` into `"BOOK"`. The buyer comes from trusted context, and the catalog supplies the price in cents. [Wallet](../src/Sqlite/Wallet.php) checks the receipt before changing stock.

The demo uses one catalog. The [suite](../tests/run.php) repeats the purchase at a changed unit price and verifies that the original 2,500 cents are returned.

## Break the debit

Open [Wallet](../src/Sqlite/Wallet.php). Stock must be available before the reservation succeeds. If the balance is too low, an exception crosses the transaction boundary and triggers rollback **before** it becomes `insufficient_funds`.

Replace Ana’s identifier with `leo`. Leo has BRL 1. No attempt should consume stock. The [tests](../tests/run.php) also force a receipt failure after the debit and inspect all three tables before retrying.

## What this example does not cover

Only successful purchases leave receipts. A declined purchase can succeed after a top-up. The wallet, stock and receipts share a SQLite transaction. An external payment provider needs its own payment identity and reconciliation for uncertain outcomes. A local rollback cannot reverse a remote charge.

[Next · A missing sensor reading](telemetry.md)

## Build the transport boundary from an empty directory

Try the same organization in a small application before opening the purchase lab. Use PHP 8.4+, Composer, and **kcli 5.4.0 or later**. The scaffold creates a subscription example, not a checkout, and needs no Examples clone.

```sh
kcli --version
kcli new purchase-flow --install
cd purchase-flow
composer test
kcli serve
```

In a second terminal, from `purchase-flow`, run:

```sh
curl -fsS http://127.0.0.1:8000/subscriptions \
  -H 'Content-Type: application/json' \
  --data '{"email":" Ana@Example.COM ","name":" Ana "}'
php bin/console subscribe ana@example.com Ana
```

The POST returns HTTP 200 and `{"email":"ana@example.com","name":"Ana"}`; the console command exits successfully. Replace the email in the POST with `not an email` and use `curl -i` instead of `curl -fsS`: predict the status, then verify that the input is rejected with HTTP 422 before the business stage runs.

Open `src/Flow/Subscribe/` and trace where each decision belongs:

| File | Responsibility |
| --- | --- |
| `SubscribeInput.php` | Describes the input and its sanitization and validation. |
| `SubscribeFlow.php` | Owns the business rule in `handle()`; the demo returns the prepared input. |
| `SubscribeFlowProvider.php` | Wires preparation, the business stage, and both entry points. The application registers it in `config/container.php`. |
| `SubscribeHttp.php` and `SubscribeConsole.php` | Translate inputs and results at their respective boundaries. |
| `tests/Flow/SubscribeFlowTest.php` | Tests preparation and both ways to call the flow. |

If you put the purchase rule in the HTTP handler, an operator command could bypass it. A shared flow removes that source of divergence, but it does **not** provide idempotency or a transaction by itself. The purchase lab demonstrates where those guarantees actually live.

## Decide before retrying the purchase

The simplest design would treat every call as a new purchase. That design is not a tested control in this lab; it offers no guarantee for retrying an operation whose response was lost. The tested design matches the purchase details and returns the saved receipt. The [suite](../tests/run.php) verifies replay after a catalog price change, a conflict after a quantity change, and rollback when writing the receipt fails. The broker animation is illustrative.

Suppose the buyer intentionally makes a second purchase with exactly the same items. How do they distinguish it from a retry? Use a different operation identity; matching items are not enough.
