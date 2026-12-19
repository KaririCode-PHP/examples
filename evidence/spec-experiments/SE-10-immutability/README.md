# SE-10 · What does an immutable update cost?

Status: preregistered on 2026-12-17 · Specification: §1.1, §3 (P1), §5 ·
Literature: clone with v2 RFC (PHP 8.5), Fowler (Value Object)

## Question

§1.1 accepts immutability by default at a cost it calls "small,
workload-dependent (PHP copy-on-write softens it)". How small? A wither builds a
new object; a setter changes one field. PHP 8.5 adds `clone($object, [...])`,
which can change readonly properties while cloning.

## Hypotheses

- **H10a.** A wither that builds a new object costs between 2 and 6 times a
  setter on an object of 3 properties, and at least 3 times on an object of
  10 properties.
- **H10b.** On PHP 8.5, `clone($this, [...])` costs no more than the
  constructor wither on an object of 10 properties.

## Decision rule

| Outcome | Condition | Consequence |
| --- | --- | --- |
| Supported | H10a, and H10b on 8.5 | §1.1 states the cost per update instead of "small"; §5 recommends `clone` with arguments for wide value objects on PHP 8.5 |
| Refuted | wither / setter < 1.5 for 3 properties | §1.1 says immutability is close to free here |
| Inconclusive | otherwise | report the measured costs |

## Method

- `case.php`, 100 updates per pass on one object, each changing one property.
  Variants: `setter3`, `wither3`, `setter10`, `wither10`, and on PHP 8.5 only
  `clone-with3` and `clone-with10`.
- Instructions in the three modes on PHP 8.4 and 8.5; times in `opcache` and
  `jit` on PHP 8.4. References: `setter3`, `setter10` and, for H10b, `wither10`.

## Devkit path

None. The result is evidence for §1.1 and §5.

## Results

Instructions per update beyond the setter, from the steady pass of 100 updates
(the construction of the object and the final read cancel out):

| Update | PHP | plain | opcache | jit |
| --- | --- | ---: | ---: | ---: |
| wither, 3 properties | 8.4 | 1,488 | 1,417 | 1,157 |
| wither, 10 properties | 8.4 | 3,955 | 3,653 | 2,882 |
| wither with named arguments, 10 properties | 8.4 | 4,911 | 4,916 | 4,643 |
| `clone()` with new values, 3 properties | 8.5 | 1,224 | 1,224 | 1,152 |
| `clone()` with new values, 10 properties | 8.5 | 1,487 | 1,487 | 1,415 |

Instruction ratio of a pass to the setter's pass (PHP 8.4; 8.5 within 0.2,
except where shown):

| Update | plain | opcache | jit |
| --- | ---: | ---: | ---: |
| wither, 3 properties | 5.430 | 5.197 | 7.422 |
| wither, 10 properties | 11.920 | 11.039 | 14.959 |
| wither with named arguments, 3 properties | 6.275 | 6.264 | 10.127 |
| wither with named arguments, 10 properties | 14.559 | 14.510 | 23.488 |
| `clone()` with values / wither, 3 properties (8.5) | 0.854 | 0.920 | 1.051 |
| `clone()` with values / wither, 10 properties (8.5) | 0.428 | 0.468 | 0.537 |

Time over 15 paired rounds, median and 95% interval:

| Comparison | PHP | opcache | jit |
| --- | --- | ---: | ---: |
| wither / setter, 3 properties | 8.4 | 5.231 [4.839, 5.586] | 6.506 [5.866, 6.781] |
| wither / setter, 10 properties | 8.4 | 11.208 [9.852, 11.856] | 12.990 [12.144, 14.545] |
| `clone()` with values / wither, 3 properties | 8.5 | 0.961 [0.844, 1.112] | 1.103 [1.095, 1.167] |
| `clone()` with values / wither, 10 properties | 8.5 | 0.538 [0.485, 0.604] | 0.651 [0.624, 0.686] |

With OPcache on PHP 8.5, one update of an object of ten properties took
31 ns by setter, 348 ns by wither and 175 ns by `clone()` with new values.

A wither passes every property to the constructor again, so its cost grows with
the width of the object; `clone()` with new values copies the object and sets
only what changes, so its cost hardly depends on the width.

## Verdict

- H10a, **inconclusive**: the wither costs 5.2 to 5.4 times the setter without
  the JIT, inside the predicted 2–6, but 7.1 to 7.4 times under it, above the
  band; with ten properties it costs 11 to 15 times (at least 3 predicted).
  Nowhere near the refuting 1.5.
- H10b, **supported**: on PHP 8.5, `clone()` with new values costs 0.43 to 0.54
  of the wither for ten properties.

Recommendation: **amend the norm** (replication pending). §1.1 calls the cost of
immutability "small"; an update adds 1,150 to 4,900 instructions to what a
setter costs, and a pass of updates costs 4.6 to 23 times the setter's. That
stays small only where updates are few, which is the common case of a value
object. §1.1 can state that cost, and §5 can recommend
`clone($this, [...])` for withers of wide value objects once the ecosystem's
floor is PHP 8.5. Named arguments in the wither's constructor call add 19 to
61% to its extra cost (SE-03). No Devkit change.

## Deviations

- Exploratory lanes added before measurement: withers that pass the
  constructor's arguments by name, as §30 asks.
- The timing pilot of the `jit` mode ran before the JIT had compiled the loop,
  so the `jit` lanes timed fewer passes than the 250 ms target (3,221 on PHP
  8.4, 8,176 on 8.5); their ratios agree with the instruction ratios but are the
  least precise times of the set.
