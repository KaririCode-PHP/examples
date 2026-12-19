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

Run on 2026-12-17 over the `src/` of 58 public repositories (3,352 PHP files,
all parsed; two repositories, `saml` and `validation`, have no `src/`). The
candidate rules ran with `scan.php`; the rules in force with Devkit's own
`resources/quality/perf-audit.php` at `b9e8c91`. Commits and every finding are in
`data/prevalence.json` and `data/report.md`.

| Rule | Proved (SE-14) | Findings | Repositories |
| --- | --- | ---: | --- |
| C1 `array_unshift()` in a loop | yes | 3 | devkit (2), parser (1) |
| C2 `$s = substr($s, …)` in a loop | no | 2 | dataflow, webhook |
| C3 `in_array(…, array_keys(…))` in a loop | yes | 0 | – |
| C4 `array_splice($q, 0, …)` in a loop | yes | 0 | – |
| C5 `$a = [...$a, …]` in a loop | yes | 36 | 11 repositories: parser (13), orm (7), class-discovery (6), redis (2), devkit (2), configurator, event-dispatcher, graphql, hateoas, logging, template |
| C6 `$a = $a + [...]` in a loop | yes | 0 | – |
| C7 `$s = $s . …` in a loop | no | 0 | – |
| KC-PERF-001 to 003 (in force) | yes | 0 | – |

The rules in force find nothing today. Of the 9 findings of 2026-12-11 (proof
checklist E20, Devkit 1.7.0), 6 were in `kariricode/query`, now archived and
outside the corpus; for the other three, Devkit's scanner at `b9e8c91` reports
nothing in `orm`, `async` and `eventloop` at today's commits.

C5 is what remains of the accumulation KC-PERF-002 forbids, written with the
spread operator. A typical finding, in `orm`'s bulk insert:

```php
foreach ($chunk as $rowIdx => $entity) {
    $rowBindings = self::rowBindings(...);
    $bindings = [...$bindings, ...$rowBindings];
}
```

The rule is syntactic. At least one of the 36 is a false positive: in the
parser's `PhpParser.php` line 1594 the assignment is followed by `break`, so it
runs once per loop; such cases go to the audit baseline with their reason.

## Verdict

The descriptive check holds: each of the 9 findings of E20 is accounted for,
and the candidate scanner finds its forms exactly where SE-14's fixtures put
them and nowhere in their clean forms.

- **C5: high priority.** Proved quadratic and present 36 times in 11
  repositories; the spread form evades KC-PERF-002. Recommendation: **propose a
  norm**, either a new rule or KC-PERF-002 extended to `$path = [...$path, ...]`.
- **C1: high priority.** Proved and present 3 times in 2 repositories.
- **C3, C4, C6: preventive, low priority.** Proved, with no finding today.
- **C2:** not proved under §13.3, yet present twice on buffers that grow with
  their input (`webhook`'s `HttpStream`, `dataflow`'s `JsonSource`). Reported
  to those components as an observation, not as a rule.
