# SE-03 · What do named arguments cost, and where?

Status: preregistered on 2026-12-17 · Specification: §30, §15 · Literature:
named-arguments RFC, Rice et al. (2017), Pradel and Gross (2011), parser ADR-022

## Question

§30 asks a call with three or more parameters to name its arguments. The parser
found that PHP's tracing JIT compiles no argument passed by name and, by an
erratum approved for the parser alone (ADR-022), passes the arguments of its hot
private calls by position. The specification never recorded that erratum. §15
already holds that a stronger connascence, such as position, is acceptable when
the two sides are close. Is the JIT cost real and general, and how large is it?

## Hypothesis

Under the tracing JIT, a call that names its arguments costs at least 10% more
instructions per call than the same call by position, for three and for five
parameters; without the JIT the two differ by less than 5%.

## Decision rule

| Outcome | Condition | Consequence |
| --- | --- | --- |
| Supported | `jit`: named / positional ≥ 1.10 for 3 and 5 parameters, and the time ratio's interval above 1; `plain` and `opcache`: within 0.95–1.05 | propose an erratum to §30: inside a class, calls to its own private methods and to the constructors of its package's value types may pass arguments by position (§15 locality); across a class boundary, from three parameters or for any boolean, arguments are named |
| Refuted | `jit`: named / positional < 1.03 for both arities | no erratum; ADR-022's gain came from its other changes (see SE-05) |
| Inconclusive | otherwise | keep §30; replicate |

## Method

- `case.php`, 100,000 calls per pass. Variants: `positional3`, `named3`,
  `named3-reordered`, `positional5`, `named5`, `fn-positional3`, `fn-named3`
  (a namespaced function in place of a private method), and
  `internal-positional` against `internal-named` (`str_pad` with four
  arguments).
- Instructions in the three modes on PHP 8.4 and 8.5; times in `opcache` and
  `jit` on PHP 8.4 (PROTOCOL §5).
- Reference: the positional variant of the same arity and kind.

## Devkit path

The named-argument rule is checked today by each component's conformance test
(the parser's `ArfaConformanceTest` accepts its ADR-022 scope). A supported
verdict moves the rule into Devkit as one check that reads §15 locality: named
arguments are required at calls that cross a class boundary, and position is
accepted for `$this`, `self` and `static` calls to private methods.

## Results

Pending.

## Verdict

Pending.
