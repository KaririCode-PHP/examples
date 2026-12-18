<?php

declare(strict_types=1);

function checkJourney(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

/** @param list<string> $args
 * @return array{int, string}
 */
function journeyCommand(array $args, string $directory): array
{
    $process = proc_open($args, [0 => STDIN, 1 => ['pipe', 'w'], 2 => STDERR], $pipes, $directory);
    if (!is_resource($process)) {
        throw new RuntimeException('Could not launch a journey command.');
    }
    $stdout = stream_get_contents($pipes[1]);
    fclose($pipes[1]);

    return [proc_close($process), $stdout === false ? '' : $stdout];
}

/** @return array<string, mixed> */
function journeyJson(string $stdout): array
{
    $result = json_decode($stdout, true, flags: JSON_THROW_ON_ERROR);
    if (!is_array($result)) {
        throw new RuntimeException('Expected one JSON document from the CLI.');
    }

    return $result;
}

if (PHP_SAPI !== 'cli' || $argc !== 2 || !is_dir($argv[1])) {
    fwrite(STDERR, "Usage: php starter/journey-test.php NEW_EMPTY_PARENT\n");
    exit(1);
}

$parent = realpath($argv[1]);
$target = $parent . '/quote';
$minimal = $parent . '/minimal';
$root = dirname(__DIR__);
putenv('APP_ENV=local');
putenv('APP_BUILD');
putenv('KCLI_ROOT');

[$invalidProfile] = journeyCommand([PHP_BINARY, __DIR__ . '/create.php', $parent . '/invalid', '--profile=unknown'], $root);
checkJourney($invalidProfile !== 0 && !file_exists($parent . '/invalid'), 'Unknown profiles must not write files.');
[$created] = journeyCommand([PHP_BINARY, __DIR__ . '/create.php', $minimal], $root);
checkJourney($created === 0 && !is_dir($minimal . '/operation-CotarPedido'), 'Minimal must not install the quote profile.');
[$created] = journeyCommand([PHP_BINARY, __DIR__ . '/create.php', $target, '--profile=quote'], $root);
checkJourney($created === 0, 'The quote profile could not be generated.');
[$collision] = journeyCommand([PHP_BINARY, __DIR__ . '/create.php', $target], $root);
checkJourney($collision !== 0 && is_file($target . '/operation-CotarPedido/action.php'), 'Existing projects must stay intact.');

[$code, $stdout] = journeyCommand([PHP_BINARY, 'app.php', 'doctor', '--declared'], $target);
$declared = journeyJson($stdout);
checkJourney($code === 1 && $declared['mode'] === 'declared' && $declared['boot'] === 'not-run'
    && str_contains((string) $declared['reason'], 'composer install'), 'A missing autoloader must be diagnosed without booting.');
[$install] = journeyCommand(['composer', 'install', '--no-interaction', '--prefer-dist', '--no-plugins', '--no-scripts', '--no-progress'], $target);
checkJourney($install === 0, 'Installing the pinned project failed.');

[$code, $stdout] = journeyCommand(['composer', 'kariri', '--', 'doctor', '--declared'], $target);
checkJourney($code === 0 && journeyJson($stdout)['boot'] === 'not-run', 'Declared mode must not boot an installed project.');
[$code, $stdout] = journeyCommand(['composer', 'kariri', '--', 'doctor'], $target);
$effective = journeyJson($stdout);
checkJourney($code === 0 && $effective['mode'] === 'effective', 'Effective mode must actually boot.');
checkJourney($effective['boot']['providers'] === ['OrdersProvider', 'OrdersRequirements'], 'Actual Framework report must list the Orders providers.');
[$code, $stdout] = journeyCommand(['composer', 'kariri', '--', 'inspect:router'], $target);
checkJourney($code === 0 && in_array('/v1/CotarPedido', array_column(journeyJson($stdout)['rows'], 'path'), true), 'The project entry point must see its quote route.');
[$code, $stdout] = journeyCommand(['composer', 'kariri', '--', 'inspect:container'], $target);
checkJourney($code === 0 && isset(journeyJson($stdout)['bindings']['Orders']), 'The project entry point must see Orders bindings.');

[$code, $stdout] = journeyCommand(['composer', 'kariri', '--', 'run', 'CotarPedido', '{"quantity":2}'], $target);
checkJourney($code === 0 && journeyJson($stdout)['totalCentavos'] === 2500, 'Initial quote differs.');
[$code] = journeyCommand(['composer', 'test'], $target);
checkJourney($code === 0, 'The generated project tests did not pass.');

require $target . '/Boot.php';
require __DIR__ . '/boot-inventory-test.php';
verifyBootInventory($target);
$request = new KaririCode\Http\Core\Message\ServerRequest('POST', 'http://localhost/v1/CotarPedido',
    ['Content-Type' => 'application/json'], KaririCode\Http\Core\Message\Stream::fromString('{"quantity":2}'));
$response = Starter::boot()->kernel->handle($request);
checkJourney($response->getStatusCode() === 200 && journeyJson((string) $response->getBody())['totalCentavos'] === 2500, 'The project HTTP edge differs.');

[$code, $stdout] = journeyCommand(['composer', 'kariri', '--', 'contract:check'], $target);
checkJourney($code === 0 && journeyJson($stdout)['checked'] === 1, 'The effective quote contract must preserve the shipped v1 baseline.');
$baselineFile = $target . '/quotation-v1.json';
$baselineBytes = file_get_contents($baselineFile);
checkJourney(is_string($baselineBytes), 'The quote baseline is missing.');
$baseline = journeyJson($baselineBytes);
$baseline['paths']['/v1/CotarPedido']['post']['requestBody']['content']['application/json']['schema']['properties']['quantity']['minimum'] = 2;
file_put_contents($baselineFile, json_encode($baseline, JSON_THROW_ON_ERROR));
try {
    [$code, $stdout] = journeyCommand(['composer', 'kariri', '--', 'contract:check'], $target);
    checkJourney($code === 1 && journeyJson($stdout)['differences'] === ['paths:/v1/CotarPedido'], 'A changed input range must identify the affected route.');
} finally {
    file_put_contents($baselineFile, $baselineBytes);
}

$builders = [];
for ($i = 0; $i < 2; ++$i) {
    $process = proc_open([PHP_BINARY, 'app.php', 'build'], [0 => STDIN, 1 => ['pipe', 'w'], 2 => STDERR], $pipes, $target);
    checkJourney(is_resource($process), 'Could not start the disposable build process.');
    $builders[] = [$process, $pipes[1]];
}
$ids = [];
foreach ($builders as [$process, $stdout]) {
    $ids[] = trim((string) stream_get_contents($stdout));
    fclose($stdout);
    checkJourney(proc_close($process) === 0, 'An identical concurrent build should succeed.');
}
checkJourney($ids[0] === $ids[1] && preg_match('/^[a-f0-9]{64}$/D', $ids[0]) === 1
    && glob($target . '/build/tmp-*') === [], 'Concurrent builders must converge without leaking a temporary directory.');
[$code, $stdout] = journeyCommand(['composer', 'kariri', '--', 'build:verify', $ids[0]], $target);
$verified = journeyJson($stdout);
checkJourney($code === 0 && $verified['activated'] === false && $verified['boot'] === 'verified', 'Verification must not activate the build.');

$action = $target . '/operation-CotarPedido/action.php';
$original = file_get_contents($action);
checkJourney(is_string($original) && str_contains($original, '1250 * $quantity'), 'The known route fixture changed.');
checkJourney(file_put_contents($action, str_replace('1250 * $quantity', '1500 * $quantity', $original)) !== false, 'Could not edit the disposable quote.');
[$code] = journeyCommand([PHP_BINARY, 'operation-CotarPedido/test.php'], $target);
checkJourney($code === 1, 'A stale assertion must fail after the price edit.');
[$code, $stdout] = journeyCommand(['composer', 'kariri', '--', 'run', 'CotarPedido', '{"quantity":2}'], $target);
checkJourney($code === 0 && journeyJson($stdout)['totalCentavos'] === 3000, 'One code edit must update the console.');
$response = Starter::boot()->kernel->handle($request);
checkJourney($response->getStatusCode() === 200 && journeyJson((string) $response->getBody())['totalCentavos'] === 3000, 'One code edit must update HTTP.');

[$code, $stdout] = journeyCommand(['composer', 'kariri', '--', 'build:verify', $ids[0]], $target);
checkJourney($code === 1 && str_contains(journeyJson($stdout)['reason'], 'stale'), 'The earlier build must not verify after source changes.');

$config = $target . '/config.php';
checkJourney(file_put_contents($config, "<?php return ['environment'=>'local', 'providers'=>[], 'locale'=>'pt_BR', 'adapters'=>['routes', 'bindings']];") !== false, 'Could not write a disposable config.');
[$code, $stdout] = journeyCommand(['composer', 'kariri', '--', 'doctor'], $target);
$failure = journeyJson($stdout);
checkJourney($code === 1 && $failure['phase'] === 'register' && $failure['code'] === 9312
    && str_contains($failure['reason'], 'missing binding'), 'Incomplete Orders wiring must fail before provider boot.');

putenv('APP_ENV=testing');
[$code, $stdout] = journeyCommand(['composer', 'kariri', '--', 'doctor'], $target);
checkJourney($code === 1 && journeyJson($stdout)['boot'] === 'not-run', 'The local demo must fail closed for nonlocal execution.');
echo "Starter clean-room journey passed. No global kcli or KCLI_ROOT used.\n";
