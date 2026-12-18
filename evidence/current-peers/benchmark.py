"""Current peers: new PHP workers, matched components, no historic artifact changes."""

import argparse
import asyncio
import itertools
import json
import os
from pathlib import Path
import platform
import shutil
import subprocess
import sys
import tempfile
import time

HERE = Path(__file__).resolve().parent
ROOT = HERE.parent
sys.path.insert(0, str(ROOT / "persistent"))
from run import CASES, PHP, sha, window  # historic loopback client, unchanged

PROFILES = ("kariricode_base", "kariricode", "laravel", "symfony")
VERSIONS = {
    "current": {
        "kariricode/framework": "v4.4.0",
        "kariricode/router": "v4.2.0",
        "kariricode/http": "v4.2.0",
        "laravel/framework": "v13.47.0",
        "symfony/http-kernel": "v8.2.1",
        "symfony/routing": "v8.2.1",
    },
    "previous": {"kariricode/framework": "v4.3.2",
                 "kariricode/router": "v4.2.0", "kariricode/http": "v4.2.0"},
}
ORDERS = list(itertools.permutations(PROFILES))
# First six permutations are balanced by position and precede the full rotation.
ROTATION = [
    (0,1,2,3), (1,2,3,0), (2,3,0,1), (3,0,1,2),
    (0,3,2,1), (3,2,1,0), (2,1,0,3), (1,0,3,2),
]
ORDER = [tuple(PROFILES[i] for i in row) for row in ROTATION]
ORDER += [item for item in ORDERS if item not in ORDER]
# 24 permutations plus six, in complementary forward/reverse pairs.
ORDER += ORDER[:4] + [ORDER[4], ORDER[5]]


def command(*args, env=None, cwd=None):
    return subprocess.check_output(args, text=True, env=env, cwd=cwd).strip()


def pinned():
    result = {}
    for lane, expected in VERSIONS.items():
        path = HERE / lane / "composer.lock"
        lock = json.loads(path.read_bytes())
        packages = {p["name"]: p for p in lock["packages"]}
        installed = json.loads((HERE / lane / "vendor/composer/installed.json").read_bytes())
        live = {p["name"]: (p["version"], p["source"]["reference"]) for p in installed["packages"]}
        for name, version in expected.items():
            p = packages[name]
            if p["version"] != version or live.get(name) != (version, p["source"]["reference"]):
                raise ValueError(f"{lane}: unexpected {name} version or installed revision")
        result[lane] = {"lock_sha256": sha(path.read_bytes()),
                        "versions": {n: live[n] for n in expected}}
    return result


def prepare(where, lane, env):
    # The original adapter, route compiler, and wire server are reused, not forked.
    for directory, files in {
        "comparison": ("adapters.php", "compiled.php", "warm.php"),
        "persistent": ("server.php",),
    }.items():
        (where / directory).mkdir(parents=True, exist_ok=True)
        for name in files:
            shutil.copy2(ROOT / directory / name, where / directory / name)
    comparison = where / "comparison"
    shutil.copy2(HERE / lane / "composer.lock", comparison / "composer.lock")
    (comparison / "vendor").symlink_to(HERE / lane / "vendor", target_is_directory=True)
    tables = command("php", str(comparison / "warm.php"), str(where), env=env)
    return where / "persistent/server.php", dict(env, BENCH_TABLE_DIR=str(where), BENCH_TABLES=tables)


async def trial(profile, server, env, cpu, args):
    name = "kariricode" if profile == "kariricode_base" else profile
    proc = await asyncio.create_subprocess_exec(
        "taskset", "-c", str(cpu), *PHP, str(server), name,
        env=env, stdout=asyncio.subprocess.PIPE)
    try:
        address = (await asyncio.wait_for(proc.stdout.readline(), 15)).decode().strip()
        if not address.startswith("127.0.0.1:"):
            raise RuntimeError(f"{profile}: loopback worker failed to start")
        port = int(address.split(":")[1])
        # Validate every case in warmup and again in the timed window.
        warm, seconds = (1, 2) if args.smoke else (30, 60)
        first = await window(port, proc.pid, CASES, args.clients, warm, 0)
        sample = await window(port, proc.pid, CASES, args.clients, seconds, first["count"])
        if proc.returncode is not None:
            raise RuntimeError(f"{profile}: worker exited")
    finally:
        if proc.returncode is None:
            proc.terminate()
        await proc.wait()
    hist = sample.pop("histogram")
    counts = [sum(values.values()) for values in hist.values()]
    if min(counts) < 1 or max(counts) - min(counts) > 1:
        raise RuntimeError(f"{profile}: omitted or unbalanced case")
    encoded = json.dumps(hist, sort_keys=True).encode()
    (args.out / f"{profile}.hist.json").write_bytes(encoded)
    sample.update(hist_sha256=sha(encoded), warmup=first["seconds"])
    print(profile, sample["count"], f'{sample["count"]/sample["seconds"]:.2f} responses/s', flush=True)
    return sample


async def main(args):
    dsn = os.environ.get("BENCH_DSN", "")
    if not dsn.startswith("pgsql:host=127.0.0.1;"):
        raise RuntimeError("BENCH_DSN must point to a disposable loopback PostgreSQL")
    cpus = sorted(os.sched_getaffinity(0))
    if len(cpus) < 2:
        raise RuntimeError("Two schedulable CPUs are required")
    os.sched_setaffinity(0, {cpus[-1]})
    env = dict(os.environ, APP_ENV="local")
    for key in ("BENCH_TABLES", "BENCH_TABLE_DIR", "KC_SOURCE", "APP_BUILD"):
        env.pop(key, None)
    metadata = {
        "profile": "closed-loop component fixture; not a production application",
        "commit": command("git", "rev-parse", "HEAD", cwd=ROOT),
        "php": command(*PHP, "-r", 'echo PHP_VERSION;'),
        "php_settings": command(*PHP, "-r", 'echo json_encode([ini_get("opcache.enable_cli"),ini_get("opcache.jit")]);'),
        "postgres": command("php", "-r", '$p = new PDO(getenv("BENCH_DSN")); echo $p->query("SHOW server_version_num")->fetchColumn();'),
        "python": platform.python_version(),
        "cpu": next(line for line in Path("/proc/cpuinfo").read_text().splitlines() if "model name" in line),
        "cpu_ids": [cpus[0], cpus[-1]],
        "fixture_sha256": sha((ROOT / "comparison/cases.json").read_bytes()),
        "database_schema_sha256": sha((ROOT / "comparison/setup.sql").read_bytes()),
        "dependencies": pinned(),
        "clients": args.clients, "round": args.round, "smoke": args.smoke,
        "order": ORDER[args.round - 1], "samples": {},
    }
    args.out.mkdir(parents=True, exist_ok=False)
    with tempfile.TemporaryDirectory(prefix="kc-peers-") as scratch:
        lanes = {lane: prepare(Path(scratch) / lane, lane, env) for lane in ("current", "previous")}
        for profile in metadata["order"]:
            server, config = lanes["previous" if profile == "kariricode_base" else "current"]
            metadata["samples"][profile] = await trial(profile, server, config, cpus[0], args)
    (args.out / "run.json").write_text(json.dumps(metadata, indent=2) + "\n")


if __name__ == "__main__":
    cli = argparse.ArgumentParser(description=__doc__)
    cli.add_argument("out", type=Path)
    cli.add_argument("--clients", type=int, choices=(1, 16, 64), required=True)
    cli.add_argument("--round", type=int, choices=range(1, 31), required=True)
    cli.add_argument("--smoke", action="store_true")
    asyncio.run(main(cli.parse_args()))
