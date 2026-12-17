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

Instruction ratio of a steady pass, named / positional (100,000 calls per
pass; PHP 8.4.28, with 8.5.13 in brackets where it differs by more than 0.02):

| Call | plain | opcache | jit |
| --- | ---: | ---: | ---: |
| private method, 3 parameters | 1.663 | 2.135 (2.168) | 7.940 (8.223) |
| private method, 3 parameters, names reordered | 1.778 | 2.292 (2.329) | 8.841 (9.161) |
| private method, 5 parameters | 1.830 | 2.313 (2.341) | 10.063 (10.365) |
| namespaced function, 3 parameters | 1.684 | 2.243 | 8.374 |
| internal function `\str_pad()`, 4 parameters | 1.000 | 1.000 | 1.000 |

Per call, naming three arguments added 260 instructions in `plain`, 327 in
`opcache` and 354 under the JIT, where the positional call costs 51.

Time ratio over 15 paired rounds, PHP 8.4, median and 95% interval:

| Call | opcache | jit |
| --- | ---: | ---: |
| private method, 3 parameters | 1.663 [1.629, 1.715] | 4.491 [4.431, 4.615] |
| private method, 5 parameters | 1.843 [1.770, 1.906] | 6.129 [6.025, 6.485] |
| namespaced function, 3 parameters | 1.673 [1.634, 1.706] | 4.419 [4.381, 4.496] |
| internal function | 1.006 [0.994, 1.042] | 0.983 [0.960, 1.003] |

In time, a call of three named arguments took 39.4 ns against 23.7 ns with
OPcache, and 24.9 ns against 5.5 ns under the JIT.

The opcodes explain the split (OPcache's optimizer dump,
`opcache.opt_debug_level=0x20000`). A call whose target the compiler knows, an
internal function written `\str_pad()` or a global function declared earlier in
the same file, has its names turned into positions at compile time, and the two
forms compile to the same opcodes. A method call, or a call to a function the
compiler cannot resolve (here a namespaced function called by its unqualified
name), keeps its names: `SEND_VAR_EX` with the parameter name, a
`CHECK_UNDEF_ARGS`, and a return type the optimizer can no longer prove. That
holds even for a private method of a final class called on `$this`.

## Verdict

- Under the JIT the ratio is 7.9 to 10.4, far above the predicted 1.10, and the
  time interval lies above 1.
- Without the JIT the ratio is 1.66 to 2.34, not within the predicted 0.95–1.05:
  the cost is general, not a matter of the JIT.

By the preregistered rule the result is **inconclusive**: the hypothesis tied
the cost to the JIT, and the data show a larger cost in every mode. Restated
after seeing the data, H3′: *naming the arguments of a call the compiler cannot
resolve costs at least 1.5 times the positional call in every mode, and nothing
for a call it resolves.* It holds here and is not yet a confirmed result.

Recommendation: **replicate first**, then amend §30. If a second machine
confirms H3′, the norm the data point to is ADR-022's erratum generalised by
§15's locality: arguments are named where a call crosses a class or package
boundary, and for any boolean; calls a class makes to its own private methods,
and calls to internal functions, may pass them by position. The Devkit check is
the one DEVKIT.md lists for SE-03.

## Deviations

- Native functions are called fully qualified (`\str_pad()`, `\STR_PAD_LEFT`),
  as the ecosystem writes them, so the internal pair measures named arguments
  and not the lookup of an unqualified name.
