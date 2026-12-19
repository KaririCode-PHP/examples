<?php

declare(strict_types=1);

use App\Console\OpenApiExportCommand;
use KaririCode\Contract\Environment\EnvironmentResolver;

// kariricode/openapi, written by kcli add openapi and removed by kcli remove
// openapi: php bin/console openapi:export writes public/openapi.json from the
// routes of config/routes.php. The command is src/Console/OpenApiExportCommand.php.
return static fn (EnvironmentResolver $environment): array => [
    'commands' => [
        OpenApiExportCommand::class,
    ],
];
