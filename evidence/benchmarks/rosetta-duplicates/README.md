# Rosetta duplicate detection: KaririCode experiment
Status: experimental, not a published library or conformance declaration.

## Scope
Source: [Rosetta demo, pinned revision](https://github.com/kirschbaum-development/laravel-rosetta-demo/tree/dfd64b095046426223f0f1108bf07540288e3db0). The original benchmark measures duplicate-finder compute, not Redis, database I/O or framework boot. This experiment uses actual KaririCode Dependency Injection and Queue with MemoryDriver: 5.3.1 and 6.3.0 for the results of 24 December 2026, 5.4.1 and 6.4.0 in the present lock. Both PHP variants run through the same job handler. Original Go and Rust are lifted from the pinned source with only the external service types removed and the output harness added. No original third-party source files are redistributed here: prepare.php derives adapters locally from the checkout. The findings apply to this deterministic ASCII dataset and threshold 0.93.

## Correctness
The generator uses the original seeded xorshift32 sequence. 20,000 contacts, 7,055 distinct names, 17,312,117 logical within-block pairs, 181,231 positive matches, checksum 892659851. SHA-256 of names.txt: 44732045f066dd2bc994e56adf1cb663c9beb8b9e0a9d40f80a065540fe759b1. Each positive result contributes big-endian u32 contact ID, u32 duplicate ID and the full big-endian binary64 score to a SHA-256 hash, preserving ordering. Expected hash: 856bc18cc125f17b980925dc3fb97296605a69f17f5ab198eb15085a827ea5b2.

The original greedy matcher can depend on argument order; neither memoization nor the indexed variant assumes symmetry. For each distinct ordered pair, let H be the multiset-intersection size of its characters. Every matched character consumes at most one occurrence on each side, so the number m of matches is at most H. The transposition contribution is at most 1. Therefore Jaro is bounded above by (H/len(a)+H/len(b)+1)/3. The source's prefix boost p is monotonic in Jaro because 1-0.1p>=0.6, so applying the actual prefix to this upper bound yields an upper bound on the final score. The filter rejects only when this upper bound plus conservative floating-point slack 1e-12 is below the threshold. Otherwise the original greedy window matching is emulated using bit masks and identical arithmetic. Unsupported signatures fall back to the upstream scorer. Equal strings score 1 directly. The index stores only positive distinct ordered pairs, expands them back to original contact positions, sorts by source position, and preserves the original output order. No positive row is omitted, and the logical comparison count is computed exactly from block sizes, not presented as actual scorer invocations.

4,200 differential checks, 5,145,000 logical pair evaluations, varied thresholds and lengths, duplicate names, Unicode bytes falling back to the reference, and threshold-boundary cases. All positive result digests are compared. This is not a general proof of the production system or all input encodings.

## Measurement
Linux x86_64 AMD EPYC 9V74 cloud VM; PHP 8.4.28 NTS, CLI OPcache enabled, JIT disabled; Go 1.27.5 and Rust 1.101.0 release optimization. Three separate-process repeated measurements for PHP and Go; Rust measured separately with the same names and machine. Timings cover compute only, or (for the two KaririCode PHP lanes) additionally record dispatch through successful handler/acknowledgement, including synthetic dataset generation. The baseline and optimized implementations use identical result collection and scoring threshold. No parallel workers, GPU or native PHP extension. Runtime versions differ from the original published Apple M2 Max run.

## Limits
No claim that KaririCode's framework itself is faster than Laravel, or PHP intrinsically faster than Go/Rust. The optimized algorithm could also be implemented in those languages. No database, Redis, real distributed queue admission, concurrency, framework-wide performance, ARFA or DevKit gate certification. Composer audit is clean for the installed lockfile; this is an isolated prototype. The measured experimental kernel is retained byte-for-byte as a research fixture (SHA-256 `adf71fcad5ea24bed17efd4bcbd4552dff4735cd5b27827192eedfee2e7353e9`); it is not a production class or a coding-standard example. The publication harness adds explicit failure checks and a longer queue timeout for slower hosts. Historical measurements predate those harness changes.

## Observed results

Measured on 24 December 2026 with Dependency Injection 5.3.1 and Queue 6.3.0. The lock of that day is in [commit 57a2150](https://github.com/KaririCode-PHP/examples/blob/57a2150/evidence/benchmarks/rosetta-duplicates/composer.lock).

| Lane | Median seconds | Runs | Min–max seconds |
|---|---:|---:|---:|
| KaririCode Queue, source PHP | 47.2198 | 3 | 46.9428–47.6713 |
| Original Go | 3.2954 | 3 | 3.2709–3.3504 |
| Original Rust | 3.1422 | 3 | 3.0636–3.2238 |
| KaririCode Queue, indexed PHP | 1.4118 | 3 | 1.3652–1.4708 |

All measured positive result digests are identical. The indexed lane has 36,270 actual greedy similarity calls, 2,738,297 distinct ordered name pairs rejected by the mathematically safe upper bound and 1,777 equal-name pairs resolved without scoring. Positive expansion preserves all 17,312,117 logical candidate pairs and 181,231 outputs. 33.45x faster than original PHP, 2.33x faster than original Go and 2.23x faster than original Rust on this workload. PHP allocator peak was 16.015625 MiB for source and 18.015625 MiB for indexed; dispatch-to-acknowledgement median was 1.44435 s indexed (includes dataset generation). Exploratory single runs: memo 9.2816 s, memo+bitset 5.6195 s, memo+bitset+bound 1.9020 s. The sparse index reduces memory relative to the memoization variant (50.01 MiB).

See [evidence/](evidence/) for raw measurements, validation and Composer audit from 24 December 2026.

### The two KaririCode lanes on 29 December 2026

The same harness ran again after the lock moved to Dependency Injection 5.4.1 and Queue 6.4.0. The machine was another one: Intel Core i7-13620H, Linux under WSL2, PHP 8.4.29 NTS with the same options. Other programs used it at the same time, so the times vary more. Go and Rust did not run again, because nothing changed in them.

| Lane | Median seconds | Runs | Min–max seconds |
|---|---:|---:|---:|
| KaririCode Queue, source PHP | 58.3292 | 3 | 55.9808–64.1369 |
| KaririCode Queue, indexed PHP | 1.5680 | 3 | 1.4245–2.0903 |

The digests, the counts and the memory peaks are the ones of 24 December. Do not compare these times with the first table: the machines differ. The raw rows are in [kariricode-2026-12-29.jsonl](evidence/kariricode-2026-12-29.jsonl).

## Reproduce

From the Examples repository root, on Linux or WSL with PHP 8.4/8.5,
Composer 2, Go 1.27+ and Rust installed:

```bash
cd evidence/benchmarks/rosetta-duplicates
bash reproduce.sh
```

The script checks out the exact upstream revision into an ignored directory,
installs the locked dependencies, checks advisories, verifies the dataset hash,
builds the two upstream adapters locally, runs the differential checks and
collects three rounds of all four lanes. It validates every output digest.
The original measurements can be independently checked without dependencies:

```bash
sha256sum -c evidence/SHA256SUMS
php validate-results.php evidence/repeated.jsonl evidence/rust-repeated.jsonl
```

Timing is machine-dependent; no absolute performance threshold is used in CI.
The publication smoke run also returned the exact digest in 1.4154 s,
with 4,200 differential checks passing. See `evidence/publication-indexed.jsonl`.
The optimized kernel assumes non-empty normalized names and thresholds in
[0, 1], apart from tiny floating-point boundary probes. The signed 64-bit
integer implementation is exercised on Linux x86-64. Do not treat this fixture
as a reusable production duplicate-matching library.
