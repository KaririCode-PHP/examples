import html
import json
import subprocess

label = '''"><script>alert(1)</script>&' '''
result = subprocess.run(['php', 'render.php', label], capture_output=True, text=True, check=True)
escaped = html.escape(label)
assert result.stdout.strip().replace('&apos;', '&#x27;').replace('&#039;', '&#x27;') == (
    f'<article title="{escaped}"><h1>{escaped}</h1><p>2500 centavos</p></article>')
assert subprocess.run(['php', 'render.php', 'x'*257]).returncode == 2
print(json.loads(result.stderr))
