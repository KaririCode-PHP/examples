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
    checkout: `Ana orders two books at BRL 12.50 each. The database commits, but the response gets lost. By the time she retries, the price is BRL 20. Which amount should the shop return?

BRL 25. The receipt records the original purchase. Its identity combines the trusted buyer with the purchase key.

## Start with a disposable database

Ana starts with BRL 50 and the store has five books. All three calls share one database.

${sample}

## Read the operation backwards

Start with the receipt. A retry needs the original amount, even if the catalog changed. A different quantity under the same key conflicts with the recorded intent. Compare the normalized SKU and quantity before returning a previous result.

The input attributes keep preparation close to the fields. The ARFA flow carries prepared values between stages. Buyer identity comes from trusted context and the store supplies prices in cents.

## Break the debit

Open [Wallet](../src/Sqlite/Wallet.php). Stock must be available before the reservation succeeds. If the balance is too low, an exception crosses the transaction boundary and triggers rollback **before** it becomes \`insufficient_funds\`.

Replace Ana’s identifier with \`leo\`. Leo has BRL 1. No attempt should consume stock. The [tests](../tests/run.php) also force a receipt failure after the debit and inspect all three tables before retrying.

## Where the guarantee ends

Only successful purchases leave receipts. A declined purchase can succeed after a top-up. The wallet, stock and receipts share a SQLite connection. An external payment provider needs its own payment identity and reconciliation for uncertain outcomes. A local rollback cannot reverse a remote charge.

[Next · A missing sensor reading](telemetry.md)`,
    telemetry: `An oven sends a sample at each interval. One packet repeats and another arrives late. Acknowledging the highest number seen could hide the moment when the oven cooled and heated up again.

Advance only through consecutive stored readings. Device identity comes from the trusted connection. Sequence numbers are local to that device.

## Follow the checkpoint

The protocol counts tenths of a degree Celsius. A reading of 795 means 79.5 °C. The hot range starts at exactly 800.

${sample}

## The fourth line explains the decision

| Input | Decision | Reason |
| --- | --- | --- |
| 1, 795 | recorded | Below the threshold. |
| 2, 801 | alert | The temperature crossed the threshold. |
| 2, 801 | duplicate | The sample is already durable. |
| 4, 812 | gap | Reading 3 is missing. The checkpoint stays at 2. |
| 3, 810 | recorded | Continuity is restored. |
| 4, 812 | recorded | The replay arrives while the oven is still hot. |

[Checkpoint](../src/Telemetry/Checkpoint.php) decides without opening a connection. [SensorLog](../src/Sqlite/SensorLog.php) commits the cursor and alert together. If the alert insert fails, the retry finds the previous cursor.

Change reading 3 to 790. The last line now emits a second alert. Without recovering the gap the consumer would never have seen the cooldown.

## Bound memory during continuous consumption

[Stream](../src/Telemetry/Stream.php) pulls from an iterable only as the consumer advances. The ARFA flow carries \`FlowResult::next\` with payload history disabled. The [tests](../tests/run.php) stop an infinite source after 10,000 items using a second adapter and check the count.

The store remembers the latest sample per device. A different temperature at the current sequence conflicts. Older samples return \`stale\` without historical comparison. Recovery requires replay support. A counter reset requires a new device epoch. The application owns transport, alert dispatch and retention.

[Next · Two companies, one project ID](workspace.md)`,
    workspace: `Ana edits project 7 in north. Leo has a project 7 in south. Ana opens two tabs, renames the project in one and submits an obsolete version in the other.

Two questions matter at write time. Can Ana still edit the project? Is she editing the version she actually read?

## Run the three attempts

${sample}

## What can the client decide?

[Rename](../src/Workspace/Rename.php) declares three fields. The identifier selects a project within the organization. The version sets the write condition. The name goes through whitespace cleanup, character validation and conversion to kebab case. The first call stores \`solar-lab\`.

The input excludes actor and tenant. The third request adds an extra field and fails before ARFA state exists. A connected application must derive identity and membership from verified context.

## Authorize in the write itself

[ProjectDirectory](../src/Sqlite/ProjectDirectory.php) checks organization, project, version and editor permission in one UPDATE. The statement increments the version. The second tab still presents version 1 and changes zero rows.

The public result \`unchanged\` covers a missing permission, stale version or absent project. This avoids disclosing projects outside the caller’s scope. Offer a fresh authorized read before showing differences.

## Revoke permission

The [tests](../tests/run.php) revoke Ana’s permission after the first write and reuse the same flow instance. Even the correct version cannot authorize the next attempt. Check that Leo’s project in the other organization keeps its name.

[Next · A purchase retry](checkout.md)`,
  }[key]
}
