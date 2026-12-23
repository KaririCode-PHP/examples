<?php

declare(strict_types=1);

return [
    'root_configs' => true,
    'psalm_level' => 1,
    'source_dirs' => ['src', 'tests'],
    'tools' => [
        'phpunit' => '11.5.56',
        'phpstan' => '2.3.7',
        'psalm' => '6.19.1',
        'php-cs-fixer' => '3.95.27',
        'infection/infection' => '0.35.5',
    ],
];
