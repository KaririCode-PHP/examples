"""KC-28D. Each probe starts a new process against a disposable release."""
import hashlib
import json
import os
from pathlib import Path
import statistics
import subprocess
import tempfile

here = Path(__file__).resolve().parent
php = r"""
require 'ReleaseWorker.php';
use KaririCode\Http\Core\Message\ServerRequest;
function check(bool $ok): void {
    if (!$ok) throw new RuntimeException('Check failed at line ' . debug_backtrace()[0]['line']);
}
function refused(Closure $call): void {
    try { $call(); } catch (StarterIssue) { return; }
    throw new RuntimeException('Expected rejection');
}
function quote(string $token='first', string $tenant='a', string $locale='pt-BR'): ServerRequest {
    return new ServerRequest('POST','/v1/CotarPedido', [
        'Authorization'=>"Bearer $token", 'X-Tenant'=>$tenant, 'Content-Type'=>'application/json',
        'Accept-Language'=>$locale], \KaririCode\Http\Core\Message\Stream::fromString('{"quantity":2}'));
}
"""


def run(*args, release=None):
    env = os.environ.copy()
    for key in ('APP_BUILD', 'APP_LOCALE', 'ORDERS_ACCESS_DIR'):
        env.pop(key, None)
    if release is not None:
        env['APP_BUILD'] = release
    env['ORDERS_ACCESS_DIR'] = str(Path('../access').resolve())
    return subprocess.run(args, check=True, text=True, stdout=subprocess.PIPE, env=env, timeout=90).stdout.strip()


def probe(release, code):
    return run('php', '-r', php + code, release=release)


def build():
    return run('php', 'app.php', 'build')


