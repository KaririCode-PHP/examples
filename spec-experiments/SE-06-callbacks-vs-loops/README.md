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

Instruction ratio of a steady pass, callback form / `foreach` (20,000 elements
per pass; PHP 8.4.28, with 8.5.13 in brackets):

| Form | plain | opcache | jit |
| --- | ---: | ---: | ---: |
| `array_any()`, closure | 5.205 (4.908) | 6.197 (5.868) | 17.279 (16.211) |
| `array_any()`, arrow function | 5.205 (4.908) | 6.432 (6.103) | 17.279 (16.211) |
| `array_find()`, arrow function | 5.205 (4.908) | 6.432 (6.103) | 17.277 (16.209) |
| `count(array_filter())` | 4.148 (3.909) | 3.721 (3.512) | 11.142 (10.300) |
| `array_map()`, arrow function | 2.375 (2.053) | 2.323 (2.002) | 3.354 (2.845) |
| `array_map()`, first-class callable | 2.375 (2.024) | 2.323 (1.973) | 3.354 (2.797) |

Time ratio over 15 paired rounds, PHP 8.4, and time per element:

| Form | opcache | jit | ns per element, `foreach` → callback, opcache / jit |
| --- | ---: | ---: | ---: |
| `array_any()`, closure | 8.144 [7.875, 8.572] | 20.761 [19.684, 22.714] | 6.4 → 52.2 / 2.3 → 49.0 |
| `array_find()` | 8.702 [8.230, 8.892] | 20.633 [18.633, 22.083] | – |
| `count(array_filter())` | 3.715 [3.596, 4.087] | 10.720 [10.374, 11.332] | 10.5 → 40.7 / 3.6 → 39.1 |
| `array_map()`, arrow function | 2.327 [2.155, 2.398] | 4.086 [3.933, 4.215] | 16.5 → 37.2 / 8.8 → 35.3 |

The callback forms cost about 35 to 50 ns per element whatever the mode: each
element is a call from C back into PHP, which the JIT does not shorten, while
the `foreach` it competes with gets two to three times faster under the JIT.

## Verdict

**Supported**, with a wide margin: the three forms cost 2.3 to 6.4 times the
`foreach` with OPcache (≥ 1.30 predicted) and 3.4 to 17.3 times under the JIT
(≥ 1.20), and every time interval lies above 1.

Recommendation: **amend the norm** (replication pending). §30 keeps
`array_find()`, `array_any()`, `array_all()` and first-class callables as the
default, for the reasons it gives, and adds the measured cost: about 40 ns per
element, 8 to 20 times a `foreach` on a scan. In code a declared benchmark lane
measures (SE-04's §13.5), a `foreach` is allowed and expected. Devkit
mechanism: the advisory list of SE-05; no failing rule, since §30 names a
default, not a ban.
