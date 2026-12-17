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

Pending.

## Verdict

Pending.
