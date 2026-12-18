<?php

declare(strict_types=1);

/**
 * Example 07: AttributeScanner — high-level API for attribute-based discovery.
 *
 * Demonstrates: AttributeScanner::scanForAttribute(), scanForAttributes() and discover().
 * This is the recommended scanner for production use: it never loads or
 * instantiates the scanned classes (SPEC-001 §4 measures ~23 ms cold per
 * 1,000 classes, against ~48 ms for ReflectionScanner).
 *
 * !! PARAMETER REFERENCE (confirmed from implementations):
 *
 *  AttributeScanner(maxFileSize: int = 10485760, maxFiles: int = 10000):
 *    - Token-based, like FileScanner; takes no NamespaceResolver since 2.0.0
 *
 *  AttributeScanner::scanForAttribute(attributeClass: string, paths: string[]): DiscoveryResult
 *    - Single attribute shorthand (wraps FileScanner + AttributeFilter)
 *    - attributeClass: FQCN of the attribute, e.g. Route::class
 *    - The attribute applies to that call only; it never narrows the next call
 *
 *  AttributeScanner::scanForAttributes(attributeClasses: string[], paths: string[]): DiscoveryResult
 *    - Scans for multiple attributes in one pass (OR semantics: any one attribute matches)
 *
 *  AttributeScanner::discover(attributeClass: string, paths: string[]): list<string>
 *    - Only the FQCNs of the matching classes — the class-finder shape other
 *      components consume as a typed closure: $scanner->discover(...)
 *
 *  ⚠️ $meta->attributes is keyed by FQCN (Route::class), not by short name
 */

require_once __DIR__ . '/../vendor/autoload.php';

use KaririCode\ClassDiscovery\Example\Attribute\EventListener;
use KaririCode\ClassDiscovery\Example\Attribute\Route;
use KaririCode\ClassDiscovery\Example\Attribute\Service;
use KaririCode\ClassDiscovery\Core\Scanner\AttributeScanner;

echo "\n";
echo "╔══════════════════════════════════════════════════════════╗\n";
echo "║  Example 07: AttributeScanner — High-Level API           ║\n";
echo "╚══════════════════════════════════════════════════════════╝\n\n";

$scanner = new AttributeScanner();
$src     = [__DIR__ . '/../src'];

// ── scanForAttribute: single attribute target ───────────────────
echo "── scanForAttribute(Route::class) ─────────────────────────\n";
$routes = $scanner->scanForAttribute(Route::class, $src);
echo "  🛣  Controllers with #[Route]: " . count($routes) . "\n";
foreach ($routes as $fqcn => $meta) {
    echo "    ✔ {$fqcn}\n";
}

echo "\n── scanForAttribute(Service::class) ───────────────────────\n";
$services = $scanner->scanForAttribute(Service::class, $src);
echo "  ⚙  Services with #[Service]: " . count($services) . "\n";
foreach ($services as $fqcn => $meta) {
    echo "    ✔ {$fqcn}\n";
}

// ── scanForAttributes: OR logic across multiple attribute classes ─
echo "\n── scanForAttributes([Route, Service, EventListener]) ─────\n";
$all = $scanner->scanForAttributes([Route::class, Service::class, EventListener::class], $src);
echo "  📦 Total annotated classes (OR): " . count($all) . "\n";
$shortNames = [Route::class => 'Route', Service::class => 'Service', EventListener::class => 'EventListener'];
foreach ($all as $fqcn => $meta) {
    $found = array_intersect_key($shortNames, $meta->attributes); // attributes are keyed by FQCN
    echo "    ✔ {$fqcn}  [" . implode(', ', $found) . "]\n";
}

// ── discover: FQCNs only (the typed-closure shape) ──────────────
echo "\n── discover(Route::class) ─────────────────────────────────\n";
$controllers = $scanner->discover(Route::class, $src);
echo "  🔎 FQCNs of #[Route] classes: " . count($controllers) . "\n";
foreach ($controllers as $fqcn) {
    echo "    ✔ {$fqcn}\n";
}

echo "\n  ✅ AttributeScanner (scanForAttribute / scanForAttributes / discover): OK\n\n";
