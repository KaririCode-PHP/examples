"""SE-16: do the two complexity budgets flag the same methods? See README.md."""

from __future__ import annotations

import csv
import importlib.util
import json
import os
import pathlib
import subprocess

import stats

HERE = pathlib.Path(__file__).resolve().parent
TOOLS = HERE.parent / "tools"
FIELDS = ["repository", "file", "method", "cyclomatic", "cognitive", "nesting", "parameters", "loc"]


def corpus(config: dict):
    folder = HERE.parent / config["corpus_from"]
    spec = importlib.util.spec_from_file_location("se15", folder / "experiment.py")
    module = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(module)
    se15 = json.loads((folder / "experiment.json").read_text())
    return module, se15


def run(lab, folder, config, versions, parts) -> None:
    module, se15 = corpus(config)
    commits = module.prepare(se15)
    root = module.corpus_root()
    rows = []
    for name in se15["repositories"]:
        source = root / name / "src"
        if not source.is_dir():
            continue
        process = subprocess.run([os.environ.get("PHP84", "php8.4"), str(folder / "measure.php"), str(TOOLS / "vendor" / "autoload.php"), str(source)], capture_output=True, text=True, check=True)
        for line in process.stdout.splitlines():
            rows.append({"repository": name, **json.loads(line)})
    data = folder / "data"
    data.mkdir(exist_ok=True)
    with (data / "methods.csv").open("w", newline="") as handle:
        writer = csv.DictWriter(handle, fieldnames=FIELDS)
        writer.writeheader()
        writer.writerows(rows)
    lab.save(data / "corpus.json", {"commits": commits, "methods": len(rows)})


def load_rows(folder: pathlib.Path) -> list[dict]:
    with (folder / "data" / "methods.csv").open() as handle:
        return [{key: (int(value) if key in FIELDS[3:] else value) for key, value in row.items()} for row in csv.DictReader(handle)]


def overlap(first: set, second: set) -> str:
    if not first:
        return "–"
    return f"{len(first & second) / len(first):.2f} ({len(first & second)}/{len(first)})"


def report(lab, folder, config) -> str:
    rows = load_rows(folder)
    metric = {key: [row[key] for row in rows] for key in FIELDS[3:]}
    lines = [f"{len(rows):,} methods with a body in {len({row['repository'] for row in rows})} repositories.", ""]
    lines += ["| Pair | Spearman's ρ |", "| --- | ---: |"]
    for first, second in [("cyclomatic", "loc"), ("cognitive", "cyclomatic"), ("cognitive", "loc"), ("cognitive", "nesting"), ("cyclomatic", "nesting")]:
        lines.append(f"| {first} – {second} | {stats.spearman(metric[first], metric[second]):.3f} |")
    lines.append(f"| cognitive – cyclomatic, lines of code held fixed | {stats.partial_spearman(metric['cognitive'], metric['cyclomatic'], metric['loc']):.3f} |")
    budgets = config["budgets"]
    over_cc = {index for index, row in enumerate(rows) if row["cyclomatic"] > budgets["cyclomatic"]}
    over_cog = {index for index, row in enumerate(rows) if row["cognitive"] > budgets["cognitive"]}
    lines += ["", f"Methods above the budgets of §13: cyclomatic > {budgets['cyclomatic']}: {len(over_cc)}; cognitive > {budgets['cognitive']}: {len(over_cog)}; both: {len(over_cc & over_cog)}.", ""]
    lines += ["| Overlap | Share |", "| --- | ---: |"]
    lines.append(f"| above the cognitive budget that are also above the cyclomatic one | {overlap(over_cog, over_cc)} |")
    lines.append(f"| above the cyclomatic budget that are also above the cognitive one | {overlap(over_cc, over_cog)} |")
    share = config["top_share"]
    count = max(1, round(len(rows) * share))
    top = {key: set(sorted(range(len(rows)), key=lambda index: (-rows[index][key], index))[:count]) for key in ("cyclomatic", "cognitive", "loc")}
    lines += ["", f"Exploratory: the {share:.0%} of methods ({count}) highest on each metric.", ""]
    lines += ["| Overlap of the top sets | Share |", "| --- | ---: |"]
    lines.append(f"| cognitive top that is in the cyclomatic top | {overlap(top['cognitive'], top['cyclomatic'])} |")
    lines.append(f"| cyclomatic top that is in the cognitive top | {overlap(top['cyclomatic'], top['cognitive'])} |")
    lines.append(f"| cognitive top that is in the lines-of-code top | {overlap(top['cognitive'], top['loc'])} |")
    lines += ["", "Methods above either budget:", "", "| Repository | Method | Cyclomatic | Cognitive | Nesting | Lines |", "| --- | --- | ---: | ---: | ---: | ---: |"]
    for index in sorted(over_cc | over_cog, key=lambda index: (-rows[index]["cognitive"], rows[index]["method"])):
        row = rows[index]
        lines.append(f"| {row['repository']} | `{row['method']}` | {row['cyclomatic']} | {row['cognitive']} | {row['nesting']} | {row['loc']} |")
    return "\n".join(lines)
