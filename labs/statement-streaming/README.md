# The statement export stopped halfway. Which file can support trust?

Finance wants a complete monthly statement. A small export works, but loading the full dataset before writing starts uses more memory and makes interruption expensive. Can the application write progressively without exposing a partial file as the finished report?

## Run in a clean checkout or extracted archive

Requires PHP 8.4+ and Composer 2. From this directory:

```sh
composer install --no-interaction --no-plugins --no-scripts
composer test
```

The verifier creates synthetic CSV inputs with 5,000 and 50,000 rows, including quoted and UTF-8 text. Both paths read through DataFlow's `CsvSource`, produce NDJSON in source order, and must match an independently computed expected checksum.

| Policy | Rows read before the first output row | Writes to the final filename |
| --- | ---: | --- |
| Materialize all records | All rows | Once, after the staged file is complete |
| Consume the cursor as needed | 1 row | Once, after the staged file is complete |

**Predict first:** should a cancelled export leave no file, a partial file, or the last complete file? This example chooses the last complete file. It writes to a sibling temporary file and renames that file only after the entire export closes successfully. A slow local callback stops after 37 completed rows. The producer has pulled row 38 to check the boundary, not the remaining rows. The previous completed file stays visible and the staging file is removed. A malformed input after a valid row follows the same cleanup rule.

## Where DataFlow helps

[CsvSource](https://github.com/KaririCode-PHP/dataflow/blob/9b5534ebb065fb3d044a0d39220c975be483bc3a/src/Core/Source/CsvSource.php) reads a row at a time through a generator and marks malformed rows. The application owns projection, checking for cancellation, staging and the publish decision. A lazy source does not bound the memory of an application that calls `iterator_to_array()` on its entire output.

The [sample run](observations-sample.jsonl), of 2026-12-29 with PHP 8.4.29 and DataFlow 8.2.0, shows PHP-managed peak bytes above each run’s baseline (peak counter reset per case, same PHP process; earlier cases may warm classes) and the checksums that match across implementations. This is a local fixture, not elapsed-time/throughput, RSS, a network backpressure test, a generic constant-memory proof, or a guarantee after process or machine failure. The rename relies on a local filesystem and a single writer; a retry or publisher-coordination policy is outside this example.
