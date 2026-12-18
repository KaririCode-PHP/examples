"""T-18. Only run inside the disposable starter created by smoke.py."""
import hashlib
import json
import os
from pathlib import Path
import subprocess
import sys
import tempfile


def php(*args, fail=False, **env):
    result = subprocess.run(["php", *args], capture_output=True, text=True,
                            env={**os.environ, **env}, timeout=10)
    if bool(result.returncode) != fail:
        raise RuntimeError(f"{args[0]}: {result.stdout} {result.stderr}")
    return result.stdout.strip()


def app(*args, **kwargs):
    return json.loads(php("app.php", *args, **kwargs))


def snapshot():
    return {p: (p.read_bytes(), p.stat().st_mtime_ns) for p in Path(".").glob("recipe*")}


if sys.argv[1:] != ["--disposable"] or not __debug__ or list(Path(".").glob("recipe-*.json")):
    raise SystemExit("Use smoke.py to run in a disposable project with assertions enabled.")

lock = Path("recipes.lock")
assert json.loads(lock.read_text()) == {}
start = snapshot()
assert app("add", "http")["diff"]["after"] == ["/v1/Quote"]
assert snapshot() == start
conflict = Path("operation-Existing")
conflict.mkdir()
(conflict / "action.php").write_text("<?php return fn(int $q) => $q;")
(conflict / "http.php").write_text("<?php return '/v1/Quote';")
assert "Conflict" in app("add", "http", "--apply", fail=True)["reason"]
assert snapshot() == start
(conflict / "http.php").unlink()
(conflict / "action.php").unlink()
conflict.rmdir()

# Exit after staging, before activation. A retry can reuse the intact file.
php("-r", """require 'Boot.php';
Recipes::change('add', 'http', true, static fn() => exit(42));""", fail=True)
assert lock.read_bytes() == start[lock][0] and Path("recipe-http-v1.json").exists()
assert not app("doctor")["operations"]["http"]
for name in ("http", "console"):
    assert app("add", name, "--apply")["applied"]
    saved = snapshot()
    assert not app("add", name, "--apply")["changed"] and saved == snapshot()

payload = '{"quantity":2}'
assert app("run", "Quote", payload) == {"totalCentavos": 2500}
probe = """require 'Boot.php';
$app = new Starter(require 'config.php');
$r = new KaririCode\\Http\\Core\\Message\\ServerRequest('POST','/v1/Quote',['Content-Type'=>'application/json'],\\KaririCode\\Http\\Core\\Message\\Stream::fromString('{"quantity":2}'));
echo $app->kernel->handle($r)->getStatusCode();"""
assert php("-r", probe) == "200"
build = php("app.php", "build")
assert app("run", "Quote", payload, APP_BUILD=build)["totalCentavos"] == 2500
app("add", "http@2", "--apply")
assert "stale" in app("doctor", APP_BUILD=build, fail=True)["reason"]
assert "/v1/Price" in app("doctor")["operations"]["http"]
edited = Path("recipe-http-v2.json")
original = edited.read_bytes()
edited.write_text("local edit")
saved = snapshot()
for command in ("rollback", "add"):
    assert edited.name in app(command, "http", "--apply", fail=True)["reason"]
    assert snapshot() == saved
edited.write_bytes(original)
app("rollback", "http", "--apply")
assert "/v1/Price" not in app("doctor")["operations"]["http"]
assert edited.read_bytes() == original

with tempfile.TemporaryDirectory() as directory:
    identities = Path(directory) / "identities.json"
    token = os.urandom(32).hex()
    identities.write_text(json.dumps({hashlib.sha256(token.encode()).hexdigest():
                                     {"subject": "tester", "memberships": {"a": "buyer"}}}))
    saved = snapshot()
    app("add", "auth", "--apply", ORDERS_ACCESS_DIR="", fail=True)
    assert saved == snapshot()
    env = dict(ORDERS_ACCESS_DIR=directory, ORDERS_TENANT="a", ORDERS_TOKEN=token)
    app("add", "auth", "--apply", **env)
    assert php("-r", probe, **env) == "401"
    assert app("run", "Quote", payload, **env)["totalCentavos"] == 2500
    app("add", "auth@2", "--apply", **env)
    assert app("run", "Quote", payload, fail=True, **env)["status"] == 403
    app("rollback", "auth", "--apply", **env)
    assert app("run", "Quote", payload, **env)["totalCentavos"] == 2500
    data = {p: p.read_bytes() for p in Path(directory).iterdir()}
    app("rollback", "auth", "--apply", **env)
    assert data == {p: p.read_bytes() for p in Path(directory).iterdir()}
for name in ("http", "console"):
    app("rollback", name, "--apply")
assert json.loads(lock.read_text()) == {}
print("T-18 passed")
