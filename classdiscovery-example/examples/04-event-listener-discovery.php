<?php

declare(strict_types=1);

/**
 * Example 04: Event listener auto-registration.
 *
 * Demonstrates: scanning for #[EventListener] and building an event dispatcher map.
 *
 * !! PARAMETER REFERENCE (confirmed from implementations):
 *
 *  AttributeFilter(string ...$attributeClasses):
 *    - Matches classes annotated with the given attribute (e.g. EventListener::class)
 *    - With FileScanner: attributes are recorded by FQCN; arguments[] stay empty
 *      (event and priority are never evaluated, no class is loaded)
 *    - With ReflectionScanner: $meta->getAttribute(EventListener::class)->instance
 *      gives the hydrated object ($instance->event, $instance->priority)
 *
 *  Event map pattern:
 *    foreach ($result as $fqcn => $meta) {
 *        // $meta->getAttribute(EventListener::class)?->instance?->event  (reflection mode)
 *        // sort by priority if needed
 *    }
 */

require_once __DIR__ . '/../vendor/autoload.php';

use KaririCode\ClassDiscovery\Example\Attribute\EventListener;
use KaririCode\ClassDiscovery\Core\Filter\AttributeFilter;
use KaririCode\ClassDiscovery\Core\Scanner\FileScanner;

echo "\n";
echo "╔══════════════════════════════════════════════════════════╗\n";
echo "║  Example 04: Event Listener Auto-Registration            ║\n";
echo "╚══════════════════════════════════════════════════════════╝\n\n";

$scanner = new FileScanner();
$scanner->addFilter(new AttributeFilter(EventListener::class));

$result = $scanner->scan([__DIR__ . '/../src/Listener']);

/** @var array<string, list<array{class: string}>> $dispatcher */
$dispatcher = [];

echo "📡  Discovered " . count($result) . " listener(s):\n\n";

foreach ($result as $fqcn => $metadata) {
    // The token scanner records #[EventListener] by FQCN but never evaluates
    // its arguments, so the event name is not known here.
    // In production you'd use ReflectionScanner for that
    $event = 'unknown';

    $dispatcher[$event][] = ['class' => $fqcn];

    echo "  👂 {$fqcn}\n";
    echo "     → listens to event (use ReflectionScanner for args)\n";
}

echo "\n  ✅ EventListener scan: OK\n\n";
