"""SE-01: are steady-pass instruction counts deterministic? See README.md for the hypotheses and rules."""

from __future__ import annotations

import stats

VERSIONS = ["8.4", "8.5"]


def padding_env(padding: int) -> dict:
    return {"SE01_PAD": "x" * padding} if padding else {}


def run(lab, folder, config, versions, parts) -> None:
    script = folder / "case.php"
    size = config["size"]
    data = folder / "data"
    result = lab.load(data / "determinism.json")
    active = [version for version in VERSIONS if not versions or version in versions]
    if "instructions" in parts:
        tasks = {}
        for version in active:
            for mode in lab.MODES:
                for repeat in range(config["repeats"]):
                    tasks[("repeats", version, mode, str(repeat))] = lambda version=version, mode=mode: lab.steady(version, mode, script, size, "mixed")
                for padding in config["paddings"]:
                    tasks[("padding", version, mode, str(padding))] = lambda version=version, mode=mode, padding=padding: lab.steady(
                        version, mode, script, size, "mixed", env=padding_env(padding)
                    )
            tasks[("smc", version, "jit", "all-non-file")] = lambda version=version: lab.steady(
                version, "jit", script, size, "mixed", valgrind_args=("--smc-check=all-non-file",)
            )
        for (part, version, mode, key), outcome in lab.parallel(tasks).items():
            result.setdefault(part, {}).setdefault(version, {}).setdefault(mode, {})[key] = outcome
        lab.save(data / "determinism.json", result)
    if "times" in parts:
        names = [str(padding) for padding in config["paddings"]]
        passes = lab.calibrate_passes("8.4", "opcache", script, size, "mixed", 250)
        rounds = []
        for round_index in range(config["time_runs"]):
            row = {}
            for name in lab.rotation(names, round_index):
                row[name] = lab.timed("8.4", "opcache", script, passes, 5, size, "mixed", env=padding_env(int(name)))["ns"]
            rounds.append(row)
        result["times"] = {"version": "8.4", "mode": "opcache", "passes": passes, "warmup": 5, "rounds": rounds}
        lab.save(data / "determinism.json", result)
    lab.save(data / "runtime.json", lab.runtime())


def report(lab, folder, config) -> str:
    result = lab.load(folder / "data" / "determinism.json")
    lines = []
    if "repeats" in result:
        lines += ["H1a. Steady-pass instructions over ten repeats.", ""]
        lines += ["| PHP | Mode | Minimum | Maximum | Relative range |", "| --- | --- | ---: | ---: | ---: |"]
        for version in sorted(result["repeats"]):
            for mode, runs in result["repeats"][version].items():
                counts = [run["steady"] for run in runs.values()]
                lines.append(f"| {version} | {mode} | {min(counts):,} | {max(counts):,} | {stats.relative_range(counts):.2e} |")
        lines += ["", "H1b. Steady-pass instructions by environment padding.", ""]
        paddings = [str(padding) for padding in config["paddings"]]
        lines += ["| PHP | Mode | " + " | ".join(f"{padding} B" for padding in paddings) + " | Relative range |", "| --- | --- | " + " | ".join("---:" for _ in paddings) + " | ---: |"]
        for version in sorted(result["padding"]):
            for mode, runs in result["padding"][version].items():
                counts = [runs[padding]["steady"] for padding in paddings]
                lines.append(f"| {version} | {mode} | " + " | ".join(f"{count:,}" for count in counts) + f" | {stats.relative_range(counts):.2e} |")
        lines += ["", "H1c. JIT lanes with and without `--smc-check=all-non-file`.", ""]
        lines += ["| PHP | Default | all-non-file | Relative difference |", "| --- | ---: | ---: | ---: |"]
        for version in sorted(result["smc"]):
            default = result["repeats"][version]["jit"]["0"]["steady"]
            checked = result["smc"][version]["jit"]["all-non-file"]["steady"]
            lines.append(f"| {version} | {default:,} | {checked:,} | {abs(checked - default) / default:.2e} |")
    if "times" in result:
        block = result["times"]
        paddings = list(block["rounds"][0])
        lines += ["", f"H1d. Time per pass, PHP {block['version']} {block['mode']}, {len(block['rounds'])} interleaved runs per padding ({block['passes']} timed passes each).", ""]
        lines += ["| Padding | Median ns per pass | Coefficient of variation | Median / median at 0 B |", "| --- | ---: | ---: | ---: |"]
        base = stats.median([row[paddings[0]] for row in block["rounds"]])
        for padding in sorted(paddings, key=int):
            values = [row[padding] for row in block["rounds"]]
            lines.append(f"| {padding} B | {stats.median(values):,.0f} | {stats.coefficient_of_variation(values):.2%} | {stats.median(values) / base:.4f} |")
    return "\n".join(lines)
