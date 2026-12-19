<?php

declare(strict_types=1);

/**
 * Example 11: DependencyAnalyzer + CircularDetector.
 *
 * Demonstrates:
 *   - DependencyAnalyzer::buildGraph() — builds a DependencyGraph from scan results
 *   - DependencyAnalyzer::detectCircularDependencies() — depth-first cycle search
 *   - CircularDetector::check() — high-level wrapper with optional exception throwing
 *
 * Requires ReflectionScanner (constructor parameter types need reflection).
 *
 * !! PARAMETER REFERENCE (confirmed from implementations):
 *
 *  DependencyAnalyzer::buildGraph(result: DiscoveryResult): DependencyGraph
 *    - Builds directed graph: FQCN → what it extends, implements, uses as
 *      traits and receives in its constructor (parameter types: ReflectionScanner)
 *    - Union, intersection and nullable types contribute every class they
 *      name; built-in types are skipped
 *    - DependencyGraph: ->edges (array<FQCN, list<string>>),
 *      ->dependenciesOf(class: string): list<string>, ->contains(class: string): bool
 *
 *  DependencyAnalyzer::detectCircularDependencies(graph: DependencyGraph): list<DependencyCycle>
 *    - Depth-first search; each DependencyCycle has ->path (the first class
 *      repeated at the end: [A, B, A]) and ->chain() ("A → B → A")
 *
 *  CircularDetector(analyzer: DependencyAnalyzer, throwOnDetection: bool = false):
 *    ->check(result: DiscoveryResult): list<DependencyCycle>
 *    - throwOnDetection = true  → throws CircularDependencyException (8730) when a cycle exists
 *    - throwOnDetection = false → returns the cycles found
 */

require_once __DIR__ . '/../vendor/autoload.php';

use KaririCode\ClassDiscovery\Core\Analyzer\CircularDetector;
use KaririCode\ClassDiscovery\Core\Analyzer\DependencyAnalyzer;
use KaririCode\ClassDiscovery\Exception\CircularDependencyException;
use KaririCode\ClassDiscovery\Core\Scanner\ReflectionScanner;

echo "\n";
echo "╔══════════════════════════════════════════════════════════╗\n";
echo "║  Example 11: DependencyAnalyzer + CircularDetector       ║\n";
echo "╚══════════════════════════════════════════════════════════╝\n\n";

// ReflectionScanner: populates constructor parameter types, interfaces, traits
$scanner = new ReflectionScanner();
$result  = $scanner->scan([__DIR__ . '/../src']);

echo "📦 Scan result: " . count($result) . " class(es)\n\n";

// Short class name for display: '...\Contract\Loggable' → 'Loggable'; 'Countable' stays as is
$shortName = static fn (string $class): string => basename(str_replace('\\', '/', $class));

// ── DependencyAnalyzer: build dependency graph ───────────────────
$analyzer = new DependencyAnalyzer();
$graph    = $analyzer->buildGraph($result);

echo "── Dependency Graph ───────────────────────────────────────\n";
foreach ($graph->edges as $class => $deps) {
    $shortClass = $shortName($class);
    if ($deps === []) {
        echo "  {$shortClass}  → (no dependencies)\n";
    } else {
        echo "  {$shortClass}  → " . implode(', ', array_map($shortName, $deps)) . "\n";
    }
}

// ── DependencyAnalyzer: detect circular dependencies ────────────
echo "\n── Circular Dependency Detection ──────────────────────────\n";
$cycles = $analyzer->detectCircularDependencies($graph);
if ($cycles === []) {
    echo "  ✅ No circular dependencies detected.\n";
} else {
    echo "  ⚠  Circular dependency cycle(s) found:\n";
    foreach ($cycles as $cycle) {
        echo "    → " . implode(' → ', array_map($shortName, $cycle->path)) . "\n";
    }
}

// ── CircularDetector: high-level wrapper (no throw) ─────────────
echo "\n── CircularDetector (throwOnDetection=false) ──────────────\n";
$detector = new CircularDetector($analyzer, throwOnDetection: false);
$detectedCycles = $detector->check($result);
echo "  Cycles detected: " . count($detectedCycles) . "\n";

// ── CircularDetector: high-level wrapper (throw on detection) ───
echo "\n── CircularDetector (throwOnDetection=true) ───────────────\n";
try {
    $strictDetector = new CircularDetector($analyzer, throwOnDetection: true);
    $strictDetector->check($result);
    echo "  ✅ No cycles — exception NOT thrown.\n";
} catch (CircularDependencyException $e) {
    echo "  ⚠  Exception thrown [{$e->getCode()}]: " . $e->getMessage() . "\n";
}

echo "\n  ✅ DependencyAnalyzer + CircularDetector: OK\n\n";
