"""KC-28B release and boot regression check on an isolated generated project."""
import json
import os
from pathlib import Path
import statistics
import subprocess
import tempfile

here = Path(__file__).resolve().parent
cli = Path(os.environ['KCLI_ROOT']).resolve() / 'bin/kcli'
framework = Path(os.environ['FRAMEWORK_ROOT']).resolve() / 'src/Application/BootArtifacts.php'


def run(*args, build=None, reject=False):
    env = os.environ.copy()
    env.pop('APP_BUILD', None)
    if build is not None:
        env['APP_BUILD'] = build
    r = subprocess.run(args, capture_output=True, text=True, env=env, timeout=90)
    if (r.returncode != 0) != reject:
        raise RuntimeError(args, r.stdout, r.stderr)
    return r.stdout.strip()


with tempfile.TemporaryDirectory() as root:
    os.chdir(root)
    run('php', here / 'create.php', 'demo')
    os.chdir('demo')
    run('composer', 'install', '--no-plugins', '--no-scripts', '--no-interaction')
    for index in range(100):
        d = Path('operation-Quote' + str(index))
        d.mkdir()
        (d / 'http.php').write_text(f"<?php return '/v1/Quote{index}';")
        (d / 'action.php').write_text('<?php return static fn(int $n): int => 1250 * $n;')
    config = Path('config.php')
    source = config.read_text().replace('return [', "return ['extra' => 'private-fixture',")
    config.write_text(source)
    command = ['php', cli, 'cache:build']
    release = run(*command)
    assert release == run('php', '-d', f'auto_prepend_file={framework}', 'app.php', 'build')
    run(*command, build=release, reject=True)
    directory = Path('build') / release
    assert all('private-fixture' not in p.read_text() for p in directory.iterdir())
    report = json.loads(run('php', 'app.php', 'doctor', build=release))
    assert report['compiled'] and len(report['operations']['http']) == 100
    config.write_text(source.replace('pt_BR', 'en_US'))
    run('php', 'app.php', 'doctor', build=release, reject=True)
    updated = run(*command)
    assert updated != release
    assert json.loads(run('php', 'app.php', 'doctor', build=updated))['locale'] == 'en_US'
    config.write_text(source)
    assert json.loads(run('php', 'app.php', 'doctor', build=release)) == report
    run('php', 'app.php', 'doctor', build=updated, reject=True)
    # Measure one fresh application boot per process, excluding PHP process startup.
    probe = r"""require $argv[1]; require 'Boot.php';
    $start = hrtime(true); $app = Starter::boot(); $elapsed = hrtime(true)-$start;
    if (count($app->map['http']) !== 100) exit(1);
    $request = new Nyholm\Psr7\ServerRequest('POST', '/v1/Quote99',
        ['Content-Type' => 'application/json'], '{"quantity":2}');
    $result = $app->kernel->handle($request);
    $total = hrtime(true)-$start;
    if ($result->getStatusCode() !== 200 ||
        json_decode((string)$result->getBody(), true) !== ['totalCentavos'=>2500]) exit(2);
    echo json_encode([$elapsed, $total]);"""
    times = {'dynamic': [], 'compiled': []}
    for i in range(11):
        for mode in (list(times) if i % 2 else list(reversed(times))):
            elapsed = json.loads(run('php', '-r', probe, framework, build=release if mode == 'compiled' else None))
            if i:
                times[mode].append(elapsed)
    medians = {name: [statistics.median(column) for column in zip(*values)] for name, values in times.items()}
    ratios = [c / d for c, d in zip(medians['compiled'], medians['dynamic'])]
    print(json.dumps(dict(php=run('php', '-r', 'echo PHP_VERSION;'), samples_ns=times,
                          medians_ns=medians, compiled_over_dynamic=ratios)))
    if max(ratios) > 1.5:
        raise RuntimeError('Compiled median exceeds 1.5 times the dynamic median')
