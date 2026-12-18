import hashlib
import http.client
import json
import os
from pathlib import Path
import secrets
import socket
import subprocess
import tempfile
import time

with tempfile.TemporaryDirectory() as folder:
    token = secrets.token_hex(24)
    Path(folder, 'identities.json').write_text(json.dumps({hashlib.sha256(token.encode()).hexdigest():
        {'subject': 'sample', 'memberships': {'a': 'buyer'}}}))
    with socket.socket() as sock:
        sock.bind(('127.0.0.1', 0))
        port = sock.getsockname()[1]
    server = subprocess.Popen(['php', '-d', 'display_errors=0', '-S', f'127.0.0.1:{port}', 'router.php'],
                              stderr=subprocess.PIPE, text=True, env=dict(os.environ, ORDERS_ACCESS_DIR=folder))
    try:
        def request(last, tenant='a'):
            conn = http.client.HTTPConnection('127.0.0.1', port, timeout=4)
            conn.request('GET', '/events', headers={'Authorization': 'Bearer '+token,
                         'X-Tenant': tenant, 'Last-Event-ID': str(last)})
            return conn, conn.getresponse()

        for _ in range(100):
            try:
                conn, response = request(0)
                break
            except ConnectionRefusedError:
                time.sleep(.03)
        assert response.status == 200 and response.getheader('Content-Type').startswith('text/event-stream')
        while line := response.readline():
            if line.startswith(b'id: '):
                last = int(line[4:])
            if line.startswith(b'data: '):
                assert json.loads(line[6:]) == {'totalCentavos': 1250}
                break
        assert last == 1
        response.close()
        conn.close()
        conn, response = request(last)
        lines = response.read().splitlines()
        assert [int(line[4:]) for line in lines if line.startswith(b'id: ')] == [2, 3, 4, 5, 6], lines
        assert [json.loads(line[6:])['totalCentavos'] for line in lines if line.startswith(b'data: ')] == [
            2500, 3750, 5000, 6250, 7500]
        conn.close()
        for cursor, tenant, status in [(6, 'a', 204), (7, 'a', 400), (0, 'b', 403)]:
            conn, response = request(cursor, tenant)
            assert response.status == status
            response.read()
            conn.close()
    finally:
        server.terminate()
        log = server.communicate(timeout=5)[1]
    stats = [json.loads(line[line.index('{'):]) for line in log.splitlines() if '{"closed":' in line]
    assert len(stats) >= 2 and stats[0]['sent'] < 6 and stats[1]['sent'] == 5, stats
    print(stats)
