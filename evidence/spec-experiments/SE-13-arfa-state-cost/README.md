# SE-13 · How does an ARFA state transition scale?

Status: preregistered on 2026-12-17 · Specification: ARFA 1.3 §11.2–§11.3
(proposed erratum in `arfa/performance-erratum.md`), §3 (P1) · Code:
`kariricode/framework` 4.4.0, `KaririCode\Framework\State\PayloadState`

## Question

The proposed erratum to ARFA §11.2 says a transition costs Θ(s) in the
serialized size of the state, because a fresh SHA-256 reads every byte. The
framework also keeps history: under `RetentionPolicy::full()` each transition
builds the history as `[...$history, $transition]`, a new array of every earlier
transition. Measured on the framework itself, how does a transition scale with
the size of the data and with the length of the history?

## Hypotheses

- **H13a, size.** With retention disabled, the instructions of one transition
  grow linearly with the size of the data: `e = log2(I(2s) / I(s))` between 0.85
  and 1.15 at the two largest doublings, in every mode.
- **H13b, history.** Under full retention, the instructions of one transition
  grow linearly with the number of transitions already kept (`e ≥ 0.8` at the
  two largest doublings of the history), so k transitions cost Θ(k²); under
  `bounded(8)` and `disabled` they do not grow (`e ≤ 0.2`).

## Decision rule

| Outcome | Condition | Consequence |
| --- | --- | --- |
| H13a supported | as stated | evidence for the erratum to ARFA §11.2, with a cost per KiB for §11.3 |
| H13b supported | as stated | the ARFA erratum and the framework's docs say that full retention costs Θ(k) per transition; long-lived states (level 3 workers) use bounded retention, or the framework keeps history in a structure that appends in O(1) |
| Refuted | e outside the bands | report the shape actually measured |

## Method

- `case.php` loads `framework-orders/vendor/autoload.php` with a fixed clock.
  The lock pinned framework 4.4.0 on that day; commit 8fde078 has both files.
- H13a: data of 256, 512, 1,024, 2,048 and 4,096 records (each three scalar
  fields); one pass is one `transform()` with retention disabled.
- H13b: a state that already holds 256, 512, 1,024, 2,048 or 4,096 transitions
  (built before the counted passes); one pass is one `transform()` on data of
  16 records, under `full()`, `bounded(8)` and `disabled()`.
- Instructions in the three modes on PHP 8.4.

## Devkit path

None directly. A supported H13b is a framework issue (an O(1) history append)
and a line in ARFA's erratum.

## Results

Instructions of one steady pass (one `transform()`), PHP 8.4.28. The full table,
with every size and doubling, is in `data/report.md`.

| Series | n = 256 | 1,024 | 4,096 | e 1,024→2,048 | e 2,048→4,096 |
| --- | ---: | ---: | ---: | ---: | ---: |
| size-disabled (n records) | 1,125,270 | 4,541,210 | 18,743,252 | 1.03 | 1.02 |
| history-full (n transitions kept) | 95,932 | 125,110 | 241,942 | 0.39 | 0.56 |
| history-bounded(8) | 87,306 | 87,320 | 87,304 | 0.00 | −0.00 |
| history-disabled | 85,346 | 85,360 | 85,364 | 0.00 | 0.00 |

Values for `plain`; `opcache` and `jit` differ by less than 0.4% and give the
same exponents, because the work is in `serialize()`, `hash()` and array copies,
which run in C in every mode.

A least-squares line fits both growing series in every mode with R² ≥ 0.99995:

- **Size.** About 4,595 instructions per record. The 4,096 records serialize to
  304,269 bytes, so a transition costs about 62 instructions per serialized
  byte, some 63,000 per KiB.
- **History.** About 86,000 instructions per transition plus 38 per transition
  the history already keeps. Under full retention the cost of a transition grows
  with every transition, and k transitions cost about 86,000·k + 19·k²: the
  square term passes the linear one near k = 4,500.

### Framework 6.6.1, 29 December 2026

The orders lock now pins framework 6.6.1, where the class is
`KaririCode\Framework\Core\State\PayloadState`. The same experiment ran on
another machine with PHP 8.4.21 and Valgrind 3.22.0. Its files are in
[`data/2026-12-29/`](data/2026-12-29/report.md). Values for `plain`:

| Series | n = 256 | 1,024 | 4,096 | e 1,024→2,048 | e 2,048→4,096 |
| --- | ---: | ---: | ---: | ---: | ---: |
| size-disabled (n records) | 1,149,616 | 4,641,317 | 19,143,758 | 1.03 | 1.02 |
| history-full (n transitions kept) | 97,453 | 126,646 | 243,793 | 0.39 | 0.56 |
| history-bounded(8) | 88,816 | 88,825 | 88,809 | 0.00 | −0.00 |
| history-disabled | 86,904 | 86,913 | 86,897 | 0.00 | −0.00 |

The exponents are the ones of framework 4.4.0, so the verdict stands. Each
count is 1% to 2% higher; the PHP build differs too, so this does not say how
much of it comes from the framework.

## Verdict

- H13a, **supported**: e between 1.01 and 1.03 at every doubling in all modes. A
  transition is Θ(s), as the proposed erratum to ARFA §11.2 says.
- H13b, **refuted as stated**: under full retention e is 0.39 and 0.56 at the
  two largest doublings, below the predicted 0.8. The growth is real and exactly
  linear (38 instructions per kept transition), but the fixed cost of a
  transition hides it below about 2,300 transitions, which the prediction did
  not allow for. Bounded and disabled retention do not grow, as predicted.

Recommendation: **amend the norm** (replication pending). The erratum to ARFA
§11.2 and §11.3 can state the measured cost per KiB, and that full retention
adds a cost per kept transition, so a long-lived state (a level-3 worker) uses
bounded retention. For the framework, an issue rather than a norm: keeping the
history as a chain of transitions that each point to the previous one would
make an append O(1); any immutable PHP array append copies the array.
