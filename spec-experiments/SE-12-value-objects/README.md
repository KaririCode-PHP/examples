# SE-12 · Do value objects cost much on the way through?

Status: preregistered on 2026-12-17 · Specification: §6, §18 (primitive
obsession) · Literature: Minsky; Wlaschin; Evans

## Question

§6 makes illegal states unrepresentable with value objects, and §18 forbids
primitive obsession on public APIs. A value object adds an allocation and a
property read to each hop. When validation runs once in both designs, what does
the object itself cost?

## Hypothesis

Carrying an `EmailAddress` value object through five method hops costs at most
15% more instructions than carrying the validated string, in every mode.

## Decision rule

| Outcome | Condition | Consequence |
| --- | --- | --- |
| Supported | value-object / primitive ≤ 1.15 in all modes | no performance objection to §6; the measurement is cited |
| Refuted | ≥ 1.30 in any mode | §6 states the cost; it stands on its safety reasons |
| Inconclusive | otherwise | report |

## Method

- `case.php`, 10,000 addresses per pass, validated once at entry with
  `filter_var(…, FILTER_VALIDATE_EMAIL)` in both variants, then passed through
  five methods and measured at the end.
- Variants: `primitive` and `value-object` (a final readonly class whose
  constructor validates).
- Instructions in the three modes on PHP 8.4 and 8.5; times in `opcache` and
  `jit` on PHP 8.4. Reference: `primitive`.

## Devkit path

None. Evidence for §6.

## Results

Pending.

## Verdict

Pending.
