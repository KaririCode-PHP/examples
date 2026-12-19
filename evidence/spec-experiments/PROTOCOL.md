# Protocol of the specification experiments

This protocol says how every experiment of this folder is measured and how its
result is turned into a verdict. It was committed, with every hypothesis and its
thresholds, before any measurement was taken; a result never edits a prediction,
and a change of method after the fact is listed under *Deviations* in the
experiment's README.

## 1. What an experiment is for

Each experiment tests one hypothesis that can confirm, refine or add a norm of
the KaririCode Specification (V4.7.0) or of the ARFA 1.3 text. A hypothesis
names the section it bears on, the prediction, the condition that supports it,
the condition that refutes it, and what the specification would gain in either
case. Inconclusive is a legitimate outcome and leaves the norm unchanged.

A verdict is evidence from one environment. A norm proposed from it carries the
label *replication pending* until a second machine, the author's or CI, repeats
the measurement with the same scripts.

## 2. Runtime

| Item | Value |
| --- | --- |
| PHP | 8.4.28 (primary) and 8.5.13 (replication), CLI, NTS, Ondřej Surý's builds for Ubuntu 24.04 |
| Valgrind | 3.22.0, Cachegrind with `--cache-sim=no` |
| Machine | shared cloud VM, 2 vCPU (Intel Xeon @ 2.10 GHz), 7.8 GiB, Linux 6.18; no CPU pinning |
| Python | 3.13 for the harness and the statistics; no third-party package |

PHP runs hermetic, as `kcode perf:cachegrind` and the proofs of §13.3 run it:
`php -n` with OPcache loaded (PHP 8.4 loads `zend_extension=opcache`; PHP 8.5
builds it in), `zend.enable_gc=0`, PCOV and Xdebug off. The three modes are
those of §13.4 and Devkit SPEC-015 §5.3:

| Mode | Settings |
| --- | --- |
| `plain` | `opcache.enable_cli=0` |
| `opcache` | `opcache.enable_cli=1`, `opcache.jit=disable`, `opcache.jit_buffer_size=0` |
| `jit` | `opcache.enable_cli=1`, `opcache.jit=tracing`, `opcache.jit_buffer_size=64M` |

Every run prepends `harness/probe.php`, which records at shutdown the PHP
version, whether OPcache and the JIT were on, the runs of the cycle collector
and whether an instrumenting extension was loaded. A run whose record
contradicts its mode is refused, as Devkit refuses it (SPEC-015 §5.3).

## 3. Workloads

A case is one PHP file run as `php case.php <passes> <size> <variant>`. One
pass is one unit of work on `size` items. Each variant folds its result into a
checksum that the script prints at the end, so the engine cannot drop the work,
and every variant of a case must print the same checksum for the same size: a
faster variant that computes something else is not a result. A case that
injects extra work on purpose (SE-02) declares it.

## 4. Instruction counts

The primary measure of a constant-factor question is the instruction count of
one steady pass, as §13.4 defines it: the `I refs` of a run of `warmup + 2`
passes minus those of a run of `warmup + 1` passes, with `warmup = 1`. One run
per lane is enough when counts are deterministic for one build; SE-01 tests
that claim first, and if it fails every count is taken five times and the median
used (recorded as a deviation).

Reported per lane: instructions per pass, instructions per item, and the ratio
to the case's reference variant in the same mode. A ratio above 1 means the
variant costs more.

## 5. Times

§13.4 lets a claim of speed rest only on times compared within one run, so
times are taken as paired rounds:

- `R = 15` rounds per mode unless the experiment says otherwise.
- In each round every variant runs once, in its own process, in an order that
  rotates and reverses from round to round.
- The process runs `w` warm-up passes and `P` timed passes and prints the
  nanoseconds per pass measured with `hrtime(true)`; process start-up is not
  timed.
- The statistic is, per round, the ratio of the variant to the reference; the
  result is the median of those ratios and its 95% percentile bootstrap
  interval over rounds (10,000 resamples, seed 20261217), as Kalibera and Jones
  recommend for ratios.

Times are descriptive in this environment: a shared cloud VM varies from run to
run (Laaber et al., 2019). A hypothesis that needs a time condition requires the
interval to exclude 1 in the predicted direction.

## 6. Growth exponents

An algorithmic-cost hypothesis follows the proof of §13.3 and SPEC-015 §4
exactly: instructions of a steady pass at `n`, `2n` and `4n`, in the three
modes, with `n = 1,000` for the flagged form and `n = 8,000` for the remedy;
`e = log2(I(2n) / I(n))` at both doublings. A form is quadratic when `e ≥ 1.8`
at both doublings in all three modes, and a remedy linear when `e ≤ 1.2`. The
workloads keep the layout of `tests/Fixtures/performance/<rule>/` (`flagged.php`
and `clean.php` with the same named variants), so a proved form can move into
Devkit as it is.

## 7. Verdicts

| Verdict | Meaning |
| --- | --- |
| Supported | every predeclared condition of support holds |
| Refuted | the predeclared condition of refutation holds |
| Inconclusive | neither holds |

Each verdict ends in one recommendation: *propose a norm*, *amend a norm*, *keep
the norm*, *no change*, or *replicate first*, and names the Devkit mechanism
that would check the norm ([DEVKIT.md](DEVKIT.md)).

## 8. Threats to validity, stated in advance

- **Isolation.** A microbenchmark isolates one construct. Its share of a real
  request is smaller; each result gives the cost per operation so a reader can
  scale it, and no verdict extrapolates to a service.
- **Instructions are not time.** The parser ran 8 to 10% fewer instructions
  than nikic/php-parser and took 7 to 19% more time (§13.4). Where the two
  measures disagree, the README says so.
- **One build per version.** Counts belong to one PHP build; ratios move less
  than absolute counts.
- **Valgrind and the JIT.** Valgrind translates the code the JIT emits; SE-01
  checks that the counts of `jit` lanes do not change with
  `--smc-check=all-non-file`.
- **Noise.** Two shared vCPUs; rounds are paired and ratios are compared within
  a round.
- **The author of the experiments chose the hypotheses.** Hypotheses that
  could weaken a current norm are included on purpose (SE-06, SE-07, SE-16).

## 9. Reproduction

```bash
cd spec-experiments
python3 harness/lab.py check                       # PHP, Valgrind and the modes
python3 harness/lab.py run SE-03-named-arguments   # one experiment
python3 harness/lab.py run --all                   # every experiment
python3 harness/lab.py report SE-03-named-arguments
```

`PHP84` and `PHP85` name the binaries when they are not `php8.4` and `php8.5`.
Raw data are written under each experiment's `data/`, and the report recomputes
every table of the README from them.
