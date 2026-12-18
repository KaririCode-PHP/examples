<?php

declare(strict_types=1);

use KaririCode\Sanitizer\Core\SanitizerEngine;

require __DIR__ . '/vendor/autoload.php';

$result = (new SanitizerEngine())->sanitize(['name' => ' Ana '], ['name' => ['trim']]);
if ($result->get('name') !== 'Ana' || !$result->wasModified()) {
    throw new RuntimeException('Unexpected trim result');
}
echo $result->get('name'), PHP_EOL;
