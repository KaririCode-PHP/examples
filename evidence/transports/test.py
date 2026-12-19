"""T-20. Use temporary synthetic identities and real process/network boundaries."""
import hashlib
import http.client
import json
import os
from pathlib import Path
import platform
import secrets
import socket
import subprocess
import tempfile
import time

import grpc

from bridge import start

ROOT = Path(__file__).resolve().parent
os.chdir(ROOT)
MUTATION = Path('quote.graphql').read_text().strip()
PRICE = {'totalCentavos': 2500}
CASES = [
    ('success', 'LIVRO-1', 2, 200, 0, grpc.StatusCode.OK, None),
    ('invalid', 'LIVRO-1', 0, 422, 65, grpc.StatusCode.INVALID_ARGUMENT, 'BAD_USER_INPUT'),
    ('viewer', 'LIVRO-1', 2, 403, 77, grpc.StatusCode.PERMISSION_DENIED, 'PERMISSION_DENIED'),
    ('absent', 'MISSING', 2, 404, 66, grpc.StatusCode.NOT_FOUND, 'NOT_FOUND'),
    ('anonymous', 'LIVRO-1', 2, 401, 77, grpc.StatusCode.UNAUTHENTICATED, 'UNAUTHENTICATED'),
    ('tenant', 'MISSING', 2, 403, 77, grpc.StatusCode.PERMISSION_DENIED, 'PERMISSION_DENIED'),
]


def request(port, path, body, headers):
    client = http.client.HTTPConnection('127.0.0.1', port, timeout=5)
    try:
        client.request('POST', path, json.dumps(body), {**headers, 'Content-Type': 'application/json'})
        response = client.getresponse()
        if response.status == 401:
            assert response.getheader('WWW-Authenticate') == 'Bearer'
        return response.status, json.loads(response.read())
    finally:
        client.close()


def exercise(port, channel, tokens):
    call = channel.unary_unary('/orders.Quotes/Quote')
    for case, sku, quantity, status, exit_code, grpc_code, error in CASES:
        token = tokens[case]
        tenant = 'b' if case == 'tenant' else 'a'
        headers = {'authorization': 'Bearer ' + token, 'x-tenant': tenant}
        payload = dict(sku=sku, quantity=quantity)
        command = subprocess.run(['php', 'console.php', 'quote', json.dumps(payload)], capture_output=True,
                                 text=True, timeout=5, env=dict(os.environ, ORDERS_TOKEN=token, ORDERS_TENANT=tenant))
        assert command.returncode == exit_code, (case, command.returncode)
        if error:
            assert not command.stdout and error in command.stderr.splitlines()
        else:
            assert json.loads(command.stdout) == PRICE
        assert token not in command.stderr + command.stdout
        assert request(port, '/quote', payload, headers) == (status, {'code': error} if error else PRICE)
        http, result = request(port, '/graphql', dict(query=MUTATION, variables=payload), headers)
        assert http == 200
        if error:
            assert result == {'data': {'quote': None}, 'errors': [
                {'message': error, 'path': ['quote'], 'extensions': {'code': error}}]}, result
        else:
            assert result == {'data': {'quote': PRICE}}
        try:
            reply = call(json.dumps(payload).encode(), metadata=tuple(headers.items()), timeout=5)
            assert grpc_code == grpc.StatusCode.OK and json.loads(reply) == PRICE
        except grpc.RpcError as failure:
            assert failure.code() == grpc_code and failure.details() == grpc_code.name, (case, failure.code())
        print(case, status, exit_code, grpc_code.name, error or 'OK')

    _, result = request(port, '/graphql', dict(query=MUTATION, variables={'sku': 'A', 'quantity': 'two'}), headers)
    assert result['errors'][0]['extensions']['code'] == 'BAD_USER_INPUT' and 'data' not in result
    expired = subprocess.check_output(['php', 'unary.php'],
        input=b'{"headers":{},"payload":"e30=","deadline":1}', timeout=5)
    assert json.loads(expired) == {'status': 4, 'message': ''}
    try:
        call(b'{}', timeout=0.000001)
        raise AssertionError('Expired RPC accepted')
    except grpc.RpcError as exc:
        assert exc.code() == grpc.StatusCode.DEADLINE_EXCEEDED


if not __debug__:
    raise SystemExit('Assertions must be enabled')
with tempfile.TemporaryDirectory() as directory:
    os.environ['ORDERS_ACCESS_DIR'] = directory
    tokens = {case[0]: secrets.token_hex(32) for case in CASES}
    records = {hashlib.sha256(token.encode()).hexdigest(): {
        'subject': case, 'memberships': {'a': 'viewer' if case == 'viewer' else 'buyer'}}
        for case, token in tokens.items() if case != 'anonymous'}
    Path(directory, 'identities.json').write_text(json.dumps(records))
    with socket.socket() as sock:
        sock.bind(('127.0.0.1', 0))
        port = sock.getsockname()[1]
    server = subprocess.Popen(['php', '-d', 'display_errors=0', '-S', f'127.0.0.1:{port}', 'router.php'],
                              stderr=subprocess.DEVNULL)
    try:
        for _ in range(100):
            if server.poll() is not None:
                raise RuntimeError('HTTP server exited')
            try:
                socket.create_connection(('127.0.0.1', port), timeout=1).close()
                break
            except ConnectionRefusedError:
                time.sleep(.03)
        rpc, rpc_port = start()
        try:
            with grpc.insecure_channel(f'127.0.0.1:{rpc_port}') as channel:
                exercise(port, channel, tokens)
        finally:
            rpc.stop(0).wait()
    finally:
        server.terminate()
        server.wait(timeout=5)
print('T-20', platform.system(), platform.machine(), 'PHP', subprocess.check_output(
    ['php', '-r', 'echo PHP_VERSION;'], text=True), 'grpcio', grpc.__version__,
    'lock', hashlib.sha256(Path('composer.lock').read_bytes()).hexdigest())
