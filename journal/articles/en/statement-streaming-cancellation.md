## The statement export stopped halfway

Finance needs a complete monthly statement. A small export works, but loading the whole dataset before writing uses more memory and makes an interruption expensive. The rule: finance may only ever read a complete statement; a partial file must never appear under the final name.

## No file, a partial file, or the last complete file?

Writing straight to the final filename is the simplest progressive export, and it looks fine until the export stops halfway. Predict what a cancelled export should leave behind, and how many source rows each strategy reads before it writes its first output row.

## Run the exports

Use PHP 8.4+, Composer 2, curl and tar. The verifier builds synthetic CSV inputs with 5,000 and 50,000 rows, including quoted and UTF-8 text.

```sh
(
  set -eu
  revision=7660e042e376ba2c1e394719c91242725e9e5ab6
  work=$(mktemp -d)
  curl -fL "https://codeload.github.com/KaririCode-PHP/examples/tar.gz/$revision" -o "$work/examples.tar.gz"
  mkdir "$work/examples"
  tar -xzf "$work/examples.tar.gz" -C "$work/examples" --strip-components=1
  cd "$work/examples/labs/statement-streaming"
  composer install --no-interaction --no-plugins --no-scripts
  composer test
)
```

Both paths read through DataFlow's `CsvSource`, write NDJSON in source order and must match an independently computed checksum. Compare the output with the [sample run](https://github.com/KaririCode-PHP/examples/blob/7660e042e376ba2c1e394719c91242725e9e5ab6/labs/statement-streaming/observations-sample.jsonl):

| Policy | Rows read before the first output row | Writes to the final filename |
| --- | ---: | --- |
| Materialize all records | All rows | Once, after the staged file is complete |
| Consume the cursor as needed | 1 row | Once, after the staged file is complete |

In the cancelled run, a slow consumer stops after 37 written rows. The producer has pulled row 38 to check the boundary, not the rest of the file. The previous complete file stays visible and the staging file is removed; a malformed row after a valid one follows the same cleanup. The sample run also records PHP-managed peak bytes above each case's baseline: about 2.6 MB against 117 KB at 5,000 rows, and 25.9 MB against 16 KB at 50,000 rows. The counter is reset per case in the same process, so earlier cases may warm classes, and it is not RSS. The [CI workflow](https://github.com/KaririCode-PHP/examples/blob/7660e042e376ba2c1e394719c91242725e9e5ab6/.github/workflows/statement-streaming.yml) runs the same entry point.

## Where the export publishes

The only difference between the two policies is one line of the [export](https://github.com/KaririCode-PHP/examples/blob/7660e042e376ba2c1e394719c91242725e9e5ab6/labs/statement-streaming/StatementExport.php):

```php
$inputRows = $materialize ? iterator_to_array($rows, false) : $rows;
```

The [same method](https://github.com/KaririCode-PHP/examples/blob/7660e042e376ba2c1e394719c91242725e9e5ab6/labs/statement-streaming/StatementExport.php) publishes only after the staged file closes successfully:

```php
$closed = fclose($handle);
$handle = null;
if (!$closed || !rename($stage, $destination)) {
    throw new RuntimeException('Cannot publish the completed statement.');
}
```

Its `finally` block closes the handle and deletes the staging file when anything fails or the consumer cancels. [CsvSource](https://github.com/KaririCode-PHP/dataflow/blob/b34bd5ce87851a8b6fe33e57d18eb01d3bf51335/src/Core/Source/CsvSource.php) reads a row at a time through a generator and marks malformed rows; the application owns projection, the cancellation check, staging and the publish decision. A lazy source does not bound the memory of an application that calls `iterator_to_array()` on all of its output.

## Decide what a cancelled export leaves

Both policies produced the same checksums at 5,000 and 50,000 rows. The cursor wrote its first row after reading one; the cancelled export kept the previous file and removed its stage; the malformed row was never published. If readers must only see complete statements, stream from the cursor into a sibling staging file and publish with `rename()` after a successful close. Elapsed time, throughput, RSS, network backpressure, constant memory in general and process or machine failure were not measured. The rename relies on a local filesystem and a single writer.

Two exporters start the same month at once. Who decides which complete file wins, and how would a retry know? This lab leaves publisher coordination out.
