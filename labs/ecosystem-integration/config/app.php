<?php

declare(strict_types=1);

// The sections the application owns: the packages below take typed settings in
// their constructors and declare no ConfigProvider, so the application names the
// keys, gives the defaults and states the types (LabConfiguration::SCHEMA).
// A secret has no default: without RATE_LIMIT_SECRET the build fails.
return [
    'cache' => ['directory' => '${LAB_CACHE_DIRECTORY:}'],
    'database' => ['dsn' => '${DATABASE_URL:sqlite::memory:}', 'username' => '${DATABASE_USER:}', 'password' => '${DATABASE_PASSWORD:}'],
    'queue' => ['name' => 'lab', 'max_retries' => 2],
    'rate_limiter' => ['per_minute' => 60, 'burst' => 3, 'secret' => '${RATE_LIMIT_SECRET}'],
    'circuit_breaker' => ['failure_threshold' => 2, 'recovery_seconds' => 30.0],
    'template' => ['paths' => [dirname(__DIR__) . '/templates']],
    'events' => ['listeners' => []],
];
