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
- Short ternaries (`$a ?: $b`) have no separate condition and are not counted
  (a clarification written before the scan ran).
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

13,901 conditions in the `src/` of 57 repositories, at the commits SE-16
measured (none differs); no file failed to parse. Full tables in
[data/report.md](data/report.md); every hard condition, with its text, in
[data/hard.csv](data/hard.csv).

| Operands | Conditions | Share |
| ---: | ---: | ---: |
| 1 | 10,891 | 78.35% |
| 2 | 2,313 | 16.64% |
| 3 | 521 | 3.75% |
| 4 | 128 | 0.92% |
| 5 | 29 | 0.21% |
| 6 or more | 19 | 0.14% |

- **H22a supported.** 21.65% of conditions are compound (3,010; 95% CI
  20.98–22.35%). `if` and `elseif` carry most of them (28–33% compound);
  ternaries and `match (true)` arms about 11%.
- **H22b refuted.** 2.19% of conditions are hard (304; 95% CI 1.96–2.44%),
  below the 3% threshold: 176 have four or more operands, 177 mix `&&` with
  `||`, 25 negate a group. A third of them are in `parser` (104), a fifth in
  `devkit` (62).
- **H22c supported.** 98.32% of the 297 methods holding a hard condition are
  within both budgets of §13 (292; 95% CI 96.12–99.28%); five are above the
  cyclomatic budget and four above the cognitive one. The budgets do not see
  these conditions. Cognitive complexity charges a chain of one operator once,
  whatever its length: the 106 chains of four or more operands with one operator
  add a median of 3 to cyclomatic complexity and exactly 1 to cognitive
  complexity, up to a chain of eight operands.

Descriptive findings:

- **Negation.** 14.9% of conditions hold a `!`, 45.4% of hard ones; 18.5% hold
  a `!==` or `!=`. No condition in the ecosystem negates a negation. Of the 25
  negated groups, 8 are range checks (`!($rate >= 0.0 && $rate <= 1.0)`), 5 are
  type unions (`!(is_string($keyId) || $keyId === null)`) and 12 are parser,
  template or other logic.
- **Already named.** Of the 951 compound expressions with three or more
  operands, 24.71% already carry a name: 200 are the return value of a method
  declared `bool`, 31 a variable, 4 a property. The other three quarters are
  written in the condition.
- **Layout.** 14.8% of hard conditions span two or more lines.
- **Loops.** 25.0% of hard conditions run once per iteration of a loop, against
  20.4% of all conditions. The hardest condition of the ecosystem is in the
  lexer's loop: `$c === '_' || ($c >= 'a' && $c <= 'z') || ($c >= 'A' && $c <=
  'Z') || ($c >= '0' && $c <= '9') || $c >= "\x80"` (parser
  `Lexer/PhpLexer.php:534`, eight operands, seven runs). SE-23 measures it.
- **Membership chains.** 120 conditions compare one subject with literals
  (`$x === 'a' || $x === 'b'`); 8 have three or more tests, in 4 repositories,
  4 of them in a loop (the parser's lexer).
- **Logic as control flow.** 6 statements, in `router` and `template`, of the
  form `in_array($tag, $allowed, true) || throw …;`, an atom of confusion in
  Gopstein et al. (2017).
- **Two shapes dominate the hard set.** Validation chains, one operator over six
  to eight tests (`null === $from || null === $to || '' === $to || …`, devkit
  `Core/DocumentationKnowledgeIntegrity.php:320`), and character classes, `&&`
  ranges inside `||` (the lexer).

## Verdict

H22b refuted, H22c supported: hard conditions are rare (2.2%), and the budgets
of §13 do not see them. By the decision rule: **an advisory in §25, no failing
check.** The advisory should say what the budgets miss: a long chain costs one
point of cognitive complexity, and mixing operators or negating a group is where
reading slows (Baron et al., 2024; Baron and Feitelson, 2026). Its text, with
the costs SE-23 measures, is in [CONDITIONS.md](../CONDITIONS.md).
