# SE-16 · Do the two complexity budgets flag the same methods?

Status: preregistered on 2026-12-17 · Specification: §13, §13.1 · Literature:
Landman et al. (2016), Gil and Lalouche (2017), Muñoz Barón et al. (2020),
Peitek et al. (2021)

## Question

§13 sets two budgets per method, cyclomatic ≤ 10 and cognitive ≤ 15, and
explains why both: one proxies test effort, the other readability. The
literature finds cyclomatic complexity only moderately correlated with size at
method level, and warns that many metrics are proxies for size. In this
ecosystem, do the two budgets flag different methods, or is one of them
redundant?

## Hypotheses

- **H16a.** Spearman's ρ between cyclomatic complexity and lines of code lies
  between 0.4 and 0.8.
- **H16b.** ρ between cognitive and cyclomatic complexity is at least 0.7.
- **H16c.** Of the methods above the cognitive budget, at least 70% are also
  above the cyclomatic one.

## Decision rule

| Outcome | Condition | Consequence |
| --- | --- | --- |
| Redundant | both breach sets overlap by at least 90% each way | §13 could keep one budget; Devkit runs one check |
| Distinct | overlap below 70% in either direction | §13 keeps both, now with the measurement |
| In between | otherwise | §13 keeps both; report |

## Method

- Corpus: the same as SE-15.
- Per method: cyclomatic complexity and nesting counted as §13.1 counts them,
  parameters, lines of code without blank and comment lines, and cognitive
  complexity as `tomasvotruba/cognitive-complexity` computes it.
- Rank correlations, and partial correlations controlling for lines of code
  (Gil and Lalouche).

## Devkit path

`kcode complexity` and the PHPStan rule both read their budgets from the
manifest; a redundant budget would leave the manifest and its check.

## Results

Pending.

## Verdict

Pending.
