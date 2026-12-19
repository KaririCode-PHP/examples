#!/usr/bin/env python3
"""Runner of the specification experiments; PROTOCOL.md says what it measures and why.

    python3 harness/lab.py check
    python3 harness/lab.py run SE-03-named-arguments [--part instructions|times] [--versions 8.4]
    python3 harness/lab.py run --all
    python3 harness/lab.py report SE-03-named-arguments

An experiment folder holds experiment.json. Its "kind" says how it runs: "pairs" compares variants of one case
by the instructions of a steady pass and by paired timing rounds; "growth" measures the exponent of §13.3 over
doublings; "custom" runs the folder's experiment.py, which receives this module.
"""

from __future__ import annotations

import argparse
import concurrent.futures
import datetime
import importlib.util
import itertools
import json
import math
import os
import pathlib
import platform
import re
import subprocess
import sys
import tempfile

HERE = pathlib.Path(__file__).resolve().parent
ROOT = HERE.parent
sys.path.insert(0, str(HERE))

import stats  # noqa: E402

PROBE = HERE / "probe.php"
WORKERS = int(os.environ.get("SE_WORKERS", "2"))
BINARIES = {"8.4": os.environ.get("PHP84", "php8.4"), "8.5": os.environ.get("PHP85", "php8.5")}
MODES = {
    "plain": {"opcache.enable_cli": "0"},
    "opcache": {"opcache.enable_cli": "1", "opcache.jit": "disable", "opcache.jit_buffer_size": "0"},
    "jit": {"opcache.enable_cli": "1", "opcache.jit": "tracing", "opcache.jit_buffer_size": "64M"},
}
VALGRIND = ["valgrind", "--tool=cachegrind", "--cache-sim=no", "--cachegrind-out-file=/dev/null"]
_RECORDS = pathlib.Path(tempfile.mkdtemp(prefix="se-records-"))
_SEQUENCE = itertools.count(1)
_OPCACHE_BUILT_IN: dict[str, bool] = {}


class RunError(RuntimeError):
    pass


# ── Running PHP ──────────────────────────────────────────────────────────


def opcache_built_in(version: str) -> bool:
    if version not in _OPCACHE_BUILT_IN:
        modules = subprocess.run([BINARIES[version], "-n", "-m"], capture_output=True, text=True, check=True).stdout
        _OPCACHE_BUILT_IN[version] = "Zend OPcache" in modules
    return _OPCACHE_BUILT_IN[version]


def php_argv(version: str, mode: str, script: pathlib.Path, args: list, ini: dict | None = None) -> list[str]:
    """The hermetic command line of PROTOCOL.md §2."""
    argv = [BINARIES[version], "-n"]
    if not opcache_built_in(version):
        argv += ["-d", "zend_extension=opcache"]
    settings = {
        "zend.enable_gc": "0",
        "memory_limit": "2048M",
        "display_errors": "stderr",
        "log_errors": "0",
        "error_reporting": "-1",
        "auto_prepend_file": str(PROBE),
    }
    settings.update(MODES[mode])
    settings.update(ini or {})
    for key, value in settings.items():
        argv += ["-d", f"{key}={value}"]
    return argv + [str(script), *(str(arg) for arg in args)]


