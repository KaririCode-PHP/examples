"""Run a paired HTTP/1.1 trial on a Linux loopback interface."""
import argparse
import asyncio
from collections import Counter
import itertools
import json
import os
from pathlib import Path
import platform
import subprocess
import sys
import tempfile
import time

HERE = Path(__file__).resolve().parent
ROOT = HERE.parent
sys.path.insert(0, str(ROOT / 'comparison'))
from bench import ADAPTERS, CASES, percentiles, process, sha

QUOTE = [['quote', 'POST', '/v1/CotarPedido', '', '{"quantity":2}', 200, {'totalCentavos': 2500}]]
PHP = ['php', '-d', 'opcache.enable_cli=1', '-d', 'opcache.jit=off', '-d', 'display_errors=stderr']


PINS = {
    'base': 'd1cf3547e6ab6edafd215d9457c4b0cf12179e43',
    'http': 'f4d965a54040b08780edfdc7224dde6a6a4650e3',
    'runtime': 'd29b2cb52c5156f040f7cb9976e98fbd599e54f9',
    'framework': '3b2288a075f6a94e485eac9368da17dae51c017d',
}


def profiles(round_number, paired):
    offset = (round_number - 1) % 3
    order = ADAPTERS[offset:] + ADAPTERS[:offset]
    if not paired:
        return order + (['boot', 'worker'] if round_number % 2 else ['worker', 'boot'])
    for name in ['kariricode', 'runtime']:
        pair = [name + '_base', name]
        if round_number % 2 == 0:
            pair.reverse()
        if name == 'runtime':
            order.extend(pair)
        else:
            i = order.index(name)
            order[i:i+1] = pair
    return order


def wire(address, case):
    label, verb, path, token, body, status, data = case
    request = (f'{verb} {path} HTTP/1.1\r\nHost: {address}\r\nContent-Type: application/json\r\n'
               f'Authorization: {token}\r\nContent-Length: {len(body)}\r\n\r\n{body}').encode()
    payload = json.dumps(data, separators=(',', ':')).encode()
    reason = {200: 'OK', 401: 'Unauthorized', 404: 'Not Found', 422: 'Unprocessable Content'}[status]
    prefix = (f'HTTP/1.1 {status} {reason}\r\nContent-Type: application/json\r\n'
              f'Content-Length: {len(payload)}\r\nX-Sequence: ').encode()
    return label, request, prefix, payload


