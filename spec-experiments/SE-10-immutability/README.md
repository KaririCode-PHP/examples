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

Pending.

## Verdict

Pending.
