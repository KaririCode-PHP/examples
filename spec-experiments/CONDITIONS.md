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

Costs measured in SE-23 in a loop of 100,000 items, PHP 8.4, as the time ratio
to the inline condition with OPcache / under the JIT; instruction counts agree
in direction on PHP 8.4 and 8.5.

| Form | Example | Reads as | Cost in a loop |
| --- | --- | --- | --- |
| guard clauses | `if ($order->status !== Status::Paid) { continue; }` | one test per line | none: 0.99–1.04 |
| a constant set | `isset(self::LUSOPHONE[$country])`, `\in_array($country, ['BR', 'PT'], true)` | "is one of" | none with two members; 0.61–0.82 of a chain of six |
| a constant table | `isset(self::IDENTIFIER_BYTE[$c])` | a character class | 0.14–0.17 of the lexer's eight-operand test |
| one variable for the whole | `$isEligible = …; if ($isEligible)` | a sentence before the `if` | 1.18–1.27 with OPcache (about 8 ns); none under the JIT |
| a predicate method | `if ($this->isEligible($order))` | a domain question | 1.32–1.78 (10–20 ns per call) |
| a closure | `$isEligible = static fn(Order $o): bool => …` | a local rule | 1.43–2.33 |
| one variable per part, computed first | `$isPaid = …; $isLarge = …;` then `$isPaid && $isLarge` | each test named | 2.04–3.01 when an early test rejects most items; 0.97–1.22 when none does |
| `match` on literals | `match ($country) { 'BR', 'PT' => true, default => false }` | a table | 0.79 with OPcache, 1.14 under the JIT (six members) |
| a specification object | `$rule->isSatisfiedBy($order)` | a composable rule | 4.50–7.11 |

Why the cheap forms are cheap (from the optimized opcodes): an inline condition
jumps straight to the next iteration when a test fails, which a variable
prevents because the boolean must exist; `\in_array()` with a literal array
compiles to one `IN_ARRAY` lookup, and OPcache folds `isset(self::SET[$x])`
into one lookup on a literal array. Outside a loop, every difference above is a
few nanoseconds once.

## Results and proposals

**How common.** 21.65% of the 13,901 conditions of the ecosystem are compound,
2.19% are hard (four or more tests, `&&` mixed with `||`, or a negated group).
Two shapes dominate the hard set: validation chains of one operator over six to
eight tests (`devkit`), and character classes in the parser's lexer. No
condition negates a negation. Three quarters of the compound expressions with
three or more operands are written in the condition rather than named. (SE-22)

**What the budgets see.** 98.3% of the methods holding a hard condition are
within both budgets of §13. Cognitive complexity charges one point for a chain
of like operators whatever its length, so a chain of eight `||` costs as much
as `$a || $b`. The budgets cannot be the rule for the shape of one condition.
(SE-22)

**What naming costs.** As above: nothing for guard clauses and constant sets or
tables, a call for predicate methods and closures, a materialized boolean for
one variable without the JIT, the short-circuit for parts computed first, and
four to seven times for specification objects. (SE-23)

**One finding to act on outside the specification.** The two hardest
conditions of the ecosystem are the lexer's identifier tests (parser
`Lexer/PhpLexer.php:279` and `:534`, also `Parser/Pratt/TokenClass.php:65`).
Written as a lookup in a constant table of the 191 identifier bytes, the same
test measured six to seven times faster per byte, and it reads as its name.

By the decision rules (SE-22: hard conditions are rare, so no failing check),
the proposal is an advisory.

### Proposed text: a new item in §25, after *Guard-clause silhouette* (advisory)

> - **Conditions read as one idea.** A condition is **hard** when it joins four or
> more tests, mixes `&&` with `||`, or negates a group (`!(…)`); §13's budgets
> do not see it, since cognitive complexity charges a chain of like operators
> once. Give a hard condition a name, in the form that fits where it runs:
>
> | The condition | Name it with | Cost in a loop |
> | --- | --- | --- |
> | preconditions of a method or of a loop step | guard clauses (§14), one test per line | none |
> | one subject against three or more literals | a constant set: `isset(self::NAME[$x])`, or `\in_array($x, [...], true)` on a literal list | less than the chain (measured with six) |
> | a byte or character class in a scanner | a constant table, or `strspn()` over runs | a fraction of the chain |
> | a domain rule | a predicate method named by §16.1 | one call; in a hot lane, measured (§13.5) |
> | a one-off rule outside a hot loop | one variable for the whole condition, named by §16.1 | none worth counting |
> | a rule that is composed, configured or stored | a specification object | several times the inline test; never in a hot loop |
>
> Do not compute the named parts before the `if` when an early test can reject
> the case: the short-circuit is lost (up to three times the cost in a loop).
> Combine the named parts in one expression, or use guard clauses, with the
> cheapest and most selective test first. A condition that must stay long is
> split as PER-CS 3.1 §5.1 requires: the first test on the line after `if (`,
> each operator leading its line. Do not use logic as control flow
> (`$valid || throw …;`): write the `if`.

Related amendments:

- **§13.5 (the hot-path lane SE-04 proposed).** In a loop a declared benchmark
  lane measures, conditions use guard clauses and constant sets or tables;
  calls, closures, specification objects and parts computed first are measured
  before they stay.
- **§30.** `\in_array()` with a literal array and `true` is one hash lookup,
  not a scan; with an array held in a variable or property it scans.

### Devkit

No failing check (SE-22's decision rule). `SE-22-compound-conditions/conditions.php`
stays in the lab to measure the share again at the next minor version; if hard
conditions pass 3%, the rule of SE-22's first branch applies: new hard
conditions fail, existing ones go to a baseline.

### What the evidence does not show

The literature measures reading time and errors; SE-22 and SE-23 measure
prevalence and cost, not comprehension. That a named form reads better rests on
Cates et al. (2021), who found the gain only in the hardest code and only with
good names, and on the negation studies, which found that negating an `&&`
group reads no differently from the `||` of the negations (Baron et al., 2024):
rewriting by De Morgan's laws is not by itself a gain. A comprehension
experiment with the ecosystem's own developers would be the next step.