def run_php(
    version: str,
    mode: str,
    script: pathlib.Path,
    args: list,
    *,
    ini: dict | None = None,
    env: dict | None = None,
    valgrind: bool = False,
    valgrind_args: tuple = (),
) -> dict:
    """One process; refuses a run that wrote to stderr, failed, or whose runtime record contradicts its mode."""
    record_path = _RECORDS / f"record-{next(_SEQUENCE):08d}.json"
    environment = {"PATH": "/usr/local/bin:/usr/bin:/bin", "LC_ALL": "C", "SE_RECORD": str(record_path)}
    environment.update(env or {})
    argv = php_argv(version, mode, script, args, ini)
    if valgrind:
        argv = [*VALGRIND, *valgrind_args, *argv]
    process = subprocess.run(argv, capture_output=True, text=True, env=environment, cwd=script.parent)
    noise = [line for line in process.stderr.splitlines() if line.strip() and not line.startswith(("==", "--"))]
    if process.returncode != 0 or noise:
        raise RunError(f"{' '.join(argv)}\nexit {process.returncode}\n{process.stderr[-3000:]}")
    record = json.loads(record_path.read_text())
    record_path.unlink()
    verify(record, version, mode, ini or {})
    result = {"stdout": process.stdout, "record": record}
    checksum = re.search(r"checksum=(-?\d+)", process.stdout)
    result["checksum"] = int(checksum.group(1)) if checksum else None
    if valgrind:
        refs = re.search(r"I\s+refs:\s+([\d,]+)", process.stderr)
        if refs is None:
            raise RunError(f"no instruction count in {' '.join(argv)}\n{process.stderr[-2000:]}")
        result["irefs"] = int(refs.group(1).replace(",", ""))
    timing = re.search(r"ns_per_pass=([\d.]+)", process.stdout)
    if timing:
        result["ns_per_pass"] = float(timing.group(1))
    return result


def verify(record: dict, version: str, mode: str, ini: dict) -> None:
    problems = []
    if not record["php"].startswith(version + "."):
        problems.append(f"PHP {record['php']} is not {version}")
    if record["opcache"] != (mode != "plain"):
        problems.append(f"OPcache {'on' if record['opcache'] else 'off'} in mode {mode}")
    if record["jit"] != (mode == "jit"):
        problems.append(f"JIT {'on' if record['jit'] else 'off'} in mode {mode}")
    if record["gc_runs"] != 0:
        problems.append(f"the cycle collector ran {record['gc_runs']} times")
    if record["xdebug"] or record["pcov"]:
        problems.append("an instrumenting extension is active")
    expected = ini.get("zend.exception_ignore_args", "0")
    if str(record["exception_ignore_args"] or "0") != expected:
        problems.append(f"zend.exception_ignore_args is {record['exception_ignore_args']!r}, not {expected}")
    if problems:
        raise RunError("refused run: " + "; ".join(problems))


def steady(
    version: str,
    mode: str,
    script: pathlib.Path,
    size: int,
    variant: str,
    *,
    warmup: int = 1,
    ini: dict | None = None,
    env: dict | None = None,
    valgrind_args: tuple = (),
) -> dict:
    """Instructions of one steady pass (§13.4): count(warmup + 2) - count(warmup + 1)."""
    first = run_php(version, mode, script, [warmup + 1, size, variant], ini=ini, env=env, valgrind=True, valgrind_args=valgrind_args)
    second = run_php(version, mode, script, [warmup + 2, size, variant], ini=ini, env=env, valgrind=True, valgrind_args=valgrind_args)
    return {
        "steady": second["irefs"] - first["irefs"],
        "irefs": [first["irefs"], second["irefs"]],
        "checksums": [first["checksum"], second["checksum"]],
    }


def timed(version: str, mode: str, script: pathlib.Path, passes: int, warmup: int, size: int, variant: str, *, ini: dict | None = None, env: dict | None = None) -> dict:
    """Nanoseconds per pass after `warmup` untimed passes, in a fresh process (PROTOCOL.md §5)."""
    environment = {"SE_TIME_WARMUP": str(warmup), **(env or {})}
    run = run_php(version, mode, script, [passes, size, variant], ini=ini, env=environment)
    return {"ns": run["ns_per_pass"], "checksum": run["checksum"]}


def calibrate_passes(version: str, mode: str, script: pathlib.Path, size: int, variant: str, target_ms: float, *, ini: dict | None = None, env: dict | None = None) -> int:
    pilot = timed(version, mode, script, 5, 3, size, variant, ini=ini, env=env)
    return max(3, min(1_000_000, math.ceil(target_ms * 1e6 / pilot["ns"])))


