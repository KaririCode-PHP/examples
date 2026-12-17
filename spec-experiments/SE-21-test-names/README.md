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

Pending.

## Verdict

Pending.
