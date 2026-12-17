# SE-09 · What is the price of "Type-Safety > Performance Raw"?

Status: preregistered on 2026-12-17 · Specification: §1 (axiom), §11 ·
Literature: parser ADR-022 (class type checks cost 8% of its instructions under
the JIT)

## Question

The axiom puts type safety above raw performance, and the parser kept its
native types when removing them was offered. The specification states the
priority but not the price. How much do native type declarations cost per call
and per property write?

## Hypotheses

- **H9a.** Scalar parameter and return types cost at most 5% more instructions
  per call than no types, in every mode.
- **H9b.** Class-typed parameters cost at most 10% more without the JIT and at
  most 15% more with it.
- **H9c.** A typed property write costs at most 10% more than an untyped one.

## Decision rule

| Outcome | Condition | Consequence |
| --- | --- | --- |
| Supported | H9a, H9b and H9c hold | the axiom's price is small; §1 cites the measurement |
| Refuted | class types ≥ 1.25 in any mode | the price is real in call-heavy loops; the axiom stands, and the hot-lane guidance prefers fewer call boundaries to fewer types |
| Inconclusive | otherwise | report |

## Method

- `case.php`, 200,000 calls per pass of a function of three parameters.
  Variants: `untyped`, `scalar`, `class`, `union` (`int|string`) and `nullable`
  (`?int`); and 200,000 writes per pass for `prop-untyped` and `prop-typed`.
- Instructions in the three modes on PHP 8.4 and 8.5; times in `opcache` and
  `jit` on PHP 8.4. References: `untyped` and `prop-untyped`.

## Devkit path

None: types stay required. The result is evidence for §1.

## Results

Pending.

## Verdict

Pending.
