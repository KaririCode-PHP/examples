# KC-28H · Native PSR-7 before and after

[HTTP PR #9](https://github.com/KaririCode-PHP/http/pull/9) keeps strings up to
64 KiB in the Stream object until an operation needs a PHP resource. Whole
reads can consume the string directly. Partial I/O, metadata and detach use
php://temp. Larger inputs open the resource immediately. The change also
removes temporary arrays for scalar headers and a redundant header lookup.
Cloning a message still shares its original body until withBody replaces it.

## Results

One Linux host, PHP 8.4.27 CLI, OPcache enabled, JIT off. Median time per
call in microseconds across ten rounds. The last column shows the reduction
in elapsed time computed from unrounded medians.

| Case | Before | After | Reduction |
|---|---:|---:|---:|
| Empty stream | 0.853 | 0.216 | 74.7% |
| Stream from 14 bytes | 1.526 | 0.254 | 83.3% |
| Stream from 8 KiB | 1.691 | 0.265 | 84.3% |
| POST request | 4.371 | 2.840 | 35.0% |
| Direct response | 3.159 | 1.598 | 49.4% |
| PSR-17 response with header and body | 4.470 | 2.106 | 52.9% |
| Create and read whole body | 1.928 | 0.294 | 84.7% |
| Create and read four bytes | 1.941 | 1.518 | 21.8% |
| Create and write 14 bytes | 1.351 | 1.059 | 21.6% |
| Request, JSON decode, quote, encode and read response | 8.536 | 5.121 | 40.0% |

The [probe](compare.php) warms each case with 1,000 calls and times 20,000,
including closure invocation and destruction. Each round starts a fresh
process per version, alternates which version goes first and rotates cases.
The [200 samples](samples.csv) include a separate PHP heap measurement with
512 live results. Median incremental bytes fell from 2,248 to 1,640 per
request and from 1,936 to 1,328 per response. All instances share the
prebuilt input string. The 160 bytes for an inline 8 KiB stream exclude
that shared input. Zero in scalar rows means memory was not measured.
Unique bodies still require storage. Neither RSS nor peak memory was measured.

The full JSON case runs in process. There is no network, application kernel
or database. The comparison measures the combined changes. It cannot predict
deployment throughput or attribute gains to individual changes.

## Reproduce

Run from this directory with PHP, Composer, Git and Python 3. Use two fresh
checkouts so the optimized Composer autoloaders resolve different source trees.

```bash
set -eu
work=$(mktemp -d)
git clone https://github.com/KaririCode-PHP/http.git "$work/base"
git clone "$work/base" "$work/candidate"
git -C "$work/base" checkout --detach 74e02bfa82c1755c5c1b5564ec3a8f4c6c7be773
git -C "$work/candidate" checkout --detach f4d965a54040b08780edfdc7224dde6a6a4650e3
for side in base candidate; do
    composer install --working-dir="$work/$side" --no-scripts --no-plugins
done
python3 run.py "$work/base" "$work/candidate" > "$work/repeat.csv"
```

The [runner](run.py) first compares [20,000 seeded operations](parity.php)
on empty, binary, 65,536-byte and 65,537-byte bodies. The digest covers
results, cursor position, EOF, size and the detached resource. Both versions
produced `2c3a39fc3d0ae73829686fa713a0e8e9b9ac1fa9117fcc1075809e33fbedcd63`.
The library CI also ran 631 tests with 3,907 assertions on each of PHP 8.4
and 8.5. The covered mutation score was 98%.
