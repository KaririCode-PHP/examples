"""Check balanced trials, recompute quantiles from raw histograms and summarize."""
from collections import Counter, defaultdict
import csv
import json
from pathlib import Path
from statistics import median
import sys

from run import PINS, profiles, ADAPTERS, CASES, QUOTE, percentiles, sha


def check(ok, message):
    if not ok:
        raise ValueError(message)


def verify(folder, paired=False):
    rows = []
    groups = defaultdict(list)
    seen = set()
    identity = None
    for file in sorted(folder.glob('*/run.json')):
        meta = json.loads(file.read_bytes())
        key = meta['clients'], meta['round']
        check(key not in seen and not meta['quick'], 'duplicate or smoke trial')
        seen.add(key)
        version = [meta[k] for k in ('commit','php','python','tables','release','locks')]
        if identity is None:
            identity = version
        check(identity == version, 'mixed software or artifacts')
        check(meta.get('sources') == (PINS if paired else None), 'unexpected source revisions')
        order = profiles(key[1], paired)
        check(order == meta['order'] and set(order) == set(meta['samples']), 'wrong adapter order')
        for name in order:
            cases = CASES if name.removesuffix('_base') in ADAPTERS else QUOTE
            r = meta['samples'][name]
            check(r['seconds'] >= 60 and r['warmup'] >= 30 and r['offset'] > 0, 'short run')
            raw = (file.parent / (name+'.hist.json')).read_bytes()
            check(sha(raw) == r['hist_sha256'], 'histogram checksum')
            hist = json.loads(raw)
            check(set(hist) == {case[0] for case in cases}, 'case mismatch')
            totals = Counter()
            counts = {}
            for case, buckets in hist.items():
                check(all(int(k)>0 and type(v) is int and v>0 for k,v in buckets.items()), 'invalid bucket')
                counts[case] = sum(buckets.values())
                totals.update({int(k):v for k,v in buckets.items()})
            check(min(counts.values())>0 and max(counts.values())-min(counts.values())<=1, 'unbalanced')
            q = percentiles(totals)
            check(q['count'] == r['count'], 'count mismatch')
            errors = sum(counts[c[0]] for c in cases if c[5] >= 400)
            stats = [q['count']/r['seconds'], q['p95']/1000, q['p99']/1000,
                     r['rss_kib'][1]/1024, (r['rss_kib'][1]-r['rss_kib'][0])/1024,
                     100*r['server_cpu'], 100*r['client_cpu']]
            groups[key[0],name].append(stats)
            rows.append([*key,name,q['count'],errors,*stats])
    check(seen == {(c,i) for c in (1,16,64) for i in range(1,6)}, 'need 15 trials')
    fields = ['rps','p95_ms','p99_ms','rss_end_MiB','rss_delta_MiB','server_cpu_pct','client_cpu_pct']
    with (folder / 'measurements.csv').open('w', newline='') as stream:
        writer = csv.writer(stream)
        writer.writerow(['clients','round','adapter','responses','expected_4xx',*fields])
        writer.writerows(rows)
    print('Verified', sum(row[3] for row in rows), 'responses including', sum(row[4] for row in rows), 'expected 4xx')
    print('clients adapter', *fields, 'min_rps max_rps')
    for key, values in sorted(groups.items()):
        rates = [v[0] for v in values]
        print(*key, *(round(median(col),3) for col in zip(*values)), round(min(rates),2), round(max(rates),2))


    if paired:
        index = {(c, i, name): stats for c, i, name, _, _, *stats in rows}
        for c in (1, 16, 64):
            for name in ('kariricode', 'runtime'):
                for metric, field in enumerate(fields[:3]):
                    changes = [100 * (index[c,i,name][metric] / index[c,i,name+'_base'][metric] - 1)
                               for i in range(1, 6)]
                    print('Paired', c, name, field, round(median(changes), 2), [round(x, 2) for x in changes])
        print((folder / 'measurements.csv').read_text())


if __name__ == '__main__':
    verify(Path(sys.argv[1]), '--paired' in sys.argv[2:])
