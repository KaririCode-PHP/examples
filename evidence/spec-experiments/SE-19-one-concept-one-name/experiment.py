"""SE-19: does one type keep one name across the ecosystem? See README.md."""

from __future__ import annotations

import collections

import naming

EXCLUDED = {
    "Closure", "callable", "iterable", "object", "mixed", "array", "self", "static", "Traversable", "Iterator",
    "IteratorAggregate", "Generator", "Countable", "Stringable", "ArrayAccess", "JsonSerializable", "Throwable",
    "Exception", "Error", "DateTimeInterface", "DateTimeImmutable", "DateTime", "DateInterval", "DateTimeZone",
    "SplObjectStorage", "WeakMap", "stdClass",
}
BUILTIN = {"int", "float", "string", "bool", "true", "false", "null", "void", "never", "parent"}


def head_of_type(fqcn: str) -> str:
    name = naming.short(fqcn)
    if name.endswith("Interface") and name != "Interface":
        name = name[: -len("Interface")]
    found = naming.words(name)
    return found[-1].lower() if found else ""


def matches(parameter: str, head: str) -> bool:
    found = naming.words(parameter)
    if not found or not head:
        return False
    last = found[-1].lower()
    return last == head or last in {head + "s", head + "es"} or head in {last + "s", last + "es"}


def parameters(records):
    for r in records:
        if r["k"] not in {"method", "func"}:
            continue
        for p in r["params"]:
            t = (p["t"] or "").lstrip("?")
            if not t or "|" in t or "&" in t or t in BUILTIN:
                continue
            if naming.short(t) in EXCLUDED or t in EXCLUDED:
                continue
            yield {"repo": r["label"], "type": t, "name": p["n"], "match": matches(p["n"], head_of_type(t))}


def run(lab, folder, config, versions, parts) -> None:
    records, commits = naming.inventory("src")
    found = list(parameters(records))
    by_type = collections.defaultdict(collections.Counter)
    repos = collections.defaultdict(set)
    for p in found:
        by_type[p["type"]][p["name"]] += 1
        repos[p["type"]].add(p["repo"])
    naming.save_json(folder / "data" / "names.json", {
        "commits": commits,
        "parameters": len(found),
        "matching": sum(p["match"] for p in found),
        "types": {t: {"names": dict(names), "repos": sorted(repos[t]), "head": head_of_type(t)} for t, names in by_type.items()},
    })


def report(lab, folder, config) -> str:
    data = lab.load(folder / "data" / "names.json")
    total, matching = data["parameters"], data["matching"]
    lines = [f"Parameters with one class or interface type (exclusions of the README applied): {total:,}; named after the type's head noun: {matching:,} ({matching / total:.1%}).", ""]
    frequent = {t: v for t, v in data["types"].items() if sum(v["names"].values()) >= config["min_uses"]}
    dominant = [max(v["names"].values()) / sum(v["names"].values()) for v in frequent.values()]
    lines.append(f"Types used by {config['min_uses']} or more parameters: {len(frequent)}; median share of their most common name: {sorted(dominant)[len(dominant) // 2]:.0%}; types with one name only: {sum(d == 1 for d in dominant)}.")
    lines += ["", "The 25 most used types:", "", "| Type | Parameters | Repositories | Names | Most common (share) | Others |", "| --- | ---: | ---: | ---: | --- | --- |"]
    for t, v in sorted(frequent.items(), key=lambda item: -sum(item[1]["names"].values()))[:25]:
        names = collections.Counter(v["names"])
        top, count = names.most_common(1)[0]
        uses = sum(names.values())
        others = ", ".join(f"`${n}` {c}" for n, c in names.most_common()[1:5])
        lines.append(f"| `{naming.short(t)}` | {uses} | {len(v['repos'])} | {len(names)} | `${top}` ({count / uses:.0%}) | {others or '–'} |")
    lines += ["", "Types with the most names (10 or more uses):", "", "| Type | Parameters | Names | Names used |", "| --- | ---: | ---: | --- |"]
    for t, v in sorted(frequent.items(), key=lambda item: (-len(item[1]["names"]), -sum(item[1]["names"].values())))[:12]:
        names = collections.Counter(v["names"])
        lines.append(f"| `{naming.short(t)}` | {sum(names.values())} | {len(names)} | " + ", ".join(f"`${n}` {c}" for n, c in names.most_common(8)) + " |")
    return "\n".join(lines)