async def window(port, pid, cases, clients, seconds, offset):
    connections = []
    hist = {c[0]: Counter() for c in cases}
    sequence = itertools.cycle(wire(f'127.0.0.1:{port}', c) for c in cases)
    seen = set()

    async def client(reader, writer):
        while time.monotonic() < deadline:
            label, request, prefix, expected = next(sequence)
            start = time.perf_counter_ns()
            writer.write(request)
            await writer.drain()
            header = await reader.readuntil(b'\r\n\r\n')
            body = await reader.readexactly(len(expected))
            if not header.startswith(prefix) or body != expected:
                raise RuntimeError(f'{label} response mismatch')
            number = int(header[len(prefix):-4])
            if number in seen or number <= offset:
                raise RuntimeError('Duplicate or restarted worker')
            seen.add(number)
            hist[label][(time.perf_counter_ns() - start + 999) // 1000] += 1

    try:
        for _ in range(clients):
            connections.append(await asyncio.open_connection('127.0.0.1', port))
        cpu, rss = process(pid)
        generator = time.process_time()
        started = time.monotonic()
        deadline = started + seconds
        await asyncio.wait_for(asyncio.gather(*(client(*c) for c in connections)), seconds + 15)
        elapsed = time.monotonic() - started
        generator = (time.process_time() - generator) / elapsed
        end_cpu, end_rss = process(pid)
    finally:
        for _, writer in connections:
            writer.close()
    if not seen or max(seen) != offset + len(seen):
        raise RuntimeError('Sequence gap')
    return dict(seconds=elapsed, count=len(seen), histogram=hist, rss_kib=[rss, end_rss],
                client_cpu=generator, server_cpu=(end_cpu - cpu) / elapsed, offset=offset)


async def trial(name, folder, env, cpu, args):
    starter = name in ('boot', 'worker', 'runtime', 'runtime_base')
    cases = QUOTE if starter else CASES
    proc = await asyncio.create_subprocess_exec(
        'taskset', '-c', str(cpu), *PHP, str(HERE / 'server.php'), name,
        cwd=folder, env=env, stdout=asyncio.subprocess.PIPE)
    try:
        address = (await asyncio.wait_for(proc.stdout.readline(), 15)).decode().strip()
        if not address.startswith('127.0.0.1:'):
            raise RuntimeError(f'{name} did not start')
        port = int(address.split(':')[1])
        warm, seconds = (1, 2) if args.quick else (30, 60)
        initial = await window(port, proc.pid, cases, args.clients, warm, 0)
        result = await window(port, proc.pid, cases, args.clients, seconds, initial['count'])
        if proc.returncode is not None:
            raise RuntimeError('Worker exited')
    finally:
        if proc.returncode is None:
            proc.terminate()
        await proc.wait()
    raw = json.dumps(result.pop('histogram'), sort_keys=True).encode()
    (args.out / f'{name}.hist.json').write_bytes(raw)
    result.update(hist_sha256=sha(raw), warmup=initial['seconds'])
    print(name, result['count'], round(result['count']/result['seconds'], 2), flush=True)
    return result


def command(*args, **kwargs):
    return subprocess.check_output(args, text=True, **kwargs).strip()


async def run(args):
    cpus = sorted(os.sched_getaffinity(0))
    if len(cpus) < 2 or not os.environ.get('BENCH_DSN', '').startswith('pgsql:'):
        raise RuntimeError('Two CPUs and a disposable PostgreSQL BENCH_DSN required')
    os.sched_setaffinity(0, {cpus[-1]})
    args.out.mkdir(parents=True)
    env = dict(os.environ, APP_ENV='local')
    for key in ('APP_BUILD', 'BENCH_TABLES', 'BENCH_TABLE_DIR', 'APP_LOCALE', 'KCODE_ENV'):
        env.pop(key, None)
    env.pop('KC_SOURCE', None)
    if args.sources:
        env['KC_SOURCE'] = str(args.sources.resolve())
        for name, ref in PINS.items():
            repo = args.sources / name
            if command('git', 'rev-parse', 'HEAD', cwd=repo) != ref or command(
                    'git', 'status', '--porcelain', '--untracked-files=all', '--', 'src', cwd=repo):
                raise RuntimeError(f'Expected clean {name} source at {ref}')
    with tempfile.TemporaryDirectory() as root:
        app = Path(root) / 'app'
        command('php', ROOT / 'starter/create.php', app, env=env)
        command('composer', 'install', '-q', '--no-plugins', '--no-scripts', cwd=app, env=env)
        for name in ['CotarPedido'] + [f'Quote{i}' for i in range(99)]:
            operation = app / ('operation-' + name)
            operation.mkdir()
            (operation / 'http.php').write_text(f"<?php return '/v1/{name}';")
            (operation / 'action.php').write_text('<?php return static fn(int $n): int => 1250 * $n;')
        release = command('php', 'app.php', 'build', cwd=app, env=env)
        tables = command('php', ROOT / 'comparison/warm.php', root, env=env)
        await asyncio.sleep(3)
        order = profiles(args.round, bool(args.sources))
        samples = {}
        for name in order:
            if name.removesuffix('_base') in ADAPTERS:
                samples[name] = await trial(name, ROOT / 'comparison', dict(env, BENCH_TABLE_DIR=root,
                    BENCH_TABLES=tables), cpus[0], args)
            else:
                samples[name] = await trial(name, app, dict(env, APP_BUILD=release), cpus[0], args)
        metadata = dict(commit=command('git', 'rev-parse', 'HEAD', cwd=ROOT), clients=args.clients,
            round=args.round, sources=PINS if args.sources else None, quick=args.quick, php=command('php', '-r', 'echo PHP_VERSION;'),
            python=platform.python_version(), cpu_ids=[cpus[0], cpus[-1]], order=order,
            cpu=next(line for line in Path('/proc/cpuinfo').read_text().splitlines() if 'model name' in line),
            tables=json.loads(tables), release=release, samples=samples,
            locks=[sha(p.read_bytes()) for p in (ROOT / 'comparison/composer.lock', app / 'composer.lock')])
        (args.out / 'run.json').write_text(json.dumps(metadata, indent=2))


if __name__ == '__main__':
    parser = argparse.ArgumentParser()
    parser.add_argument('out', type=Path)
    parser.add_argument('--clients', type=int, choices=[1,16,64], required=True)
    parser.add_argument('--round', type=int, choices=range(1,6), required=True)
    parser.add_argument('--quick', action='store_true')
    parser.add_argument('--sources', type=Path)
    asyncio.run(run(parser.parse_args()))
