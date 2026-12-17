# Compound conditions in the KaririCode Specification

How the specification (V4.7.0) treats conditions made of several tests joined
by `&&`, `||` and `!`, in `if`, `while`, ternaries and `match (true)`; what the
literature says about reading them; which forms can give such a condition a
name; and what each form costs. The experiments are SE-22 (how many hard
conditions the ecosystem has) and SE-23 (what naming one costs). Sources are in
[LITERATURE.md](LITERATURE.md), theme H.

## What the specification says

| Where | Rule |
| --- | --- |
| §13 | cyclomatic complexity ≤ 10 counts each `&&` and `||`; cognitive complexity ≤ 15 counts each run of the same operator once |
| §14 | guard clauses over nested conditionals; extract a section when it needs a comment, and name it after the why |
| §16.1 | predicate methods (`isX()`, `canX()`…), so a caller can check a precondition |
| §25 | guard-clause silhouette: happy path on the left margin |

Nothing addresses the shape of one condition: how many tests it may join,
whether it may mix `&&` with `||` or negate a group, or when it should be named.

## What the literature says

- Not all negations hurt, but some make a predicate harder to understand
  (Ajami et al., 2019). Expressions with more negations take longer, and double
  negations most of all (Baron et al., 2024). Expressions with `||` are harder
  to generalise than those with `&&` (Baron and Feitelson, 2026).
- Small confusing patterns, among them logic used as control flow
  (`$ready && start();`), raise the rate of misreading (Gopstein et al., 2017;
  Langhout and Aniche, 2021 for Java).
- Intermediate variables with meaningful names help where the code is hard,
  make little difference where it is easy, and meaningless names can hurt
  (Cates et al., 2021).
- Cognitive complexity charges a run of the same operator once and a change of
  operator again (Campbell, 2018): it sees mixing, not length.
- Fowler's refactorings name the moves: *Extract Variable*, *Decompose
  Conditional*, *Consolidate Conditional Expression*, *Replace Nested
  Conditional with Guard Clauses*; Evans and Fowler's specifications turn a
  business rule into an object.

## The forms that name a condition

| Form | Example | Reads as | Costs |
| --- | --- | --- | --- |
| one variable for the whole | `$isEligible = $paid && $large;` | a sentence before the `if` | an assignment (SE-23, H23a) |
| one variable per part | `$paid = …; $large = …;` then `$paid && $large` | each test named | short-circuit lost if every part is computed first (H23b) |
| predicate method | `if ($order->isEligibleForDiscount())` | a domain question | a call (SE-04, H23c) |
| guard clauses | `if (!$paid) { return; }` | one test per line | nothing; changes the flow |
| set membership | `isset(self::LUSOPHONE[$country])` | "is one of" | possibly less than a chain (H23e) |
| `match` on a value | `match ($status) { … }` | a table | SE-07 |
| specification object | `$rule->isSatisfiedBy($order)` | a named, composable rule | objects and calls (H23d) |
| a cursor or query method in loops | `while ($cursor->hasMoreUntil(';'))` | the loop's intent | a call per iteration |

In a loop the condition runs on every iteration, so a call there is paid per
item: that is where SE-04's measured hot-path lane applies.

## Results and proposals

Pending.
