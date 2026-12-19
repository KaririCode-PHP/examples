# T-22 · Local trace viewer experiment

**Decision — keep terminal inspection as the default.** The desktop prototype is for a five-developer comparison. The CI checks only software behavior. No human results have been collected. The starter does not ship this directory or expose a panel endpoint.

## Display one local invocation

Use a trusted development checkout on Linux with Python 3.10+, Tk, PHP 8.4+ and Composer. Run from the repository root with a synthetic quantity. The redirection sends only the trace on standard error to the viewer and discards the response.

```sh
export APP_ENV=local
demo="$(mktemp -d)/orders"
php starter/create.php "$demo"
composer install --working-dir="$demo"
php "$demo/app.php" add console --apply
php "$demo/app.php" trace Quote '{"quantity":2}' 2>&1 >/dev/null | python3 -B optional/panel/panel.py
```

Each bar represents a non-overlapping share of the measured invocation. Pipeline time is already included in run. A dash means no measurement. Escape closes the window. The viewer reads a single line up to 1024 bytes, accepts known transports, phases and statuses and checks integer durations against the total. Unknown fields, duplicate keys and malformed records fail closed. The viewer never renders raw input or exception text.

The process keeps one event in memory until exit and closes after five minutes. No listener, log file, clipboard export, collector or automatic startup is provided. APP_ENV must be local and KCODE_ENV must be local or absent. Environment flags are development guards, not user authentication. Keep the desktop private. Use only trusted trace producers. Process arguments, shell history, screen capture and terminal scrollback are outside the viewer's control. To withdraw it, close the process and use the original trace command.

## Five-person comparison

1. Recruit five different developers. Assign anonymous slots 1 through 5. Keep names and contact details out of the results. Use the same Linux workstation and keyboard. Show the key mapping before starting. Provide no coaching after a trial begins.
2. In a private terminal run `APP_ENV=local python3 -B optional/panel/study.py 1` for the first slot. Substitute each next slot once. Odd slots start with terminal JSON, even slots with the panel. Each person gets two matched synthetic traces with different bottlenecks. Never paste real payloads into the study.
3. Press Enter when ready, then press 1 for decode, 2 for run or 3 for encode. Timing runs from display to keypress. Rate clarity from 1 to 5 for each view. Record only the final JSON line per participant. A cancelled trial produces no pair. The presenter must confirm five distinct participants. Slot numbers alone cannot prove participation.
4. Feed the five lines to `APP_ENV=local python3 -B optional/panel/study.py summary` via stdin and finish with Ctrl-D. Keep any temporary results private and discard them after the review. Record the paired median milliseconds saved, count faster, correct answers and median clarity by view. Inspect individual pairs for order effects. With five volunteers the observations are exploratory.
5. Consider adoption only with a positive paired median, at least three faster diagnoses, no loss of accuracy and a clean privacy review. A reviewer must still confirm the evidence. Missing, invalid or synthetic-only results keep the terminal default.

## Reproduce technical checks

From this directory run `xvfb-run -a python3 -B test.py "$demo"` with the generated project above. CI records executor, PHP version and Composer lock hash. Tests cover real successful and rejected starter traces, sensitive input, invalid shapes, production guards, virtual rendering, accelerated expiry and paired scoring. Scoring fixtures are synthetic and never contribute human timing evidence.
