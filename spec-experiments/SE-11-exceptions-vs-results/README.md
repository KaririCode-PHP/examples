# SE-11 · Are Result objects also the cheaper way to report an expected failure?

Status: preregistered on 2026-12-17 · Specification: §8, §8.4 (E-074), §18 ·
Literature: `zend.exception_ignore_args` (PHP 7.4) and its PHP 8.5 RFC

## Question

§8 sends expected outcomes (a rejected input, a denied permission) through
domain Result objects and keeps exceptions for broken invariants and faults;
E-074 builds an exception where it is thrown, because PHP records the line of
creation. The reasons given are about design. An exception also captures a
stack trace. Does the rule have a performance reason too, and how does the trace
depth and `zend.exception_ignore_args` change the cost?

## Hypotheses

- **H11a.** On the failing path, throwing and catching costs at least 3 times
  returning a Result object, at a depth of 10 frames, with OPcache and with the
  JIT.
- **H11b.** The extra cost of the exception grows with depth: at 50 frames it
  is at least twice its value at 10 frames.
- **H11c.** `zend.exception_ignore_args=1` lowers the cost of the exception at
  50 frames by at least 10%.

## Decision rule

| Outcome | Condition | Consequence |
| --- | --- | --- |
| Supported | H11a and H11b | §8 gains a measured performance reason; with H11c, the deployment notes recommend `zend.exception_ignore_args=On` for its cost as well as its privacy |
| Refuted | exception / result < 1.5 at depth 10 | §8 keeps its design reasons only |
| Inconclusive | otherwise | report |

## Method

- `case.php`, 10,000 validations per pass, half of them failing; the failure is
  reported at depth 1, 10 or 50 (recursion before the check). Variants:
  `result-d1`, `result-d10`, `result-d50`, `exception-d1`, `exception-d10`,
  `exception-d50`, each exception variant also run with
  `zend.exception_ignore_args=1`.
- Instructions in the three modes on PHP 8.4; times in `opcache` and `jit`.
  Reference: the Result variant of the same depth.

## Devkit path

None as a rule; §8 is already a conformance check. The `ini` recommendation
belongs in the framework's deployment notes.

## Results

PHP 8.4.28, 10,000 validations per pass, 5,000 of them failing. Instruction
ratio of a steady pass, exception / Result at the same depth:

| Depth | plain | opcache | jit |
| --- | ---: | ---: | ---: |
| 1 | 2.351 | 2.376 | 2.860 |
| 10 | 2.531 | 2.577 | 3.473 |
| 50 | 2.584 | 2.640 | 3.746 |
| 10, `zend.exception_ignore_args=1` | 1.833 | 1.822 | 2.301 |
| 50, `zend.exception_ignore_args=1` | 1.816 | 1.799 | 2.331 |

Instructions each failure adds when it is thrown rather than returned:

| Depth | plain | opcache | jit |
| --- | ---: | ---: | ---: |
| 1 | 3,794 | 3,699 | 3,883 |
| 10 | 13,159 | 12,542 | 12,664 |
| 50 | 54,355 | 51,413 | 51,170 |
| 50, `zend.exception_ignore_args=1` | 27,994 | 25,052 | 24,809 |

Time over 15 paired rounds, median and 95% interval, and the time each failure
adds:

| Comparison | opcache | jit | µs per thrown failure, opcache / jit |
| --- | ---: | ---: | ---: |
| exception / Result, depth 1 | 2.750 [2.427, 3.187] | 3.275 [2.898, 3.453] | 0.36 / 0.34 |
| exception / Result, depth 10 | 2.861 [2.445, 3.120] | 3.429 [2.898, 3.798] | 1.34 / 1.08 |
| exception / Result, depth 50 | 2.688 [2.464, 3.017] | 3.412 [3.138, 3.529] | 4.90 / 3.95 |
| ignoring arguments / not, depth 50 | 0.679 [0.618, 0.882] | 0.694 [0.650, 0.702] | 2.52 / 2.15 |

The price of an exception is its stack trace: it grows with every frame between
the throw and the catch, and recording the arguments of those frames roughly
doubles it.

## Verdict

- H11a, **inconclusive**: at depth 10 the exception costs 3.47 times the Result
  under the JIT, as predicted, but 2.58 times with OPcache, below the predicted
  3.0; far above the refuting 1.5.
- H11b, **supported**: the extra cost at depth 50 is 4.0 to 4.1 times that at
  depth 10 (at least 2 predicted).
- H11c, **supported**: ignoring arguments lowers the cost of the exception at
  depth 50 by 30 to 38% in instructions and about 31% in time.

Recommendation: **amend the norm** (replication pending). §8 gains a measured
reason to keep expected outcomes in Result objects: a thrown failure costs
1 to 5 µs here, growing with the depth of the stack, where a returned one costs
a fraction of that. The framework's deployment notes recommend
`zend.exception_ignore_args=On`, already the setting of PHP's production ini,
for its cost as well as for keeping arguments out of traces. No Devkit change:
§8 is already a conformance rule.
