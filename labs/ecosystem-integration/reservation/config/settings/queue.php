<?php

declare(strict_types=1);

// The key signs the jobs, with 32 bytes or more, and has no default: without it,
// who can write to Redis could ask for a reservation in the name of any client.
return [
    'queue' => [
        'name' => '${QUEUE_NAME:default}',
        'key' => '${QUEUE_KEY}',
        'lease' => 'int:${QUEUE_LEASE:60}',
        'redis' => ['host' => '${REDIS_HOST:127.0.0.1}', 'port' => 'int:${REDIS_PORT:6379}'],
    ],
];
