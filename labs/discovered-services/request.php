<?php

declare(strict_types=1);

/** One request in a process of its own: prints the graph it got, and what had to be loaded for it. */
require __DIR__ . '/vendor/autoload.php';

use KaririCode\ClassDiscovery\Core\Scanner\AttributeScanner;
use KaririCode\DependencyInjection\Core\Resolution\AutoWiringResolver;
use Lab\Checkout;

$container = (require __DIR__ . '/boot.php')($argv[1]);
$container->beginScope('request');
$first = $container->get(Checkout::class);
$second = $container->get(Checkout::class);

echo json_encode([
    'graph' => [
        'rates' => [$first->rates::class, $first->rates->inner::class, $first->rates->of('EUR')],
        'ledger' => $first->ledger->path,
        'new checkout each time' => $first !== $second,
        'one basket per request' => $first->basket === $second->basket,
        'one rates for all' => $first->rates === $second->rates,
    ],
    'scanned' => class_exists(AttributeScanner::class, false),
    'files loaded' => count(get_included_files()),
], JSON_THROW_ON_ERROR), "\n";
