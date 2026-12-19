"""KC-23 diagnostic only. Run from comparison/ after composer install."""
import csv
import http.client
import json
import os
from pathlib import Path
import sys
import tempfile
import time

import bench


def instrument(path):
    # Keep the published benchmark and its vendor tree unchanged.
    os.environ.pop('BENCH_TABLES', None)
    source = (bench.ROOT / 'adapters.php').read_text()
    if source.count('for ($i = 0;') != 1 or source.count('$registry = new RouteRegistry();') != 1:
        raise RuntimeError('Review changed adapter instrumentation')
    source = source.replace('for ($i = 0;', "for ($i = 500 - (int) getenv('PAIRS');")
    source = source.replace('$registry = new RouteRegistry();', r"""
        $cache = getenv('BENCH_ADAPTER') === 'cached'
            ? new KaririCode\Router\Matcher\CachedMatcher(
                new KaririCode\Router\Matcher\CompositeRouteMatcher(),
                new KaririCode\Router\Cache\PhpFileStore(__DIR__ . '/routes.php'))
            : null;
        $registry = $cache ? new RouteRegistry($cache) : new RouteRegistry();
        if (!$cache?->isCached()) {
    """).replace('        }\n        $kernel = new HttpKernel', """
            $cache?->warm();
        }
        }
        $kernel = new HttpKernel""")
    router = (bench.ROOT / 'router.php').read_text()
    router = router.replace('require ', '$t0 = hrtime(true); require ')
    router = router.replace('$dispatch = adapter', '$t1 = hrtime(true); $dispatch = adapter')
    router = router.replace("adapter(getenv('BENCH_ADAPTER'))",
                            "adapter(getenv('BENCH_ADAPTER') === 'cached' ? 'kariricode' : getenv('BENCH_ADAPTER'))")
    router = router.replace('[$status, $data]', '$t2 = hrtime(true); [$status, $data]')
    router = router.replace('http_response_code($status);', """
        $t3 = hrtime(true);
        header('X-Cache: '.(function_exists('opcache_get_status') && opcache_get_status(false) ? 'on' : 'off'));
        header('X-Phases: '.implode(',', [$t1-$t0, $t2-$t1, $t3-$t2]));
        http_response_code($status);""")
    (path / 'vendor').symlink_to(bench.ROOT / 'vendor')
    (path / 'adapters.php').write_text(source)
    (path / 'router.php').write_text(router)


def sample(port, case):
    label, method, uri, auth, body, status, data = case
    conn = http.client.HTTPConnection('127.0.0.1', port, timeout=10)
    try:
        start = time.perf_counter_ns()
        conn.request(method, uri, body, {'Authorization': auth, 'Content-Type': 'application/json'})
        response = conn.getresponse()
        wire = response.read()
        elapsed = time.perf_counter_ns() - start
        if (response.status != status or response.getheader('Content-Type') != 'application/json'
                or wire != json.dumps(data, separators=(',', ':')).encode()):
            raise RuntimeError(label)
        if response.getheader('X-Cache') != os.environ['EXPECT_CACHE']:
            raise RuntimeError('Unexpected server OPcache state ' + response.getheader('X-Cache'))
        return [elapsed, *map(int, response.getheader('X-Phases').split(','))]
    finally:
        conn.close()


def run():
    if os.environ.get('FORCE_OFF') == '1':
        bench.PHP += ['-d', 'opcache.enable=0']
    if os.environ.get('WARM_CACHE') == '1':
        bench.PHP += ['-d', 'opcache.enable_cli=1', '-d', 'opcache.file_update_protection=0']
    out = csv.writer(sys.stdout, lineterminator='\n')
    out.writerow(['pairs','round','adapter','case','wall_ns','load_ns','build_ns','dispatch_ns'])
    cpu = min(os.sched_getaffinity(0))
    names = bench.ADAPTERS + ['cached']
    for pairs in (1, 100, 500):
        os.environ['PAIRS'] = str(pairs)
        Path('routes.php').unlink(missing_ok=True)
        for i in range(4):
            for name in names[i:] + names[:i]:
                with bench.server(name, cpu) as (_, port):
                    for case in bench.CASES:
                        sample(port, case)
                    if name == "cached" and not Path("routes.php").is_file():
                        raise RuntimeError("Missing route cache")
                    for case in bench.CASES * 3:
                        out.writerow([pairs, i+1, name, case[0], *sample(port, case)])


if __name__ == '__main__':
    with tempfile.TemporaryDirectory() as folder:
        instrument(Path(folder))
        os.chdir(folder)
        run()
