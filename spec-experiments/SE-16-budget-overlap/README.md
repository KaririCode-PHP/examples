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

Run on 2026-12-17 over the `src/` of 58 repositories (their commits are in
`data/corpus.json`; the per-method values in `data/methods.csv`): 15,250 methods
with a body.

| Pair | Spearman's ρ |
| --- | ---: |
| cyclomatic – lines of code | 0.744 |
| cognitive – cyclomatic | 0.965 |
| cognitive – lines of code | 0.757 |
| cognitive – nesting | 0.860 |
| cyclomatic – nesting | 0.813 |
| cognitive – cyclomatic, lines of code held fixed | 0.919 |

Above the budgets of §13: 14 methods above the cyclomatic budget, 21 above the
cognitive one, 10 above both. Nineteen of the 25 are in the parser, most of
them already in its baseline.

| Overlap of the breach sets | Share |
| --- | ---: |
| above the cognitive budget that are also above the cyclomatic one | 0.48 (10/21) |
| above the cyclomatic budget that are also above the cognitive one | 0.71 (10/14) |

The two metrics rank methods almost the same way, and still disagree at the
budgets. The 11 methods only the cognitive budget flags nest their branches
(nesting 2 or 3). The 4 only the cyclomatic budget flags are flat: the parser's
`PrettyPrinter::callee` has a cyclomatic complexity of 12 and a cognitive
complexity of 3, because it is one chain of nine `||` that cognitive complexity
counts once, as Campbell's definition does, and McCabe counts nine times.

`data/report.md` also lists every method above a budget and an exploratory
comparison of the top 5% of each metric.

## Verdict

- H16a, supported: ρ = 0.744, inside 0.4–0.8.
- H16b, supported: ρ = 0.965, and 0.919 with size held fixed.
- H16c, refuted: 48% of the cognitive breaches are cyclomatic breaches, below
  the predicted 70%.

Under the decision rule the budgets are **distinct** (an overlap below 70% in
one direction). Recommendation: **keep the norm**. §13 keeps both budgets, and
can now say why with data: the cognitive budget catches nested logic the
cyclomatic one misses, and the cyclomatic budget catches flat chains of
conditions, each a test path, that read easily. Devkit keeps both checks.
Limit: the breach sets are small (25 methods), because the ecosystem already
enforces the budgets; the correlations rest on 15,250 methods.
