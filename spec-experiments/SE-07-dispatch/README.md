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

Instruction ratio of a steady pass to `polymorphic` (4,096 shapes per pass;
PHP 8.4.28 and 8.5.13 differ by 0.01 at most):

| Variant | plain | opcache | jit |
| --- | ---: | ---: | ---: |
| `match-enum` | 1.095 – 1.106 | 1.172 | 0.918 – 0.920 |
| `switch` on the enum's value | 0.783 – 0.792 | 0.857 | 0.368 – 0.370 |
| `table` of coefficients | 0.826 – 0.835 | 0.898 | 0.410 |

Time ratio over 15 paired rounds, PHP 8.4, and time per shape:

| Variant | opcache | jit | ns per shape, opcache / jit |
| --- | ---: | ---: | ---: |
| `polymorphic` | 1 | 1 | 39.1 / 22.0 |
| `match-enum` | 1.083 [0.985, 1.106] | 0.924 [0.890, 0.965] | 42.3 / 20.4 |
| `switch` | 0.830 [0.774, 0.860] | 0.408 [0.398, 0.431] | 32.3 / 9.1 |
| `table` | 0.745 [0.719, 0.821] | 0.408 [0.394, 0.414] | 29.6 / 9.0 |

A `match` on enum cases compiles to one `FETCH_CLASS_CONSTANT` and one
`CASE_STRICT` per arm, tried in order (OPcache's optimizer dump), so it does not
beat a method call; a `switch` on the backed integer and a table indexed by it
do, by a factor of 2.4 under the JIT.

## Verdict

- H7a, **inconclusive**: `match` costs 10 to 17% more than polymorphism without
  the JIT and 8% less under it, outside the ±10% band in `opcache`, and nowhere
  near the refuting 0.75.
- H7b: the table costs 0.41 of the polymorphic form under the JIT and 0.83 in
  `plain`, as predicted, but 0.90 with OPcache, above the predicted 0.85.

Recommendation: **no change** to §14 or §18. In PHP, polymorphism is not the
slow choice Muratori measured in C++: a `match` on an enum costs about the same,
and choosing between them stays a design decision. Where a declared hot lane
needs speed, the gain comes from dispatching on an integer (a `switch` on the
backed value, or a table), which is a data-structure choice, not a style rule.
