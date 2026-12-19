"""SE-22: how many conditions are hard to read, and do the budgets see them? See README.md."""

from __future__ import annotations

import collections
import csv
import json
import os
import pathlib
import statistics
import subprocess

import naming
import stats

HERE = pathlib.Path(__file__).resolve().parent
FIELDS = [
    "repository", "file", "method", "line", "ctx", "operands", "operators", "families", "cognitive", "negations",
    "negated_group", "nested_negation", "negative_comparisons", "calls", "assignments", "membership", "lines", "chars",
    "loop", "loop_condition", "closure",
]
COMPOUND_FIELDS = ["repository", "file", "method", "line", "position", "name", "operands"]
NUMBERS = {"line", "operands", "operators", "cognitive", "negations", "negative_comparisons", "calls", "assignments", "membership", "lines", "chars"}
FLAGS = {"negated_group", "nested_negation", "loop", "loop_condition", "closure"}


def run(lab, folder, config, versions, parts) -> None:
    root, repositories, commits = naming.corpus()
    conditions, compounds, unparsed = [], [], []
    for name in repositories:
        source = root / name / "src"
        if not source.is_dir():
            continue
        process = subprocess.run(
            [os.environ.get("PHP84", "php8.4"), str(folder / "conditions.php"), str(naming.TOOLS / "vendor" / "autoload.php"), str(source)],
            capture_output=True, text=True, check=True,
        )
        for line in process.stdout.splitlines():
            record = {"repository": name, **json.loads(line)}
            if record["k"] == "cond":
                conditions.append(record)
            elif record["k"] == "compound":
                compounds.append(record)
            else:
                unparsed.append(record["file"])
    data = folder / "data"
    data.mkdir(exist_ok=True)
    with (data / "conditions.csv").open("w", newline="") as handle:
        writer = csv.DictWriter(handle, fieldnames=FIELDS, extrasaction="ignore")
        writer.writeheader()
        for record in conditions:
            writer.writerow({**record, "families": "+".join(record["families"]), **{flag: int(record[flag]) for flag in FLAGS}})
    with (data / "compounds.csv").open("w", newline="") as handle:
        writer = csv.DictWriter(handle, fieldnames=COMPOUND_FIELDS, extrasaction="ignore")
        writer.writeheader()
        writer.writerows(compounds)
    with (data / "hard.csv").open("w", newline="") as handle:
        writer = csv.DictWriter(handle, fieldnames=["repository", "file", "line", "method", "ctx", "operands", "families", "cognitive", "loop", "text"], extrasaction="ignore")
        writer.writeheader()
        for record in conditions:
            if is_hard({**record, "families": "+".join(record["families"])}, config):
                writer.writerow({**record, "families": "+".join(record["families"])})
    se16 = json.loads((HERE.parent / config["budgets_from"] / "data" / "corpus.json").read_text())["commits"]
    lab.save(data / "corpus.json", {
        "commits": commits,
        "commits_differing_from_budgets": sorted(name for name in commits if se16.get(name) != commits[name]),
        "conditions": len(conditions),
        "compounds": len(compounds),
        "unparsed": unparsed,
    })


def load(folder: pathlib.Path, name: str) -> list[dict]:
    with (folder / "data" / name).open() as handle:
        rows = list(csv.DictReader(handle))
    for row in rows:
        for key in list(row):
            if key in NUMBERS:
                row[key] = int(row[key])
            elif key in FLAGS:
                row[key] = row[key] == "1"
    return rows


def families(row: dict) -> set[str]:
    return set(filter(None, row["families"].split("+")))


def is_hard(row: dict, config: dict) -> bool:
    return row["operands"] >= config["hard"]["operands"] or {"and", "or"} <= families(row) or bool(row["negated_group"])


def share(part: int, whole: int) -> str:
    if not whole:
        return "–"
    _, low, high = stats.wilson(part, whole)
    return f"{part / whole:.2%} ({part:,}/{whole:,}; 95% CI {low:.2%}–{high:.2%})"


