# SE-04 · What does extracting a method cost inside a hot loop?

Status: preregistered on 2026-12-17 · Specification: §13, §13.2, §14 ·
Literature: Ousterhout (2018, chapters 4 and 20), Knuth (1974)

## Question

The cognitive budget (§13) is met by extracting methods, and §13.2 lets no new
code into the complexity baseline. The parser kept four hot loops above the
budget because splitting them "costs a call per byte" (its phpstan.neon,
ADR-005, ADR-022). How much does one extracted call cost per iteration, and does
the tracing JIT remove it?

## Hypothesis

Calling a private method in place of the same inline expression costs at least
30% more instructions per iteration with OPcache and at least 20% more with the
tracing JIT, and each further level of calls adds at least a quarter of the
inline cost.

## Decision rule

| Outcome | Condition | Consequence |
| --- | --- | --- |
| Supported | `method1` / `inline` ≥ 1.30 in `opcache` and ≥ 1.20 in `jit`, time intervals above 1 | propose §13.5, a measured hot-path lane: a method may stay above a complexity budget when a declared benchmark lane shows the split costs more than the tolerance, the ADR names the lane, and the baseline entry cites it |
| Refuted | `method1` / `inline` < 1.05 in `opcache` and `jit` | no lane; extraction is free enough |
| Inconclusive | otherwise | report; replicate |

## Method

- `case.php`, 200,000 iterations per pass of `($x * 31 + 7) & 0xFFFF` summed.
  Variants: `inline`, `method1`, `method2`, `method4` (nested private
  methods), `static1`, `closure1` (a closure in a property) and `fcc1` (a
  first-class callable of the method, taken once).
- Instructions in the three modes on PHP 8.4 and 8.5; times in `opcache` and
  `jit` on PHP 8.4.
- Reference: `inline`.

## Devkit path

`kcode complexity` already reads a baseline with reasons. A supported verdict
adds a reason kind, `hot-path:<lane>`, that `complexity` accepts only when
`devkit.php` declares that lane under `performance.benchmarks`, so the
exception cannot outlive its measurement.

## Results

Instruction ratio of a steady pass to `inline` (200,000 iterations per pass;
PHP 8.4.28, PHP 8.5.13 in brackets where it differs by more than 0.05):

| Variant | plain | opcache | jit |
| --- | ---: | ---: | ---: |
| `method1`, one private method | 2.371 | 2.674 (2.587) | 3.062 (2.937) |
| `method2`, two levels | 3.686 | 4.282 (4.196) | 5.186 (4.936) |
| `method4`, four levels | 6.314 (6.171) | 7.500 | 9.434 (8.935) |
| `static1`, a private static method | 2.886 | 3.456 (3.369) | 9.997 (3.187) |
| `closure1`, a closure in a property | 2.936 | 4.032 | 5.998 |
| `fcc1`, a first-class callable | 2.929 | 4.022 | 17.057 (12.059) |

Each further level of calls multiplies the pass by 1.55 to 1.82.

Time ratio over 15 paired rounds, PHP 8.4, and time per iteration:

| Variant | opcache | jit | ns per iteration, opcache / jit |
| --- | ---: | ---: | ---: |
| `inline` | 1 | 1 | 7.46 / 1.14 |
| `method1` | 2.346 [2.303, 2.400] | 4.532 [4.355, 4.628] | 17.47 / 5.13 |
| `method2` | 4.060 [3.986, 4.232] | 7.815 [7.565, 8.257] | – |
| `method4` | 7.685 [7.529, 7.912] | 14.487 [13.613, 15.005] | 57.20 / 16.38 |
| `static1` | 3.056 [2.965, 3.097] | 9.199 [8.505, 9.441] | 22.37 / 10.32 |
| `closure1` | 3.912 [3.842, 3.948] | 7.020 [6.713, 7.324] | – |
| `fcc1` | 3.768 [3.700, 3.866] | 21.282 [20.284, 21.641] | 27.45 / 23.77 |

One extracted private method costs about 10 ns per call with OPcache and 4 ns
under the JIT. The JIT does not remove the call; it removes the work around it,
so the call becomes a larger share. A first-class callable and, on PHP 8.4, a
static method fare worst under the JIT; PHP 8.5 narrows both gaps.

## Verdict

**Supported**: `method1` / `inline` is 2.67 with OPcache (≥ 1.30 predicted) and
3.06 under the JIT (≥ 1.20), and both time intervals lie above 1; each level adds
far more than a quarter of the inline cost.

Recommendation: **propose a norm** (replication pending): §13.5, a measured
hot-path lane. A method may stay above a complexity budget when splitting it
would add a call per item in a loop that a declared benchmark lane measures,
the ADR names the lane, and the complexity baseline cites it. The exception
then lives exactly as long as its measurement. Devkit mechanism: `kcode
complexity` accepts the baseline reason `hot-path:<lane>` only when the lane
exists in `devkit.php`. Outside such lanes the budgets of §13 stand: 10 ns is
nothing for a method called a few times per request.
