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

- `case.php` loads `framework-orders/vendor/autoload.php` (the pinned lock,
  framework 4.4.0) with a fixed clock.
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

Pending.

## Verdict

Pending.