def rotation(names: list[str], round_index: int) -> list[str]:
    """The order of one round: rotated by the round and reversed every other round."""
    shift = round_index % len(names)
    order = names[shift:] + names[:shift]
    return order[::-1] if round_index % 2 else order


def parallel(tasks: dict, workers: int = WORKERS) -> dict:
    """Runs callables concurrently; only instruction counts may run this way, never times."""
    with concurrent.futures.ThreadPoolExecutor(workers) as pool:
        futures = {key: pool.submit(task) for key, task in tasks.items()}
        return {key: future.result() for key, future in futures.items()}


# ── Data ─────────────────────────────────────────────────────────────────


def load(path: pathlib.Path) -> dict:
    return json.loads(path.read_text()) if path.exists() else {}


def save(path: pathlib.Path, data: dict) -> None:
    path.parent.mkdir(parents=True, exist_ok=True)
    path.write_text(json.dumps(data, indent=1, sort_keys=True) + "\n")


def runtime() -> dict:
    cpu = next((line.split(":", 1)[1].strip() for line in pathlib.Path("/proc/cpuinfo").read_text().splitlines() if line.startswith("model name")), "unknown")
    versions = {}
    for version, binary in BINARIES.items():
        try:
            versions[version] = subprocess.run([binary, "-n", "-r", "echo PHP_VERSION;"], capture_output=True, text=True, check=True).stdout.strip()
        except (OSError, subprocess.CalledProcessError):
            versions[version] = None
    valgrind = subprocess.run(["valgrind", "--version"], capture_output=True, text=True).stdout.strip()
    return {
        "date": datetime.datetime.now(datetime.timezone.utc).isoformat(timespec="seconds"),
        "php": versions,
        "valgrind": valgrind,
        "kernel": platform.release(),
        "cpu": cpu,
        "cpus": os.cpu_count(),
        "python": platform.python_version(),
    }


def lanes(config: dict) -> list[dict]:
    result = []
    for entry in config["variants"]:
        lane = {"name": entry} if isinstance(entry, str) else dict(entry)
        lane.setdefault("variant", lane["name"])
        lane.setdefault("ini", {})
        lane.setdefault("env", {})
        lane.setdefault("versions", None)
        result.append(lane)
    return result


def applies(lane: dict, version: str) -> bool:
    return lane["versions"] is None or version in lane["versions"]


# ── Pairs ────────────────────────────────────────────────────────────────


def run_pairs(folder: pathlib.Path, config: dict, versions: list[str] | None, parts: set[str]) -> None:
    script = folder / config.get("case", "case.php")
    size = config["size"]
    all_lanes = lanes(config)
    data = folder / "data"
    if "instructions" in parts:
        result = load(data / "instructions.json")
        plan = config["instructions"]
        tasks = {}
        for version in plan["versions"]:
            if versions and version not in versions:
                continue
            for lane in all_lanes:
                if not applies(lane, version):
                    continue
                for mode in plan["modes"]:
                    tasks[(version, lane["name"], mode)] = (
                        lambda version=version, lane=lane, mode=mode: steady(version, mode, script, size, lane["variant"], ini=lane["ini"], env=lane["env"])
                    )
        for (version, name, mode), outcome in parallel(tasks).items():
            result.setdefault(version, {}).setdefault(name, {})[mode] = outcome
        save(data / "instructions.json", result)
        check_equivalence(result, config)
    if "times" in parts and "times" in config:
        result = load(data / "times.json")
        plan = config["times"]
        for version in plan["versions"]:
            if versions and version not in versions:
                continue
            active = [lane for lane in all_lanes if applies(lane, version)]
            by_name = {lane["name"]: lane for lane in active}
            reference = by_name[plan.get("calibrate", active[0]["name"])]
            for mode in plan["modes"]:
                passes = calibrate_passes(version, mode, script, size, reference["variant"], plan.get("target_ms", 250), ini=reference["ini"], env=reference["env"])
                warmup = plan.get("warmup", 5)
                rounds = []
                for round_index in range(plan.get("rounds", 15)):
                    row = {}
                    for name in rotation(list(by_name), round_index):
                        lane = by_name[name]
                        row[name] = timed(version, mode, script, passes, warmup, size, lane["variant"], ini=lane["ini"], env=lane["env"])["ns"]
                    rounds.append(row)
                result.setdefault(version, {})[mode] = {"passes": passes, "warmup": warmup, "rounds": rounds}
                save(data / "times.json", result)
    save(data / "runtime.json", runtime())


