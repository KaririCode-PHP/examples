<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}
require __DIR__ . '/Project.php';

$command = $argv[1] ?? 'doctor';
$declared = $command === 'doctor' && ($argv[2] ?? '') === '--declared';
if ($command === 'help' || $command === '--help') {
    echo "Commands: doctor [--declared], inspect:router, inspect:container, build, build:verify ID, openapi, contract:check, run, trace, add, rollback.\n";
    exit;
}
$prerequisite = starterPreflight();
if ($declared || $prerequisite !== null) {
    echo json_encode([
        'ok' => $prerequisite === null,
        'mode' => 'declared',
        'boot' => 'not-run',
        'reason' => $prerequisite,
    ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES), PHP_EOL;
    exit($prerequisite === null ? 0 : 1);
}
$trace = static function (array $event): void {
    fwrite(STDERR, json_encode($event, JSON_THROW_ON_ERROR) . PHP_EOL);
};
try {
    require __DIR__ . '/Boot.php';
    if (in_array($command, ['add', 'rollback'], true)) {
        require __DIR__ . "/local.php";
        if ($argc < 3 || $argc > 4 || ($argc === 4 && $argv[3] !== '--apply')) {
            throw new StarterIssue('Use add NAME[@VERSION] or rollback NAME with optional --apply.');
        }
        echo json_encode(Recipes::change($command, $argv[2], $argc === 4), JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT), PHP_EOL;
        exit;
    }
    if ($command === 'build:verify') {
        if ($argc !== 3) {
            throw new StarterIssue('Use build:verify ID with a build digest from this project.');
        }
        $candidate = new Starter(null, build: $argv[2]);
        echo json_encode(['ok' => true, 'id' => $argv[2], 'boot' => 'verified',
            'providers' => $candidate->bootReport->providers, 'activated' => false], JSON_THROW_ON_ERROR), PHP_EOL;
        exit;
    }
    $build = getenv('APP_BUILD');
    $app = Starter::boot($command === 'trace' ? $trace : null);
    switch ($command) {
        case 'doctor':
            $result = ['ok' => true, 'mode' => 'effective', 'locale' => $app->locale,
                'routes' => array_map(static fn(array $route): string => $route['method'] . ' ' . $route['path'], starterProjectRoutes($app)),
                'operations' => $app->map, 'bindings' => $app->bindings, 'compiled' => $build !== false,
                'boot' => ['environment' => $app->bootReport->environment->value, 'providers' => $app->bootReport->providers]];
            break;
        case 'inspect:router':
            $result = ['ok' => true, 'mode' => 'effective', 'rows' => starterProjectRoutes($app)];
            break;
        case 'inspect:container':
            $result = ['ok' => true, 'mode' => 'effective', 'bindings' => $app->bindings];
            break;
        case 'build':
            if ($build !== false) {
                throw new StarterIssue('APP_BUILD: unset before compiling.');
            }
            echo $app->build(), PHP_EOL;
            exit;
        case 'openapi':
            require __DIR__ . '/Contract.php';
            $result = contract($app->map['http'], $app->access !== null);
            break;
        case 'contract:check':
            require __DIR__ . '/Contract.php';
            $comparison = checkContract(contract($app->map['http'], $app->access !== null));
            echo json_encode($comparison, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES), PHP_EOL;
            exit($comparison['ok'] ? 0 : 1);
        case 'run':
        case 'trace':
            $response = $app->console($argv[2] ?? '', $argv[3] ?? '');
            echo $response->getBody(), PHP_EOL;
            exit($response->getStatusCode() === 200 ? 0 : 1);
        default:
            throw new StarterIssue('Unknown command. Run composer kariri -- help.');
    }
    echo json_encode($result, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), PHP_EOL;
} catch (Throwable $error) {
    $providerFailure = $error instanceof \KaririCode\Framework\Exception\ProviderException;
    $cause = $providerFailure ? $error->getPrevious() : $error;
    $reason = $cause !== null && in_array($cause::class, [StarterIssue::class, BootInventoryIssue::class], true) ? $cause->getMessage() : 'config.php: boot failed. Verify providers and registrations.';
    $failure = ['ok' => false, 'reason' => $reason];
    if ($providerFailure) {
        $failure['phase'] = $error->getCode() === 9312 ? 'register' : 'boot';
        $failure['code'] = $error->getCode();
    }
    echo json_encode($failure, JSON_THROW_ON_ERROR), PHP_EOL;
    exit(1);
}
