<?php

declare(strict_types=1);

use App\Auth\AuthServiceProvider;
use KaririCode\Authenticator\Integration\HttpAuthenticationMiddleware;
use KaririCode\Authorization\Integration\Http\AuthorizationMiddleware;
use KaririCode\Contract\Environment\EnvironmentResolver;

// The writes of /books need an API key in X-API-Key: BOOKS_EDITOR_KEY adds
// and updates, BOOKS_ADMIN_KEY also removes. Without them in .env, every
// write answers 401; the reads stay public.
return static fn (EnvironmentResolver $environment): array => [
    'providers' => [
        new AuthServiceProvider(keys: array_filter([
            'editor' => ['key' => $environment->get('BOOKS_EDITOR_KEY') ?? '', 'roles' => ['editor']],
            'admin' => ['key' => $environment->get('BOOKS_ADMIN_KEY') ?? '', 'roles' => ['editor', 'admin']],
        ], static fn (array $entry): bool => $entry['key'] !== '')),
    ],
    'middleware' => [
        HttpAuthenticationMiddleware::class,
        AuthorizationMiddleware::class,
    ],
];
