import hashlib
import json
import os
from pathlib import Path
import secrets
import subprocess
import tempfile

from websockets.exceptions import ConnectionClosedError
from websockets.sync.client import connect

with tempfile.TemporaryDirectory() as folder:
    tokens = [secrets.token_hex(24) for _ in range(2)]
    registry = Path(folder, 'identities.json')

    def configure(role):
        registry.write_text(json.dumps({hashlib.sha256(token.encode()).hexdigest():
            {'subject': str(i), 'memberships': {'a': role if i == 0 else 'manager'}}
            for i, token in enumerate(tokens)}))

    configure('buyer')
    proc = subprocess.Popen(['php', 'server.php'], stdin=subprocess.PIPE, stdout=subprocess.PIPE,
                            text=True, env=dict(os.environ, ORDERS_ACCESS_DIR=folder))
    try:
        url = 'ws://' + proc.stdout.readline().strip()

        def client(i):
            return connect(url, origin='http://127.0.0.1', proxy=None, open_timeout=3, close_timeout=2,
                           additional_headers={'Authorization': 'Bearer '+tokens[i], 'X-Tenant': 'a'})

        def quote(conn, **fields):
            conn.send(json.dumps(dict(sku='LIVRO-1', quantity=2, **fields)))
            return json.loads(conn.recv(timeout=3))

        with client(0) as a, client(1) as b:
            assert quote(a) == {'totalCentavos': 2500}
            configure('viewer')
            assert quote(a) == {'status': 403}
            assert quote(b) == {'totalCentavos': 2500}
            assert quote(b, tenant='b') == {'status': 422}
            b.send('x'*1025)
            try:
                b.recv(timeout=3)
                raise AssertionError('oversized message accepted')
            except ConnectionClosedError as exc:
                assert getattr(exc, 'rcvd', None) and exc.rcvd.code == 1009, repr(exc)
        output, _ = proc.communicate('stop\n', timeout=5)
        stats = json.loads(output)
        assert proc.returncode == 0 and stats['active'] == 0 and stats['closed'] == 2, stats
        print(stats)
    finally:
        if proc.poll() is None:
            proc.kill()
            proc.wait()
