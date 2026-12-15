<?php

declare(strict_types=1);

use FieldGuide\Arfa\Compiler;

require __DIR__ . '/vendor/autoload.php';

$path = __DIR__ . '/generated/Flows.php';
$source = (new Compiler())->emit(require __DIR__ . '/flows.php');
if (is_file($path) && file_get_contents($path) === $source) {
    exit(0);
}
if (in_array('--check', $argv, true)) {
    throw new RuntimeException('Stale flows. Run composer build.');
}
if (!is_dir(dirname($path))) {
    mkdir(dirname($path));
}
$temp = tempnam(dirname($path), 'flows-');
if (file_put_contents($temp, $source) !== strlen($source) || !rename($temp, $path)) {
    throw new RuntimeException('Cannot publish flows');
}
