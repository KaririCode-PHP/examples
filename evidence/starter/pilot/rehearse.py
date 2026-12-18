"""Build and compare two pinned starter revisions, then rehearse recovery."""
import hashlib
import json
import math
import os
from pathlib import Path
import shutil
import platform
import subprocess
import sys
import tempfile
import time

from recovery import drill

ROOT = Path(__file__).resolve().parents[2]
BASE = '74dc3e45b87a1c20975f5e526756cef027d3d53c'
CANDIDATE = 'd4b43ebfdf47f812714c5daffac245e12ab499d3'
OUT = Path(sys.argv[1]).resolve()
OUT.mkdir(exist_ok=False)
os.environ.pop('APP_BUILD', None)


def run(*args, cwd=ROOT, **env):
    return subprocess.check_output(args, cwd=cwd, env={**os.environ, **env})


def digest(data):
    return hashlib.sha256(data).hexdigest()


def save(name, obj):
    (OUT / name).write_text(json.dumps(obj, indent=2, sort_keys=True) + '\n')


def prepare(directory, revision):
    def package():
        # The pinned revisions keep these paths at the repository root.
        top = run('git', 'rev-parse', '--show-toplevel').decode().strip()
        return run('git', 'archive', '--format=tar', revision, 'starter', 'framework-orders', 'LICENSE', '.gitignore', cwd=top)
    data = package()
    if data != package():
        raise RuntimeError('non-reproducible source archive')
    directory.mkdir()
    (OUT / (revision + '.tar')).write_bytes(data)
    subprocess.run(['tar', '-xf', '-', '-C', directory], input=data, check=True)
    app = directory / 'app'
    run('php', 'starter/create.php', app, cwd=directory)
    run('composer', 'install', '--no-interaction', '--no-plugins', '--no-scripts', '--quiet', cwd=app)
    return app, digest(data)


def probe(app, build, expected):
    env = dict(cwd=app, APP_BUILD=build)
    boot = json.loads(run('php', 'app.php', 'doctor', **env))
    if not boot['compiled']:
        raise RuntimeError('compiled boot failed')
    times = []
    for _ in range(50):
        start = time.monotonic()
        result = run('php', 'app.php', 'run', 'Pilot', '{"quantity":2}', **env)
        times.append(round((time.monotonic()-start)*1000, 2))
        if json.loads(result) != expected:
            raise RuntimeError('canary response mismatch')
    return dict(samples=len(times), availability_pct=100, p95_ms=sorted(times)[math.ceil(.95*len(times))-1],
                compiled_sha256=build, elapsed_ms=times)


with tempfile.TemporaryDirectory() as tmp:
    root = Path(tmp)
    old, old_hash = prepare(root / 'base', BASE)
    new, new_hash = prepare(root / 'candidate', CANDIDATE)
    op = old / 'operation-Pilot'
    op.mkdir()
    (op / 'console.php').write_text("<?php return 'Pilot';")
    (op / 'http.php').write_text("<?php return '/v1/Pilot';")
    # Carry forward the complete prior operation, including a local customization.
    (old / 'operation-Pilot' / 'action.php').write_text('<?php return static fn(int $q): int => 1500 * $q;')
    shutil.copytree(old / 'operation-Pilot', new / 'operation-Pilot')
    lock = (new / 'composer.lock').read_bytes()
    if (old / 'composer.lock').read_bytes() != lock:
        raise RuntimeError('dependency delta requires review')
    packages = json.loads(lock)['packages']
    for app in [old, new]:
        run('php', 'tests.php', cwd=app)
    save('provenance.json', dict(candidate=CANDIDATE, previous=BASE,
         harness_sha256=digest(Path(__file__).read_bytes()),
         drill_sha256=digest(Path(__file__).with_name('recovery.py').read_bytes()),
         python=platform.python_version(), composer=run('composer', '--version', '--no-ansi').decode().splitlines()[0]))
    save('sbom.json', dict(bomFormat='CycloneDX', specVersion='1.5', version=1, components=[
        dict(type='library', name=p['name'], version=p['version'],
             purl='pkg:composer/' + p['name'] + '@' + p['version']) for p in packages]))
    audit = json.loads(run('composer', 'audit', '--locked', '--no-plugins', '--format=json', cwd=new))
    save('audit.json', audit)
    contract = run('php', 'app.php', 'openapi', cwd=new)
    if contract != run('php', 'app.php', 'openapi', cwd=old):
        raise RuntimeError('contract drift')
    (OUT / 'openapi.json').write_bytes(contract)
    def build(app):
        return run('php', 'app.php', 'build', cwd=app).decode().strip()
    previous = build(old)
    current = build(new)
    if current != build(new):
        raise RuntimeError('compiled digest drift')
    expected = {'totalCentavos': 3000}
    baseline = probe(old, previous, expected)
    candidate = probe(new, current, expected)
    incident, recovery = drill(new.parent / 'starter/postgres/schema.sql')
    rollback = probe(old, previous, expected)
    recovery['through_rollback_ms'] = round(1000*(time.monotonic()-incident))
    report = dict(profile='synthetic sequential CLI + isolated PostgreSQL', previous=BASE, candidate=CANDIDATE,
                  previous_sha256=old_hash, candidate_sha256=new_hash, lock_sha256=digest(lock),
                  contract_sha256=digest(contract), packages=len(packages), executor=platform.system()+' '+platform.machine(),
                  php=run('php', '-r', 'echo PHP_VERSION;').decode(), baseline=baseline, canary=candidate,
                  rollback=rollback, recovery=recovery, production='hold', lab='pass')
    if recovery['through_rollback_ms'] > 30000 or any(x['p95_ms'] > 500 for x in [baseline,candidate,rollback]):
        report['lab'] = 'hold'
    save('report.json', report)
    (OUT / 'SHA256SUMS').write_text(''.join(f'{digest(p.read_bytes())}  {p.name}\n' for p in sorted(OUT.iterdir())))
    print(json.dumps({k:v for k,v in report.items() if k not in ['baseline','canary','rollback']},
                     sort_keys=True), 'p95_ms', [x['p95_ms'] for x in [baseline,candidate,rollback]])
    if report['lab'] != 'pass':
        raise SystemExit(1)
