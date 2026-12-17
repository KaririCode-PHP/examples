# SE-08 · Is reading a property the fast choice §18 makes it look?

Status: preregistered on 2026-12-17 · Specification: §18, §30 · Literature:
property hooks RFC, property hook improvements RFC, Tideways (2024)

## Question

§18 forbids zero-argument `getX()` accessors over stored state and asks for
`public readonly`, `private(set)` or an interface property; derived values are
named queries or, in a non-readonly class, a get hook (§30). Is the readable
form also the cheaper one, and does a hook cost what a method costs?

## Hypotheses

- **H8a.** Reading a `public readonly`, a `private(set)` and a plain public
  property cost the same within 5%.
- **H8b.** A `getValue()` method costs at least 1.5 times a property read.
- **H8c.** A virtual get hook and a query method that compute the same value
  differ by no more than 10%.

## Decision rule

| Outcome | Condition | Consequence |
| --- | --- | --- |
| Supported | H8a, H8b and H8c hold in all modes | §18 is also the fast choice; hooks or methods are chosen by design |
| Refuted | H8b fails (getter < 1.2×) or H8c differs by more than 25% | the text of §18 and §30 says which form costs more, with the numbers |
| Inconclusive | otherwise | report |

## Method

- `case.php`, 500,000 reads per pass. Variants: `readonly-property`,
  `private-set`, `plain-property`, `getter-method`, `virtual-hook` (a get hook
  computing twice a stored value) and `query-method` (a method computing the
  same).
- Instructions in the three modes on PHP 8.4 and 8.5; times in `opcache` and
  `jit` on PHP 8.4. References: `readonly-property` for H8a and H8b,
  `query-method` for H8c.

## Devkit path

None new: §18's accessor rule is already a conformance check.

## Results

Pending.

## Verdict

Pending.