def check_equivalence(result: dict, config: dict) -> None:
    for group in config.get("equivalent", []):
        for version, by_lane in result.items():
            present = [name for name in group if name in by_lane]
            for mode in next(iter(by_lane.values())).keys():
                sums = {name: tuple(by_lane[name][mode]["checksums"]) for name in present if mode in by_lane[name]}
                if len(set(sums.values())) > 1:
                    raise RunError(f"variants compute different results on PHP {version}, {mode}: {sums}")


def report_pairs(folder: pathlib.Path, config: dict) -> str:
    data = folder / "data"
    instructions = load(data / "instructions.json")
    times = load(data / "times.json")
    size = config["size"]
    unit = config.get("unit", "item")
    lines = []
    if instructions:
        modes = config["instructions"]["modes"]
        lines += [f"Instructions of one steady pass ({size:,} {unit}s per pass); per {unit} in brackets.", ""]
        lines += ["| Lane | PHP | " + " | ".join(modes) + " |", "| --- | --- | " + " | ".join("---:" for _ in modes) + " |"]
        for lane in lanes(config):
            for version in sorted(instructions):
                if lane["name"] not in instructions[version]:
                    continue
                cells = []
                for mode in modes:
                    count = instructions[version][lane["name"]][mode]["steady"]
                    cells.append(f"{count:,} ({count / size:,.1f})")
                lines.append(f"| `{lane['name']}` | {version} | " + " | ".join(cells) + " |")
        lines += ["", "Instruction ratio, variant / reference (above 1: the variant costs more).", ""]
        lines += ["| Variant / reference | PHP | " + " | ".join(modes) + " |", "| --- | --- | " + " | ".join("---:" for _ in modes) + " |"]
        for variant, reference in config["comparisons"]:
            for version in sorted(instructions):
                lane_data = instructions[version]
                if variant not in lane_data or reference not in lane_data:
                    continue
                cells = [f"{lane_data[variant][mode]['steady'] / lane_data[reference][mode]['steady']:.3f}" for mode in modes]
                lines.append(f"| `{variant}` / `{reference}` | {version} | " + " | ".join(cells) + " |")
    if times:
        lines += ["", "Time ratio per paired round: median and 95% bootstrap interval over rounds.", ""]
        header_modes = config["times"]["modes"]
        lines += ["| Variant / reference | PHP | " + " | ".join(header_modes) + " |", "| --- | --- | " + " | ".join("---:" for _ in header_modes) + " |"]
        for variant, reference in config["comparisons"]:
            for version in sorted(times):
                cells = []
                for mode in header_modes:
                    block = times[version].get(mode)
                    if not block or variant not in block["rounds"][0] or reference not in block["rounds"][0]:
                        cells.append("–")
                        continue
                    ratios = [row[variant] / row[reference] for row in block["rounds"]]
                    middle, low, high = stats.bootstrap_median(ratios)
                    cells.append(f"{middle:.3f} [{low:.3f}, {high:.3f}]")
                if any(cell != "–" for cell in cells):
                    lines.append(f"| `{variant}` / `{reference}` | {version} | " + " | ".join(cells) + " |")
        lines += ["", "Timed passes per process: " + "; ".join(f"PHP {version} {mode}: {block['passes']} after {block['warmup']} warm-up" for version in sorted(times) for mode, block in times[version].items()) + "."]
    return "\n".join(lines)


