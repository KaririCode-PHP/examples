"""Verify each raw histogram, keep all rounds and summarize without pooling percentiles."""
import collections
import csv
import json
from pathlib import Path
import statistics
import sys

from bench import ADAPTERS, CASES, percentiles, sha


def check(condition, message):
    if not condition:
        raise ValueError(message)


def load(path):
    return json.loads(path.read_bytes())


def report(folder):
    groups = collections.defaultdict(list)
    workers = []
    seen = set()
    profile = None
    for path in sorted(folder.glob('*/environment.json')):
        env = load(path)
        key = env['clients'], env['round']
        check(key not in seen, 'duplicate round')
        seen.add(key)
        identity = (env['hashes'], env['commit'], env['mode'], env['runtime'], env.get('routing', 'dynamic'), env.get('server_opcache'), env.get('tables'))
        if profile is None:
            profile = identity
        check(profile == identity, 'mixed software profiles')
        full = env['mode'] == 'full'
        check((env['warmup'],env['target_seconds']) == ((30,60) if full else (1,2)), 'incorrect window')
        for name in ADAPTERS:
            directory = path.parent
            data = load(directory / (name+'.json'))
            raw = (directory / (name+'.hist.json')).read_bytes()
            check(sha(raw) == data['hist_sha256'], 'histogram checksum mismatch')
            hist = json.loads(raw)
            check(set(hist) == {c[0] for c in CASES}, 'missing workload')
            combined = collections.Counter()
            counts = []
            for label, buckets in hist.items():
                counter = collections.Counter({int(k):v for k,v in buckets.items()})
                check(all(v > 0 for v in counter.values()), 'invalid count')
                check(percentiles(counter) == data['scenarios'][label], 'scenario mismatch')
                counts.append(counter.total())
                combined.update(counter)
            check(min(counts) > 0 and max(counts)-min(counts) <= 1, 'unequal case distribution')
            check(data['seconds'] >= env['target_seconds'] and not data['errors'], 'incomplete run')
            check(combined.total() == data['count'] and percentiles(combined) == data['latency_us'], 'bad totals')
            check(data['count']/data['seconds'] == data['rps'], 'rate mismatch')
            check(sum(data['scenarios'][c[0]]['count'] for c in CASES if c[5]>=400) == data['expected_4xx'], '4xx mismatch')
            groups[key[0],name].append((env, data))
            if key[0] == 1:
                worker = load(directory / (name+'.worker.json'))
                windows = worker['windows']
                check(len(windows)==11 and windows[0]['warmup'] and not any(w['errors'] for w in windows), 'worker failure')
                workers.append([key[1],name,worker['registration_ns'],sum(w['elapsed_ns'] for w in windows[1:])/10000,
                                windows[1]['rss_kib'],windows[-1]['rss_kib']])
    check(seen == {(c,r) for c in (1,16,64) for r in range(1,6)}, 'need 15 paired rounds')
    print('Routing:',profile[4], 'server OPcache:',profile[5])
    print('Mode:',profile[2], 'source:',profile[1])
    print('clients adapter rps_median [min,max] median_round_p95_ms cpu_ms/op 4xx failures')
    with (folder/'measurements.csv').open('w',newline='') as out:
        writer = csv.writer(out)
        writer.writerow(['date','adapter','commit','lock','cpu','runtime','mode','clients','round','position',
                         'warmup_s','elapsed_s','p50_ms','p95_ms','p99_ms','rps','expected_4xx','failures',
                         'server_cpu_ms_op','rss_end_mib','sql_reads_op','hist_sha256'])
        for (clients,name), rows in sorted(groups.items()):
            results = [data for _,data in rows]
            rates = [r['rps'] for r in results]
            print(clients, name, round(statistics.median(rates),2), [round(min(rates),2),round(max(rates),2)],
                  round(statistics.median(r['latency_us']['p95'] for r in results)/1000,3),
                  round(statistics.median(r['cpu_ms'] for r in results),3), sum(r['expected_4xx'] for r in results),0)
            for env,r in rows:
                writer.writerow([env['date'],name,env['commit'],env['hashes']['composer.lock'],env['cpu'],
                                 env['runtime'],env['mode'],clients,env['round'],env['order'].index(name)+1,
                                 env['warmup'],r['seconds'],*(r['latency_us'][p]/1000 for p in ['p50','p95','p99']),
                                 r['rps'],r['expected_4xx'],r['errors'],r['cpu_ms'],r['rss_kib'][1]/1024,
                                 r['sql_reads']/r['count'],r['hist_sha256']])
    with (folder/'workers.csv').open('w',newline='') as out:
        writer = csv.writer(out)
        writer.writerow(['round','adapter','registration_ns','mean_ns_op','first_rss_kib','last_rss_kib'])
        writer.writerows(workers)


if __name__ == '__main__':
    report(Path(sys.argv[1]).resolve())
