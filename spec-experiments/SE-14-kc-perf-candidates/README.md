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

Pending.

## Verdict

Pending.
