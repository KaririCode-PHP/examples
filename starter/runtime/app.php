<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}
require __DIR__ . '/Boot.php';

$command = $argv[1] ?? 'doctor';
$trace = static function (array $event): void {
    fwrite(STDERR, json_encode($event, JSON_THROW_ON_ERROR) . PHP_EOL);
};
try {
    if (in_array($command, ['add', 'rollback'], true)) {
        require __DIR__ . "/local.php";
        if ($argc < 3 || $argc > 4 || ($argc === 4 && $argv[3] !== '--apply')) {
            throw new StarterIssue('Use add NAME[@VERSION] or rollback NAME with optional --apply.');
        }
        echo json_encode(Recipes::change($command, $argv[2], $argc === 4), JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT), PHP_EOL;
        exit;
    }
    $build = getenv('APP_BUILD');
    $app = new Starter(require __DIR__ . '/config.php', $command === 'trace' ? $trace : null, $build === false ? null : $build);
    switch ($command) {
        case 'doctor':
            $result = ['ok' => true, 'locale' => $app->locale, 'routes' => $app->access === null ? ['GET /health', 'GET /orders/1'] : ['GET /health'],
                'operations' => $app->map, 'bindings' => $app->bindings, 'compiled' => $build !== false];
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
        case 'run':
        case 'trace':
            $response = $app->console($argv[2] ?? '', $argv[3] ?? '');
            echo $response->getBody(), PHP_EOL;
            exit($response->getStatusCode() === 200 ? 0 : 1);
        default:
            throw new StarterIssue('app.php: use doctor, build, openapi, run, trace, add or rollback.');
    }
    echo json_encode($result, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), PHP_EOL;
} catch (Throwable $error) {
    $reason = $error::class === StarterIssue::class ? $error->getMessage() : 'config.php: boot failed. Verify providers and registrations.';
    echo json_encode(['ok' => false, 'reason' => $reason], JSON_THROW_ON_ERROR), PHP_EOL;
    exit(1);
}
