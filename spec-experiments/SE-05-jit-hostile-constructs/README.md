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

Pending.

## Verdict

Pending.
