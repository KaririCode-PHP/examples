# SE-21 · How are tests named, and do their names state a behaviour?

Status: preregistered on 2026-12-17 · Specification: §19 · Literature: Wu and
Clause (2020), Newman et al. (2020)

## Question

§19 says how to test and how much, not how to name a test. When a test fails,
its name is the first thing a developer reads; a descriptive name states the
scenario and the expected outcome (Wu and Clause, 2020). How does the ecosystem
name its tests?

## Hypotheses

- **H21a, no convention.** No single style covers more than 80% of test
  methods, and at least a quarter of the repositories mix two or more styles.
- **H21b, behaviour.** At least 30% of test names do not state an outcome.

Styles: `testCamelCase`, `test_snake_case`, a `#[Test]` attribute (or `@test`)
with a camelCase name, and the same with a snake_case name.

A name states an outcome when, after a leading `test` is removed, it has three
or more words and one of them is a verb in the third person singular (by
lemminflect 0.2.3, the `VBZ` form of a verb: `rejects`, `returns`, `keeps`) or
one of `should`, `must`, `cannot`, `never`, `always`, `fails`, `passes`, `throws`.

## Decision rule

| Outcome | Condition | Consequence |
| --- | --- | --- |
| No convention | H21a holds | propose a naming rule for §19: one style for the ecosystem |
| Names without outcomes | H21b holds | the rule asks a test name to state the behaviour, subject and outcome, with the condition when there is one; Devkit lists names without an outcome as hints |
| Neither | both fail | no change |

## Method

- Corpus: the `tests/` of the 58 repositories of SE-15, at the same commits.
- A test method is a public, non-static method of a class whose name ends in
  `Test`, whose name starts with `test` or which carries `#[Test]` or `@test`.

## Devkit path

A naming rule for tests becomes a conformance check on `tests/`; the outcome
proxy stays a hint, since a short name can still be clear.

## Results

14,236 test methods in the `tests/` of 58 repositories.

| Style | Tests | Share |
| --- | ---: | ---: |
| `testCamelCase` | 8,318 | 58.4% |
| `#[Test]` with a camelCase name | 5,917 | 41.6% |
| `#[Test]` with a snake_case name | 1 | 0.0% |

| Measure | Value | Threshold |
| --- | ---: | ---: |
| H21a largest style | 58.4% | ≤ 80% |
| H21a repositories mixing styles | 91% (53/58) | ≥ 25% |
| H21b names without an outcome | 16.0% (2,275/14,236) | ≥ 30% |

Fourteen repositories give a second style 5% or more of their tests. A test
name has a median of seven words (quartiles six and nine).

## Verdict

- H21a, **supported**: two styles split the ecosystem, and almost every
  repository mixes them.
- H21b, **refuted**: 84% of test names already state an outcome.

Recommendation: **propose a norm** for §19 that fixes one style. The data do
not choose it: `testCamelCase` is the majority, while `#[Test]` without the
prefix is what PHPUnit's attributes make possible and drops a word that
carries no meaning. The author decides; Devkit then checks the style in
`tests/`. No rule on outcomes is needed: the ecosystem already writes them.
