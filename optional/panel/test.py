"""Run under a virtual display, pointing to a disposable generated starter."""
import json
import os
from pathlib import Path
import subprocess
import sys

import panel
import study

if not __debug__:
    raise SystemExit('Assertions required')
app = Path(sys.argv[1]).resolve()
os.environ['APP_ENV'] = 'local'
redaction_fixture = 'patient-private-token@example.invalid'


def trace(payload):
    result = subprocess.run(['php', 'app.php', 'trace', 'Quote', payload], cwd=app,
                            capture_output=True, timeout=5)
    assert redaction_fixture.encode() not in result.stderr
    return panel.parse(result.stderr)


success = trace('{"quantity":2}')
assert success.status == 200 and success.pipeline is not None
rejection = trace(json.dumps({'quantity': 2, 'token': redaction_fixture}))
assert rejection.status == 422 and rejection.durations[1:] == (None, None)
sample = study.fixture(1, 0)[0]
event = json.loads(sample)
bad = [sample[:-1] + ',"status":200}', redaction_fixture, 'x'*1025, '[]', '{}', 'null']
for patch in [dict(payload=redaction_fixture), dict(transport=redaction_fixture), dict(phase=redaction_fixture), dict(status=True),
              dict(elapsedNs=-1), dict(phasesNs={'run':1}), dict(elapsedNs=1),
              dict(phasesNs=dict(event['phasesNs'], pipeline=redaction_fixture)),
              dict(phasesNs=dict(event['phasesNs'], pipeline=100_000_000)),
              dict(phasesNs=dict(event['phasesNs'], token=redaction_fixture))]:
    bad.append(json.dumps(event | patch))
for line in bad:
    result = subprocess.run([sys.executable, '-B', 'panel.py'], input=line, capture_output=True,
                            text=True, timeout=5)
    assert result.returncode and not result.stdout and result.stderr.strip() == 'Unsupported trace. No data displayed.'
for env in [{'APP_ENV':''}, {'APP_ENV':'production'}, {'KCODE_ENV':'production'}]:
    for command in ['panel.py', 'study.py']:
        result = subprocess.run([sys.executable, '-B', command], input=sample, text=True,
                                capture_output=True, env=dict(os.environ, **env), timeout=5)
        assert result.returncode and 'Local development only' in result.stderr

assert panel.TTL_SECONDS == 300
for data in [success, rejection]:
    root = panel.window(data)
    root.update()
    canvas = root.winfo_children()[0]
    labels = [canvas.itemcget(item, 'text') for item in canvas.find_all() if canvas.type(item) == 'text']
    assert all(canvas.bbox(item)[0] >= 0 and canvas.bbox(item)[2] <= 720 for item in canvas.find_all())
    assert str(data.status) in ''.join(labels) and redaction_fixture not in ''.join(labels)
    root.destroy()
panel.TTL_SECONDS = 1
root = panel.window(success)
closed = []
root.bind("<Destroy>", lambda event: closed.append(True) if event.widget is root else None)
root.after(2500, root.quit)
root.mainloop()
assert closed

# Synthetic arithmetic fixtures exercise the scorer only.
rows = [json.dumps([i, [[mode, 20 if mode == 'panel' else 25, True, 3] for mode in study.order(i)]])
        for i in range(1, 6)]
assert study.summarize(rows)['paired_median_saved_ms'] == 5
for invalid in [rows[:4], rows[:4] + [rows[0]], []]:
    try:
        study.summarize(invalid)
        raise AssertionError('Incomplete or repeated slots accepted')
    except ValueError:
        pass
print('T-22 technical checks passed. Human comparison pending.')
