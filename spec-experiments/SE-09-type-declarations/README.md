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

Instruction ratio of a steady pass, typed / untyped (200,000 calls or writes
per pass; PHP 8.4.28, with 8.5.13 in brackets where it differs by more than
0.02):

| Declaration | plain | opcache | jit |
| --- | ---: | ---: | ---: |
| scalar parameters and return type (`int`) | 1.214 (1.198) | 0.996 | 1.000 |
| union `int\|string` | 1.214 (1.198) | 1.030 | 1.125 |
| nullable `?int` | 1.214 (1.198) | 1.030 | 1.125 |
| class parameters (`Number`) | 1.464 | 1.382 | 2.841 (2.817) |
| typed property write (`int`) | 1.373 | 1.439 | 5.090 (4.999) |

Time ratio over 15 paired rounds, PHP 8.4, and time per call or write:

| Declaration | opcache | jit | ns untyped → typed, opcache / jit |
| --- | ---: | ---: | ---: |
| scalar | 1.092 [1.061, 1.122] | 1.016 [0.934, 1.045] | 22.4 → 24.4 / 5.4 → 5.4 |
| union | 1.133 [1.071, 1.155] | 1.008 [0.931, 1.047] | – |
| nullable | 1.151 [1.117, 1.169] | 0.989 [0.919, 1.054] | – |
| class | 1.233 [1.178, 1.256] | 2.480 [2.371, 2.576] | 38.7 → 47.6 / 13.9 → 34.3 |
| typed property write | 1.310 [1.252, 1.335] | 5.931 [5.571, 6.172] | 9.7 → 12.6 / 1.4 → 8.2 |

With OPcache, the scalar lane runs the same number of instructions with or
without types (263 and 264 per call); its time still differs by 9%, one of the
places where instructions and time disagree (PROTOCOL §8). A class type costs about 9 ns per call with OPcache and 20 ns
under the JIT; a typed property write about 3 ns with OPcache and 7 ns under
the JIT.

## Verdict

- H9a, **refuted in part**: scalar types cost nothing with OPcache or the JIT,
  21% in `plain` (predicted at most 5%).
- H9b, **refuted**: class types cost 1.38 to 2.84 times, above the 1.25 that
  refutes.
- H9c, **refuted**: a typed property write costs 1.37 to 5.09 times an untyped
  one.

Recommendation: **keep the norm** and state its price. The axiom of §1 stands:
types are required. §1 gains the measurement: in a loop made of calls, a class
type costs up to 20 ns per call and a typed property write up to 7 ns under the
JIT, while scalar types cost nothing once OPcache is on. The hot-lane guidance
(SE-04) then prefers fewer call boundaries in a measured loop, never fewer
types. No Devkit change.
