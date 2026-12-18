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

10,000 addresses per pass, each validated once with `filter_var()` in both
variants:

| Measure | plain | opcache | jit |
| --- | ---: | ---: | ---: |
| instruction ratio, value object / string, PHP 8.4 | 1.093 | 1.100 | 1.105 |
| instruction ratio, PHP 8.5 | 1.094 | 1.100 | 1.104 |
| instructions the value object adds per address, PHP 8.4 | 1,206 | 1,262 | 1,230 |
| time ratio, PHP 8.4, 15 paired rounds | – | 1.133 [1.091, 1.159] | 1.127 [1.050, 1.141] |
| ns per address, string → value object | – | 1,165 → 1,323 | 1,058 → 1,195 |

The string variant runs 11,800 to 12,900 instructions per address, most of them
in the validation. The object adds its allocation, a constructor call whose
argument is passed by name, as §30 asks (SE-03 shows what that costs on a call
the compiler cannot resolve), and a property read at the end.

## Verdict

**Supported**: the value object costs 9 to 10% more instructions, within the
predicted 15%, in every mode and on both builds; in time 13%, about 140 ns per
address.

Recommendation: **keep the norm**. §6 and §18's rule on primitive obsession
can cite the measurement: once input is validated, the object that carries the
guarantee costs about 140 ns per value here, against the about 1 µs the
validation costs in either design. No Devkit change.
