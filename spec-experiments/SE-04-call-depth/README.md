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

Pending.

## Verdict

Pending.
