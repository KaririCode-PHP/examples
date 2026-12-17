"""SE-02: can a time-based check catch a small regression in CI? See README.md for the rules."""

from __future__ import annotations

import stats


def extra_env(iterations: int) -> dict:
    return {"SE02_EXTRA": str(iterations)}


def run(lab, folder, config, versions, parts) -> None:
    script = folder / "case.php"
    size = config["size"]
    version = config["version"]
    data = folder / "data"
    result = lab.load(data / "gate.json")
    if "instructions" in parts:
        calibration = {}
        for mode in config["modes"]:
            base = lab.steady(version, mode, script, size, "work", env=extra_env(0))
            again = lab.steady(version, mode, script, size, "work", env=extra_env(0))
            pilot = lab.steady(version, mode, script, size, "work", env=extra_env(config["pilot_extra"]))
            per_iteration = (pilot["steady"] - base["steady"]) / config["pilot_extra"]
            lanes = {"identical": {"extra": 0, "steady": again["steady"]}}
            for name, target in config["targets"].items():
                iterations = round((target - 1) * base["steady"] / per_iteration)
                lanes[name] = {"extra": iterations, "steady": lab.steady(version, mode, script, size, "work", env=extra_env(iterations))["steady"]}
            for lane in lanes.values():
                lane["ratio"] = lane["steady"] / base["steady"]
                lane["flagged"] = lane["ratio"] > 1 + config["tolerance"]
            calibration[mode] = {"base": base["steady"], "per_iteration": per_iteration, "lanes": lanes}
        result["instructions"] = calibration
        lab.save(data / "gate.json", result)
    if "times" in parts:
        result.setdefault("times", {})
        for mode in config["modes"]:
            lanes = {"base": 0} | {name: lane["extra"] for name, lane in result["instructions"][mode]["lanes"].items()}
            passes = lab.calibrate_passes(version, mode, script, size, "work", config["target_ms"], env=extra_env(0))
            decisions = []
            slot = 0
            for _ in range(config["decisions"]):
                runs = []
                for _ in range(config["runs_per_side"]):
                    row = {}
                    for name in lab.rotation(list(lanes), slot):
                        row[name] = lab.timed(version, mode, script, passes, config["warmup"], size, "work", env=extra_env(lanes[name]))["ns"]
                    runs.append(row)
                    slot += 1
                decisions.append(runs)
            result["times"][mode] = {"passes": passes, "warmup": config["warmup"], "decisions": decisions}
            lab.save(data / "gate.json", result)
    lab.save(data / "runtime.json", lab.runtime())


def time_flags(block: dict, condition: str, tolerance: float) -> list[bool]:
    flags = []
    for runs in block["decisions"]:
        base = stats.median([row["base"] for row in runs])
        candidate = stats.median([row[condition] for row in runs])
        flags.append(candidate / base > 1 + tolerance)
    return flags


def report(lab, folder, config) -> str:
    result = lab.load(folder / "data" / "gate.json")
    tolerance = config["tolerance"]
    lines = ["Calibration and instruction gate (one steady pass per lane; flagged above 1%).", ""]
    lines += ["| Mode | Condition | Extra iterations | Instructions | Ratio to base | Gate flags |", "| --- | --- | ---: | ---: | ---: | --- |"]
    for mode, block in result.get("instructions", {}).items():
        for name, lane in block["lanes"].items():
            lines.append(f"| {mode} | {name} | {lane['extra']:,} | {lane['steady']:,} | {lane['ratio']:.4f} | {'yes' if lane['flagged'] else 'no'} |")
    if "times" in result:
        lines += ["", f"Time check: {config['decisions']} decisions per condition, each the median of {config['runs_per_side']} fresh runs per side, flagged above {tolerance:.0%}.", ""]
        lines += ["| Mode | Condition | Flagged | Rate | Wilson 95% |", "| --- | --- | ---: | ---: | --- |"]
        for mode, block in result["times"].items():
            for condition in ["identical", *config["targets"]]:
                flags = time_flags(block, condition, tolerance)
                rate, low, high = stats.wilson(sum(flags), len(flags))
                lines.append(f"| {mode} | {condition} | {sum(flags)}/{len(flags)} | {rate:.0%} | [{low:.0%}, {high:.0%}] |")
        lines += ["", "Run-to-run spread of the base lane (coefficient of variation of single runs): " + "; ".join(
            f"{mode} {stats.coefficient_of_variation([row['base'] for runs in block['decisions'] for row in runs]):.2%}" for mode, block in result["times"].items()) + "."]
        lines.append("Timed passes per process: " + "; ".join(f"{mode} {block['passes']} after {block['warmup']} warm-up" for mode, block in result["times"].items()) + ".")
    return "\n".join(lines)
