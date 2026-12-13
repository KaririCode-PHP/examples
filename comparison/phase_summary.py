"""Validate the balanced design and summarize independent phase medians."""
import csv
import json
import statistics
import sys
from collections import Counter
from pathlib import Path

cases = [case[0] for case in json.loads(Path(__file__).with_name('cases.json').read_text())]
out = csv.writer(sys.stdout, lineterminator='\n')
metrics = ['wall_ns', 'load_ns', 'build_ns', 'dispatch_ns']
out.writerow(['profile', 'pairs', 'round', 'adapter', *metrics, 'static_dispatch_ns',
              'dynamic_dispatch_ns', 'order_a_dispatch_ns'])
for filename in sys.argv[1:]:
    with open(filename) as stream:
        rows = list(csv.DictReader(stream))
    if len(rows) != 3 * 4 * 4 * 3 * len(cases):
        raise ValueError('Wrong sample size')
    for pairs in ('1', '100', '500'):
        for adapter in ('kariricode', 'laravel', 'symfony', 'cached'):
            for iteration in ('1', '2', '3', '4', 'all'):
                subset = [r for r in rows if r['pairs'] == pairs and r['adapter'] == adapter
                          and iteration in ('all', r['round'])]
                if Counter(r['case'] for r in subset) != Counter(cases * (12 if iteration == 'all' else 3)):
                    raise ValueError('Unbalanced cases')
                if any(not 0 < sum(int(r[m]) for m in metrics[1:]) <= int(r['wall_ns']) for r in subset):
                    raise ValueError('Invalid timing')
                def median(metric, case=None):
                    return statistics.median(int(r[metric]) for r in subset if not case or r['case'] == case)
                out.writerow([Path(filename).stem, pairs, iteration, adapter,
                              *(median(m) for m in metrics),
                              *(median('dispatch_ns', c) for c in ('static', 'dynamic', 'order-a'))])
