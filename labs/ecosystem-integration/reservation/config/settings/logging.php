<?php

declare(strict_types=1);

// The rest comes from the ConfigProvider of kariricode/logging, in config/container.php.
return [
    'logging' => [
        'channels' => ['app' => ['level' => '${LOG_LEVEL:info}']],
    ],
];
