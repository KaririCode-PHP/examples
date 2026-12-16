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
