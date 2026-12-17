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
