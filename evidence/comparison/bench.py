"""Linux closed-loop HTTP sampler. One invocation = one paired round on one host."""
import argparse
import collections
import concurrent.futures
import contextlib
import datetime
import hashlib
import http.client
import json
import itertools
import math
import os
from pathlib import Path
import platform
import socket
import subprocess
import time
import tempfile

ROOT = Path(__file__).resolve().parent
PHP = ['php', '-d', 'opcache.enable_cli=0', '-d', 'opcache.jit=off', '-d', 'display_errors=0']
ADAPTERS = ['kariricode', 'laravel', 'symfony']
CASES = json.loads((ROOT / 'cases.json').read_text())


def sha(data):
    return hashlib.sha256(data).hexdigest()


def process(pid):
    fields = Path(f'/proc/{pid}/stat').read_text().split()
    return ((int(fields[13])+int(fields[14])) / os.sysconf('SC_CLK_TCK'),
            int(fields[23])*os.sysconf('SC_PAGE_SIZE')//1024)


@contextlib.contextmanager
def server(name, cpu):
    with socket.socket() as sock:
        sock.bind(('127.0.0.1', 0))
        port = sock.getsockname()[1]
    env = dict(os.environ, APP_ENV='benchmark', BENCH_ADAPTER=name)
    env.pop('PHP_CLI_SERVER_WORKERS', None)
    p = subprocess.Popen(['taskset', '-c', str(cpu), *PHP, '-S', f'127.0.0.1:{port}', 'router.php'],
                         env=env, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
    try:
        for _ in range(200):
            if p.poll() is not None:
                raise RuntimeError('server exited')
            try:
                socket.create_connection(('127.0.0.1', port), timeout=2).close()
                break
            except ConnectionRefusedError:
                time.sleep(.01)
        yield p.pid, port
    finally:
        p.terminate()
        p.wait(timeout=5)


def request(port, case):
    name, method, uri, auth, body, status, data = case
    conn = http.client.HTTPConnection('127.0.0.1', port, timeout=15)
    try:
        conn.request(method, uri, body, {'Authorization':auth, 'Content-Type':'application/json'})
        response = conn.getresponse()
        wire = response.read()
        if (response.status != status or response.getheader('Content-Type') != 'application/json'
                or wire != json.dumps(data, separators=(',', ':')).encode()):
            raise RuntimeError(f'{name}: unexpected response, status {response.status}')
        state = response.getheader('X-Bench-OPcache')
        if 'opcache.enable_cli=1' in PHP and state != 'on':
            raise RuntimeError('Server OPcache inactive')
        return state
    finally:
        conn.close()


def measure(pid, port, clients, seconds):
    hist = {case[0]:collections.Counter() for case in CASES}
    sequence = itertools.cycle(CASES)
    def run(_):
        samples = []
        while time.monotonic() < deadline:
            case = next(sequence)
            begin = time.perf_counter_ns()
            request(port, case)
            samples.append((case[0], (time.perf_counter_ns()-begin+999)//1000))
        return samples

    cpu, rss = process(pid)
    gen = time.process_time()
    start = time.monotonic()
    deadline = start + seconds
    with concurrent.futures.ThreadPoolExecutor(clients) as pool:
        results = list(pool.map(run, range(clients)))
    elapsed = time.monotonic()-start
    cost, end_rss = process(pid)
    client_cpu = time.process_time()-gen
    for group in results:
        for key, us in group:
            hist[key][us] += 1
    total = collections.Counter()
    for counts in hist.values():
        total.update(counts)
    n = total.total()
    if not n:
        raise RuntimeError('no responses')
    return dict(seconds=elapsed, count=n, rps=n/elapsed, cpu_ms=(cost-cpu)*1000/n,
                generator_cpu_fraction=client_cpu/elapsed, server_cpu_fraction=(cost-cpu)/elapsed,
                rss_kib=[rss,end_rss], expected_4xx=sum(hist[c[0]].total() for c in CASES if c[5]>=400),
                sql_reads=sum(hist[k].total() for k in ['order-a','order-b','missing']), errors=0,
                latency_us=percentiles(total), scenarios={k:percentiles(h) for k,h in hist.items()},
                histogram_us=hist)


def percentiles(hist):
    n = hist.total()
    result = {'count':n}
    cumulative = 0
    for value, count in sorted(hist.items()):
        cumulative += count
        for p in [50,95,99]:
            if cumulative >= math.ceil(n*p/100):
                result.setdefault('p'+str(p),value)
    return result


def read(path):
    return Path(path).read_text().strip() if Path(path).exists() else 'unknown'


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument('out', type=Path)
    parser.add_argument('--clients', type=int, choices=[1,16,64], required=True)
    parser.add_argument('--round', type=int, choices=range(1,6), required=True)
    parser.add_argument('--opcache', action='store_true')
    parser.add_argument('--compiled', action='store_true')
    parser.add_argument('--quick', action='store_true')
    parser.add_argument('--workers', action='store_true')
    args = parser.parse_args()
    if not os.getenv('BENCH_DSN', '').startswith('pgsql:'):
        raise SystemExit('Set BENCH_DSN to the disposable PostgreSQL fixture')
    cpus = sorted(os.sched_getaffinity(0))
    if len(cpus) < 2:
        raise SystemExit('Two CPUs required')
    os.sched_setaffinity(0, {cpus[-1]})
    out = args.out.resolve()
    os.chdir(ROOT)
    out.mkdir(parents=True)
    for key in ('BENCH_TABLE_DIR', 'BENCH_TABLES'):
        os.environ.pop(key, None)
    tables = tempfile.TemporaryDirectory()
    if args.compiled or args.opcache:
        PHP.extend(['-d', 'opcache.enable=1', '-d', 'opcache.enable_cli=1'])
    if args.compiled:
        manifest = subprocess.check_output([*PHP, 'warm.php', tables.name], text=True)
        os.environ.update(BENCH_TABLES=manifest, BENCH_TABLE_DIR=tables.name)
        # Allow the normal OPcache file update protection window to expire.
        time.sleep(3)
    warm, seconds = (1, 2) if args.quick else (30, 60)
    offset = (args.round-1) % 3
    order = ADAPTERS[offset:] + ADAPTERS[:offset]
    meta = dict(date=datetime.datetime.now(datetime.timezone.utc).isoformat(),
        commit=subprocess.check_output(['git','rev-parse','HEAD'],text=True).strip(),
        runner=os.getenv('ImageVersion', 'local'), mode='quick' if args.quick else 'full', clients=args.clients, round=args.round, order=order,
        warmup=warm, target_seconds=seconds, system=platform.platform(), cpu_ids=[cpus[0],cpus[-1]],
        cpu=next((s.split(':')[-1].strip() for s in read('/proc/cpuinfo').splitlines() if 'model name' in s),'unknown'),
        quota=read('/sys/fs/cgroup/cpu.max'), memory=read('/sys/fs/cgroup/memory.max'),
        ram=read('/proc/meminfo').splitlines()[0], python=platform.python_version(),
        runtime=json.loads(subprocess.check_output([*PHP,'-r',"""echo json_encode([PHP_VERSION,
            ini_get('opcache.enable_cli'),ini_get('opcache.jit'),
            (new PDO(getenv('BENCH_DSN')))->getAttribute(PDO::ATTR_SERVER_VERSION)]);"""])),
        hashes={p.name:sha(p.read_bytes()) for pattern in ('*.php','*.py','cases.json','composer.lock','setup.sql')
                for p in ROOT.glob(pattern)})
    meta['routing'] = 'compiled' if args.compiled else 'dynamic'
    meta['tables'] = json.loads(manifest) if args.compiled else {}
    meta['server_opcache'] = {}
    for name in order:
        with server(name, cpus[0]) as (_, port):
            for case in CASES:
                state = request(port, case)
                if (args.compiled or args.opcache) and state != 'on':
                    raise RuntimeError('This profile requires active server OPcache')
                meta['server_opcache'][name] = state
    (out/'environment.json').write_text(json.dumps(meta, indent=2))
    for name in order:
        with server(name, cpus[0]) as (pid, port):
            measure(pid, port, args.clients, warm)
            sample = measure(pid, port, args.clients, seconds)
        raw = json.dumps(sample.pop('histogram_us'), sort_keys=True).encode()
        (out/(name+'.hist.json')).write_bytes(raw)
        sample['hist_sha256'] = sha(raw)
        (out/(name+'.json')).write_text(json.dumps(sample, indent=2))
        print(name, args.clients, args.round, round(sample['rps'],2), sample['latency_us'], flush=True)
    if args.workers:
        for name in order:
            data = subprocess.check_output(['taskset','-c',str(cpus[0]),*PHP,'worker.php',name])
            (out/(name+'.worker.json')).write_bytes(data)


if __name__ == '__main__':
    main()
