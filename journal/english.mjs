// Reuse the exact PHP and expected output verified by the field guide.
export function english(key, source) {
  const [php, output] = source.match(/```[\s\S]*?```/g)
  if (!php || !output) throw Error('Missing verified sample for ' + key)
  const sample =
    'Follow the [setup guide](../README.md#run-the-guide) and run `php demo/' +
    key +
    '.php` from `field-guide`.\n\n' +
    php +
    '\n\n**Expected output**\n\n' +
    output
  return {
    checkout: `A repeated purchase returns the original receipt without charging the buyer again. A different quantity under the same purchase key returns \`conflict\` and leaves the ledger unchanged.

Ana buys two books at BRL 12.50 each. If the commit succeeds but the response goes missing, the replay returns BRL 25 even if the books later cost BRL 20 each. The trusted buyer and purchase key identify the receipt.

## Start with a disposable database

Ana starts with BRL 50 and the store has five books. All three calls share one database.

${sample}

## Check all three decisions

| Output | Meaning | Ledger effect |
| --- | --- | --- |
| \`paid 2500\` | The first attempt records a BRL 25 receipt. | Debit BRL 25 and reserve two books. |
| \`replayed 2500\` | Buyer, purchase key, normalized SKU and quantity match. | Return the receipt without another write. |
| \`conflict -\` | The third attempt changes the quantity under the same key. | Keep the receipt and leave the ledger unchanged. |

[Checkout](../src/Commerce/Checkout.php) returns \`null\` for invalid input or a purchase decision. A conflict is a decision, not invalid input. The demo reads the status and amount without reaching into pipeline state.

[Basket](../src/Commerce/Basket.php) accepts the purchase key, SKU and units. Input preparation turns \`" book "\` into \`"BOOK"\`. The buyer comes from trusted context, and the catalog supplies the price in cents. [Wallet](../src/Sqlite/Wallet.php) checks the receipt before changing stock.

The demo uses one catalog. The [suite](../tests/run.php) repeats the purchase at a changed unit price and verifies that the original 2,500 cents are returned.

## Break the debit

Open [Wallet](../src/Sqlite/Wallet.php). Stock must be available before the reservation succeeds. If the balance is too low, an exception crosses the transaction boundary and triggers rollback **before** it becomes \`insufficient_funds\`.

Replace Ana’s identifier with \`leo\`. Leo has BRL 1. No attempt should consume stock. The [tests](../tests/run.php) also force a receipt failure after the debit and inspect all three tables before retrying.

## What this example does not cover

Only successful purchases leave receipts. A declined purchase can succeed after a top-up. The wallet, stock and receipts share a SQLite transaction. An external payment provider needs its own payment identity and reconciliation for uncertain outcomes. A local rollback cannot reverse a remote charge.

[Next · A missing sensor reading](telemetry.md)`,
    telemetry: `Reading 4 arrives before reading 3, so the consumer leaves the checkpoint at 2. It accepts reading 4 when the source resends it after reading 3 is stored. The checkpoint is the last consecutive stored reading, not the largest number seen.

Sequence numbers belong to one device. This demo supplies the identity \`oven-3\` outside the payload. It does not authenticate sensors or send network acknowledgements.

## Follow the checkpoint

The protocol counts tenths of a degree Celsius. A reading of 795 means 79.5 °C. The hot range starts at exactly 800.

${sample}

## Check the checkpoint after each attempt

| Input | Decision | Reason |
| --- | --- | --- |
| 1, 795 | recorded | Below the threshold. |
| 2, 801 | alert | The temperature crossed the threshold. |
| 2, 801 | duplicate | The sample is already durable. |
| 4, 812 | gap | Reading 3 is missing. The checkpoint stays at 2. |
| 3, 810 | recorded | The consumer stores the missing reading. The oven stays hot, so there is no new alert. |
| 4, 812 | recorded | The replay arrives while the oven is still hot. |

[Checkpoint](../src/Telemetry/Checkpoint.php) decides without opening a connection. [SensorLog](../src/Sqlite/SensorLog.php) commits the cursor and alert together. If the alert insert fails, the retry finds the previous cursor.

Change reading 3 to 790. The last line now emits a second alert. Without recovering the gap the consumer would never have seen the cooldown.

## Incremental consumption and limits

[Stream](../src/Telemetry/Stream.php) pulls from an iterable only as the consumer advances. The ARFA flow carries \`FlowResult::next\` with payload history disabled. The [tests](../tests/run.php) stop an infinite source after 10,000 items and check the count. This does not measure system memory bounds or broker throughput.

The store remembers the latest sample per device. A different temperature at the current sequence conflicts. Older samples return \`stale\` without historical comparison. Recovery requires replay support. A counter reset requires a new device epoch. The application owns transport, alert dispatch and retention.

[Next · Two companies, one project ID](workspace.md)`,
    workspace: `The first edit changes only project 7 in \`north\`. The second tab submits an outdated version and writes nothing. A request containing \`tenant: south\` is rejected because the tenant is not a writable input.

Two conditions must hold when the database writes: Ana still has permission and the version she submitted is current. The other organization's project 7 stays unchanged.

## Run the three attempts

${sample}

## Check the result of each attempt

| Output | Meaning |
| --- | --- |
| \`renamed version=2\` | Project 7 in \`north\` advances from version 1 to 2 and stores the slug \`solar-lab\`. |
| \`unchanged version=-\` | The second attempt still asks for version 1. No row changes. |
| \`invalid\` | The extra \`tenant\` field is rejected before the flow runs. |

## What can the client decide?

[Rename](../src/Workspace/Rename.php) declares three fields. The identifier selects a project within the organization. The version sets the write condition. The name goes through whitespace cleanup, character validation and conversion to kebab case. The first call stores \`solar-lab\`.

The input excludes actor and tenant. The third request adds an extra field and fails before ARFA state exists. A connected application must derive identity and membership from verified context.

## Authorize in the write itself

[ProjectDirectory](../src/Sqlite/ProjectDirectory.php) checks organization, project, version and editor permission in one UPDATE. The statement increments the version. The second tab still presents version 1 and changes zero rows.

The public result \`unchanged\` covers a missing permission, stale version or absent project. This avoids disclosing projects outside the caller’s scope. Offer a fresh authorized read before showing differences.

## Check revocation in the suite

The [tests](../tests/run.php) revoke Ana’s permission after the first write and reuse the same flow instance. Even the correct version cannot authorize the next attempt. Check that Leo’s project in the other organization keeps its name.

The database is disposable. Production authentication, durable auditing and shared-database access policy require separate validation.

[Next · A purchase retry](checkout.md)`,
  }[key]
}
