# SE-02 · Can a time-based check catch a small regression in CI?

Status: preregistered on 2026-12-17 · Specification: §13.4, §29.1 · Literature:
Laaber et al. (2019), Georges et al. (2007), Kalibera and Jones (2013), Daly et
al. (2020)

## Question

§29.1 requires the instruction gate (`perf:cachegrind`) only from a component
that states a performance number. Any other component can grow its constant
costs without a gate noticing. Before proposing to require the gate more widely,
check whether a cheaper time-based check, of the kind a CI job could run, would
catch the same regressions.

## Hypothesis

With five runs of each side per decision and the same 1% tolerance, a time-based
check in this environment either raises false alarms on identical code in at
least 10% of decisions or misses a 2% regression in more than 20% of them,
while the instruction gate decides every case correctly.

## Decision rule

| Outcome | Condition | Consequence |
| --- | --- | --- |
| Supported | time check: false alarms ≥ 10% or power at +2% ≤ 80%; instruction gate: no false alarm, detects +2% and +5%, passes +0.5% | propose that every component on the request path declare at least one instruction lane (§29.1), and that times stay for claims of speed |
| Refuted | time check: false alarms ≤ 5% and power at +2% ≥ 95% | no new requirement; a time check is enough in CI |
| Inconclusive | otherwise | report both rates; replicate |

## Method

- Workload `case.php` with variants `base`, `plus05`, `plus2` and `plus5`: the
  same work plus an extra loop calibrated so the steady-pass instruction ratio
  to `base` is 1.005, 1.02 and 1.05 (±0.002) in `opcache`. The calibration is
  recorded.
- Instruction gate: one steady pass per variant and mode; a variant is flagged
  when its count exceeds the base by more than 1%.
- Time check: 40 decisions per condition (identical code, +0.5%, +2%, +5%), in
  `opcache` and `jit`. One decision runs five fresh processes of each side,
  alternating, and flags when the median of the candidate exceeds the median of
  the base by more than 1%.
- Reported: false-alarm rate on identical code and detection rate per
  regression size, with Wilson 95% intervals.

## Devkit path

A supported verdict makes `spec:check` fail a component that declares itself on
the request path (a new `extra.kariricode` flag, or the framework's package
list) without a `performance.benchmarks` entry in `devkit.php`. The gate itself
exists.

## Results

PHP 8.4.28, the mixed workload at 5,000 items per pass. The extra loop was
calibrated by instruction count in each mode (see Deviations):

| Condition | Instruction ratio, opcache | Instruction ratio, jit | Instruction gate (1%) |
| --- | ---: | ---: | --- |
| identical code | 1.0000 | 1.0000 | passes |
| +0.5% | 1.0050 | 1.0050 | passes |
| +2% | 1.0200 | 1.0200 | flags |
| +5% | 1.0500 | 1.0500 | flags |

The time check, 40 decisions per condition, each comparing the medians of five
fresh runs per side (about 100 ms of timed work per run):

| Condition | Flagged, opcache | Flagged, jit |
| --- | --- | --- |
| identical code | 12/40, 30% [18%, 45%] | 11/40, 28% [16%, 43%] |
| +0.5% | 13/40, 32% [20%, 48%] | 17/40, 42% [29%, 58%] |
| +2% | 20/40, 50% [35%, 65%] | 28/40, 70% [55%, 82%] |
| +5% | 32/40, 80% [65%, 90%] | 32/40, 80% [65%, 90%] |

Single runs of the unchanged workload varied with a coefficient of variation of
16% with OPcache and 11% under the JIT.

## Verdict

**Supported.** The time check raised a false alarm on identical code in 28 to
30% of decisions (at least 10% predicted) and caught a 2% regression in 50 to
70% (at most 80% predicted); even a 5% regression escaped it one time in five.
The instruction gate decided all eight cases correctly.

Recommendation: **propose a norm** (replication pending). §29.1 requires an
instruction lane (`perf:cachegrind`) of every component on the request path, not
only of those that state a performance number; times stay for claims of speed,
measured as §13.4 says. On shared CI runners a time check of this size is a
coin toss. Devkit mechanism: `spec:check` fails a component that declares itself
on the request path without a `performance.benchmarks` entry in `devkit.php`.

## Deviations

- The regressions were calibrated in each mode, `opcache` and `jit`, not in
  `opcache` alone, so that each mode's regression has the stated size; the
  extra loop is cheaper under the JIT and would otherwise have been a smaller
  regression there.
