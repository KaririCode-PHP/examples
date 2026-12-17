# SE-07 · Does polymorphism cost in PHP what it costs in C++?

Status: preregistered on 2026-12-17 · Specification: §13.1, §14, §18 ·
Literature: Muratori (2023), Ousterhout (2018)

## Question

Muratori's critique of "clean code" measured, in C++, a polymorphic shape
hierarchy at about 1.5 times the cycles of a `switch`. The specification counts
a flat `match` once (§13.1) and prefers deep modules (§14); it states no
preference between polymorphism and a `match` on an enum. Does the C++ gap exist
in PHP, where every call and every branch runs through the engine?

## Hypotheses

- **H7a.** Polymorphic dispatch and a `match` on an enum differ by no more than
  10% in instructions per shape in every mode.
- **H7b.** A coefficient table indexed by the shape kind costs at most 85% of
  the polymorphic form.

## Decision rule

| Outcome | Condition | Consequence |
| --- | --- | --- |
| H7a supported | \|match / polymorphic − 1\| ≤ 0.10 in all modes | no performance reason to prefer `match` over polymorphism in PHP; the choice stays one of design (§14), now stated with evidence |
| H7a refuted | match / polymorphic ≤ 0.75 in at least two modes | a hot lane may prefer `match` or a table (the lane of SE-04) |
| H7b | as predicted, or not | reported; a table is a data-structure choice, not a style rule |

## Method

- Muratori's example: square, rectangle, triangle and circle, area = coefficient
  × width × height; 4,096 shapes in a fixed pseudo-random order; one pass sums
  the areas.
- Variants: `polymorphic` (an interface and four final readonly classes),
  `match-enum` (one final readonly class with a backed enum and a `match`),
  `switch` (the same data and a `switch`) and `table` (coefficients in an array
  indexed by the enum value).
- Instructions in the three modes on PHP 8.4 and 8.5; times in `opcache` and
  `jit` on PHP 8.4. Reference: `polymorphic`.

## Devkit path

None. The result is evidence for the text of §14 and §18.

## Results

Pending.

## Verdict

Pending.
