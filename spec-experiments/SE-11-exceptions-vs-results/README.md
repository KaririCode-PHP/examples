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

Pending.

## Verdict

Pending.
