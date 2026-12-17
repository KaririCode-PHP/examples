"""SE-21: how are tests named, and do their names state a behaviour? See README.md."""

from __future__ import annotations

import collections

import naming


def style(method: dict) -> str:
    name = method["name"]
    if name.startswith("test"):
        return "test_snake_case" if name[4:5] == "_" else "testCamelCase"
    return "#[Test] snake_case" if "_" in name else "#[Test] camelCase"


def is_test(method: dict) -> bool:
    return (
        method["k"] == "method" and method["okind"] == "class" and method["owner"].endswith("Test")
        and method["vis"] == "public" and not method["static"]
        and (method["name"].startswith("test") or "Test" in method["attrs"] or method["doctest"])
    )


def states_outcome(name: str, outcome_words: set[str]) -> bool:
    found = [w.lower() for w in naming.words(name)]
    if found and found[0] == "test":
        found = found[1:]
    return len(found) >= 3 and any(w in outcome_words or naming.is_third_person_verb(w) for w in found)


def run(lab, folder, config, versions, parts) -> None:
    records, commits = naming.inventory("tests")
    outcome_words = set(config["outcome_words"])
    tests = [{"repo": r["label"], "name": r["name"], "style": style(r), "outcome": states_outcome(r["name"], outcome_words), "words": len(naming.words(r["name"]))} for r in records if is_test(r)]
    naming.save_json(folder / "data" / "tests.json", {"commits": commits, "tests": tests}, compact=True)


def report(lab, folder, config) -> str:
    tests = lab.load(folder / "data" / "tests.json")["tests"]
    total = len(tests)
    styles = collections.Counter(t["style"] for t in tests)
    by_repo = collections.defaultdict(collections.Counter)
    for t in tests:
        by_repo[t["repo"]][t["style"]] += 1
    mixed = [repo for repo, counter in by_repo.items() if len(counter) >= 2]
    mixed_5 = [repo for repo, counter in by_repo.items() if sum(1 for c in counter.values() if c / sum(counter.values()) >= 0.05) >= 2]
    without = [t for t in tests if not t["outcome"]]
    lines = [f"{total:,} test methods in {len(by_repo)} repositories.", "", "| Style | Tests | Share |", "| --- | ---: | ---: |"]
    for name, count in styles.most_common():
        lines.append(f"| `{name}` | {count:,} | {count / total:.1%} |")
    lines += ["", "| Measure | Value | Threshold |", "| --- | ---: | ---: |"]
    lines.append(f"| H21a largest style | {styles.most_common(1)[0][1] / total:.1%} | ≤ {config['max_style_share']:.0%} |")
    lines.append(f"| H21a repositories mixing styles | {len(mixed) / len(by_repo):.0%} ({len(mixed)}/{len(by_repo)}) | ≥ {config['min_mixed_repos']:.0%} |")
    lines.append(f"| H21b names without an outcome | {len(without) / total:.1%} ({len(without):,}/{total:,}) | ≥ {config['min_without_outcome']:.0%} |")
    lines += ["", f"Repositories where a second style holds at least 5% of their tests: {len(mixed_5)}.", ""]
    words = sorted(t["words"] for t in tests)
    lines.append(f"Words per test name: median {words[len(words) // 2]}, first quartile {words[len(words) // 4]}, third quartile {words[3 * len(words) // 4]}.")
    lines += ["", "Style per repository:", "", "| Repository | Tests | Styles |", "| --- | ---: | --- |"]
    for repo, counter in sorted(by_repo.items()):
        lines.append(f"| {repo} | {sum(counter.values())} | " + ", ".join(f"`{s}` {c}" for s, c in counter.most_common()) + " |")
    examples = [t["name"] for t in without][::max(1, len(without) // 12)][:12]
    lines += ["", "Names without an outcome, an even sample:", "", ", ".join(f"`{n}`" for n in examples)]
    return "\n".join(lines)
