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

Pending.

## Verdict

Pending.
