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

| Id | Question | Section | Status |
| --- | --- | --- | --- |
| [SE-01](SE-01-instruction-determinism/README.md) | Are instruction counts deterministic, across layout and the JIT? | §13.4 | preregistered |
| [SE-02](SE-02-gate-detection/README.md) | Can a time-based check catch a 2% regression in CI? | §13.4, §29.1 | preregistered |
| [SE-03](SE-03-named-arguments/README.md) | What do named arguments cost, and where? | §30, §15 | preregistered |
| [SE-04](SE-04-call-depth/README.md) | What does extracting a method cost inside a hot loop? | §13, §14 | preregistered |
| [SE-05](SE-05-jit-hostile-constructs/README.md) | Which constructs keep the tracing JIT out of a hot loop? | §13.4 | preregistered |
| [SE-06](SE-06-callbacks-vs-loops/README.md) | What does §30's preference for array callbacks cost? | §30 | preregistered |
| [SE-07](SE-07-dispatch/README.md) | Does polymorphism cost in PHP what it costs in C++? | §14, §18 | preregistered |
| [SE-08](SE-08-property-access/README.md) | Is reading a property the fast choice §18 makes it look? | §18, §30 | preregistered |
| [SE-09](SE-09-type-declarations/README.md) | What is the price of "Type-Safety > Performance Raw"? | §1 | preregistered |
| [SE-10](SE-10-immutability/README.md) | What does an immutable update cost? | §1.1 | preregistered |
| [SE-11](SE-11-exceptions-vs-results/README.md) | Are Result objects also the cheaper way to fail? | §8 | preregistered |
| [SE-12](SE-12-value-objects/README.md) | Do value objects cost much on the way through? | §6, §18 | preregistered |
| [SE-13](SE-13-arfa-state-cost/README.md) | How does an ARFA state transition scale? | ARFA §11 | preregistered |
| [SE-14](SE-14-kc-perf-candidates/README.md) | Which other loops cost the square of their data? | §13.3 | preregistered |
| [SE-15](SE-15-ecosystem-prevalence/README.md) | Which candidate forms does the ecosystem contain? | §13.3 | preregistered |
| [SE-16](SE-16-budget-overlap/README.md) | Do the two complexity budgets flag the same methods? | §13 | preregistered |

## Layout

```text
spec-experiments/
  PROTOCOL.md      how every experiment is measured and decided
  LITERATURE.md    the review behind the hypotheses
  DEVKIT.md        from a verdict to a check
  harness/         runner, runtime probe and statistics
  SE-NN-*/         README (hypothesis, rule, method, results, verdict), case.php, data/
```

## Limits

Every number comes from one machine, a shared cloud VM of two vCPUs, and from
one build each of PHP 8.4.28 and 8.5.13. Instruction counts carry over between
machines better than times do; a norm proposed from these results waits for a
second machine to repeat them. Microbenchmarks isolate one construct; none of
these results states the speed of a service.
