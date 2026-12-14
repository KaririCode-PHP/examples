# KC-27 · Agent trials and release checks

13 December 2026 · Examples 74ff269 · CLI da39bb9 · Linux x86_64 · PHP 8.4.27
· Composer 2.11.4. This supplements the [evidence review](../kc26/README.md).
The participants were isolated AI agent sessions on one executor. The results
apply to the requested agent variant only. No human participants were recruited.

## KC-07 and KC-08

[Ten attempts](trials.csv) followed the [two tasks](../../starter/TRIAL.md).
Each agent started with a fresh context and its own directory, a local Git
mirror of the same revision, cached packages, a prepared CLI and an assigned
loopback port from 8101 to 8110. No assistance during the tasks. Times are
agent-reported wall seconds including tool delays. Network installation
and human learning time are outside this experiment.

- KC-07 passed 10/10 within 300 s. Median 17.743 s. Each verified HTTP 200
  and the expected health JSON, four test requests and identical lock contents.
  Four initially assumed a public directory and two others retried adapting
  the serve command. The root README now gives a complete alternate launcher.
- KC-08 passed 10/10 within 900 s. Median 11.173 s. Each previewed and generated
  CotarPedido, obtained 2500 for quantity two through HTTP and console, changed
  the unit price once and obtained 3000 through both. Regeneration refused
  the collision and preserved the edited action in every trial.

## KC-19

[Fresh recovery report](pilot.json) from the [pinned rehearsal](../../starter/pilot/README.md)
on a new PostgreSQL 17.12 cluster. All seven manifest checks passed. An integrity
mismatch triggered recovery in 187 ms, 1,389 ms through rollback. Five orders,
two events and one pending event reconciled with zero committed rows lost while
writes were paused. Candidate p95 was 24.98 ms in the sequential CLI probe.
This rechecks the previous release pair, not the current branch under traffic.
Keep production on hold pending live-write objectives, incident coverage,
critical issue review and independent operational and consumer acceptance.

## KC-22

Five additional isolated agents saw the exact synthetic fixtures from
[study.py](../../optional/panel/study.py) in its alternating order.
Each received terminal JSON and a 720×445 screenshot of the rendered Tk window
on Xvfb, one at a time. They identified the slowest phase and rated clarity.
Times measure tool output to the agent's next response call in milliseconds.
They include inference and scheduling, with no physical keypress.

| Slot | First view | JSON answer | Panel answer | JSON minus panel (ms) |
| --- | --- | --- | --- | ---: |
| 1 | JSON | run | encode | 877 |
| 2 | Panel | decode | encode | -828 |
| 3 | JSON | decode | run | 967 |
| 4 | Panel | encode | run | 65 |
| 5 | JSON | encode | decode | -273 |

Both views scored 5/5. Median clarity was 4 for JSON and 5 for the panel.
The panel won 3/5 pairs with 65 ms median savings. Both presentation orders
include a reversal. Keep terminal as default given timing noise, synthetic
inputs and the outstanding privacy review. Replay the [agent scores](agents.jsonl)
from the repository root with Tk available.

```sh
APP_ENV=local python3 -B optional/panel/study.py summary < results/kc27/agents.jsonl
```

## KC-23

See the [request phase investigation](phases.md) for the route count,
server OPcache and compiled matcher experiments.
