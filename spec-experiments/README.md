# Specification experiments

Experiments that test, one hypothesis at a time, the norms of the KaririCode
Specification that trade readability against performance, and the method the
specification uses to measure both. Each experiment can confirm a norm, refine
it, propose a new one, or show that a change is not worth making.

The hypotheses, their thresholds and the protocol were committed before any
measurement ([PROTOCOL.md](PROTOCOL.md)), so a result cannot move its own goal.
The questions come from a review of the specialised literature
([LITERATURE.md](LITERATURE.md)), and each norm that survives names the Devkit
check that would enforce it ([DEVKIT.md](DEVKIT.md)).

## Experiments

| Id | Question | Section | Verdict | Recommendation |
| --- | --- | --- | --- | --- |
| [SE-01](SE-01-instruction-determinism/README.md) | Are instruction counts deterministic, across layout and the JIT? | §13.4 | supported; environment size inconclusive (≤ 0.05%) | keep the norm |
| [SE-02](SE-02-gate-detection/README.md) | Can a time-based check catch a 2% regression in CI? | §13.4, §29.1 | supported: it cannot | propose a norm |
| [SE-03](SE-03-named-arguments/README.md) | What do named arguments cost, and where? | §30, §15 | inconclusive: the cost is larger than predicted and not only under the JIT | replicate first |
| [SE-04](SE-04-call-depth/README.md) | What does extracting a method cost inside a hot loop? | §13, §14 | supported | propose a norm |
| [SE-05](SE-05-jit-hostile-constructs/README.md) | Which constructs keep the tracing JIT out of a hot loop? | §13.4 | `finally`, `max()`, `?->` supported; `??` inconclusive | propose an advisory |
| [SE-06](SE-06-callbacks-vs-loops/README.md) | What does §30's preference for array callbacks cost? | §30 | supported | amend the norm |
| [SE-07](SE-07-dispatch/README.md) | Does polymorphism cost in PHP what it costs in C++? | §14, §18 | inconclusive: it does not | no change |
| [SE-08](SE-08-property-access/README.md) | Is reading a property the fast choice §18 makes it look? | §18, §30 | supported, except get hooks under the JIT (refuted) | amend the norm |
| [SE-09](SE-09-type-declarations/README.md) | What is the price of "Type-Safety > Performance Raw"? | §1 | refuted: the price is real | keep the norm, state its price |
| [SE-10](SE-10-immutability/README.md) | What does an immutable update cost? | §1.1 | inconclusive (above the band); `clone()` with values supported | amend the norm |
| [SE-11](SE-11-exceptions-vs-results/README.md) | Are Result objects also the cheaper way to fail? | §8 | depth and `ignore_args` supported; ratio inconclusive | amend the norm |
| [SE-12](SE-12-value-objects/README.md) | Do value objects cost much on the way through? | §6, §18 | supported | keep the norm |
| [SE-13](SE-13-arfa-state-cost/README.md) | How does an ARFA state transition scale? | ARFA §11 | size supported; history refuted as stated | amend the norm |
| [SE-14](SE-14-kc-perf-candidates/README.md) | Which other loops cost the square of their data? | §13.3 | five proved, two rejected | propose five rules |
| [SE-15](SE-15-ecosystem-prevalence/README.md) | Which candidate forms does the ecosystem contain? | §13.3 | 36 C5 and 3 C1 findings | prioritise C5 and C1 |
| [SE-16](SE-16-budget-overlap/README.md) | Do the two complexity budgets flag the same methods? | §13 | distinct | keep the norm |
| [SE-17](SE-17-naming-conformance/README.md) | Does the ecosystem follow the naming rules of §16 and §18? | §16, §18 | §16.1 incomplete; exceptions, events conform; E-043 settled in practice | amend the norm |
| [SE-18](SE-18-linguistic-antipatterns/README.md) | Which names contradict their declared types? | §18, §29.2 | three detectors at 100% precision; plurals 22% | propose three rules |
| [SE-19](SE-19-one-concept-one-name/README.md) | Does one type keep one name across the ecosystem? | §15, §16 | 74% named after their type; 98% one name per type | glossary per component |
| [SE-20](SE-20-abbreviations/README.md) | Which abbreviations does the ecosystem use? | §31 | §31 lists 3.6% of the forms in use | amend the norm |
| [SE-21](SE-21-test-names/README.md) | How are tests named? | §19 | two styles mixed in 53 of 58 repositories | propose a norm |
| [SE-22](SE-22-compound-conditions/README.md) | How many conditions are hard to read, and do the budgets see them? | §13, §14 | 2.2% hard (refuted ≥ 3%); 98% of their methods within the budgets | propose an advisory |
| [SE-23](SE-23-naming-a-condition/README.md) | What does it cost to give a condition a name? | §13.4, §14 | calls and specifications supported; one variable, eager parts, `in_array` refuted as stated | propose an advisory |

## What the results say

**The measuring method holds.** Instruction counts repeat to about 10⁻⁷ and do
not move with Valgrind's JIT option (SE-01), and the instruction gate decided
every case right where a time check of the same size raised false alarms on 30%
of identical code and missed 30 to 50% of the 2% regressions (SE-02). §13.4's choice
of instructions over time is the right one for CI, and it deserves to cover
every component on the request path.

