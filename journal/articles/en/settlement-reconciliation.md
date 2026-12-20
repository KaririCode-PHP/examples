## A worker goes silent halfway through a payout import

Finance has six rows in a synthetic BRL settlement report. Some match orders; others need review. The rule: each entry counts once, even when the import runs again. The worker stops without printing a result.

## Where should the next run start?

**Predict before you advance the diagram:** should the next run start at row zero, move on after the second chunk, or inspect the committed checkpoint? Starting at zero looks safe, but it counts entries again unless every write is idempotent. Moving on after the second chunk can skip a chunk that never committed.

| Where the worker stops | What survived before the retry | What the next run does |
| --- | --- | --- |
| B02: before committing chunk 2 | Rows through position 2, checkpoint 2, no output | Reads chunk 2 again, then finishes at position 6. |
| B03: after committing chunk 2, before output | Rows through position 4, checkpoint 4, no output | Continues after position 4 and finishes at position 6. |

The checkpoint counts source positions, including repeated rows, not financial entries. Both workers are silent; the committed state is different.

## Reproduce the result without cloning

Use curl, tar, PHP 8.4+, PDO SQLite and Composer 2. The process interruption tests require a Linux/POSIX environment. Each run uses a fresh directory and a disposable database.

```sh
(
  set -eu
  revision=e4376546a7af4b9f7edd2152283f5bdd49948391
  work=$(mktemp -d)
  curl -fL "https://codeload.github.com/KaririCode-PHP/examples/tar.gz/$revision" -o "$work/examples.tar.gz"
  mkdir "$work/examples"
  tar -xzf "$work/examples.tar.gz" -C "$work/examples" --strip-components=1
  cd "$work/examples/field-guide/labs/settlement-reconciliation"
  composer install --no-interaction --no-plugins --no-scripts
  php cli.php init recon.sqlite
  php cli.php run recon.sqlite BATCH-01 fixtures/settlement.csv
  php cli.php inspect recon.sqlite BATCH-01
  php cli.php run recon.sqlite BATCH-01 fixtures/settlement.csv
  php cli.php run recon.sqlite BATCH-02 fixtures/overlap.csv
  composer test
)
```

The first report has five unique entries and one repeat. The total counted once is **BRL 476.50 net**: **BRL 146.00** matched and **BRL 330.50** sent for review. Repeating the same batch returns the same report, not an extra 476.50. The overlap file repeats E-04 and adds E-06; only E-06 contributes to the second batch, at BRL 24.00 net. These are fixture totals, not a bank balance.

## The CSV reader and the transaction have different jobs

KaririCode DataFlow 8.1.0 `CsvSource` reads a temporary copy. The application binds the batch to the file's digest and saves entry decisions and the source cursor in the same SQLite transaction. This is the relevant part of [the actual transaction](https://github.com/KaririCode-PHP/examples/blob/e4376546a7af4b9f7edd2152283f5bdd49948391/field-guide/labs/settlement-reconciliation/src/Reconcile.php):

```php
$start = $this->checkpoint($id, $report);
$end = min($start + self::CHUNK, count($report->entries));
for ($i = $start; $i < $end; ++$i) {
    $this->record($id, $i + 1, $report->entries[$i]);
}
if ($end > $start) {
    $this->query('UPDATE batches SET checkpoint = ? WHERE id = ?', [$end, $id]);
    $this->signal('before_commit', $end);
}
$this->db->exec('COMMIT');
```

The [negative control](https://github.com/KaririCode-PHP/examples/blob/e4376546a7af4b9f7edd2152283f5bdd49948391/field-guide/labs/settlement-reconciliation/evidence/negative-control.log) separates those writes and leaves durable rows ahead of the cursor. The verifier detects it. Compare the two observed interruptions in the [raw results](https://github.com/KaririCode-PHP/examples/blob/e4376546a7af4b9f7edd2152283f5bdd49948391/field-guide/labs/settlement-reconciliation/evidence/results.jsonl) and read the [frozen test contract](https://github.com/KaririCode-PHP/examples/blob/e4376546a7af4b9f7edd2152283f5bdd49948391/field-guide/labs/settlement-reconciliation/contract.json).

## Decide where the next run starts

Both interruptions were observed as expected: B02 read the uncommitted chunk again, B03 continued after the committed one, and each resumed run finished at position 6. If an import can stop between chunks, save the entries and the cursor in the same transaction, and resume from the committed cursor. The evidence covers a bounded synthetic CSV, local SQLite and two observed interruption points. No benchmark, actual financial posting, bank feed, provider compatibility, multiple accounts or currencies, distributed execution, or loss of a machine or disk. The animation illustrates the evidence; it does not execute PHP.

**Change one condition:** the provider corrects an amount under an existing entry ID. Is that just a resend? The fixture rejects different file bytes under the same batch label and rolls back the current chunk if an existing entry comes with different values; earlier commits survive. How would you record a correction without erasing the original evidence?
