"""Send binary requests through PHP's CLI SAPI, runtime and framework kernel."""
from http.client import HTTPConnection
from pathlib import Path
import json
import socket
import subprocess
import time

root = Path(__file__).resolve().parent
expected = {
    'kariricode/http': 'f4d965a54040b08780edfdc7224dde6a6a4650e3',
    'kariricode/framework': '3b2288a075f6a94e485eac9368da17dae51c017d',
    'kariricode/runtime': 'd29b2cb52c5156f040f7cb9976e98fbd599e54f9',
}
packages = json.loads((root / 'vendor/composer/installed.json').read_text())['packages']
installed = {p['name']: p['source']['reference'] for p in packages if p['name'] in expected}
if installed != expected:
    raise RuntimeError('Install the committed lock before running this probe')
with socket.socket() as sock:
    sock.bind(('127.0.0.1', 0))
    port = sock.getsockname()[1]
with subprocess.Popen(['php', '-S', f'127.0.0.1:{port}', 'router.php'], cwd=root) as server:
    try:
        for _ in range(100):
            if server.poll() is not None:
                raise RuntimeError('PHP exited before serving')
            try:
                with socket.create_connection(('127.0.0.1', port), timeout=1):
                    break
            except ConnectionRefusedError:
                time.sleep(.05)
        for i, size in enumerate([0, 14, 8192, 65536, 65537, 1048576, 3]):
            data = bytes(range(256)) * (size // 256) + bytes(range(size % 256))
            trace = f'probe-{i}'
            conn = HTTPConnection('127.0.0.1', port, timeout=10)
            conn.request('POST', '/echo', data, {'X-Trace': trace, 'Content-Type': 'application/octet-stream'})
            result = conn.getresponse()
            if result.status != 200 or result.getheader('X-Trace') != trace or result.read() != data:
                raise RuntimeError(f'Unexpected response for {size} bytes')
            conn.close()
        conn = HTTPConnection('127.0.0.1', port, timeout=10)
        conn.request('GET', '/missing')
        result = conn.getresponse()
        if result.status != 404 or result.getheader('X-Trace') is not None or result.read():
            raise RuntimeError('Invalid missing route response')
        conn.close()
        print('Seven binary round trips and the missing route passed')
    finally:
        server.terminate()
