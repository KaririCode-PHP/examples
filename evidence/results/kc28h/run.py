import csv
from pathlib import Path
from statistics import median
import subprocess
import sys

roots = [Path(arg).resolve() for arg in sys.argv[1:]]
if len(roots) != 2:
    raise SystemExit('Pass baseline and candidate HTTP checkouts with Composer dependencies installed.')
parity = Path(__file__).with_name('parity.php')
digests = [subprocess.check_output(['php', parity, root], text=True).strip() for root in roots]
if digests[0] != digests[1] or not digests[0].startswith('20000 '):
    raise RuntimeError(f'Stream parity failed: {digests}')
print('Stream parity', digests[0], file=sys.stderr)
rows = {}
probe = Path(__file__).with_name('compare.php')
writer = csv.writer(sys.stdout, lineterminator='\n')
writer.writerow(['round', 'version', 'case', 'ns', 'live_bytes'])
for r in range(1, 11):
    for side in ([0, 1] if r % 2 else [1, 0]):
        output = subprocess.check_output(['php', '-d', 'opcache.enable_cli=1', '-d', 'opcache.jit=off',
                                          probe, roots[side], str(r)], text=True)
        for name, ns, live in csv.reader(output.splitlines()):
            writer.writerow([r, ['base', 'candidate'][side], name, ns, live])
            rows.setdefault((name, side), []).append((float(ns), float(live)))
if len(rows) != 20 or any(len(values) != 10 for values in rows.values()):
    raise RuntimeError('Incomplete run')
for name, side in rows:
    if side == 0:
        a, b = [[median(column) for column in zip(*rows[name, i])] for i in range(2)]
        print(name, a, b, round(100 * (b[0] / a[0] - 1), 1), file=sys.stderr)
