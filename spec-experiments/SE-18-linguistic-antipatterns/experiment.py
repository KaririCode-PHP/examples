"""SE-18: which names contradict their declared types? See README.md for the detectors and the rules."""

from __future__ import annotations

import csv
import random

import naming

BOOLEAN = {"bool", "true", "false", "?bool"}
SCALAR_ONE = {"int", "float", "bool", "string", "?int", "?float", "?bool", "?string"}
CONVERSION = {"to", "as"}


def first(name: str) -> str:
    found = naming.words(name)
    return found[0].lower() if found and len(found) > 1 else ""


def last(name: str) -> str:
    found = naming.words(name)
    return found[-1] if found else ""


def own(record: dict, returned: str) -> bool:
    plain = returned.lstrip("?")
    return plain in {"self", "static"} or plain == record["owner"]


def detectors():
    """Each detector: (population test, finding test) over one inventory record."""
    def method(predicate, finding):
        return (lambda r: r["k"] == "method" and r["ret"] is not None and predicate(r), finding)

    def prop(predicate, finding):
        return (lambda r: r["k"] == "prop" and r["t"] is not None and predicate(r), finding)

    return {
        "L1": method(lambda r: first(r["name"]) in naming.PREDICATE_PREFIXES, lambda r: r["ret"] not in BOOLEAN | {"void", "never"}),
        "L2": method(lambda r: first(r["name"]) in naming.PREDICATE_PREFIXES, lambda r: r["ret"] == "void"),
        "L3": method(lambda r: first(r["name"]) == "get", lambda r: r["ret"] == "void"),
        "L4": method(lambda r: first(r["name"]) == "set", lambda r: r["ret"] not in {"void", "never"} and not own(r, r["ret"])),
        "L5": method(lambda r: first(r["name"]) in CONVERSION, lambda r: r["ret"] == "void"),
        "L6": prop(lambda r: first(r["name"]) in naming.PREDICATE_PREFIXES, lambda r: r["t"] not in BOOLEAN),
        "L7": prop(lambda r: naming.is_plural_noun(last(r["name"])), lambda r: r["t"] in SCALAR_ONE),
    }


def run(lab, folder, config, versions, parts) -> None:
    records, commits = naming.inventory("src")
    result = {"commits": commits, "detectors": {}}
    for name, (applies, fires) in detectors().items():
        population = [r for r in records if applies(r)]
        findings = [r for r in population if fires(r)]
        result["detectors"][name] = {
            "population": len(population),
            "findings": [{"repo": r["label"], "file": r["file"], "line": r["line"], "owner": r["owner"], "name": r["name"], "type": r.get("ret") or r.get("t")} for r in findings],
        }
    setters = [r for r in records if r["k"] == "method" and r["ret"] and first(r["name"]) == "set"]
    result["fluent_setters"] = sum(1 for r in setters if own(r, r["ret"]))
    result["setters_with_type"] = len(setters)
    naming.save_json(folder / "data" / "findings.json", result)
    sheet = folder / "data" / "review.csv"
    if not sheet.exists():
        rows = []
        for name, block in result["detectors"].items():
            findings = block["findings"]
            chosen = findings if len(findings) <= config["review_size"] else random.Random(config["seed"]).sample(findings, config["review_size"])
            rows += [{"detector": name, **finding, "verdict": "", "reason": ""} for finding in chosen]
        with sheet.open("w", newline="") as handle:
            writer = csv.DictWriter(handle, fieldnames=["detector", "repo", "file", "line", "owner", "name", "type", "verdict", "reason"])
            writer.writeheader()
            writer.writerows(rows)


def report(lab, folder, config) -> str:
    data = lab.load(folder / "data" / "findings.json")
    with (folder / "data" / "review.csv").open() as handle:
        reviewed = list(csv.DictReader(handle))
    lines = ["| Detector | Examined | Findings | Prevalence | Reviewed | True positives | Precision |", "| --- | ---: | ---: | ---: | ---: | ---: | ---: |"]
    for name, block in data["detectors"].items():
        rows = [r for r in reviewed if r["detector"] == name and r["verdict"]]
        true = sum(r["verdict"] == "TP" for r in rows)
        precision = f"{true / len(rows):.0%}" if rows else "–"
        prevalence = f"{len(block['findings']) / block['population']:.2%}" if block["population"] else "–"
        lines.append(f"| {name} | {block['population']:,} | {len(block['findings'])} | {prevalence} | {len(rows)} | {true} | {precision} |")
    lines += ["", f"Setters with a declared return type: {data['setters_with_type']}; fluent (returning their own class): {data['fluent_setters']}.", ""]
    lines += ["Reviewed findings:", "", "| Detector | Declaration | Type | Verdict | Reason |", "| --- | --- | --- | --- | --- |"]
    for r in reviewed:
        lines.append(f"| {r['detector']} | `{naming.short(r['owner'])}::{r['name']}` ({r['repo']}) | `{r['type']}` | {r['verdict'] or 'pending'} | {r['reason']} |")
    return "\n".join(lines)
