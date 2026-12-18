"""End-to-end acceptance against a clean starter and an installed CLI checkout."""
import copy
import hashlib
import http.client
import json
import os
from pathlib import Path
import socket
import subprocess
import tempfile
import time

from jsonschema import Draft202012Validator
from openapi_spec_validator import validate

here = Path(__file__).resolve().parent
cli = Path(os.environ['KCLI_ROOT']).resolve() / 'bin/kcli'


def run(*args, fail=False, env=None):
    result = subprocess.run(args, capture_output=True, text=True, timeout=90,
                            env=os.environ | (env or {}))
    if (result.returncode != 0) != fail:
        raise RuntimeError(f'{args} {result.stdout} {result.stderr}')
    return result.stdout


def verify_ecosystem_controls(directory):
    # orders-v1 is a published exact-lock profile, not a compatibility range.
    # Verify it with its original lock, without installing a second application.
    history = directory / 'orders-v1-control'
    history.mkdir()
    old = subprocess.check_output(
        ['git', 'show', '7c1ba7f8f6b5dc83f911b121f7bf49df7a378519:framework-orders/composer.lock'],
        cwd=here, timeout=30,
    )
    (history / 'composer.lock').write_bytes(old)
    command = ['php', cli, 'check:ecosystem', '--profile=orders-v1', '--json']
    control = subprocess.run(command, cwd=history, check=True, capture_output=True, timeout=30)
    accepted = json.loads(control.stdout)
    assert accepted['variant'] == 'locked' and accepted['issues'] == []
    assert accepted['lockSha256'] == hashlib.sha256(old).hexdigest()

    # Verify the generated graph against the committed, installed application.
    # The old CLI must not certify it even when all minimum versions are met.
    current = Path('composer.lock').read_bytes()
    assert current == (here.parent / 'framework-orders/composer.lock').read_bytes()
    result = subprocess.run(command, capture_output=True, timeout=30)
    unverified = json.loads(result.stdout)
    assert result.returncode == 1 and unverified['variant'] is None and unverified['issues'] == []
    assert unverified['lockSha256'] == hashlib.sha256(current).hexdigest()
    print('Historical orders-v1 lock accepted; current graph requires its own evidence.')


def compatible(document):
    baseline = json.loads((here / 'quotation-v1.json').read_text())
    for path, contract in baseline['paths'].items():
        if document['paths'].get(path) != contract:
            raise ValueError('Preserve v1 and add a versioned route with a migration guide')


def exercise(document, build, expected):
    route = '/v1/CotarPedido'
    op = document['paths'][route]['post']
    media = op['requestBody']['content']['application/json']
    Draft202012Validator(media['schema']).validate(media['example'])
    payload = json.dumps(media['example'])
    env = os.environ.copy()
    if build:
        env['APP_BUILD'] = build
    with socket.socket() as probe:
        probe.bind(('127.0.0.1', 0))
        port = probe.getsockname()[1]
    server = subprocess.Popen(['php', '-S', f'127.0.0.1:{port}', 'router.php'],
                              env=env, stderr=subprocess.DEVNULL)
    try:
        for _ in range(100):
            try:
                with socket.create_connection(('127.0.0.1', port), timeout=2):
                    break
            except ConnectionRefusedError:
                time.sleep(.03)
        for body, accept, content, status in [
            (payload, '*/*', 'application/json', 200),
            ('{', '*/*', 'application/json', 400),
            (payload, 'application/json;q=0,*/*', 'application/json', 406),
            (payload, '*/*', 'text/plain', 415),
            ('{"quantity":0}', '*/*', 'application/json', 422),
            ('{"quantity":2,"secret":1}', '*/*', 'application/json', 422),
        ]:
            conn = http.client.HTTPConnection('127.0.0.1', port, timeout=5)
            conn.request('POST', route, body, {'Accept': accept, 'Content-Type': content})
            response = conn.getresponse()
            data = json.loads(response.read())
            conn.close()
            assert response.status == status, (response.status, data)
            spec = op['responses'][str(status)]['content'][response.getheader('Content-Type')]
            Draft202012Validator(spec['schema']).validate(data)
            if status == 200:
                assert data == expected == json.loads(run('php', 'app.php', 'run', 'CotarPedido', payload, env=env))
            else:
                assert data == spec['example']
    finally:
        server.terminate()
        server.wait(timeout=10)


with tempfile.TemporaryDirectory() as root:
    os.chdir(root)
    run('php', here / 'create.php', 'demo')
    os.chdir('demo')
    run('composer', 'install', '--no-interaction', '--no-plugins', '--no-scripts')
    args = ['php', cli, 'make:operation', 'CotarPedido', '--http', '--console', '--test']
    run(*args, '--dry-run')
    assert not Path('operation-CotarPedido').exists()
    run(*args)
    verify_ecosystem_controls(Path(root))
    run('php', 'operation-CotarPedido/test.php')
    assert 'operation-CotarPedido passed' in run('composer', 'test')
    assert 'CotarPedido' in run('php', 'Inspect.php', 'inspect:router', '--format=json')
    assert 'QuoteTransport' in run('php', 'Inspect.php', 'inspect:container', '--format=json')
    assert 'private-token' not in run('php', 'app.php', 'doctor', env={'APP_ENV': 'private-token'}, fail=True)
    report = json.loads(run('php', here / 'verify.php'))
    print(json.dumps(report))
    doc = json.loads(run('php', 'app.php', 'openapi'))
    validate(doc)
    compatible(doc)
    op = doc['paths']['/v1/CotarPedido']['post']
    for response in op['responses'].values():
        for content in response['content'].values():
            Draft202012Validator(content['schema']).validate(content['example'])
    broken = copy.deepcopy(doc)
    broken['paths']['/v1/CotarPedido']['post']['requestBody']['content']['application/json']['schema']['required'].append('extra')
    try:
        compatible(broken)
    except ValueError:
        pass
    else:
        raise AssertionError('breaking contract accepted')
    expected = op['responses']['200']['content']['application/json']['example']
    exercise(doc, None, expected)
    exercise(doc, report['build'], expected)
    probe = """require 'Boot.php'; $start=hrtime(true); $app=new Starter(require 'config.php',build:$argv[1]?:null);
    echo json_encode([hrtime(true)-$start,memory_get_peak_usage()]);"""
    print(json.dumps({mode: [json.loads(run('php', '-r', probe, key)) for _ in range(5)]
                      for mode, key in [('dynamic', ''), ('compiled', report['build'])]}))
    action = Path('operation-CotarPedido/action.php')
    changed = action.read_text().replace('1250', '1500')
    action.write_text(changed)
    run('composer', 'test', fail=True)
    run(*args, fail=True)
    assert action.read_text() == changed
    exercise(doc, None, {'totalCentavos': 3000})
    run('php', cli, 'make:operation', 'Conflict', '--http')
    Path('operation-Conflict/http.php').write_text("<?php return '/v1/CotarPedido';")
    assert 'duplicate' in run('php', 'app.php', 'doctor', fail=True)
    os.chdir(here)
