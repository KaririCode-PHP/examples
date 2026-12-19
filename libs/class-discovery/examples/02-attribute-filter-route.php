<?php

declare(strict_types=1);

/**
 * Example 02: AttributeFilter — find only classes with a specific attribute.
 *
 * Demonstrates: AttributeFilter, FileScanner, filtering by #[Route]
 *
 * !! PARAMETER REFERENCE (confirmed from implementations):
 *
 *  AttributeFilter(string ...$attributeClasses):
 *    - attributeClasses : fully-qualified attribute class names (e.g. Route::class);
 *                         several names match with OR logic
 *    - Accepts a class when the class itself, one of its methods or one of its
 *      properties carries the attribute
 *    - ⚠️ With FileScanner: names are resolved to FQCNs through the file's `use`
 *         imports — filter with Route::class, never with the short name 'Route'
 *    - ⚠️ With FileScanner: attributes are never instantiated (arguments[] stay empty)
 *    - With ReflectionScanner: has access to instantiated attribute objects
 *
 *  $scanner->addFilter(filter: ClassFilter): self
 *    - Filters added with addFilter() combine with AND (class must pass ALL filters)
 *    - For OR between different filters, use CompositeFilter (example 08)
 */

require_once __DIR__ . '/../vendor/autoload.php';

use KaririCode\ClassDiscovery\Example\Attribute\Route;
use KaririCode\ClassDiscovery\Core\Filter\AttributeFilter;
use KaririCode\ClassDiscovery\Core\Scanner\FileScanner;

echo "\n";
echo "╔══════════════════════════════════════════════════════════╗\n";
echo "║  Example 02: Attribute Filter — Route Discovery          ║\n";
echo "╚══════════════════════════════════════════════════════════╝\n\n";

$scanner = new FileScanner();
$scanner->addFilter(new AttributeFilter(Route::class));

$result = $scanner->scan([__DIR__ . '/../src/Controller']);

echo "🛣  Controllers with #[Route]: " . count($result) . "\n\n";

foreach ($result as $fqcn => $metadata) {
    echo "  📌 {$fqcn}\n";

    // Class-level route: token mode records the attribute's FQCN, not its arguments
    if ($metadata->hasAttribute(Route::class)) {
        $baseRoute = $metadata->getAttribute(Route::class);
        echo "     Class route: {$baseRoute->name}(path=...)\n";
    }

    // Method-level routes: token mode reads the class body too
    foreach ($metadata->methods as $methodMeta) {
        if ($methodMeta->hasAttribute(Route::class)) {
            echo "     Method [{$methodMeta->name}]: #[Route]\n";
        }
    }
}

echo "\n  ✅ AttributeFilter (Route): OK\n\n";
