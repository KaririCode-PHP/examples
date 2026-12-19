# From a verdict to a check in KaririCode Devkit

A norm the specification adopts should be checked by a tool, or it drifts. This
file maps what Devkit already measures, how a new norm reaches it, and which
mechanism each experiment's norm would use.

## What Devkit measures today

| Capability | Command | How it decides | Source of its values |
| --- | --- | --- | --- |
| Complexity budgets | `kcode complexity` | cyclomatic, nesting and parameters per method on the AST (nikic/php-parser), counted as §13.1 says; a baseline that only shrinks | `rules.complexity` of the bundled manifest |
| Cognitive complexity | PHPStan with `tomasvotruba/cognitive-complexity` | limit 15 per method | `phpstan.neon` (§29.1) |
| Algorithmic cost | `kcode perf:audit` | KC-PERF-001 to 003 by access path; SARIF; audit baseline | `rules.performance` (§13.3) |
| Rule proofs | `tests/performance-proof.php` | exponents at n, 2n, 4n in three modes, `php -n`, collector off | §13.3 |
| Instruction gate | `kcode perf:cachegrind` | steady pass under Cachegrind per lane and mode, 1% tolerance, runtime record per run | `rules.performance` (§13.4) |
| Conformance | `kcode spec:check` | the declarations of `composer.json` and the root configs of §29.1 | the manifest |
| Security | `kcode security:scan`, `secret:scan`, `security:release` | providers pinned by SHA-256, fail-closed policy, evidence | §24 |
| Documentation | `kcode docs:*` | links, anchors, examples that run | §17 |
| Evidence | `kcode assure` | a summary bound to the revision | §29.4 |

## How a verdict becomes a check

```text
experiment verdict (this folder)
  -> erratum to the specification (normative text, E-NNN)
  -> manifest.json regenerated from the text (tools/manifest.py)
  -> Devkit bundles the new manifest (ADR-024, ADR-028)
  -> the check reads its values from the manifest, with fixtures and a proof
  -> components adopt it: fix, or list in a baseline with a reason
```

Two rules keep the path honest. A value lives in the specification's text, never
in Devkit's code, so the two cannot disagree (ADR-028). And a performance rule
needs a proof that CI repeats (ADR-027): a constant-factor cost can become an
advisory, never a failing rule.

## The mechanism each experiment would use

| Experiment | If supported | Devkit mechanism | Kind |
| --- | --- | --- | --- |
| SE-01 | §13.4 stands | none; on refutation, `perf:cachegrind` repeats runs, fixes the environment or passes `--smc-check` | runner change |
| SE-02 | request-path components declare an instruction lane | `spec:check` fails a request-path component without `performance.benchmarks` | failing check |
| SE-03 | §30 follows §15 locality | one named-argument check: named across a class boundary, position accepted for private calls on `$this`, `self`, `static` | failing check |
| SE-04 | §13.5, a measured hot-path lane | `kcode complexity` accepts a baseline reason `hot-path:<lane>` only when the lane exists in `devkit.php` | failing check with an escape that needs a measurement |
| SE-05 | advisory list of JIT-hostile constructs | `kcode perf:hints` (new) in the files a lane loads | advisory |
| SE-06 | `foreach` allowed in hot lanes | same advisory list | advisory |
| SE-07, SE-08, SE-09, SE-10, SE-12 | evidence for the text | none | text |
| SE-11 | performance reason for §8; `ini` advice | none; §8 is already a conformance rule | text |
| SE-13 | ARFA erratum; framework issue | none | text and framework |
| SE-14 | new KC-PERF rules | fixtures and scanner rules in `perf:audit`; proof in CI | failing check |
| SE-15 | priorities and baselines | `perf:audit` on each repository | adoption |
| SE-16 | one or two budgets | `rules.complexity` in the manifest | manifest |

## What the results ask of Devkit

In order of the code each change would reach. Each waits for the erratum that
puts its norm in the specification, and the erratum waits for a second machine
to repeat the measurement (PROTOCOL §1).

