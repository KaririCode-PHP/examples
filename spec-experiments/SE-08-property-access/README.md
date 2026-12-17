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

Instruction ratio of a steady pass (500,000 reads per pass; PHP 8.4.28 and
8.5.13 differ by 0.05 at most):

| Comparison | plain | opcache | jit |
| --- | ---: | ---: | ---: |
| `private(set)` / `readonly` | 1.000 | 1.000 | 1.000 |
| plain property / `readonly` | 1.000 | 1.000 | 1.000 |
| `getValue()` / `readonly` | 2.482 – 2.527 | 2.414 | 3.941 |
| virtual get hook / query method | 0.919 – 0.921 | 0.914 – 0.916 | 7.583 |
| virtual get hook / `readonly` | 2.491 – 2.536 | 2.586 – 2.636 | 32.114 |

Time ratio over 15 paired rounds, PHP 8.4, and time per read:

| Comparison | opcache | jit |
| --- | ---: | ---: |
| `private(set)` / `readonly` | 0.989 [0.970, 0.999] | 1.027 [0.982, 1.063] |
| plain property / `readonly` | 1.025 [0.975, 1.055] | 1.039 [0.938, 1.084] |
| `getValue()` / `readonly` | 2.356 [2.299, 2.421] | 4.803 [4.547, 5.129] |
| virtual get hook / query method | 1.029 [0.952, 1.056] | 6.507 [6.234, 7.169] |

| Read | ns per read, opcache | ns per read, jit |
| --- | ---: | ---: |
| `readonly` property | 7.8 | 1.2 |
| `getValue()` | 18.5 | 6.0 |
| query method `double()` | 22.3 | 6.1 |
| virtual get hook `double` | 22.2 | 40.6 |

Under the JIT the get hook is slower than without it: 40.6 ns against 22.2 ns.

## Verdict

- H8a, **supported**: the three stored-property forms cost the same, to the
  instruction.
- H8b, **supported**: a getter costs 2.4 to 3.9 times a property read.
- H8c, **refuted**: a get hook costs what a query method costs without the JIT
  (0.92), and 7.6 times as much under it, beyond the 25% that refutes.

Recommendation: **amend the norm** (replication pending). §18's rule against
`getX()` accessors is also the fast choice, and §18 can say so. §30, which
offers a get hook for derived values in non-readonly classes, gains one line:
under the tracing JIT a get hook costs about 7 times the query method that
computes the same value, so code a declared benchmark lane measures uses the
method. Devkit mechanism: the advisory list of SE-05 (hooked property reads in
a lane's files).