with tempfile.TemporaryDirectory() as root:
    os.chdir(root)
    Path('access').mkdir(mode=0o700)
    run('php', here / 'create.php', 'demo')
    os.chdir('demo')
    run('composer', 'install', '-q', '--no-plugins', '--no-scripts')
    for name in ['CotarPedido'] + [f'Quote{i}' for i in range(99)]:
        directory = Path('operation-' + name)
        directory.mkdir()
        (directory / 'http.php').write_text(f"<?php return '/v1/{name}';")
        (directory / 'action.php').write_text('<?php return static fn(int $n): int => 1250 * $n;')
    action = Path('operation-CotarPedido/action.php')
    initial = action.read_text()
    first = build()
    probe(None, 'refused(ReleaseWorker::activate(...));')
    probe(first, """
    $worker = ReleaseWorker::activate();
    refused(ReleaseWorker::activate(...));
    check($worker->handle(quote())->getStatusCode() === 200);
    $original = getenv('APP_BUILD');
    putenv('APP_BUILD=changed');
    refused(fn() => $worker->handle(quote()));
    putenv('APP_BUILD=' . $original);
    refused(fn() => $worker->handle(quote()));
    """)
    probe(first, """
    $worker = ReleaseWorker::activate();
    check($worker->handle(quote())->getStatusCode() === 200);
    file_put_contents('operation-CotarPedido/action.php', '<?php exit(42);');
    check($worker->handle(quote())->getStatusCode() === 500);
    refused(fn() => $worker->handle(quote()));
    """)
    probe(first, 'refused(ReleaseWorker::activate(...));')
    action.write_text(initial.replace('1250', '1500'))
    second = build()
    assert first != second
    probe(second, """check((string)ReleaseWorker::activate()->handle(quote())->getBody() === '{"totalCentavos":3000}');""")
    action.write_text(initial)
    probe(second, 'refused(ReleaseWorker::activate(...));')
    probe(first, """check((string)ReleaseWorker::activate()->handle(quote())->getBody() === '{"totalCentavos":2500}');""")
    action.write_text('<?php return static function(int $n): int { Fiber::suspend(); return $n; };')
    probe(build(), """
    $worker = ReleaseWorker::activate();
    $fiber = new Fiber(fn() => $worker->handle(quote()));
    $fiber->start();
    refused(fn() => $worker->handle(quote()));
    $fiber->resume();
    check($fiber->getReturn()->getStatusCode() === 200);
    $worker->retire();
    refused(fn() => $worker->handle(quote()));
    """)
    action.write_text('<?php $state = new stdClass(); return static fn(int $n): int => $state->n ?? $n;')
    probe(build(), """
    $worker = ReleaseWorker::activate();
    check($worker->handle(quote())->getStatusCode() === 500);
    refused(fn() => $worker->handle(quote()));
    """)
    action.write_text('''<?php return static function(int $n): int {
        static $calls = 0;
        return 1250 * $n + $calls++;
    };''')
    profile = Path('access-profile.php')
    demo = profile.read_text()
    profile.write_text("<?php return 'protected';")
    Path('../access/identities.json').write_text(json.dumps({
        hashlib.sha256(token.encode()).hexdigest(): {'subject': token, 'memberships': {tenant: 'buyer'}}
        for token, tenant in [('first', 'a'), ('second', 'b')]
    }))
    probe(build(), """
    $worker = ReleaseWorker::activate();
    foreach ([['first','a'],['second','b']] as [$key,$tenant]) {
        $r = $worker->handle(quote($key,$tenant));
        check((string)$r->getBody() === '{"totalCentavos":2500}');
        check($worker->handle(quote($key,$tenant === 'a' ? 'b' : 'a'))->getStatusCode() === 403);
    }
    $path = getenv('ORDERS_ACCESS_DIR') . '/identities.json';
    $data = json_decode(file_get_contents($path), true);
    unset($data[hash('sha256','first')]);
    file_put_contents($path, json_encode($data));
    check($worker->handle(quote())->getStatusCode() === 401);
    check($worker->handle(quote('second','b'))->getStatusCode() === 200);
    file_put_contents($path, '[]');
    refused(fn() => $worker->handle(quote()));
    refused(fn() => $worker->handle(quote()));
    """)
    profile.write_text(demo)
    action.write_text(initial)
    soak = json.loads(probe(first, """
    $worker = ReleaseWorker::activate();
    for ($i = 0; $i < 10100; ++$i) {
        $lang = $i % 2 ? 'pt-BR' : 'en-US';
        $request = quote(locale: $lang);
        $weak = WeakReference::create($request);
        $response = $worker->handle($request);
        check($response->getHeaderLine('Content-Language') === $lang);
        check((string)$response->getBody() === '{"totalCentavos":2500}');
        unset($request, $response);
        check($weak->get() === null);
        if ($i === 99) $base = memory_get_usage();
    }
    echo json_encode(['requests'=>10000, 'heap_delta_bytes'=>memory_get_usage()-$base]);
    """))
    print(json.dumps(soak))
    if soak['heap_delta_bytes'] > 1024 * 1024:
        raise RuntimeError('Retained PHP heap grew by more than 1 MiB')
    samples = []
    for iteration in range(7):
        modes = ['worker', 'boot'] if iteration % 2 else ['boot', 'worker']
        sample = {}
        for mode in modes:
            data = json.loads(probe(first, "$reuse = " + ('true' if mode == 'worker' else 'false') + "; " + """
            $start = hrtime(true);
            $worker = $reuse ? ReleaseWorker::activate() : null;
            $activation = hrtime(true) - $start;
            $times = [];
            for ($i = 0; $i < 101; ++$i) {
                $request = quote(locale: $i % 2 ? 'pt-BR' : 'en-US');
                $start = hrtime(true);
                $r = ($worker ?? Starter::boot()->kernel)->handle($request);
                $elapsed = hrtime(true) - $start;
                check($r->getStatusCode() === 200 && (string)$r->getBody() === '{"totalCentavos":2500}');
                check($r->getHeaderLine('Content-Language') === ($i % 2 ? 'pt-BR' : 'en-US'));
                if ($i) $times[] = $elapsed;
            }
            sort($times);
            echo json_encode([$activation, ($times[49]+$times[50])/2, $times[94]]);
            """))
            sample[mode] = data[1:]
            if mode == 'worker':
                sample['activation'] = data[0]
        samples.append(sample)
    print(json.dumps(dict(php=run('php', '-r', 'echo PHP_VERSION;'), samples_ns=samples,
                          activation_ns=statistics.median(s['activation'] for s in samples),
                          medians_ns={m: list(map(statistics.median, zip(*(s[m] for s in samples))))
                                      for m in modes})))
