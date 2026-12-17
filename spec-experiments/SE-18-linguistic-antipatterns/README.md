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

Pending.

## Verdict

Pending.