def report(lab, folder, config) -> str:
    rows = load(folder, "conditions.csv")
    compounds = load(folder, "compounds.csv")
    corpus = json.loads((folder / "data" / "corpus.json").read_text())
    thresholds = config["thresholds"]
    total = len(rows)
    lines = [f"{total:,} conditions in the `src/` of {len({row['repository'] for row in rows})} repositories; {len(corpus['unparsed'])} files did not parse.", ""]

    by_context = collections.Counter(row["ctx"] for row in rows)
    lines += ["| Context | Conditions | Compound (2+ operands) |", "| --- | ---: | ---: |"]
    for context, count in by_context.most_common():
        compound = sum(1 for row in rows if row["ctx"] == context and row["operands"] >= 2)
        lines.append(f"| `{context}` | {count:,} | {compound:,} ({compound / count:.1%}) |")

    lines += ["", "| Operands | Conditions | Share | Cumulative from the top |", "| ---: | ---: | ---: | ---: |"]
    counts = collections.Counter(min(row["operands"], 6) for row in rows)
    tail = total
    for operands in range(1, 7):
        label = f"{operands}+" if operands == 6 else str(operands)
        lines.append(f"| {label} | {counts[operands]:,} | {counts[operands] / total:.2%} | {tail / total:.2%} |")
        tail -= counts[operands]

    compound = [row for row in rows if row["operands"] >= 2]
    hard = [row for row in rows if is_hard(row, config)]
    many = [row for row in rows if row["operands"] >= config["hard"]["operands"]]
    mixed = [row for row in rows if {"and", "or"} <= families(row)]
    negated = [row for row in rows if row["negated_group"]]
    lines += ["", f"**H22a** (compound ≥ {thresholds['compound']:.0%}): {share(len(compound), total)}.", ""]
    lines += [f"**H22b** (hard ≥ {thresholds['hard']:.0%}): {share(len(hard), total)}.", ""]
    lines += ["| Criterion | Conditions | Only this criterion |", "| --- | ---: | ---: |"]
    for label, group in [(f"{config['hard']['operands']}+ operands", many), ("mixes `&&` with `||`", mixed), ("negates a group", negated)]:
        others = [g for g in (many, mixed, negated) if g is not group]
        alone = [row for row in group if not any(row is other_row for other in others for other_row in other)]
        lines.append(f"| {label} | {len(group):,} | {len(alone):,} |")

    budgets = {(row["repository"], row["file"], row["method"]): row for row in csv.DictReader((HERE.parent / config["budgets_from"] / "data" / "methods.csv").open())}
    methods = sorted({(row["repository"], row["file"], row["method"]) for row in hard if row["method"] and not row["method"].startswith("function:")})
    joined = [budgets[key] for key in methods if key in budgets]
    limit = config["budgets"]
    within = [m for m in joined if int(m["cyclomatic"]) <= limit["cyclomatic"] and int(m["cognitive"]) <= limit["cognitive"]]
    over_cc = [m for m in joined if int(m["cyclomatic"]) > limit["cyclomatic"]]
    over_cog = [m for m in joined if int(m["cognitive"]) > limit["cognitive"]]
    lines += ["", f"**H22c** (methods holding a hard condition that are within both budgets ≥ {thresholds['within_budgets']:.0%}): {share(len(within), len(joined))}.",
              f"Methods with a hard condition: {len(methods):,}; joined with SE-16: {len(joined):,}; above the cyclomatic budget: {len(over_cc):,}; above the cognitive budget: {len(over_cog):,}.",
              f"Repositories whose commit differs from SE-16's: {', '.join(corpus['commits_differing_from_budgets']) or 'none'}.", ""]
    all_methods = list(budgets.values())
    all_within = [m for m in all_methods if int(m["cyclomatic"]) <= limit["cyclomatic"] and int(m["cognitive"]) <= limit["cognitive"]]
    lines += [f"For comparison, all methods of SE-16 within both budgets: {share(len(all_within), len(all_methods))}.", ""]

    lines += ["What the two budgets charge for one condition: cyclomatic complexity adds one per operator, cognitive complexity one per run of like operators.", ""]
    lines += ["| Conditions | Median operators (cyclomatic +) | Median runs (cognitive +) | Max operators | Max runs |", "| --- | ---: | ---: | ---: | ---: |"]
    for label, group in [("compound", compound), ("hard", hard), ("4+ operands, one operator", [row for row in many if len(families(row)) == 1 and not row["negated_group"]])]:
        if group:
            lines.append(f"| {label} ({len(group):,}) | {statistics.median(row['operators'] for row in group):g} | {statistics.median(row['cognitive'] for row in group):g} | {max(row['operators'] for row in group)} | {max(row['cognitive'] for row in group)} |")

    lines += ["", "Negations and other shapes (descriptive).", ""]
    lines += ["| Shape | All conditions | Compound conditions | Hard conditions |", "| --- | ---: | ---: | ---: |"]
    shapes = [
        ("at least one `!`", lambda row: row["negations"] >= 1),
        ("two or more `!`", lambda row: row["negations"] >= 2),
        ("a negation inside a negation", lambda row: row["nested_negation"]),
        ("a negated group `!(…)`", lambda row: row["negated_group"]),
        ("a `!==` or `!=`", lambda row: row["negative_comparisons"] >= 1),
        ("an operand that calls something", lambda row: row["calls"] >= 1),
        ("an assignment inside", lambda row: row["assignments"] >= 1),
        ("written over two or more lines", lambda row: row["lines"] >= 2),
        ("runs once per loop iteration", lambda row: row["loop"]),
    ]
    for label, test in shapes:
        cells = []
        for group in (rows, compound, hard):
            part = sum(1 for row in group if test(row))
            cells.append(f"{part:,} ({part / len(group):.1%})" if group else "–")
        lines.append(f"| {label} | " + " | ".join(cells) + " |")

    chains = [row for row in rows if row["membership"] >= 2]
    lines += ["", f"Membership chains (one subject compared with literals, joined by `||`, or `!==` joined by `&&`): {len(chains):,} with two or more tests, {sum(1 for row in chains if row['membership'] >= 3):,} with three or more, in {len({row['repository'] for row in chains if row['membership'] >= 3})} repositories; {sum(1 for row in chains if row['membership'] >= 3 and row['loop']):,} of those run in a loop.", ""]

    positions = collections.Counter(row["position"] for row in compounds)
    lines += ["Where compound expressions are (descriptive).", "", "| Position | 2 operands | 3 operands | 4+ operands | All |", "| --- | ---: | ---: | ---: | ---: |"]
    for position, count in positions.most_common():
        group = [row for row in compounds if row["position"] == position]
        cells = [sum(1 for row in group if row["operands"] == 2), sum(1 for row in group if row["operands"] == 3), sum(1 for row in group if row["operands"] >= 4)]
        lines.append(f"| {position} | " + " | ".join(f"{cell:,}" for cell in cells) + f" | {count:,} |")
    three = [row for row in compounds if row["operands"] >= 3]
    named = [row for row in three if row["position"].startswith("named")]
    lines += ["", f"Compound expressions with three or more operands that already carry a name (a `bool` method's return, a variable, a property): {share(len(named), len(three))}.", ""]

    flow = [row for row in compounds if row["position"] == "control-flow"]
    lines += [f"Logic as control flow (`$ready || throw …;` as a statement): {len(flow):,} in {len({row['repository'] for row in flow})} repositories.", ""]

    per_repository = collections.Counter(row["repository"] for row in hard)
    lines += ["| Repository | Hard conditions | Conditions | Share |", "| --- | ---: | ---: | ---: |"]
    totals = collections.Counter(row["repository"] for row in rows)
    for repository, count in per_repository.most_common(10):
        lines.append(f"| {repository} | {count} | {totals[repository]:,} | {count / totals[repository]:.1%} |")
    in_loops = sum(1 for row in hard if row["loop"])
    lines += ["", f"Hard conditions that run once per loop iteration: {share(in_loops, len(hard))}; of all conditions: {share(sum(1 for row in rows if row['loop']), total)}.", ""]
    return "\n".join(lines)
