# SE-15 · Which of the candidate forms does the ecosystem contain?

Status: preregistered on 2026-12-17 · Specification: §13.3 · Depends on SE-14

## Question

A rule earns its maintenance by the code it finds. For each form SE-14 proves,
and for the three rules in force, how many occurrences are in the `src/` of the
public KaririCode-PHP repositories?

## Hypothesis

Descriptive. The scanner, run on the three rules in force, must find the same
kind of loops Devkit's `perf:audit` reported on 2026-12-11 (9 findings in 4
repositories, proof checklist E20), adjusted for the changes since; the counts
for the proved candidates are reported per repository.

## Decision rule

| Outcome | Consequence |
| --- | --- |
| A proved candidate with occurrences | high priority for Devkit; the findings go to each repository's audit baseline or are fixed |
| A proved candidate with none | adopted as a preventive rule at low priority |

## Method

- Corpus: the `src/` of every public repository of the KaririCode-PHP
  organisation at its default branch on the run date; the list and the commit
  of each repository are recorded.
- `scan.php`, built on nikic/php-parser 5, follows Devkit's scope rules: a loop
  is its body and, for `while` and `do`, its condition; an array is followed by
  its access path only.

## Devkit path

The scanner rules found here are the ones a proved candidate brings to
`perf:audit`.

## Results

Pending.

## Verdict

Pending.
