<?php

declare(strict_types=1);

use KaririCode\Template\Core\TemplateEngine;
use KaririCode\Template\Core\Loader\FileLoader;

require __DIR__ . '/vendor/autoload.php';
require __DIR__ . '/../../transports/QuoteRules.php';

$label = $argv[1] ?? 'Quote';
if (strlen($label) > 256) {
    exit(2);
}
$engine = new TemplateEngine(new FileLoader([__DIR__ . '/templates']));
$price = QuoteRules::decode(['sku'=>'LIVRO-1', 'quantity'=>2])?->price();
foreach ($engine->stream('price', ['label'=>$label] + $price, 1024) as $chunk) {
    echo $chunk;
}
fwrite(STDERR, json_encode(['peak'=>memory_get_peak_usage(true)]));
