"""Rebuild the KC-28I tables from verified per-window measurements."""
import csv
from pathlib import Path
from statistics import median

with Path(__file__).with_name('measurements.csv').open() as stream:
    rows = list(csv.DictReader(stream))
clients = (1, 16, 64)
names = ('kariricode_base', 'kariricode', 'laravel', 'symfony', 'runtime_base', 'runtime')
samples = {(int(r['clients']), int(r['round']), r['adapter']): r for r in rows}
expected = {(c, i, n) for c in clients for i in range(1, 6) for n in names}
if len(rows) != len(expected) or set(samples) != expected:
    raise ValueError('Incomplete or duplicate trial')

if sum(int(r['responses']) for r in rows) != 57009739 or sum(int(r['expected_4xx']) for r in rows) != 7750216:
    raise ValueError('Counts differ from the verified run')
for c, i, n in expected:
    if n in ('kariricode', 'runtime'):
        new, old = samples[c,i,n], samples[c,i,n+'_base']
        if (float(new['rps']) <= float(old['rps']) or
                any(float(new[k]) >= float(old[k]) for k in ('p95_ms','p99_ms'))):
            raise ValueError(f'Check paired conclusion at {c}, {i}, {n}')


def values(c, n, field):
    return [float(samples[c, i, n][field]) for i in range(1, 6)]


def changes(c, n, field):
    return [100 * (new / old - 1) for new, old in zip(values(c,n,field), values(c,n+'_base',field))]


for group in (names[:4], names[4:]):
    print('| Clients | Profile | Responses/s | p95 ms | p99 ms | End RSS MiB |')
    print('|---:|---|---:|---:|---:|---:|')
    for c in clients:
        for n in group:
            rate, p95, p99, rss = [median(values(c,n,k)) for k in ('rps','p95_ms','p99_ms','rss_end_MiB')]
            print(f'| {c} | {n} | {rate:,.0f} | {p95:.3f} | {p99:.3f} | {rss:.2f} |')
    print()

print('| Clients | Profile | Rate change | Rate range across pairs | Faster pairs | p95 change | p99 change |')
print('|---:|---|---:|---:|---:|---:|---:|')
for c in clients:
    for n in ('kariricode', 'runtime'):
        rate, p95, p99 = [changes(c,n,k) for k in ('rps','p95_ms','p99_ms')]
        print(f'| {c} | {n} | {median(rate):+.2f}% | {min(rate):+.2f}% to {max(rate):+.2f}% | '
              f'{sum(x > 0 for x in rate)}/5 | {median(p95):+.2f}% | {median(p99):+.2f}% |')
