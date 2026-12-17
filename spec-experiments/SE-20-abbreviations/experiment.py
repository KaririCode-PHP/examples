"""SE-20: which abbreviations does the ecosystem use, and does §31 describe them? See README.md."""

from __future__ import annotations

import collections

from spellchecker import SpellChecker

import naming

KINDS = {"type", "method", "func", "prop", "const", "case"}


def declared_names(records):
    for r in records:
        if r["k"] in KINDS:
            yield r["label"], r["k"], r["name"]
        if r["k"] in {"method", "func"}:
            for p in r["params"]:
                yield r["label"], "param", p["n"]


def run(lab, folder, config, versions, parts) -> None:
    records, commits = naming.inventory("src")
    abbreviations = set(config["abbreviations"]) | set(config["section31"])
    words = collections.Counter()
    abbreviated = collections.Counter()
    repos = collections.defaultdict(set)
    single = collections.Counter()
    singles_by_kind = collections.Counter()
    for repo, kind, name in declared_names(records):
        if kind in {"param", "prop"}:
            singles_by_kind[kind] += 1
            if len(name) == 1 and name != "_":
                single[kind] += 1
        for word in naming.words(name):
            lower = word.lower()
            words[lower] += 1
            if lower in abbreviations:
                abbreviated[lower] += 1
                repos[lower].add(repo)
    local_words = collections.Counter()
    local_abbreviated = collections.Counter()
    local_single = collections.Counter()
    local_names = 0
    for r in records:
        for name in r.get("locals") or []:
            local_names += 1
            if len(name) == 1:
                local_single[name] += 1
            for word in naming.words(name):
                lower = word.lower()
                local_words[lower] += 1
                if lower in abbreviations:
                    local_abbreviated[lower] += 1
    dictionary = SpellChecker(language="en")
    unknown = {w: c for w, c in words.items() if w not in abbreviations and not dictionary.known([w])}
    naming.save_json(folder / "data" / "words.json", {
        "commits": commits,
        "occurrences": sum(words.values()),
        "abbreviations": {w: {"count": c, "repos": sorted(repos[w])} for w, c in abbreviated.items()},
        "single_letter": dict(single),
        "named": dict(singles_by_kind),
        "unknown_top": collections.Counter(unknown).most_common(60),
        "locals": {
            "names": local_names, "occurrences": sum(local_words.values()),
            "abbreviations": dict(local_abbreviated), "single_letter": dict(local_single),
        },
    })


def report(lab, folder, config) -> str:
    data = lab.load(folder / "data" / "words.json")
    total = data["occurrences"]
    abbreviations = data["abbreviations"]
    used = sum(v["count"] for v in abbreviations.values())
    section = sum(v["count"] for w, v in abbreviations.items() if w in config["section31"])
    singles = sum(data["single_letter"].values())
    named = sum(data["named"].values())
    lines = ["| Measure | Value | Threshold |", "| --- | ---: | ---: |"]
    lines.append(f"| H20a abbreviations among the words of declared names | {used / total:.2%} ({used:,}/{total:,}) | ≤ {config['max_share']:.0%} |")
    lines.append(f"| H20b share of abbreviations that §31 lists | {section / used:.1%} ({section:,}/{used:,}) | ≥ {config['min_section31']:.0%} |")
    lines.append(f"| H20c single-letter parameters and properties | {singles / named:.2%} ({singles:,}/{named:,}) | ≤ {config['max_single_letter']:.0%} |")
    lines += ["", "Abbreviations by use (the §31 forms marked):", "", "| Form | Occurrences | Repositories | §31 |", "| --- | ---: | ---: | --- |"]
    for word, v in sorted(abbreviations.items(), key=lambda item: -item[1]["count"]):
        lines.append(f"| `{word}` | {v['count']} | {len(v['repos'])} | {'yes' if word in config['section31'] else ''} |")
    wide = [w for w, v in abbreviations.items() if len(v["repos"]) >= config["wide_repos"]]
    lines += ["", f"Forms used in {config['wide_repos']} or more repositories: {len(wide)}, covering {sum(abbreviations[w]['count'] for w in wide) / used:.0%} of abbreviation occurrences.", ""]
    lines += ["Words outside the dictionary and the list, the 60 most frequent (acronyms, product names, technical words):", "", ", ".join(f"`{w}` {c}" for w, c in data["unknown_top"])]
    local = data["locals"]
    local_used = sum(local["abbreviations"].values())
    local_section = sum(c for w, c in local["abbreviations"].items() if w in config["section31"])
    singles_local = sum(local["single_letter"].values())
    lines += ["", "Exploratory, added after the data: local variables (each name counted once per method).", ""]
    lines += ["| Measure | Value |", "| --- | ---: |"]
    lines.append(f"| abbreviations among the words of local variable names | {local_used / local['occurrences']:.2%} ({local_used:,}/{local['occurrences']:,}) |")
    lines.append(f"| share of those abbreviations that §31 lists | {local_section / max(1, local_used):.1%} ({local_section:,}/{local_used:,}) |")
    lines.append(f"| single-letter local variables | {singles_local / local['names']:.2%} ({singles_local:,}/{local['names']:,}) |")
    lines += ["", "Most used abbreviations in local variables: " + ", ".join(f"`{w}` {c}" for w, c in collections.Counter(local["abbreviations"]).most_common(20)) + "."]
    lines += ["", "Single-letter local variables: " + ", ".join(f"`${w}` {c}" for w, c in collections.Counter(local["single_letter"]).most_common(15)) + "."]
    return "\n".join(lines)
