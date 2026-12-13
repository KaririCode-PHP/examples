<?php

declare(strict_types=1);

if (PHP_VERSION_ID < 80400 || !extension_loaded('tokenizer')) {
    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, "Use PHP 8.4+ with tokenizer enabled. Check the CLI configuration with php --ini and php -m.\n");
    } else {
        http_response_code(503);
    }
    exit(1);
}

$environment = getenv('APP_ENV');
if ($environment !== false && $environment !== 'local') {
    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, "Local demo only. Unset APP_ENV or set APP_ENV=local for this process.\n");
    } else {
        http_response_code(403);
    }
    exit(1);
}