# ── Growth ───────────────────────────────────────────────────────────────


def run_growth(folder: pathlib.Path, config: dict, versions: list[str] | None, parts: set[str]) -> None:
    data = folder / "data"
    result = load(data / "growth.json")
    plan_versions = [version for version in config["versions"] if not versions or version in versions]
    for version in plan_versions:
        series = config["series"]
        if version != plan_versions[0] and config.get("replicate") == "proved":
            proved = {candidate for candidate, verdict in growth_verdicts(config, result.get(plan_versions[0], {})).items() if verdict == "proved"}
            series = [entry for entry in series if entry.get("candidate") in proved]
        tasks = {}
        for entry in series:
            for mode in config["modes"]:
                for size in entry["sizes"]:
                    tasks[(entry["name"], mode, size)] = (
                        lambda entry=entry, mode=mode, size=size: steady(version, mode, folder / entry["script"], size, entry["variant"], ini=entry.get("ini"))
                    )
        for (name, mode, size), outcome in parallel(tasks).items():
            result.setdefault(version, {}).setdefault(name, {}).setdefault(mode, {})[str(size)] = outcome
        save(data / "growth.json", result)
    equivalence = {}
    for pair in config.get("equivalent", []):
        first, second = (next(entry for entry in config["series"] if entry["name"] == name) for name in pair)
        sums = [run_php(plan_versions[0], "opcache", folder / entry["script"], [1, config.get("equivalence_size", 512), entry["variant"]])["checksum"] for entry in (first, second)]
        equivalence[" = ".join(pair)] = sums
        if sums[0] != sums[1]:
            raise RunError(f"{pair} compute different results: {sums}")
    save(data / "equivalence.json", equivalence)
    save(data / "runtime.json", runtime())


def exponents(points: dict) -> list[tuple[int, int, float]]:
    sizes = sorted(int(size) for size in points)
    return [(small, large, stats.exponent(points[str(small)]["steady"], points[str(large)]["steady"])) for small, large in zip(sizes, sizes[1:])]


def growth_verdicts(config: dict, by_series: dict) -> dict:
    """§13.3: proved when every flagged e ≥ 1.8 and every clean e ≤ 1.2 in all modes; rejected when a flagged e < 1.2."""
    verdicts = {}
    candidates = sorted({entry["candidate"] for entry in config["series"] if "candidate" in entry})
    for candidate in candidates:
        flagged = [entry["name"] for entry in config["series"] if entry.get("candidate") == candidate and entry["role"] == "flagged"]
        clean = [entry["name"] for entry in config["series"] if entry.get("candidate") == candidate and entry["role"] == "clean"]
        if not all(name in by_series for name in flagged + clean):
            continue
        flagged_e = [e for name in flagged for mode in config["modes"] for _, _, e in exponents(by_series[name][mode])]
        clean_e = [e for name in clean for mode in config["modes"] for _, _, e in exponents(by_series[name][mode])]
        if all(e >= 1.8 for e in flagged_e) and all(e <= 1.2 for e in clean_e):
            verdicts[candidate] = "proved"
        elif any(e < 1.2 for e in flagged_e):
            verdicts[candidate] = "rejected"
        else:
            verdicts[candidate] = "undecided"
    return verdicts


