"""Reproduce the orders baseline with Python 3.10+, PHP CLI and pdo_sqlite."""
import argparse
import collections
import hashlib
import http.client
import json
import math
import pathlib
import platform
import socket
import subprocess
import time

ROOT = pathlib.Path(__file__).resolve().parents[1]
PHP = ["php", "-d", "pcov.enabled=0", "-d", "opcache.enable_cli=0"]
CLOCK = time.perf_counter_ns


def output(*args):
    return subprocess.check_output(args, cwd=ROOT, text=True).strip()


def measure(samples, elapsed, errors=0):
    samples.sort()
    return dict(count=len(samples), errors=errors, elapsed_ns=elapsed,
                histogram_us=dict(collections.Counter(n // 1000 for n in samples)),
                **{f"p{p}_ns": samples[math.ceil(len(samples)*p/100)-1] for p in (50, 95, 99)})


def local(mode):
    start = CLOCK()
    samples = json.loads(output(*PHP, "benchmarks/stages.php", mode))
    elapsed = CLOCK() - start
    return measure([elapsed], elapsed) if mode == "cold" else measure(samples, sum(samples))


def request(port):
    conn = http.client.HTTPConnection("127.0.0.1", port, timeout=3)
    try:
        conn.request("GET", "/orders/1")
        response = conn.getresponse()
        return response.status == 200 and json.loads(response.read()) == {
            "id": 1, "totalCentavos": 1250, "moeda": "BRL"}
    finally:
        conn.close()


def http_round(port, seconds):
    samples, errors = [], 0
    begin = CLOCK()
    while CLOCK() - begin < seconds * 10**9:
        start = CLOCK()
        try:
            errors += not request(port)
        except (OSError, ValueError, http.client.HTTPException):
            errors += 1
        samples.append(CLOCK() - start)
    return measure(samples, CLOCK() - begin, errors)


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument("--seconds", type=int, default=60)
    parser.add_argument("--warmup", type=int, default=30)
    args = parser.parse_args()
    if min(args.seconds, args.warmup) < 1:
        parser.error("durations must be positive")
    files = ["composer.lock", "bootstrap.php", "app.php", "benchmarks/stages.php", "benchmarks/baseline.py"]
    report = dict(settings=vars(args), host=platform.platform(), python=platform.python_version(),
                  php=output(*PHP, "-v"), flags=PHP, revision=output("git", "rev-parse", "HEAD"),
                  sha256={f: hashlib.sha256((ROOT/f).read_bytes()).hexdigest() for f in files})
    for mode in ("cold", "warm", "sql"):
        report[mode] = [local(mode) for _ in range(5)]
    with socket.socket() as sock:
        sock.bind(("127.0.0.1", 0))
        port = sock.getsockname()[1]
    server = subprocess.Popen([*PHP, "-S", f"127.0.0.1:{port}", "app.php"], cwd=ROOT,
                              stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
    try:
        for _ in range(100):
            if server.poll() is not None:
                raise RuntimeError("Server exited during startup")
            try:
                if request(port):
                    break
            except OSError:
                time.sleep(0.05)
        else:
            raise RuntimeError("Server did not return the expected order")
        report["warmup"] = http_round(port, args.warmup)
        report["http"] = [http_round(port, args.seconds) for _ in range(5)]
    finally:
        server.terminate()
        server.wait()
    print(json.dumps(report, indent=2))
    if any(row["errors"] for row in [report["warmup"], *report["http"]]):
        raise SystemExit("Invalid HTTP sample")


if __name__ == "__main__":
    main()
