"""Counterbalanced T-22 sessions. No identifiers or free-text feedback."""
import json
import statistics
import sys
import termios
import time
import tty

import panel


def order(slot):
    return ('terminal', 'panel') if slot % 2 else ('panel', 'terminal')


def fixture(slot, trial):
    # Matched synthetic durations with a different bottleneck on each trial.
    times = [900_000, 1_400_000, 1_100_000]
    index = (slot + trial) % 3
    times[index] = 8_000_000 + 50_000 * trial
    event = dict(transport='console', status=200, phase='encode', elapsedNs=sum(times),
                 phasesNs=dict(zip(panel.PHASES, times), pipeline=times[1] // 2))
    return json.dumps(event, separators=(',', ':')), str(index + 1)


def trial(mode, sample):
    input(f'{mode} · 1 decode, 2 run, 3 encode. Pressione Enter para começar. ')
    if mode == 'terminal':
        fd = sys.stdin.fileno()
        saved = termios.tcgetattr(fd)
        try:
            tty.setcbreak(fd)
            print(sample, flush=True)
            start = time.monotonic()
            while True:
                key = sys.stdin.read(1)
                if not key:
                    raise SystemExit('Cancelled')
                if key in ('1', '2', '3'):
                    return key, time.monotonic()-start
        finally:
            termios.tcsetattr(fd, termios.TCSADRAIN, saved)
    root = panel.window(panel.parse(sample))
    response = []
    root.update()
    root.focus_force()
    start = time.monotonic()

    def answer(event):
        if event.char in ('1', '2', '3'):
            response.append((event.char, time.monotonic()-start))
            root.destroy()

    root.bind('<KeyPress>', answer)
    root.mainloop()
    if not response:
        raise SystemExit('Cancelled')
    return response[0]


def collect(slot):
    print('Identifique a etapa mais demorada. Pipeline faz parte de run.')
    results = []
    for i, mode in enumerate(order(slot)):
        sample, correct = fixture(slot, i)
        key, duration = trial(mode, sample)
        if not 0 < duration < panel.TTL_SECONDS:
            raise SystemExit('Session expired')
        rating = input('Clareza de 1 (baixa) a 5 (alta): ')
        if rating not in ('1', '2', '3', '4', '5'):
            raise SystemExit('Invalid rating')
        results.append([mode, round(duration*1000), key == correct, int(rating)])
    print(json.dumps([slot, results]))


def summarize(lines):
    pairs = {}
    for line in lines:
        slot, results = json.loads(line)
        if type(slot) is not int or slot not in range(1, 6) or slot in pairs or len(results) != 2:
            raise ValueError
        pair = {}
        for expected, (mode, ms, correct, rating) in zip(order(slot), results, strict=True):
            if (mode != expected or type(ms) is not int or not 0 < ms < 300000
                    or type(correct) is not bool or type(rating) is not int or not 1 <= rating <= 5):
                raise ValueError
            pair[mode] = (ms, correct, rating)
        pairs[slot] = pair
    if len(pairs) != 5:
        raise ValueError
    gain = [p['terminal'][0]-p['panel'][0] for p in pairs.values()]
    return dict(paired_median_saved_ms=statistics.median(gain),
                faster=sum(x > 0 for x in gain),
                correct={m: sum(p[m][1] for p in pairs.values()) for m in order(1)},
                clarity={m: statistics.median(p[m][2] for p in pairs.values()) for m in order(1)})


if __name__ == '__main__':
    panel.local_only()
    if sys.argv[1:] == ['summary']:
        try:
            print(json.dumps(summarize(sys.stdin)))
        except (ValueError, TypeError, RecursionError):
            raise SystemExit('Expected five complete, distinct sessions.') from None
    elif len(sys.argv) == 2 and sys.argv[1] in ('1', '2', '3', '4', '5'):
        collect(int(sys.argv[1]))
    else:
        raise SystemExit('Use study.py 1..5 or study.py summary')
