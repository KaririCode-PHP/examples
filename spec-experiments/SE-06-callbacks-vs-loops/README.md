# SE-06 · What does §30's preference for array callbacks cost?

Status: preregistered on 2026-12-17 · Specification: §30 · Literature:
array_find RFC, Selakovic and Pradel (2016)

## Question

§30 prefers `array_find`, `array_any` and `array_all` to manual loops, and
first-class callables. Each element then costs a call. Is the price large enough
to matter in a hot lane, and is it the same with and without the JIT?

## Hypothesis

A callback form costs at least 30% more instructions than the equivalent
`foreach` with OPcache and at least 20% more with the tracing JIT.

## Decision rule

| Outcome | Condition | Consequence |
| --- | --- | --- |
| Supported | `array-any`, `array-find` and `array-map` ≥ 1.30 in `opcache` and ≥ 1.20 in `jit`, time intervals above 1 | amend §30: the preference stays the default, and a declared hot lane may use `foreach` (the lane of SE-04) |
| Refuted | the three ratios < 1.05 in `opcache` and `jit` | keep §30 as it is, now with the measurement |
| Inconclusive | otherwise | keep §30; replicate |

## Method

- `case.php`, an array of 20,000 integers per pass. Pairs: `foreach-any`
  against `array-any` (closure) and `array-any-arrow`; `foreach-find` against
  `array-find`; `foreach-count` against `array-filter-count`; `foreach-map`
  against `array-map-arrow` and `array-map-fcc` (a first-class callable to a
  static method). The match is placed last, so every form scans the whole
  array.
- Instructions in the three modes on PHP 8.4 and 8.5; times in `opcache` and
  `jit` on PHP 8.4.
- Reference: the `foreach` form of each pair.

## Devkit path

None as a rule. A supported verdict adds the forms to the advisory list of
SE-05 for declared hot lanes; §30 keeps naming the default.

## Results

Pending.

## Verdict

Pending.
