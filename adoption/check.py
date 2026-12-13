from pathlib import Path
import hashlib
import re
import subprocess

guide = Path("adoption/README.md").read_text()
for link in re.findall(r"\]\(([^)]+)\)", guide):
    if not link.startswith("https://"):
        assert (Path("adoption") / link).is_file(), link
for lock in ["framework-orders/composer.lock", "adoption/composer.lock"]:
    assert hashlib.sha256(Path(lock).read_bytes()).hexdigest() in guide, lock
blocks = re.findall(r"```bash\n(.*?)```", guide, re.S)
assert len(blocks) == 4
for commands in blocks[1:]:
    subprocess.run(["bash", "-eu", "-c", commands], check=True)
