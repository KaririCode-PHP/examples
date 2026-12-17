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

Pending.

## Verdict

Pending.
