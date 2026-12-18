# SE-23 · What does it cost to give a condition a name?

Status: preregistered on 2026-12-17 · Specification: §13.4, §14, §30 ·
Literature: Fowler (2018), Cates et al. (2021), Evans and Fowler (Specification)

## Question

A condition can be named in several ways: one variable for the whole of it, one
variable per part (Fowler's *Extract Variable*), a predicate method
(*Decompose Conditional*), a closure, a specification object, or a set lookup
in place of a chain of comparisons. Each reads better than a long inline
condition, and each may cost something: a call, an object, or the loss of
short-circuit evaluation when every part is computed before the test. What does
each cost, in the loop where it would matter?

## Workload

100,000 orders per pass, each a readonly object with a status, a total, a
country and a flag. The condition counts eligible orders:

```php
$order->status === Status::Paid && $order->total >= 10_000
    && ($order->country === 'BR' || $order->country === 'PT') && !$order->flagged
```

Two data profiles: **early**, where the first test rejects 90% of the orders,
so short-circuit evaluation skips the rest; and **late**, where 90% pass the
first three tests, so almost every part is evaluated anyway.

| Variant | Form |
| --- | --- |
| `inline` | the condition in the `if` |
| `one-variable` | `$isEligible = <condition>;` then `if ($isEligible)` |
| `explaining-variables` | one variable per part (`$paid`, `$large`, `$lusophone`, `$trusted`), all computed, then combined |
| `predicate-method` | `if ($this->isEligible($order))`, a private method |
| `closure` | a static closure taken once, called per order |
| `specification` | `AllOf(Paid, MinimumTotal, AnyOf(CountryIs, CountryIs), Not(Flagged))` |
| `isset-set` | the country test as `isset(self::LUSOPHONE[$order->country])` |
| `in-array` | the country test as `\in_array($order->country, ['BR', 'PT'], true)` |

A second group tests membership among six countries alone: a chain of six `===`
(`chain6`), `isset` on a constant map (`isset6`) and `\in_array` (`in-array6`).

## Hypotheses (instructions of a steady pass, ratio to `inline` of the same profile)

- **H23a.** `one-variable` is within 2% of `inline` in every mode and profile.
- **H23b.** `explaining-variables` costs at least 1.5 times `inline` in the
  early profile, and at most 1.15 times in the late profile.
- **H23c.** `predicate-method` costs at least 1.2 times `inline` with OPcache and
  under the JIT, in both profiles.
- **H23d.** `specification` costs at least 3 times `inline` in every mode.
- **H23e.** `isset-set` costs no more than `inline`; `isset6` costs at most 0.8
  times `chain6`; `in-array` costs more than `inline`.

## Decision rule

| Hypothesis | If supported | If refuted |
| --- | --- | --- |
| H23a | naming the whole condition is free: recommend it without a performance caveat | state its cost |
| H23b | the rule says: name the parts without computing them early (combine them in one expression, or order the cheap and selective test first) | no caveat needed |
| H23c | a predicate method in a declared hot lane falls under the measured lane of SE-04 (§13.5) | predicate methods are free enough |
| H23d | specification objects for domain rules outside hot lanes | no caveat |
| H23e | set membership as `isset` on a constant: more readable and cheaper | state the measured trade-off |

## Amendment before the first measurement

Added on 2026-12-17, after SE-22 and before any SE-23 run:

- `guards` in both profiles: the condition as four guard clauses with
  `continue`, the shape §14 and §25 ask for. Exploratory.
- `match6` in the membership group: `match ($country) { 'BR', …, 'ST' => true,
  default => false }`. Exploratory.
- A third group, **identifier bytes**, from the hardest condition SE-22 found
  (parser `Lexer/PhpLexer.php:534`, eight operands, in the lexer's loop). Over a
  text of 100,000 bytes of PHP source, count the bytes of identifiers written as
  that condition (`ident-inline`), behind a private static method
  (`ident-method`), as `isset` on a constant table of the 191 bytes
  (`ident-table`), with `\ctype_alnum()` plus two tests (`ident-ctype`), and by
  runs with `\strspn()` and `\strcspn()` over the same 191 bytes
  (`ident-runs`). The `ctype` extension is loaded for every lane of the group.
- **H23f.** `ident-table` costs at most 0.8 times `ident-inline` in every mode;
  `ident-method` costs at least 1.2 times `ident-inline` with OPcache and under
  the JIT. `ident-ctype` and `ident-runs` are exploratory.

If H23f holds, a character class in a hot loop is named by a constant table, and
naming it is also the faster form.

## Method

As PROTOCOL.md: instructions of a steady pass in `plain`, `opcache` and `jit`
on PHP 8.4.28 and 8.5.13; paired timing rounds on PHP 8.4 with OPcache and the
JIT. Every variant of a profile counts the same orders.

## Devkit path

None as a failing rule: the results feed the text of the SE-22 rule and the
hot-lane guidance.

## Results

Instructions of a steady pass on PHP 8.4.28 and 8.5.13, and paired timing
rounds on PHP 8.4 (15 rounds; median and 95% bootstrap interval). Every variant
of a group computed the same count. Full tables in
[data/report.md](data/report.md).

Order eligibility, ratio to `inline` of the same profile (PHP 8.4; PHP 8.5 is
within 0.1 of it except `specification` without OPcache, 3.45 early and 5.58
late):

| Variant | Instructions early (plain, OPcache, JIT) | Instructions late | Time early (OPcache, JIT) | Time late |
| --- | --- | --- | --- | --- |
| `one-variable` | 1.08, 1.24, 0.92 | 1.04, 1.16, 0.86 | 1.27, 0.99 | 1.18, 0.97 |
| `explaining-variables` | 2.45, 2.59, 1.79 | 1.17, 1.21, 0.89 | 3.01, 2.04 | 1.22, 0.97 |
| `guards` | 0.76, 1.02, 1.00 | 0.88, 1.01, 1.00 | 1.04, 0.99 | 1.00, 1.03 |
| `predicate-method` | 1.90, 2.24, 1.79 | 1.45, 1.64, 1.36 | 1.78, 1.67 | 1.33, 1.32 |
| `closure` | 2.17, 2.66, 2.12 | 1.58, 1.85, 1.52 | 2.33, 2.13 | 1.61, 1.43 |
| `specification` | 3.67, 4.85, 4.33 | 6.04, 7.80, 8.43 | 4.50, 4.76 | 6.24, 7.11 |
| `isset-set` | 0.98, 0.98, 0.92 | 0.93, 0.94, 0.92 | 0.97, 1.00 | 0.86, 1.02 |
| `in-array` | 0.98, 0.98, 0.93 | 0.90, 0.89, 1.00 | 0.98, 1.01 | 0.86, 1.05 |

The reference costs 22.8 ns per order with OPcache and 16.3 ns under the JIT in
the early profile, 57.5 and 36.6 ns in the late one. A predicate method adds
19.5 ns per order with OPcache and 9.9 ns under the JIT (early); a
specification adds 83 and 63 ns (early), 317 and 223 ns (late).

Membership among six of twelve countries, ratio to the chain of six `===`:

| Variant | Instructions (plain, OPcache, JIT), 8.4 / 8.5 | Time (OPcache, JIT) |
| --- | --- | --- |
| `isset6`, `isset(self::SET[$country])` | 0.35, 0.41, 0.32 / 0.32, 0.41, 0.31 | 0.64, 0.82 |
| `in-array6`, `\in_array($country, [...], true)` | 0.33, 0.39, 0.31 / 0.31, 0.38, 0.30 | 0.61, 0.78 |
| `match6`, `match ($country) { ... }` | 0.37, 0.42, 0.74 / 0.34, 0.42, 0.72 | 0.79, 1.14 |

Identifier bytes of the lexer, ratio to the eight-operand condition (82.9 ns
per byte with OPcache, 62.7 ns under the JIT):

| Variant | Instructions (plain, OPcache, JIT), 8.4 / 8.5 | Time (OPcache, JIT) |
| --- | --- | --- |
| `ident-method` | 1.25, 1.30, 1.25 / 1.23, 1.29, 1.09 | 1.22, 1.13 |
| `ident-table`, `isset(self::IDENTIFIER_BYTE[$c])` | 0.29, 0.22, 0.14 / 0.27, 0.21, 0.13 | 0.17, 0.14 |
| `ident-ctype` | 0.44, 0.46, 0.37 / 0.43, 0.45, 0.36 | 0.47, 0.38 |
| `ident-runs`, `\strspn()` and `\strcspn()` | 0.28, 0.33, 0.41 / 0.26, 0.32, 0.40 | 0.30, 0.37 |

Why, from the optimized opcodes (`opcache.opt_debug_level=0x20000`):

- **One variable.** Inline, each test of the condition jumps straight back to
  the loop's head when it fails (`JMPZ T 0003`). Stored in a variable, the
  boolean must exist: `JMPZ_EX` to a common exit, `BOOL_NOT`, `QM_ASSIGN` into
  the variable, then `JMPZ` on it. An order rejected by its first test runs six
  opcodes instead of four. The JIT removes the difference.
- **`\in_array()` with a literal array** compiles to one `IN_ARRAY` opcode, a
  hash lookup, strict or not, with or without OPcache. Unqualified in a
  namespace it gets the same opcode behind a `JMP_FRAMELESS` check. With an
  array in a variable or a property it is a linear scan
  (`FRAMELESS_ICALL_3(in_array)`).
- **`isset(self::SET[$x])`**: OPcache folds the constant into the opcode, which
  becomes one `ISSET_ISEMPTY_DIM_OBJ` on a literal array.
- **`match` on literals** is one `MATCH` opcode with a jump table, plus the
  boolean it must produce; fewer instructions, but slower than the chain under
  the JIT.
- **The enum case** `Status::Paid` is fetched (`FETCH_CLASS_CONSTANT`) on every
  iteration, as SE-07 found.

Hypotheses:

- **H23a refuted.** One variable for the whole condition is not within 2%: it
  costs 3–8% more instructions without OPcache and 16–27% more with it (1.27
  and 1.18 in time, about 8 ns per evaluation); under the JIT it costs nothing
  (0.86–0.92 in instructions, 0.97–0.99 in time).
- **H23b refuted as stated.** Its first half holds: computing every part before
  the `if` costs 2.41–2.45 times the instructions without OPcache, 2.59–2.65
  with it and 1.79–1.85 under the JIT in the early profile (3.01 and 2.04 in
  time). Its second half
  fails the other way from what the decision rule foresaw: even when every test
  runs, eager variables cost 1.16–1.24 times without the JIT, above the 1.15
  bound; under the JIT 0.89.
- **H23c supported.** A predicate method costs 2.24 (OPcache) and 1.76–1.79
  (JIT) in the early profile, 1.64–1.67 and 1.35–1.36 in the late one.
- **H23d supported.** A specification costs 3.45–4.86 early and 5.58–8.43 late.
- **H23e refuted as stated.** `isset-set` is no dearer than `inline`
  (0.92–0.98) and `isset6` costs 0.31–0.41 of `chain6`, as predicted; but
  `\in_array()` with a literal array is not dearer than the chain: it is the same
  hash lookup (0.89–1.00 with two countries, 0.30–0.39 with six).
- **H23f refuted as stated.** The table costs 0.13–0.29 of the inline condition
  in instructions and 0.14–0.17 in time, far below 0.8. The method costs
  1.23–1.30 everywhere except under PHP 8.5's JIT, where it costs 1.09.

Exploratory: guard clauses cost nothing (1.00–1.02 with OPcache and the JIT,
0.71–0.88 without OPcache; 0.99–1.04 in time). A closure costs more than a
method (2.09–2.70 early). `ctype_alnum()` with two tests and `strspn()` runs
cost 0.26–0.46 of the lexer's condition.

## Verdict

Naming a condition has no single price; it depends on the form:

| Form | Cost in a loop | Use |
| --- | --- | --- |
| guard clauses | none | preconditions; the first choice in a hot loop |
| a constant set or table (`isset`, `\in_array` with a literal array) | none, or less than the chain it replaces | membership and character classes |
| one variable for the whole | about 8 ns per evaluation with OPcache, none under the JIT | outside hot loops |
| a predicate method or a closure | one call: 10–20 ns per evaluation | domain rules; in a declared hot lane, measured (SE-04's lane, §13.5) |
| explaining variables computed before the `if` | the lost short-circuit: up to 3 times | only when every part must run anyway; otherwise combine the named parts in one expression or use guards |
| a specification object | 3.5–8.4 times | rules that are composed, configured or stored; never in a hot loop |

By the decision rules: H23a, state the cost; H23b, the caveat holds in both
profiles (the refuted half shows eager variables are dear even when nothing is
skipped, not that they are cheap); H23c, predicate methods in a hot lane fall
under §13.5; H23d, specifications outside hot lanes; H23e, state the trade-off:
a set written as a constant set or a literal `\in_array()` is one lookup, and
from three or more members it is both the readable and the cheaper form; H23f,
a character class in a scanner is named by a constant table, which is also
six to seven times faster than the condition it names. The proposed text is in
[CONDITIONS.md](../CONDITIONS.md).
