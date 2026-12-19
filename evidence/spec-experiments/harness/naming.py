"""Shared helpers of the naming experiments SE-17 to SE-21: the corpus, the inventory, words and parts of speech."""

from __future__ import annotations

import hashlib
import importlib.util
import json
import os
import pathlib
import re
import subprocess

from lemminflect import getAllLemmas, getInflection

HERE = pathlib.Path(__file__).resolve().parent
ROOT = HERE.parent
TOOLS = ROOT / "tools"
CACHE = HERE / ".cache"

PREDICATE_PREFIXES = ("is", "has", "can", "should", "was", "needs")
SPLIT = re.compile(r"[A-Z]+(?=[A-Z][a-z])|[A-Z]?[a-z]+|[A-Z]+|\d+")


def se15():
    folder = ROOT / "SE-15-ecosystem-prevalence"
    spec = importlib.util.spec_from_file_location("se15_experiment", folder / "experiment.py")
    module = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(module)
    return module, json.loads((folder / "experiment.json").read_text())


def corpus() -> tuple[pathlib.Path, list[str], dict]:
    """The clones of SE-15's repositories and the commit of each."""
    module, config = se15()
    commits = module.prepare(config)
    return module.corpus_root(), config["repositories"], commits


def inventory(scope: str = "src") -> tuple[list[dict], dict]:
    """Declarations of every repository's `scope` directory, cached by the commits they come from."""
    root, repositories, commits = corpus()
    script = (HERE / "inventory.php").read_bytes()
    key = hashlib.sha256(json.dumps([scope, commits, hashlib.sha256(script).hexdigest()], sort_keys=True).encode()).hexdigest()[:16]
    cached = CACHE / f"inventory-{scope}-{key}.jsonl"
    if not cached.exists():
        CACHE.mkdir(exist_ok=True)
        lines = []
        for name in repositories:
            directory = root / name / scope
            if not directory.is_dir():
                continue
            process = subprocess.run(
                [os.environ.get("PHP84", "php8.4"), str(HERE / "inventory.php"), str(TOOLS / "vendor" / "autoload.php"), str(directory), name],
                capture_output=True, text=True, check=True,
            )
            lines.append(process.stdout)
        cached.write_text("".join(lines))
    records = [json.loads(line) for line in cached.read_text().splitlines() if line]
    return records, commits


def words(identifier: str) -> list[str]:
    """Words of an identifier, split at case, underscore and digit boundaries, acronyms kept whole."""
    found = []
    for chunk in re.split(r"[^A-Za-z0-9]+", identifier):
        found += [part for part in SPLIT.findall(chunk) if not part.isdigit()]
    return found


def short(fqcn: str) -> str:
    return fqcn.rsplit("\\", 1)[-1]


def lemmas(word: str, pos: str) -> tuple[str, ...]:
    return getAllLemmas(word.lower(), upos=pos).get(pos, ())


def is_past_participle(word: str) -> bool:
    lower = word.lower()
    return any(lower in (getInflection(lemma, tag="VBN") or ()) for lemma in lemmas(lower, "VERB"))


def is_third_person_verb(word: str) -> bool:
    lower = word.lower()
    return any(lower in (getInflection(lemma, tag="VBZ") or ()) for lemma in lemmas(lower, "VERB"))


def is_plural_noun(word: str) -> bool:
    found = lemmas(word, "NOUN")
    return bool(found) and all(lemma != word.lower() for lemma in found)


def save_json(path: pathlib.Path, data, compact: bool = False) -> None:
    path.parent.mkdir(parents=True, exist_ok=True)
    text = json.dumps(data, sort_keys=True, ensure_ascii=False, separators=(",", ":")) if compact else json.dumps(data, indent=1, sort_keys=True, ensure_ascii=False)
    path.write_text(text + "\n")
