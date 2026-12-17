# SE-14 · Which other loops cost the square of their data?

Status: preregistered on 2026-12-17 · Specification: §13.3 · Literature: Olivo
et al. (2015), Jin et al. (2012), Devkit ADR-027 and SPEC-015

## Question

§13.3 has three rules, KC-PERF-001 to 003, each a redundant traversal proved by
measurement. PHP has other forms of the same shape, several of them produced by
the specification's own preferred style (immutable rebuilds with the spread
operator). Which of them pass the same proof, and which do not?

## Candidates

| Id | Flagged form | Remedy |
| --- | --- | --- |
| C1 | `array_unshift($a, $x)` in a loop | append, then `array_reverse()` once |
| C2 | `$s = substr($s, $k)` consuming a string in a loop | an offset that moves forward |
| C3 | `in_array($x, array_keys($map))` in a loop | `isset($map[$x])` |
| C4 | `array_splice($q, 0, 1)` draining a queue | an index that moves forward |
| C5 | `$a = [...$a, $x]` in a loop | `$a[] = $x` |
| C6 | `$a = $a + [$k => $v]` in a loop | `$a[$k] = $v` |
| C7 | `$s = $s . $x` in a loop | `$s .= $x` |
| K1 | control: `count($a)` in a `for` condition (E-067: linear) | none |
| K2 | control: `$a = array_merge($a, $b)` (KC-PERF-002, proved) | `array_merge(...$parts)` |

## Hypothesis and decision rule

The proof of §13.3, unchanged. A candidate is **proved** when, in `plain`,
`opcache` and `jit`, its flagged form has `e ≥ 1.8` at both doublings
(`n = 1,000, 2,000, 4,000`) and its remedy `e ≤ 1.2` (`n = 8,000, 16,000,
32,000`). It is **rejected** when any flagged exponent is below 1.2 in any mode,
and **undecided** otherwise.

| Outcome | Consequence |
| --- | --- |
| Proved | proposed as a new rule (KC-PERF-004 and on) for §13.3, with its fixtures ready for Devkit |
| Rejected | not a rule; if it is quadratic in one mode only, that is reported |
| Undecided | not a rule; replicate |

The controls validate the harness: K1 must be rejected and K2 proved, or the
whole experiment is void.

## Method

- One directory per candidate, `flagged.php` and `clean.php`, in the layout of
  Devkit's `tests/Fixtures/performance/<rule>/`; usage
  `php <file> <passes> <n> <variant>`.
- PHP 8.4 in the three modes; PHP 8.5 repeats the proved candidates.

## Devkit path

A proved candidate is ported to Devkit as it is: the two fixtures, a scanner
rule in `resources/quality/perf-audit.php` that follows the array by its access
path, a manifest entry under `rules.performance`, and the proof run by CI.

## Results

Exponents of a steady pass under the proof of §13.3: flagged forms at
n = 1,000, 2,000 and 4,000, remedies at 8,000, 16,000 and 32,000, PHP 8.4.28.
The lowest and highest of the six flagged exponents (two doublings, three
modes) and the same for the remedy; every flagged and clean pair printed the
same checksum (`data/equivalence.json`). Instruction counts per size are in
`data/report.md`.

| Id | Flagged form | Flagged e | Remedy e | Under §13.3 |
| --- | --- | --- | --- | --- |
| C1 | `array_unshift()` in a loop | 1.97 – 1.99 | 1.01 – 1.04 | proved |
| C2 | `$s = substr($s, 1)` in a loop | 1.10 – 1.37 | 1.00 – 1.01 | rejected |
| C3 | `in_array($k, array_keys($map))` in a loop | 2.05 – 2.09 | 1.01 – 1.02 | proved |
| C4 | `array_splice($q, 0, 1)` in a loop | 1.97 – 1.99 | 1.00 | proved |
| C5 | `$a = [...$a, $x]` in a loop | 1.92 – 1.96 | 1.01 – 1.02 | proved |
| C6 | `$a = $a + [$k => $v]` in a loop | 1.94 – 1.98 | 1.01 – 1.02 | proved |
| C7 | `$s = $s . $x` in a loop | 1.15 – 1.42 | 1.00 | rejected |
| K1 | control: `count()` in a `for` condition | 0.96 – 1.00 | 1.00 | rejected, as expected |
| K2 | control: KC-PERF-002 | 1.90 – 1.96 | 1.01 – 1.02 | proved, as expected |
| K3 | control: KC-PERF-003 | 1.97 – 1.99 | 1.00 | proved, as expected |

PHP 8.5.13 repeated every proved form and every proved control in the three
modes, with exponents within 0.01 of PHP 8.4's.

C2 and C7 do copy the string on every iteration: their exponents rise with n
(C7 under the JIT from 1.21 to 1.42). The copy is a `memcpy`, a few instructions
per 16 or 32 bytes, so at these sizes the constant work of an iteration still
dominates it. Both are quadratic for long strings and stay below the proof of
§13.3 at its fixed sizes.

## Verdict

- The controls behave as they must (K1 rejected, K2 and K3 proved), so the
  harness reproduces the proof of §13.3.
- **Proved: C1, C3, C4, C5 and C6**, on PHP 8.4 and 8.5, in all three modes.
  Recommendation: **propose a norm** for each, as KC-PERF-004 to 008, with the
  two fixtures of its folder ready for Devkit's `tests/Fixtures/performance/`.
  SE-15 orders them by the code they find; C5 is the spread form of KC-PERF-002,
  which matches `array_merge()` only.
- **Rejected: C2 and C7** under §13.3, though their exponents rise with n. Not
  rules; a hint at most, for loops over long strings.
- Added after preregistration: C8, a queue drained by `array_shift()`, turned
  out to be KC-PERF-003 itself and became the control K3 (see Deviations).

## Deviations

- The candidate C8 (`array_shift()` drain) was added after the preregistration
  and, on reading Devkit's scanner, found to be the existing rule KC-PERF-003;
  it was renamed K3 and kept as a control before any measurement.
- Each fixture also returns a checksum, printed at the end, so the flagged and
  clean forms can be checked to compute the same result; Devkit's fixtures
  return nothing.
