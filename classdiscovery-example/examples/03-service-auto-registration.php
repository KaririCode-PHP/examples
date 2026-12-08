<?php

declare(strict_types=1);

/**
 * Example 03: Service auto-registration simulation.
 *
 * Demonstrates: scanning for #[Service] and building a DI container map.
 *
 * !! PARAMETER REFERENCE (confirmed from implementations):
 *
 *  AttributeFilter(string ...$attributeClasses):
 *    - Matches classes annotated with the given PHP Attribute (FQCN, e.g. Service::class)
 *    - $meta->getAttribute(Service::class): ?AttributeMetadata
 *      (name = FQCN, target, isRepeated, arguments[], instance)
 *    - AttributeMetadata.arguments[] : EMPTY with FileScanner — token mode never
 *      evaluates attribute arguments. ReflectionScanner fills arguments[] and
 *      builds the attribute object in ->instance (example 06)
 *
 *  Registration pattern:
 *    foreach ($result as $fqcn => $meta) {
 *        $args = $meta->getAttribute(Service::class)?->arguments ?? []; // [] in token mode
 *        $container->bind($args['id'] ?? $fqcn, $fqcn);
 *    }
 */

require_once __DIR__ . '/../vendor/autoload.php';

use KaririCode\ClassDiscovery\Example\Attribute\Service;
use KaririCode\ClassDiscovery\Filter\AttributeFilter;
use KaririCode\ClassDiscovery\Scanner\FileScanner;

echo "\n";
echo "╔══════════════════════════════════════════════════════════╗\n";
echo "║  Example 03: Service Auto-Registration (DI Container)    ║\n";
echo "╚══════════════════════════════════════════════════════════╝\n\n";

$scanner = new FileScanner();
$scanner->addFilter(new AttributeFilter(Service::class));

$result = $scanner->scan([__DIR__ . '/../src/Service']);

/** @var array<string, array{class: string, singleton: bool}> $container */
$container = [];

echo "⚙  Auto-registered services:\n\n";

foreach ($result as $fqcn => $metadata) {
    // Token mode records #[Service] by FQCN but never evaluates its arguments,
    // so 'id' is absent and the service id falls back to the FQCN
    $attrMeta = $metadata->getAttribute(Service::class);
    $serviceId = $attrMeta?->arguments['id'] ?? $fqcn;

    // Build the container registration map
    $container[$serviceId] = [
        'class'     => $fqcn,
        'singleton' => true, // default
    ];

    echo "  🔧 {$fqcn}\n";
    echo "     → registered as: {$serviceId}\n";
    echo "     → singleton: yes (default)\n";
}

echo "\n  Container map (JSON):\n";
echo json_encode($container, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
echo "\n  ✅ Service auto-registration: OK\n\n";
