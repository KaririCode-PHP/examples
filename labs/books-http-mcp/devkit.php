<?php

declare(strict_types=1);

// Exact versions, the ones that kariricode/mcp uses: this lab is its first consumer.
return [
    'quality_profile' => 'kariricode',
    'root_configs' => true,
    'tools' => [
        'phpunit' => '11.5.56',
        'phpstan' => '2.3.7',
        'phpstan/phpstan-strict-rules' => '2.1.2',
        'phpstan/phpstan-phpunit' => '2.1.4',
        'psalm' => '6.19.1',
        'php-cs-fixer' => '3.95.27',
        'infection/infection' => '0.35.10',
        'tomasvotruba/cognitive-complexity' => '1.2.0',
    ],
];
