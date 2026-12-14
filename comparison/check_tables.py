"""Offline acceptance for immutable compiled routes. No database required."""
import json
import os
from pathlib import Path
import shutil
import subprocess
import tempfile

ROOT = Path(__file__).resolve().parent


def php(*args, reject=False):
    result = subprocess.run(['php', *args], capture_output=True, text=True)
    if reject:
        if result.returncode == 0 or 'Stale or damaged' not in result.stderr + result.stdout:
            raise RuntimeError('Expected cache rejection', result.stderr)
    elif result.returncode:
        raise RuntimeError(result.stderr, result.stdout)
    return result.stdout


with tempfile.TemporaryDirectory() as folder:
    os.chdir(folder)
    for file in ('adapters.php', 'composer.lock', 'warm.php', 'compiled.php'):
        shutil.copy(ROOT / file, file)
    Path('vendor').symlink_to(ROOT / 'vendor')
    os.environ['BENCH_TABLE_DIR'] = folder
    original = php('warm.php', folder)
    if original != php('warm.php', folder):
        raise RuntimeError('Non-reproducible build')
    os.environ['BENCH_TABLES'] = original
    probe = """require 'adapters.php';
    foreach (['kariricode','laravel','symfony'] as $name) {
        $dispatch = adapter($name);
        foreach (routes() as [$verb,$path,$action]) {
            if (!str_starts_with($path,'/static/') && !str_starts_with($path,'/dynamic/')) continue;
            $id = str_contains($path,'{id}') ? '17' : null;
            $result = $dispatch($verb,str_replace('{id}','17',$path),'','');
            if ($result !== [200,json_encode(['route'=>$action,'id'=>$id])]) exit(2);
        }
    }"""
    php('-r', probe)
    for file in ('composer.lock', 'adapters.php'):
        path = Path(file)
        previous = path.read_text()
        path.write_text(previous + '\n')
        php('-r', probe, reject=True)
        path.write_text(previous)
    path = Path('adapters.php')
    previous = path.read_text()
    path.write_text(previous.replace("'/json'", "'/renamed'"))
    php('-r', probe, reject=True)
    os.environ['BENCH_TABLES'] = php('warm.php', folder)
    php('-r', """require 'adapters.php';
    if (adapter('kariricode')('GET','/renamed','','') !== [200,'{"ok":true}']) exit(3);""")
    path.write_text(previous)
    os.environ['BENCH_TABLES'] = original
    php('-r', probe)
    digest = json.loads(original)['kariricode']
    artifact = next(Path('.').glob('*-' + digest + '.php'))
    artifact.chmod(0o600)
    artifact.write_text('<?php exit(42);')
    php('-r', probe, reject=True)
    artifact.unlink()
    php('-r', probe, reject=True)
    print('Route coverage, release changes, rollback and corruption checks passed')
