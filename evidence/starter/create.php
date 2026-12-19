<?php

declare(strict_types=1);

$profile = match ($argv[2] ?? '--profile=minimal') {
    '--profile=minimal' => 'minimal',
    '--profile=quote' => 'quote',
    default => null,
};
if (PHP_SAPI !== 'cli' || !in_array($argc, [2, 3], true) || $argv[1] === '' || $profile === null) {
    fwrite(STDERR, "Usage: php starter/create.php NEW_DIRECTORY [--profile=minimal|--profile=quote]\n");
    exit(1);
}
require __DIR__ . '/local.php';

$target = $argv[1];
if (str_contains($target, '://') || !@mkdir($target, 0755)) {
    fwrite(STDERR, "Choose a new directory under an existing writable parent. Existing projects are never replaced.\n");
    exit(1);
}

$source = dirname(__DIR__) . '/framework-orders';
$manifest = json_decode(file_get_contents($source . '/composer.json'), true, flags: JSON_THROW_ON_ERROR);
$manifest['scripts'] = [
    'test' => ['@php tests.php', '@php test-operations.php'],
    'kariri' => '@php app.php',
    'serve' => ['Composer\\Config::disableProcessTimeout', '@php local.php', '@php app.php doctor', '@php -S 127.0.0.1:8000 router.php'],
];
$json = json_encode($manifest, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL;
if (file_put_contents($target . '/composer.json', $json) !== strlen($json)) {
    throw new RuntimeException('Failed to write composer.json');
}

foreach ([
    $source => ['composer.lock', 'bootstrap.php', 'tests.php'],
    __DIR__ . '/runtime' => array_map('basename', glob(__DIR__ . '/runtime/*.php')),
    __DIR__ => ['local.php', 'router.php', 'README.md'],
    dirname(__DIR__) => ['LICENSE', '.gitignore'],
] as $directory => $files) {
    foreach ($files as $file) {
        if (!copy($directory . '/' . $file, $target . '/' . $file)) {
            throw new RuntimeException("Failed to copy $file");
        }
    }
}
if ($profile === 'quote') {
    if (!copy(__DIR__ . '/quotation-v1.json', $target . '/quotation-v1.json')) {
        throw new RuntimeException('Cannot copy the quote contract baseline.');
    }
    $operation = $target . '/operation-CotarPedido';
    if (!mkdir($operation, 0755)) {
        throw new RuntimeException('Cannot initialize the quote operation.');
    }
    foreach (['action.php', 'http.php', 'console.php', 'test.php'] as $file) {
        if (!copy(__DIR__ . '/profiles/quote/' . $file, $operation . '/' . $file)) {
            throw new RuntimeException('Cannot copy quote profile file ' . $file);
        }
    }
}
if (file_put_contents($target . '/recipes.lock', "{}\n") !== 3) {
    throw new RuntimeException('Cannot initialize recipes.lock');
}
file_put_contents($target . "/.gitignore", "\n/build/\n", FILE_APPEND);
echo "In your new directory run composer install, then composer serve. Open http://127.0.0.1:8000/health\n";
