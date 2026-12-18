"""SE-17: does the ecosystem follow the naming rules the specification already has? See README.md."""

from __future__ import annotations

import collections

import naming

BOOLEAN = {"bool", "true", "false"}
IMPOSED = {"valid", "offsetexists"}
EVENT_INFRASTRUCTURE = {"Dispatcher", "Listener", "Subscriber", "Provider", "Bus", "Store", "Handler", "Factory", "Collection", "Registry", "Interface", "Exception", "Trait"}
PARTICLES = {"In", "Out", "Up", "Down", "Off", "On", "Over", "Back"}
VAGUE = {"Manager", "Helper", "Helpers", "Util", "Utils"}


def first_word(name: str) -> str:
    found = naming.words(name)
    return found[0].lower() if found else ""


def boolean_methods(records):
    methods = [r for r in records if r["k"] == "method" and r["ret"] in BOOLEAN and not r["name"].startswith("__") and r["name"].lower() not in IMPOSED]
    return methods


def exception_classes(records):
    found = []
    for r in records:
        if r["k"] != "type" or r["kind"] != "class":
            continue
        parent = naming.short(r["extends"]) if r["extends"] else ""
        segments = r["fqcn"].split("\\")[:-1]
        if r["name"].endswith(("Exception", "Error")) or parent.endswith(("Exception", "Error")) or "Exception" in segments:
            found.append(r)
    return found


def event_classes(records):
    found = []
    for r in records:
        if r["k"] != "type" or r["kind"] != "class" or r["abstract"]:
            continue
        segments = r["fqcn"].split("\\")[:-1]
        parts = naming.words(r["name"])
        if not ({"Event", "Events"} & set(segments)) or not parts or parts[-1] in EVENT_INFRASTRUCTURE:
            continue
        found.append(r)
    return found


def event_is_past(name: str) -> tuple[bool, bool]:
    parts = naming.words(name)
    suffixed = len(parts) > 1 and parts[-1] == "Event"
    if suffixed:
        parts = parts[:-1]
    if len(parts) > 1 and parts[-1] in PARTICLES:
        parts = parts[:-1]
    return bool(parts) and naming.is_past_participle(parts[-1]), suffixed


def run(lab, folder, config, versions, parts) -> None:
    records, commits = naming.inventory("src")
    result = {"commits": commits}
    methods = boolean_methods(records)
    result["boolean_methods"] = [{"repo": r["label"], "file": r["file"], "line": r["line"], "owner": r["owner"], "name": r["name"], "first": first_word(r["name"])} for r in methods]
    properties = [r for r in records if r["k"] == "prop" and (r["t"] or "") in BOOLEAN]
    result["boolean_properties"] = [{"repo": r["label"], "file": r["file"], "owner": r["owner"], "name": r["name"], "first": first_word(r["name"])} for r in properties]
    result["exceptions"] = [{"repo": r["label"], "file": r["file"], "fqcn": r["fqcn"], "name": r["name"], "extends": r["extends"]} for r in exception_classes(records)]
    events = []
    for r in event_classes(records):
        past, suffixed = event_is_past(r["name"])
        events.append({"repo": r["label"], "fqcn": r["fqcn"], "name": r["name"], "past": past, "suffixed": suffixed})
    result["events"] = events
    result["vague"] = [{"repo": r["label"], "fqcn": r["fqcn"]} for r in records if r["k"] == "type" and VAGUE & set(naming.words(r["name"]))]
    result["accessors"] = [
        {"repo": r["label"], "file": r["file"], "line": r["line"], "owner": r["owner"], "name": r["name"]}
        for r in records if r["k"] == "method" and (
            (r["getter"] and not r["params"] and r["name"] == "get" + r["getter"][:1].upper() + r["getter"][1:])
            or (r["setter"] and len(r["params"]) == 1 and r["name"] == "set" + r["setter"][:1].upper() + r["setter"][1:])
        )
    ]
    result["interfaces"] = [{"repo": r["label"], "fqcn": r["fqcn"], "suffixed": r["name"].endswith("Interface") and r["name"] != "Interface"} for r in records if r["k"] == "type" and r["kind"] == "interface"]
    naming.save_json(folder / "data" / "conformance.json", result, compact=True)


def word_class(word: str) -> str:
    """Exploratory, added after the data: what kind of word starts a boolean name (lemminflect)."""
    from lemminflect import getAllLemmas

    if word in naming.PREDICATE_PREFIXES:
        return "§16.1 prefix"
    if naming.is_third_person_verb(word):
        return "verb, third person (`contains`)"
    if naming.is_past_participle(word):
        return "past participle (`supported`)"
    found = getAllLemmas(word)
    if "ADJ" in found:
        return "adjective (`equivalent`)"
    if "VERB" in found:
        return "verb, base form (`remove`)"
    return "other"


def share(part: int, whole: int) -> str:
    return f"{part / whole:.1%} ({part:,}/{whole:,})" if whole else "–"