**Most of the readable forms the specification asks for are cheap, and a few
are not.** Reading a property costs the same whether it is `readonly`,
`private(set)` or plain (SE-08); value objects add about 10% to a validated
input (SE-12); scalar types cost nothing once OPcache is on (SE-09); polymorphism
is not slower than a `match` on an enum (SE-07). Five forms have a cost a hot
loop notices, each measured per operation:

| Form | Section | Cost, OPcache / JIT |
| --- | --- | --- |
| a named argument on a method call | §30 | 1.7× / 4.5× per call in time; nothing for internal functions |
| a call to an extracted method | §13 | 10 ns / 4 ns per call |
| an array callback instead of `foreach` | §30 | 8× / 20× per element on a scan |
| a get hook instead of a query method | §30 | equal / 6.5× |
| an immutable update instead of a setter | §1.1 | 5–11× / 6–13× per pass of updates; a third to a half less with `clone()` and values on 8.5 for wide objects |

None of this argues against the norms: each pays for itself everywhere except
in a loop that runs per item of large data. The results point to one mechanism
for that case, a **measured hot-path lane** (SE-04): code that a declared
benchmark lane measures may trade a norm for speed when the lane shows the
gain, and the exception lives only as long as the measurement.

**Five loop forms are quadratic, and one of them is common.** `array_unshift()`,
`in_array(..., array_keys(...))`, `array_splice($q, 0, 1)`, `$a = [...$a, $x]`
and `$a = $a + [...]` pass the proof of §13.3 on PHP 8.4 and 8.5 (SE-14). The
spread form, the accumulation KC-PERF-002 forbids written without
`array_merge()`, appears 36 times in 11 repositories (SE-15).

**The two complexity budgets measure different things.** They rank methods
almost alike (ρ = 0.965) and still flag different methods at their limits
(SE-16): §13 is right to keep both.

**Names follow most of §16, and §16 misses how the ecosystem names booleans,
abbreviations and tests.** Exceptions and events follow their rules; boolean
names use verbs in the third person and adjectives that §16.1 does not list;
§31's abbreviations are not the ones in use; tests mix two styles. Three kinds
of names that contradict their declared types can be found by a tool with no
false alarm in this corpus (SE-17 to SE-21, summarised in [NAMING.md](NAMING.md)).

**Hard conditions are rare, invisible to the budgets, and can be named for
free in most cases.** 2.2% of the ecosystem's 13,901 conditions join four or
more tests, mix `&&` with `||`, or negate a group; 98% of the methods holding one
are within both budgets, because cognitive complexity charges a chain of eight
tests one point (SE-22). Naming such a condition has no single price (SE-23):
guard clauses cost nothing, and a constant set or table costs less than the
chain it names (0.61–0.82 of the time of six comparisons; 0.14–0.17 of the
lexer's eight-operand character test); a predicate method costs a call (10–20 ns), one
variable for the whole about 8 ns with OPcache and nothing under the JIT;
computing the parts before the `if` loses the short-circuit (up to 3×), and a
specification object costs 4.5–7× (summarised in [CONDITIONS.md](CONDITIONS.md)).

## Status of the proposals

Every recommendation above comes from one machine and one build of each PHP
version and carries the label *replication pending* (PROTOCOL §1). Running the
same scripts on a second machine (the author's, or a CI runner) is the step
before any erratum. SE-03 needs it most: its preregistered rule came out
inconclusive because the cost was larger than predicted, and its restated
hypothesis must be confirmed before it backs a norm.

## Running

```bash
cd spec-experiments
python3 harness/lab.py check                       # PHP, Valgrind and the modes
python3 harness/lab.py run SE-03-named-arguments   # one experiment
python3 harness/lab.py run --all                   # every experiment
python3 harness/lab.py report SE-03-named-arguments
tools/setup.sh                                     # once, for SE-15 and SE-16
```

`PHP84` and `PHP85` name the binaries when they are not `php8.4` and `php8.5`;
`SE_CORPUS` names a folder for the clones of SE-15 and SE-16. A full run takes
about two hours on two vCPUs.

## Layout

```text
spec-experiments/
  PROTOCOL.md      how every experiment is measured and decided
  LITERATURE.md    the review behind the hypotheses
  DEVKIT.md        from a verdict to a check
  NAMING.md        how the specification names things, and the naming study
  CONDITIONS.md    compound conditions: the rules, the literature, the forms that name them
  harness/         runner, runtime probe, statistics
  tools/           setup of the static-analysis tools of SE-15 and SE-16
  SE-NN-*/         README (hypothesis, rule, method, results, verdict), case.php, data/
```

## Limits

Every number comes from one machine, a shared cloud VM of two vCPUs, and from
one build each of PHP 8.4.28 and 8.5.13. Instruction counts carry over between
machines better than times do. Microbenchmarks isolate one construct; none of
these results states the speed of a service, and each gives its cost per
operation so a reader can scale it.
