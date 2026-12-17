# SE-01 · Are instruction counts deterministic?

Status: preregistered on 2026-12-17 · Specification: §13.4 · Literature:
Mytkowicz et al. (2009), SQLite's use of Cachegrind

## Question

§13.4 states that instruction counts are deterministic for one PHP build, so a
lane needs one run and no repeats, and gates them at a tolerance of 1%. Three
things could break that claim: run-to-run variation, the layout effects
Mytkowicz et al. found for time (the size of the environment shifts the stack),
and Valgrind's translation of the code the tracing JIT writes and later patches.

## Hypotheses

- **H1a, repeats.** Ten counts of the same steady pass vary by no more than
  0.01% (relative range) in each mode.
- **H1b, environment size.** Padding the environment with 0 B, 512 B, 4 KiB and
  32 KiB changes the count by no more than 0.01% in each mode.
- **H1c, JIT translation.** In `jit`, counts taken with
  `--smc-check=all-non-file` differ from the default by no more than 0.01%.
- **H1d, time (descriptive).** The coefficient of variation of the time of the
  same workload over 15 runs, and the shift of its median between environment
  sizes, measured in this VM.

## Decision rule

| Outcome | Condition | Consequence |
| --- | --- | --- |
| Supported | H1a, H1b and H1c hold in all three modes | §13.4 stands; the evidence is cited for it |
| Refuted (repeats) | H1a range above 0.1% in a mode | §13.4 requires repeats and the median; `perf:cachegrind` takes three runs |
| Refuted (layout) | H1b range above 0.1% | the gate fixes the environment (`env -i`) and records its size |
| Refuted (JIT) | H1c difference above 0.1% | `perf:cachegrind` passes `--smc-check=all-non-file` in `jit` |
| Inconclusive | any range between 0.01% and 0.1% | report, replicate on a second machine |

## Method

- Workload `case.php`, variant `mixed`: object construction, string building,
  sorting, hashing and a closure call, 20,000 items per pass.
- PHP 8.4.28 and 8.5.13, modes `plain`, `opcache` and `jit` (PROTOCOL §2).
- H1a: ten steady passes per mode. H1b: one steady pass per mode and padding,
  the padding being one variable `SE01_PAD` of the given length. H1c: one steady
  pass in `jit` with and without the option.
- H1d: 15 timed runs per padding in `opcache`, interleaved.

## Devkit path

`perf:cachegrind` already counts one run per lane. A refutation changes its
runner (repeats, a fixed environment or the Valgrind option) and the text of
§13.4; nothing changes in components.

## Results

Workload `mixed` at 20,000 items: a steady pass of 254 to 305 million
instructions, depending on the build and mode. Full tables in `data/report.md`.

**H1a, repeats.** Ten steady passes per lane:

| PHP | Mode | Minimum | Maximum | Relative range |
| --- | --- | ---: | ---: | ---: |
| 8.4 | plain | 304,655,233 | 304,655,233 | 0 |
| 8.4 | opcache | 292,994,654 | 292,994,674 | 6.8 × 10⁻⁸ |
| 8.4 | jit | 275,061,155 | 275,061,155 | 0 |
| 8.5 | plain | 284,338,549 | 284,338,549 | 0 |
| 8.5 | opcache | 274,348,573 | 274,348,573 | 0 |
| 8.5 | jit | 254,490,316 | 254,490,337 | 8.3 × 10⁻⁸ |

**H1b, environment size.** The largest relative range over paddings of 0 B,
512 B, 4 KiB and 32 KiB was 2.2 × 10⁻⁸ on PHP 8.4 and 5.2 × 10⁻⁴ on PHP 8.5:
there, 32 KiB of environment moved the `plain` and `jit` counts by about 131,000
instructions (0.046%). A follow-up at a quarter of the work (5,000 items, PHP
8.5 `plain`, paddings up to 64 KiB) moved the count by 68 instructions at most
(1.1 × 10⁻⁶), so the shift depends on the size of the heap, not only on the
environment.

**H1c, JIT translation.** `--smc-check=all-non-file` gave the same count to the
instruction on both builds (275,061,155 and 254,490,337).

**H1d, time.** PHP 8.4 `opcache`, 15 interleaved runs per padding:

| Padding | Median ns per pass | Coefficient of variation | Median / median at 0 B |
| --- | ---: | ---: | ---: |
| 0 B | 27,580,445 | 4.54% | 1.0000 |
| 512 B | 27,663,500 | 7.22% | 1.0030 |
| 4 KiB | 27,768,644 | 6.11% | 1.0068 |
| 32 KiB | 27,889,362 | 7.26% | 1.0112 |

## Verdict

- H1a, **supported**: at most 21 instructions apart in 250 to 305 million.
- H1c, **supported**: identical counts.
- H1b, **inconclusive** by the rule (5.2 × 10⁻⁴ lies between 10⁻⁴ and 10⁻³), and
  only on PHP 8.5 with a large heap and 32 KiB of environment. The shift is 20
  times smaller than the 1% tolerance of the gate.
- H1d (descriptive): one run of the same code varies by 4.5 to 7.3% in time on
  this machine, while its instruction count does not move; the medians drift
  by 1.1% with the size of the environment, the effect Mytkowicz et al. report,
  inside that noise.

Recommendation: **keep the norm** (§13.4: one run per lane, a tolerance of 1%).
§13.4 can cite this evidence and add one line: counts are deterministic to
about 10⁻⁷ between runs, and a different environment can move them by up to
0.05%, so a gate compares lanes run in the same environment, which CI does.
The rest of the experiments use one run per lane, as the protocol allowed.
