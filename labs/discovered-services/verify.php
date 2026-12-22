<?php

declare(strict_types=1);

require __DIR__ . '/vendor/autoload.php';

use KaririCode\DependencyInjection\Exception\DependencyInjectionException;
use KaririCode\DependencyInjection\Integration\DiscoveredContainer;
use Lab\Rates;
use Lab\RemoteRates;

function same(mixed $expected, mixed $observed, string $stage): void
{
    if ($expected !== $observed) {
        throw new RuntimeException("Unexpected result at {$stage}: " . json_encode($observed, JSON_THROW_ON_ERROR));
    }
}

/** @return array{graph: array<string, mixed>, scanned: bool, "files loaded": int} */
function request(string $file): array
{
    exec(implode(' ', array_map(escapeshellarg(...), [PHP_BINARY, __DIR__ . '/request.php', $file])), $lines, $status);
    same(0, $status, 'a request');

    return json_decode($lines[0], true, flags: JSON_THROW_ON_ERROR);
}

function compile(Closure $boot, string $file, string $source = __DIR__ . '/src'): ?int
{
    $container = $boot($file, $source);

    try {
        $container->get(DiscoveredContainer::class)->compile($container);
    } catch (DependencyInjectionException $exception) {
        return $exception->getCode();
    }

    return null;
}

$boot = require __DIR__ . '/boot.php';
$directory = sys_get_temp_dir() . '/discovered-services-' . bin2hex(random_bytes(6));
mkdir($directory);
$file = $directory . '/container.php';

try {
    // 1. The same graph, first scanned and then compiled, each in a process of its own.
    $scanned = request($file);
    same(null, compile($boot, $file), 'container:compile');
    $compiled = request($file);
    same($scanned['graph'], $compiled['graph'], 'the graph after compiling');
    same([true, false], [$scanned['scanned'], $compiled['scanned']], 'who scans');
    same(540, $scanned['graph']['rates'][2], 'the decorated service');

    // 2. Compiling again, from the compiled application, gives the same file.
    $contents = file_get_contents($file);
    same(null, compile($boot, $file), 'compiling again');
    same($contents, file_get_contents($file), 'the file written again');

    // 3. A service that needs what nothing provides stops the deployment, and the file in use stays.
    mkdir($directory . '/src');
    file_put_contents($directory . '/src/Report.php', "<?php\n\nnamespace Lab;\n\n#[\\KaririCode\\DependencyInjection\\Attribute\\Singleton]\nfinal class Report { public function __construct(public \\Lab\\Printer \$printer) {} }\n\ninterface Printer {}\n");
    require $directory . '/src/Report.php';
    same(3134, compile($boot, $directory . '/other.php', $directory . '/src'), 'a broken graph');
    same(false, is_file($directory . '/other.php'), 'the file of a broken graph');

    // 4. Two Fibers ask for a service whose constructor waits: no false cycle, and one object.
    $container = $boot($directory . '/none.php');
    $fibers = [];
    for ($i = 0; $i < 2; $i++) {
        $fibers[$i] = new Fiber(static fn(): Rates => $container->get(Rates::class));
        $fibers[$i]->start();
    }
    foreach ($fibers as $fiber) {
        $fiber->resume();
    }
    same(true, $fibers[0]->getReturn() === $fibers[1]->getReturn(), 'the service of two Fibers');
    same(2, RemoteRates::$connections, 'the constructors that ran');

    echo json_encode(['php' => PHP_VERSION, 'graph' => $scanned['graph'], 'files loaded' => ['scanned' => $scanned['files loaded'], 'compiled' => $compiled['files loaded']]], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES), "\n";
} finally {
    foreach ([...glob($directory . '/src/*') ?: [], $directory . '/src', ...glob($directory . '/*.php') ?: [], $directory] as $path) {
        is_dir($path) ? rmdir($path) : (is_file($path) && unlink($path));
    }
}
