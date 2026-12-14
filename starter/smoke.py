"""Exercise the documented onboarding path in a disposable directory."""
import http.client
import json
import os
from pathlib import Path
import signal
import subprocess
import tempfile
import time

creator = Path(__file__).resolve().with_name("create.php")


def run(*args, reject=None, env=None):
    result = subprocess.run(args, env=env, capture_output=True, text=True, timeout=120)
    output = result.stdout + result.stderr
    if reject is None:
        if result.returncode:
            raise RuntimeError(output)
    elif not result.returncode or reject not in output:
        raise RuntimeError(f"Expected rejection mentioning {reject}. Got {output}")


def request(path, status, expected=None, host="127.0.0.1:8000"):
    conn = http.client.HTTPConnection("127.0.0.1", 8000, timeout=3)
    try:
        conn.request("GET", path, headers={"Host": host})
        response = conn.getresponse()
        body = response.read()
        if response.status != status or (expected and json.loads(body) != expected):
            raise RuntimeError(f"{path} returned {response.status} {body!r}")
    finally:
        conn.close()


with tempfile.TemporaryDirectory() as directory:
    root = Path(directory)
    os.chdir(root)
    start = time.monotonic()
    run("php", creator, "orders")
    os.chdir("orders")
    run("composer", "install", "--no-interaction")
    run("php", creator.with_name("access-test.php"), "--disposable")
    run("php", creator.with_name("access-test.php"), "--disposable", "--compiled")
    server = subprocess.Popen(["composer", "serve"], start_new_session=True)
    try:
        for attempt in range(100):
            if server.poll() is not None:
                raise RuntimeError("Server exited early")
            try:
                request("/health", 200, {"status": "ok"})
                break
            except ConnectionRefusedError:
                time.sleep(0.1)
        else:
            raise RuntimeError("Server did not start")
        print(f"Generation to HTTP 200 in {time.monotonic() - start:.3f}s")
        request("/orders/1", 200, {"id": 1, "totalCentavos": 1250, "moeda": "BRL"})
        request("/health", 403, host="example.org")
        request("/composer.lock", 404)
    finally:
        if server.poll() is None:
            os.killpg(server.pid, signal.SIGTERM)
        server.wait(timeout=10)

    run("composer", "validate", "--strict")
    run("composer", "test")
    run("python3", creator.with_name("recipe-test.py"), "--disposable")
    production = dict(os.environ, APP_ENV="production")
    run("composer", "serve", env=production, reject="Local demo only")
    run("php", creator, "blocked", env=production, reject="Local demo only")
    if Path("blocked").exists():
        raise RuntimeError("Created directory in production")
    Path("bootstrap.php").write_text("local edit")
    run("php", creator, ".", reject="Existing projects")
    if Path("bootstrap.php").read_text() != "local edit":
        raise RuntimeError("Local changes overwritten")
    os.chdir(creator.parent)
