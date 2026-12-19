"""KC-28F. Generate disposable apps and run two isolated long-lived processes."""
import argparse
import hashlib
import json
import os
from pathlib import Path
from statistics import median
import subprocess
import tempfile

here = Path(__file__).resolve().parent


def run(*args):
    return subprocess.check_output(args, text=True).strip()


def prepare(profile):
    run('php', here.parent / 'starter/create.php', profile)
    os.chdir(profile)
    run('composer', 'install', '-q', '--no-plugins', '--no-scripts')
    op = Path('operation-CotarPedido')
    op.mkdir()
    (op / 'http.php').write_text("<?php return '/v1/CotarPedido';")
    (op / 'action.php').write_text(
        '<?php return static function(int $n): int { static $calls = 0; return 1250 * $n + $calls++; };')
    Path('access-profile.php').write_text(f"<?php return '{profile}';")
    os.environ['APP_BUILD'] = run('php', 'app.php', 'build')


def summarize(rows, quick):
    if len(rows) != (6 if quick else 30):
        raise RuntimeError('Incomplete windows')
    summary = {'requests': sum(row['requests'] for row in rows)}
    for key in ['rps', 'p99_us', 'heap_bytes', 'rss_kib']:
        values = [row[key] for row in rows]
        summary[key] = [median(values[:3]), median(values[-3:]), max(values)]
    print(json.dumps(summary), flush=True)
    if quick:
        return
    rate, latency = summary['rps'], summary['p99_us']
    heap, rss = summary['heap_bytes'], summary['rss_kib']
    if heap[2] - heap[0] > 1048576 or rss[2] - rss[0] > 8192:
        raise RuntimeError('Memory growth exceeded investigation threshold')
    if rate[1] < rate[0] * .8 or latency[1] > latency[0] * 1.5:
        raise RuntimeError('Investigate throughput or p99 degradation')


if __name__ == '__main__':
    parser = argparse.ArgumentParser()
    parser.add_argument('profile', choices=['protected', 'demo'])
    parser.add_argument('--quick', action='store_true')
    args = parser.parse_args()
    for key in ['APP_BUILD', 'APP_LOCALE', 'ORDERS_ACCESS_DIR']:
        os.environ.pop(key, None)
    with tempfile.TemporaryDirectory() as root:
        os.chdir(root)
        access = Path(root) / 'access'
        access.mkdir(mode=0o700)
        (access / 'identities.json').write_text(json.dumps({
            hashlib.sha256(token.encode()).hexdigest(): {'subject': token, 'memberships': {tenant: 'buyer'}}
            for token, tenant in [('first', 'a'), ('second', 'b')]
        }))
        os.environ['ORDERS_ACCESS_DIR'] = str(access)
        prepare(args.profile)
        cmd = ['php', '-d', 'opcache.enable_cli=1', '-d', 'opcache.jit=off', here / 'worker.php', args.profile]
        if args.quick:
            cmd.append('--quick')
        rows = []
        with subprocess.Popen(cmd, stdout=subprocess.PIPE, text=True) as child:
            for line in child.stdout:
                print(line, end='', flush=True)
                if args.profile == 'demo':
                    rows.append(json.loads(line))
            if child.wait():
                raise RuntimeError('Worker failed')
        if args.profile == 'demo':
            summarize(rows, args.quick)
