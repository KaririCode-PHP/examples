# SE-18 · Which names contradict their declared types?

Status: preregistered on 2026-12-17 · Specification: §16, §18, §29.2 ·
Literature: Arnaoudova et al. (2016), Fakhoury et al. (2018), Høst and Østvold
(2009), Butler et al. (2010)

## Question

A linguistic antipattern is a name that promises something its code does not do
(Arnaoudova et al., 2016). §18 forbids one, the accessor over stored state.
Several others are visible from the declaration alone, without reading the
body, so a tool could find them with no false alarm. Which occur in the
ecosystem, and which can a tool flag reliably?

## Detectors

Applied to declarations with a declared type; the predicate prefixes are those
of §16.1.

| Id | Name says | Declaration says | Arnaoudova's family |
| --- | --- | --- | --- |
| L1 | a question (`isX`, `hasX`, `canX`, `shouldX`, `wasX`, `needsX`) | returns something other than `bool` (and not `void`) | says more than it does |
| L2 | a question | returns `void` | says more than it does |
| L3 | `getX` | returns `void` | says more than it does |
| L4 | `setX` | returns a value other than `void`, `self`, `static` or `$this`'s class | does more than it says |
| L5 | a conversion (`toX`, `asX`) | returns `void` | says more than it does |
| L6 | a boolean property (`$isX`, `$hasX`…) | typed other than `bool` | contains more than it says |
| L7 | many (a plural noun as last word) | a property typed `int`, `float`, `bool` or `string` | says many but contains one |

Fluent setters (L4 returning `self` or `static`) are counted apart, as
information.

## Hypotheses

- **H18a, precision.** For each detector, at least 90% of its findings are true
  antipatterns on review: a reader who knew only the name would expect a
  different kind of result than the declaration gives.
- **H18b, prevalence.** Each detector fires on at most 0.5% of the declarations
  it applies to.

## Decision rule

| Outcome | Condition | Consequence |
| --- | --- | --- |
| Rule | precision ≥ 90% | propose it as a conformance rule of §29.2, checked by Devkit, whatever its prevalence |
| Advisory | precision below 90% | a review hint only |
| Priority | prevalence above 0.5% | the rule comes with a baseline, as §13.2 allows for complexity |

## Method

- Corpus and inventory: those of SE-17.
- Review: every finding when a detector has 40 or fewer, otherwise 40 chosen
  with Python's `random.Random(20261217).sample`. Each is labelled true or
  false positive by the criterion of H18a, with a one-line reason, in
  `data/review.csv`.
- Plural nouns: the last word, when lemminflect 0.2.3 gives it a noun lemma
  different from itself.

## Devkit path

A detector kept as a rule becomes part of a `naming:lint` check over the same
inventory, with the reason written into the finding, and enters §29.2.

## Results

| Detector | Examined | Findings | Prevalence | Reviewed | True positives | Precision |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| L1 question returns a non-boolean | 730 | 12 | 1.64% | 12 | 12 | 100% |
| L2 question returns `void` | 730 | 0 | 0% | – | – | – |
| L3 `getX` returns `void` | 231 | 0 | 0% | – | – | – |
| L4 `setX` returns a value | 68 | 20 | 29.41% | 20 | 20 | 100% |
| L5 conversion returns `void` | 111 | 0 | 0% | – | – | – |
| L6 boolean-named property, other type | 88 | 5 | 5.68% | 5 | 5 | 100% |
| L7 plural name, single scalar | 1,342 | 215 | 16.02% | 40 | 9 | 22% |

Every reviewed finding, with its verdict and reason, is in `data/review.csv`.

- **L1**: `isNull()` and `isNotNull()` that return SQL text (`kariricode/database`,
  a query-builder idiom), three `isInteger()`-style rule builders returning
  `self` (`kariricode/dotenv`), five `shouldSample()` returning a
  `SamplingResult` (the name OpenTelemetry's specification uses), and two
  `canEarlyBind…()` returning a three-way status enum.
- **L4**: seven `setMultiple(): bool` and two `setTagged(): bool`, shaped by
  PSR-16; four Redis commands (`setNx`, `setRange`); four
  `setTransactionIsolationSql(): string` that build SQL; three private parser
  methods that compute a value. 27 more setters are fluent and were not counted.
- **L6**: five properties named `$isRetriable`, `$isCancelled` or `$isTypeOf`
  that hold a predicate closure.
- **L7**: most plurals are counts made clear by a quantity word or a unit
  (`$maxAttempts`, `$timeoutSeconds`, `$lineBytes`); the true cases are bare
  plurals holding a count (`$attempts`, `$hits`, `$placeholders`).

## Verdict

- **L1, L4 and L6 meet the precision rule** (100% of their findings are true
  antipatterns) and **exceed the prevalence threshold** (1.6%, 29% and 5.7%).
  Recommendation: **propose them as conformance rules** (§29.2), with a baseline
  for today's findings and an exemption, recorded with its reason, for a name
  that an implemented vendor interface, a protocol's command or an external
  specification imposes: 16 of the 37 findings (PSR-16, Redis, OpenTelemetry).
- **L2, L3 and L5 found nothing**, so their precision could not be measured. A
  question cannot be answered by `void`, so they can join the same check as
  preventive rules at no cost; that is a judgment, not a result of this run.
- **L7 fails the precision rule** (22%): an advisory at most, or a narrower
  rule for bare plurals typed `int`.
- H18b, as a whole, **refuted**: the ecosystem has more names that contradict
  their types than predicted, concentrated in builders and setters.