| Priority | Change | Evidence | Ready to port |
| --- | --- | --- | --- |
| 1 | `perf:audit` follows `$path = [...$path, ...]` in a loop: KC-PERF-002 extended, or a rule of its own | proved quadratic (SE-14 C5); 36 findings in 11 repositories (SE-15) | fixtures in `SE-14-kc-perf-candidates/C5-spread-append/`; the matcher in `SE-15-ecosystem-prevalence/scan.php` |
| 2 | `perf:audit` rule: `array_unshift()` on a kept path in a loop | proved (C1); 3 findings in 2 repositories | `C1-array-unshift/`, `scan.php` |
| 3 | `spec:check` fails a request-path component without a `performance.benchmarks` lane | the time check misses 30–50% of 2% regressions and flags 30% of identical code (SE-02) | the rule only; the gate exists |
| 4 | `complexity` accepts the baseline reason `hot-path:<lane>` only when the lane exists in `devkit.php` | an extracted call costs 10 ns with OPcache, 4 ns under the JIT (SE-04) | the rule only |
| 5 | `perf:audit` rules for `in_array(..., array_keys(...))`, `array_splice($q, 0, ...)` and `$a = $a + [...]` in a loop | proved (C3, C4, C6); no finding today, so preventive | `C3-…`, `C4-…`, `C6-…`, `scan.php` |
| 6 | `perf:hints` (new, advisory, never failing) over the files a lane loads: `finally`, `\max()`/`\min()` of two values, array callbacks, get hooks, and `?->` under the JIT | SE-05, SE-06, SE-08 | a list; no scanner yet |
| 7 | a named-argument check that reads §15's locality | SE-03, after its replication | – |

The naming study (SE-17 to SE-21) adds a second family of checks. All read one
inventory of declarations, which `harness/inventory.php` already extracts with
nikic/php-parser and its name resolver:

| Priority | Change | Evidence |
| --- | --- | --- |
| N1 | `naming:lint` (new): a question that does not return a boolean, a setter that returns a value, a boolean name on a non-boolean property, failing, with a baseline and a recorded exemption for names a vendor interface, protocol or external specification imposes; `void` questions, getters and conversions as preventive rules | 37 findings, all true positives (SE-18) |
| N2 | the existing conformance checks for `Manager`/`Helper`/`Util` and accessors actually run, with PSR names exempt | 2 class names and 14 accessors remain (SE-17) |
| N3 | checks for the exception suffix and past-tense events | 97% and 91% already conform (SE-17) |
| N4 | the abbreviation list moves into the manifest; a known abbreviation outside it is a warning | §31 lists 3.6% of the forms in use (SE-20) |
| N5 | one test-name style in `tests/`, once the author chooses it | two styles in 53 of 58 repositories (SE-21) |
| N6 | a hint listing the names each type receives, so a glossary can settle synonyms | `$meta`/`$metadata`, `$ref`/`$reflection` (SE-19) |

The scanner rules of priorities 1, 2 and 5 already follow Devkit's scope rules
(the loop's body and, for `while` and `do`, its condition; access paths; paths
reset in the body are skipped), and each fires on its flagged fixture and on
none of the clean ones.

Conditions (SE-22, SE-23) ask for no check: hard conditions are 2.2% of the
ecosystem's, under the 3% that would justify one. The scanner
`SE-22-compound-conditions/conditions.php` reads the same syntax tree as the
naming checks and is ready to become a `conditions` rule (new hard conditions
fail, existing ones in a baseline) if a later measurement passes 3%.

## Making the specification more binding for the ecosystem

The checks above bind a component only when it runs them. Three steps close
the gap, each already supported by Devkit's design:

1. **One entry point.** `kcode assure` with a profile that includes
   `performance` and `spec:check`, run by every component's pre-push hook or CI
   (§32.1 leaves the place to the project).
2. **A pinned manifest.** `spec:check` fails a component verified against an
   older specification than the one Devkit bundles, once a grace period ends.
3. **Visible adoption.** The quality record (§29.4) lists each check and its
   baseline; the portal can show it per component, so a gap is seen, not hidden.