def report(lab, folder, config) -> str:
    data = lab.load(folder / "data" / "conformance.json")
    t = config["thresholds"]
    lines = ["| Rule | Conforming | Threshold |", "| --- | ---: | ---: |"]
    methods = data["boolean_methods"]
    prefixed = [m for m in methods if m["first"] in naming.PREDICATE_PREFIXES]
    lines.append(f"| H17a boolean methods start with a §16.1 prefix | {share(len(prefixed), len(methods))} | {t['boolean_methods']:.0%} |")
    unique = {m["name"] for m in methods}
    unique_prefixed = {m["name"] for m in prefixed}
    properties = data["boolean_properties"]
    prefixed_properties = [p for p in properties if p["first"] in naming.PREDICATE_PREFIXES]
    lines.append(f"| H17b boolean properties start with a §16.1 prefix | {share(len(prefixed_properties), len(properties))} | {t['boolean_properties']:.0%} |")
    exceptions = data["exceptions"]
    suffixed = [e for e in exceptions if e["name"].endswith("Exception")]
    lines.append(f"| H17c exception classes end in `Exception` | {share(len(suffixed), len(exceptions))} | {t['exceptions']:.0%} |")
    events = data["events"]
    past = [e for e in events if e["past"]]
    lines.append(f"| H17d event classes end in a past participle | {share(len(past), len(events))} | {t['events']:.0%} |")
    lines.append(f"| H17e `Manager`/`Helper`/`Util` classes | {len(data['vague'])} | 0 |")
    lines.append(f"| H17e accessors over stored state | {len(data['accessors'])} | 0 |")
    lines += ["", f"Boolean methods counted by distinct name: {share(len(unique_prefixed), len(unique))}.", ""]
    lines += ["First words of boolean methods outside §16.1, the 20 most frequent:", "", "| First word | Methods | Distinct names | Example |", "| --- | ---: | ---: | --- |"]
    others = collections.Counter(m["first"] for m in methods if m["first"] not in naming.PREDICATE_PREFIXES)
    for word, count in others.most_common(20):
        names = sorted({m["name"] for m in methods if m["first"] == word})
        lines.append(f"| `{word}` | {count} | {len(names)} | `{names[0]}` |")
    verbs = sum(count for word, count in others.items() if naming.is_third_person_verb(word))
    lines += ["", f"Of the {sum(others.values()):,} boolean methods outside §16.1, {verbs:,} start with a verb in the third person singular ({verbs / max(1, sum(others.values())):.0%}).", ""]
    lines += ["Exploratory, added after the data: the kind of word that starts each boolean name.", "", "| Kind of first word | Methods | Properties |", "| --- | ---: | ---: |"]
    method_kinds = collections.Counter(word_class(m["first"]) for m in methods)
    property_kinds = collections.Counter(word_class(p["first"]) for p in properties)
    for kind in ["§16.1 prefix", "verb, third person (`contains`)", "past participle (`supported`)", "adjective (`equivalent`)", "verb, base form (`remove`)", "other"]:
        lines.append(f"| {kind} | {share(method_kinds[kind], len(methods))} | {share(property_kinds[kind], len(properties))} |")
    lines += ["", "First words of boolean properties outside §16.1:", "", "| First word | Properties |", "| --- | ---: |"]
    for word, count in collections.Counter(p["first"] for p in properties if p["first"] not in naming.PREDICATE_PREFIXES).most_common(12):
        lines.append(f"| `{word}` | {count} |")
    lines += ["", "Exception classes not ending in `Exception`:", ""]
    lines += [f"- `{e['fqcn']}` ({e['repo']})" for e in exceptions if not e["name"].endswith("Exception")] or ["- none"]
    lines += ["", f"Event classes: {len(events)}, of which {sum(e['suffixed'] for e in events)} end in `Event`. Not in the past tense:", ""]
    lines += [f"- `{e['fqcn']}` ({e['repo']})" for e in events if not e["past"]] or ["- none"]
    lines += ["", "Classes with `Manager`, `Helper` or `Util`:", ""] + ([f"- `{v['fqcn']}` ({v['repo']})" for v in data["vague"]] or ["- none"])
    lines += ["", "Accessors over stored state:", ""] + ([f"- `{a['owner']}::{a['name']}()` ({a['repo']}, `{a['file']}`:{a['line']})" for a in data["accessors"]] or ["- none"])
    interfaces = data["interfaces"]
    contract = [i for i in interfaces if i["fqcn"].startswith("KaririCode\\Contract\\")]
    local = [i for i in interfaces if not i["fqcn"].startswith("KaririCode\\Contract\\")]
    lines += ["", "Interfaces and the `Interface` suffix (E-043):", "", "| Where | Interfaces | Suffixed |", "| --- | ---: | ---: |"]
    lines.append(f"| `KaririCode\\Contract` | {len(contract)} | {share(sum(i['suffixed'] for i in contract), len(contract))} |")
    lines.append(f"| component-local | {len(local)} | {share(sum(i['suffixed'] for i in local), len(local))} |")
    return "\n".join(lines)
