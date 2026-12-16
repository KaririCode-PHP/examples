<?php

declare(strict_types=1);

/** Checks declared prerequisites without including the Composer autoloader or booting PHP providers. */
function starterPreflight(): ?string
{
    if (PHP_VERSION_ID < 80400 || PHP_VERSION_ID >= 90000 || !extension_loaded('tokenizer')) {
        return 'Use PHP 8.4 or later in the 8.x line with tokenizer enabled. Check php --ini and php -m.';
    }

    $environment = getenv('APP_ENV');
    if ($environment !== false && $environment !== 'local') {
        return 'Local demo only. Unset APP_ENV or set APP_ENV=local.';
    }

    return is_file(__DIR__ . '/vendor/autoload.php') ? null : 'Run composer install in the generated project.';
}

/** @return list<array{method: string, path: string, handler: string}> */
function starterProjectRoutes(Starter $app): array
{
    $routes = [['method' => 'GET', 'path' => '/health', 'handler' => Orders::class]];
    if ($app->access === null) {
        $routes[] = ['method' => 'GET', 'path' => '/orders/1', 'handler' => Orders::class];
    }
    foreach ($app->map['http'] as $path => $directory) {
        $routes[] = ['method' => 'POST', 'path' => $path,
            'handler' => $directory === 'recipe-quote' ? 'Boot.php' : $directory . '/action.php'];
    }

    return $routes;
}