def report_growth(folder: pathlib.Path, config: dict) -> str:
    result = load(folder / "data" / "growth.json")
    modes = config["modes"]
    lines = []
    for version in sorted(result):
        lines += [f"PHP {version}: instructions of one steady pass, and e = log2(I(2n) / I(n)) at each doubling.", ""]
        lines += ["| Series | n | " + " | ".join(modes) + " |", "| --- | ---: | " + " | ".join("---:" for _ in modes) + " |"]
        for entry in config["series"]:
            by_mode = result[version].get(entry["name"])
            if not by_mode:
                continue
            for size in entry["sizes"]:
                lines.append(f"| {entry['name']} | {size:,} | " + " | ".join(f"{by_mode[mode][str(size)]['steady']:,}" for mode in modes) + " |")
            for index in range(len(entry["sizes"]) - 1):
                cells = [f"{exponents(by_mode[mode])[index][2]:.2f}" for mode in modes]
                small, large = entry["sizes"][index], entry["sizes"][index + 1]
                lines.append(f"| {entry['name']} | e {small:,}→{large:,} | " + " | ".join(cells) + " |")
        verdicts = growth_verdicts(config, result[version])
        if verdicts:
            lines += ["", "| Candidate | Verdict under §13.3 |", "| --- | --- |"]
            lines += [f"| {candidate} | {verdict} |" for candidate, verdict in verdicts.items()]
        lines.append("")
    return "\n".join(lines)


# ── Commands ─────────────────────────────────────────────────────────────


def experiment_folders(name: str | None) -> list[pathlib.Path]:
    if name is None:
        return sorted(path for path in ROOT.glob("SE-*") if (path / "experiment.json").exists())
    matches = [path for path in ROOT.glob(name + "*") if path.is_dir()]
    if len(matches) != 1:
        raise SystemExit(f"no single experiment matches {name!r}")
    return matches


def custom_module(folder: pathlib.Path):
    spec = importlib.util.spec_from_file_location(f"experiment_{folder.name.replace('-', '_')}", folder / "experiment.py")
    module = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(module)
    return module


def command_run(name: str | None, versions: list[str] | None, parts: set[str]) -> None:
    for folder in experiment_folders(name):
        config = json.loads((folder / "experiment.json").read_text())
        print(f"{folder.name}: running", flush=True)
        if config["kind"] == "pairs":
            run_pairs(folder, config, versions, parts)
        elif config["kind"] == "growth":
            run_growth(folder, config, versions, parts)
        else:
            custom_module(folder).run(sys.modules[__name__], folder, config, versions, parts)
        print(f"{folder.name}: done", flush=True)


def command_report(name: str) -> None:
    for folder in experiment_folders(name):
        config = json.loads((folder / "experiment.json").read_text())
        if config["kind"] == "pairs":
            text = report_pairs(folder, config)
        elif config["kind"] == "growth":
            text = report_growth(folder, config)
        else:
            text = custom_module(folder).report(sys.modules[__name__], folder, config)
        (folder / "data").mkdir(exist_ok=True)
        (folder / "data" / "report.md").write_text(text + "\n")
        print(text)


def command_check() -> None:
    info = runtime()
    print(json.dumps(info, indent=1))
    noop = HERE / "noop.php"
    for version in BINARIES:
        if info["php"][version] is None:
            print(f"PHP {version}: missing ({BINARIES[version]})")
            continue
        for mode in MODES:
            record = run_php(version, mode, noop, [])["record"]
            print(f"PHP {version} {mode:8} opcache={record['opcache']} jit={record['jit']} gc_runs={record['gc_runs']}")


def main() -> None:
    parser = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    sub = parser.add_subparsers(dest="command", required=True)
    sub.add_parser("check")
    run = sub.add_parser("run")
    run.add_argument("experiment", nargs="?")
    run.add_argument("--all", action="store_true")
    run.add_argument("--versions")
    run.add_argument("--part", choices=["instructions", "times"])
    report = sub.add_parser("report")
    report.add_argument("experiment")
    args = parser.parse_args()
    if args.command == "check":
        command_check()
    elif args.command == "run":
        if not args.all and not args.experiment:
            raise SystemExit("name an experiment or pass --all")
        parts = {args.part} if args.part else {"instructions", "times"}
        command_run(None if args.all else args.experiment, args.versions.split(",") if args.versions else None, parts)
    else:
        command_report(args.experiment)


if __name__ == "__main__":
    main()
