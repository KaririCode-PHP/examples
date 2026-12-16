<?php

declare(strict_types=1);

$action = require __DIR__ . '/action.php';
if ($action(2) !== 2500) {
    fwrite(STDERR, 'Expected 2500 cents for two items.');
    exit(1);
}
