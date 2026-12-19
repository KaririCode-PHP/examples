"""Opt-in local viewer for one starter trace. No listener or trace files."""
from dataclasses import dataclass
import json
import os
import sys

TTL_SECONDS = 300
PHASES = ('decode', 'run', 'encode')
LIMIT_NS = 60_000_000_000


def local_only():
    if os.getenv('APP_ENV') != 'local' or os.getenv('KCODE_ENV', 'local') != 'local':
        raise SystemExit('Local development only. Set APP_ENV=local.')


def unique(items):
    if len(dict(items)) != len(items):
        raise ValueError
    return dict(items)


@dataclass(frozen=True, slots=True)
class Trace:
    transport: str
    status: int
    phase: str
    elapsed: int
    durations: tuple
    pipeline: int | None


def parse(line):
    if not line or len(line) > 1024:
        raise ValueError
    event = json.loads(line, object_pairs_hook=unique)
    if type(event) is not dict or set(event) != {'transport','status','phase','elapsedNs','phasesNs'}:
        raise ValueError
    channel, status, phase = event['transport'], event['status'], event['phase']
    if channel not in ('console', 'http') or phase not in PHASES:
        raise ValueError
    if type(status) is not int or status not in (200, 400, 405, 406, 415, 422, 500):
        raise ValueError
    if (status == 200 and phase != 'encode') or (400 <= status < 500 and phase != 'decode'):
        raise ValueError
    times = event['phasesNs']
    expected = set(PHASES[:PHASES.index(phase)+1])
    if phase == 'encode':
        expected.add('pipeline')
    if type(times) is not dict or set(times) != expected:
        raise ValueError
    total = event['elapsedNs']
    if any(type(n) is not int or not 0 <= n <= LIMIT_NS for n in [total, *times.values()]):
        raise ValueError
    if sum(times.get(p, 0) for p in PHASES) != total or times.get('pipeline', 0) > times.get('run', 0):
        raise ValueError
    return Trace(channel, status, phase, total, tuple(times.get(p) for p in PHASES), times.get('pipeline'))


def window(trace):
    local_only()
    import tkinter as tk
    root = tk.Tk()
    root.title('KaririCode · Fluxo local')
    root.geometry('720x445')
    root.resizable(False, False)
    canvas = tk.Canvas(root, width=720, height=445, bg='#101b29', highlightthickness=0)
    canvas.pack()

    def label(x, y, text, size=11, color='#eaf3ff', weight='normal', anchor='w'):
        canvas.create_text(x, y, text=text, anchor=anchor, fill=color, font=('DejaVu Sans', size, weight))

    def duration(n):
        return '—' if n is None else f'{n / 1e6:.3f} ms'

    label(32, 32, 'KARIRICODE   /   FLUXO LOCAL', 10, '#81dfcb', 'bold')
    label(688, 32, f'{trace.transport.upper()}   ·   {trace.status}', 11,
          '#81dfcb' if trace.status == 200 else '#ffb885', 'bold', 'e')
    label(32, 81, duration(trace.elapsed), 26, weight='bold')
    label(688, 84, f'Última etapa   /   {trace.phase}', 11, '#bdcfe3', anchor='e')
    canvas.create_line(32, 120, 688, 120, fill='#35475d')
    for i, (name, ns) in enumerate(zip(PHASES, trace.durations)):
        y = 163 + 60*i
        label(32, y, name, 12, weight='bold')
        canvas.create_rectangle(145, y-7, 480, y+7, fill='#273b51', width=0)
        if ns:
            width = max(1, round(335 * ns / trace.elapsed))
            canvas.create_rectangle(145, y-7, 145+width, y+7, width=0,
                                    fill='#ffbe76' if ns == max(n or 0 for n in trace.durations) else '#6bcabc')
        label(610, y, duration(ns), anchor='e')
        pct = '—' if ns is None or not trace.elapsed else f'{100*ns/trace.elapsed:.1f}%'
        label(688, y, pct, 10, '#bdcfe3', anchor='e')
    label(32, 341, f'Pipeline dentro de run   ·   {duration(trace.pipeline)}', 11, '#bdcfe3')
    canvas.create_line(32, 376, 688, 376, fill='#35475d')
    label(32, 408, 'Somente em memória   ·   fecha em 5 min', 10, '#bdcfe3')
    label(688, 408, 'Esc   Fechar', 10, '#81dfcb', 'bold', 'e')
    root.bind('<Escape>', lambda _: root.destroy())
    root.after(TTL_SECONDS * 1000, root.destroy)
    return root


if __name__ == '__main__':
    local_only()
    try:
        sample = parse(sys.stdin.buffer.readline(1025))
    except (ValueError, RecursionError):
        raise SystemExit('Unsupported trace. No data displayed.') from None
    window(sample).mainloop()
