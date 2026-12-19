<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli' || $argc !== 2 || !is_dir($argv[1])) {
    exit(1);
}
require __DIR__.'/adapters.php';
require __DIR__.'/compiled.php';

$manifest = [];
foreach (['kariricode', 'laravel', 'symfony'] as $name) {
    $source = "<?php\nreturn ".var_export(compileTable($name), true).";\n";
    $digest = hash('sha256', $source);
    $file = $argv[1].'/'.releaseKey($name).'-'.$digest.'.php';
    $tmp = tempnam($argv[1], 'build-');
    if (file_put_contents($tmp, $source) !== strlen($source) || !chmod($tmp, 0400) || !rename($tmp, $file)) {
        throw new RuntimeException('Cannot publish route table');
    }
    $manifest[$name] = $digest;
}
echo json_encode($manifest, JSON_THROW_ON_ERROR);
