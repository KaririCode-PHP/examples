<?php

declare(strict_types=1);

use App\Auth\AuthServiceProvider;
use KaririCode\Authenticator\Integration\HttpAuthenticationMiddleware;
use KaririCode\Configurator\Configuration;
use KaririCode\Contract\Environment\EnvironmentResolver;

return static fn (EnvironmentResolver $environment, Configuration $settings): array => [
    'providers' => [
        new AuthServiceProvider([
            'editor' => ['key' => $settings->getString('books.editor_key'), 'roles' => ['editor']],
            'admin' => ['key' => $settings->getString('books.admin_key'), 'roles' => ['editor', 'admin']],
        ]),
    ],
    'middleware' => [HttpAuthenticationMiddleware::class],
];
