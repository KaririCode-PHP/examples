"""SE-15: which candidate forms does the ecosystem contain? See README.md."""

from __future__ import annotations

import collections
import json
import os
import pathlib
import subprocess

HERE = pathlib.Path(__file__).resolve().parent
TOOLS = HERE.parent / "tools"


def corpus_root() -> pathlib.Path:
    return pathlib.Path(os.environ.get("SE_CORPUS", HERE / "corpus"))


def prepare(config: dict) -> dict:
    """Shallow clones of the default branch of every listed repository; the commit of each is recorded."""
    root = corpus_root()
    root.mkdir(parents=True, exist_ok=True)
    commits = {}
    for name in config["repositories"]:
        target = root / name
        if not target.exists():
            subprocess.run(["git", "clone", "--quiet", "--depth", "1", f"https://github.com/{config['organisation']}/{name}.git", str(target)], check=True)
        commits[name] = subprocess.run(["git", "-C", str(target), "rev-parse", "HEAD"], capture_output=True, text=True, check=True).stdout.strip()
        kcode = target / ".kcode"
        if not (kcode / "vendor").exists():
            kcode.mkdir(exist_ok=True)
            (kcode / "vendor").symlink_to(TOOLS / "vendor")
    return commits


def php(*args: str) -> dict:
    # Static analysis needs ext/tokenizer, so these runs use the normal ini, not the hermetic -n of the measurements.
    process = subprocess.run([os.environ.get("PHP84", "php8.4"), *args], capture_output=True, text=True)
    if process.returncode not in (0, 2):
        raise RuntimeError(process.stderr[-2000:])
    return json.loads(process.stdout)


def run(lab, folder, config, versions, parts) -> None:
    commits = prepare(config)
    root = corpus_root()
    devkit_scanner = root / config["devkit_scanner"]
    result = {"commits": commits, "repositories": {}}
    for name in config["repositories"]:
        source = root / name / "src"
        if not source.is_dir():
            result["repositories"][name] = {"src": False}
            continue
        candidates = php(str(folder / "scan.php"), str(TOOLS / "vendor" / "autoload.php"), str(source))
        in_force = php(str(devkit_scanner), f"--root={root / name}", "src")
        result["repositories"][name] = {
            "src": True,
            "files": candidates["files"],
            "unparsed": candidates["unparsed"],
            "candidates": candidates["hits"],
            "in_force": in_force["findings"],
            "in_force_parse_errors": in_force["parse_errors"],
        }
    lab.save(folder / "data" / "prevalence.json", result)


def report(lab, folder, config) -> str:
    result = lab.load(folder / "data" / "prevalence.json")
    repositories = result["repositories"]
    scanned = {name: data for name, data in repositories.items() if data["src"]}
    files = sum(data["files"] for data in scanned.values())
    lines = [f"Corpus: {len(scanned)} repositories with a src/ directory ({files:,} PHP files); {len(repositories) - len(scanned)} without one; commits in data/prevalence.json.", ""]
    counts = collections.Counter()
    holders = collections.defaultdict(set)
    for name, data in scanned.items():
        for hit in data["candidates"]:
            counts[hit["rule"]] += 1
            holders[hit["rule"]].add(name)
        for hit in data["in_force"]:
            counts[hit["rule"]] += 1
            holders[hit["rule"]].add(name)
    rules = [*config["candidates"], "KC-PERF-001", "KC-PERF-002", "KC-PERF-003"]
    lines += ["| Rule | Findings | Repositories |", "| --- | ---: | --- |"]
    for rule in rules:
        lines.append(f"| {rule} | {counts[rule]} | {', '.join(sorted(holders[rule])) or '–'} |")
    lines += ["", "Findings by place:", ""]
    lines += ["| Rule | Repository | File | Line |", "| --- | --- | --- | ---: |"]
    for name, data in sorted(scanned.items()):
        for hit in sorted(data["candidates"] + data["in_force"], key=lambda hit: (hit["rule"], hit["file"], hit["line"])):
            lines.append(f"| {hit['rule']} | {name} | `{hit['file']}` | {hit['line']} |")
    unparsed = [f"{name}/{path}" for name, data in scanned.items() for path in data["unparsed"]]
    lines += ["", f"Files that did not parse: {len(unparsed)}" + (f" ({', '.join(unparsed)})" if unparsed else "") + "."]
    return "\n".join(lines)
