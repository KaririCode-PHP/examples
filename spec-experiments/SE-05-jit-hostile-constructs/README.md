# SE-05 · Which constructs keep the tracing JIT out of a hot loop?

Status: preregistered on 2026-12-17 · Specification: §13.4 · Literature: JIT
RFC, IR JIT RFC, parser ADR-022, Barrett et al. (2017)

## Question

ADR-022 removed four constructs from the parser's hot frames: `finally`
blocks, `??`, `?->` and `max()`. Each is readable and none is wrong. Which of
them costs enough, under the tracing JIT, to belong on an advisory list for
declared hot lanes, and which cost nothing worth a rule?

## Hypotheses (one per construct, instructions in `jit`)

| Construct | Readable form | Rewritten form | Predicted ratio |
| --- | --- | --- | --- |
| `finally` | `try { … } finally { restore }` | restore on each exit | ≥ 1.25 |
| `max()` | `max($a, $b)` | `$a > $b ? $a : $b` | ≥ 1.15 |
| `??` | `$map[$k] ?? 0` | `isset($map[$k]) ? $map[$k] : 0` | ≥ 1.05 |
| `?->` | `$o?->value()` | `$o !== null ? $o->value() : null` | ≥ 1.05 |

Without the JIT, `finally` costs at most 10% and `max()` at least 10% (a call).

## Decision rule

| Outcome | Condition | Consequence |
| --- | --- | --- |
| Supported, per construct | ratio at or above its prediction in `jit`, time interval above 1 | the construct enters an advisory list for code reached by a declared benchmark lane |
| Refuted, per construct | ratio < 1.03 in `jit` | the construct is not listed; ADR-022's note about it is revisited |
| Inconclusive | otherwise | not listed; replicate |

## Method

- `case.php`, 200,000 iterations per pass; one pair of variants per construct
  (`finally`/`restore`, `max-call`/`compare`, `coalesce`/`isset`,
  `nullsafe`/`null-check`), each pair computing the same checksum.
- Instructions in the three modes on PHP 8.4 and 8.5; times in `opcache` and
  `jit` on PHP 8.4.
- Reference: the rewritten form.

## Devkit path

An advisory, not a failing rule: `kcode perf:hints` (new) would list the
supported constructs inside the files a lane's benchmark loads, with the
measured cost, and never fail a build. A rule in `perf:audit` needs the proof
of §13.3, which a constant factor cannot meet.

## Results

Instruction ratio of a steady pass, readable form / rewritten form (200,000
iterations per pass; PHP 8.4.28 and 8.5.13, which differ by 0.05 at most):

| Construct | plain | opcache | jit |
| --- | ---: | ---: | ---: |
| `finally` | 0.997 | 1.111 – 1.119 | 1.902 – 1.951 |
| `max()` | 1.087 | 1.865 | 2.529 |
| `??` | 0.851 | 1.025 | 1.073 |
| `?->` | 0.887 – 0.888 | 0.877 | 1.058 – 1.071 |

Time ratio over 15 paired rounds, PHP 8.4, median and 95% interval:

| Construct | opcache | jit |
| --- | ---: | ---: |
| `finally` | 1.143 [0.915, 1.211] | 1.334 [1.317, 1.376] |
| `max()` | 1.668 [1.423, 1.703] | 2.423 [2.317, 2.592] |
| `??` | 0.999 [0.960, 1.044] | 1.024 [0.964, 1.066] |
| `?->` | 0.813 [0.790, 0.908] | 1.161 [1.075, 1.176] |

`finally` and `max()` cost more in every mode with OPcache and most under the
JIT. `??` and `?->` are cheaper than their rewritten forms without the JIT, and
cost a little more under it.

## Verdict

| Construct | Prediction (jit) | Instructions | Time interval above 1 | Verdict |
| --- | --- | ---: | --- | --- |
| `finally` | ≥ 1.25 | 1.90 – 1.95 | yes | **supported** |
| `max()` | ≥ 1.15 | 2.53 | yes | **supported** |
| `??` | ≥ 1.05 | 1.07 | no | inconclusive |
| `?->` | ≥ 1.05 | 1.06 – 1.07 | yes | **supported**, narrowly |

The secondary predictions without the JIT missed narrowly: `finally` costs 11 to
12% with OPcache (predicted at most 10%) and `max()` 8.7% in `plain` (predicted at
least 10%).

Recommendation: **propose an advisory**, not a rule (replication pending):
inside code a declared benchmark lane measures, prefer the explicit comparison
to `max()` and `min()` of two values, and restore state on each exit rather than
in `finally`. `?->` enters the list with its small cost under the JIT and its
gain without it, so the advice depends on the mode the lane declares. `??` stays
off the list. Devkit mechanism: an advisory `kcode perf:hints` over the files a
lane loads; a constant factor cannot pass the proof of §13.3, so none of these
becomes a failing rule.
