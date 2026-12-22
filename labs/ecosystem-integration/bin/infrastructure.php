<?php

declare(strict_types=1);

// Runs the checks whose server is named in the environment. Exit code 0 needs at
// least one that ran, and every one that ran to pass.
//
//     docker compose --profile postgres up --detach --wait
//     docker compose run --rm php84 php bin/infrastructure.php postgres
//
// Arguments select servers (postgres, mysql, mariadb, redis, sentinel, mongo, smtp, web,
// websocket, telemetry); without any, every server the environment names.

require_once __DIR__ . '/autoload.php';

putenv('RATE_LIMIT_SECRET=' . bin2hex(random_bytes(16)));
$selected = array_map(strtolower(...), array_slice($argv, 1));
$ran = 0;
$failed = 0;

/** @var array<string, array{string, Closure(string): string}> $checks */
$checks = array_merge(...array_map(static fn(string $file): array => require $file, glob(dirname(__DIR__) . '/checks/infrastructure/*.php') ?: []));

foreach ($checks as $name => [$variable, $check]) {
    $server = getenv($variable);
    $service = strtolower(explode('_', $variable)[1]);

    if ($selected !== [] && !in_array($service, $selected, true)) {
        continue;
    }

    if ($server === false || $server === '') {
        printf("%-8s %s (%s is not set)\n", 'skipped', $name, $variable);
        continue;
    }
    ++$ran;

    try {
        printf("%-8s %s (%s)\n", 'passed', $name, $check($server));
    } catch (Throwable $failure) {
        ++$failed;
        printf("%-8s %s (%s: %s)\n", 'failed', $name, $failure::class, $failure->getMessage());
    }
}

printf("%d ran, %d failed\n", $ran, $failed);
exit($ran > 0 && $failed === 0 ? 0 : 1);
