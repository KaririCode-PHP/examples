# SE-22 · How many conditions are hard to read, and do the budgets see them?

Status: preregistered on 2026-12-17 · Specification: §13, §14, §25 ·
Literature: Ajami et al. (2019), Baron et al. (2024), Baron and Feitelson
(2026), Campbell (2018), Cates et al. (2021)

## Question

The specification asks for guard clauses (§14, §25) and caps complexity per
method (§13), but says nothing about the shape of one condition. Cyclomatic
complexity adds one per `&&` or `||`; cognitive complexity adds one per run of
the same operator, so a chain of six `&&` counts once. Developers take longer
over conditions with more negations, double negations above all (Baron et al.,
2024), and over `||` more than `&&` (Baron and Feitelson, 2026). How many
conditions in the ecosystem have the hard shapes, and do the budgets already
keep them in check?

## Definitions

- **Condition**: the condition of an `if`, `elseif`, `while`, `do`-`while`,
  each expression of a `for` condition, the condition of a ternary, and each arm
  condition of a `match (true)`.
- **Operands**: the leaves of the condition once its `&&`, `||`, `and`, `or` and
  `xor` operators are flattened; `!` is looked through.
- **Hard**: a condition with four or more operands, or that mixes `&&` with
  `||`, or that negates a compound sub-expression (`!($a && $b)`).
- **Named**: a compound expression (two or more operands) that is the return
  value of a method declared to return `bool`, or the right-hand side of an
  assignment to a variable or property; the name is the method's or the
  variable's.

## Hypotheses

- **H22a.** At least 15% of conditions are compound (two or more operands).
- **H22b.** At least 3% of conditions are hard.
- **H22c.** At least 80% of the methods that contain a hard condition are within
  both budgets of §13 (cyclomatic ≤ 10 and cognitive ≤ 15), as SE-16 measured
  them.
- **Descriptive.** Of the compound expressions with three or more operands, the
  share already named; the share of hard conditions in loop conditions; negated
  compounds and double negations.

## Decision rule

| Outcome | Condition | Consequence |
| --- | --- | --- |
| Rule | H22b and H22c hold | propose a rule for §14: a hard condition is named (variable or predicate), and Devkit flags new hard conditions, with a baseline |
| Budgets suffice | H22c fails | no new rule; the budgets already constrain these methods |
| Rare | H22b fails | an advisory in §25, no check |

## Method

- Corpus: the `src/` of the 58 repositories of SE-15, at the commits recorded in
  `data/`; nikic/php-parser 5.10 (`conditions.php`).
- Budgets: joined with SE-16's `data/methods.csv` by repository, file and
  method.

## Devkit path

A `conditions` rule in the naming check of SE-18 (it reads the same syntax
tree): new hard conditions fail, existing ones go to a baseline.

## Results

Pending.

## Verdict

Pending.
