<?php

declare(strict_types=1);

/**
 * Example 01: Basic FileScanner — scan a directory and list all discovered classes.
 *
 * Demonstrates: FileScanner, DiscoveryResult, ComposerNamespaceResolver
 *
 * !! PARAMETER REFERENCE (confirmed from implementations):
 *
 *  FileScanner(maxFileSize: int = 10485760, maxFiles: int = 10000):
 *    - maxFileSize : files larger than this many bytes are skipped (default 10 MB)
 *    - maxFiles    : a scan over more files throws ScanLimitExceededException (8711)
 *    - Token-based parser — does NOT load classes (fast, no side-effects)
 *    - Takes no NamespaceResolver (2.0.0): each FQCN comes from the file's own
 *      `namespace` and `use` imports, resolved the way PHP resolves them
 *    - methods[] and properties[] ARE populated (names, visibility, modifiers,
 *      attributes), but carry no declared types, and attributes carry no
 *      arguments (use ReflectionScanner, example 06)
 *
 *  $scanner->scan(paths: string[]): DiscoveryResult
 *    - Returns iterable DiscoveryResult; keys = FQCN, values = ClassMetadata
 *    - ClassMetadata: name, filePath, namespace, shortName, attributes[] (keyed
 *      by FQCN), isAbstract, isFinal, isReadonly, isInterface, isEnum, isTrait,
 *      parent, interfaces[], traits[], methods[], properties[]
 *    - A path that does not exist throws PathNotFoundException (8701)
 *
 *  $result->getScanDuration(): float (seconds)
 *
 *  ComposerNamespaceResolver(composerJsonPath: ?string, includeDevAutoload: bool):
 *    - Standalone PSR-4 utility; scanners no longer take it
 *    - composerJsonPath    : path to composer.json (null = search upwards from the CWD)
 *    - includeDevAutoload  : include autoload-dev namespaces (default false)
 *    - resolve(filePath): ?string — the FQCN that composer.json maps the file to
 */

require_once __DIR__ . '/../vendor/autoload.php';

use KaririCode\ClassDiscovery\Core\Scanner\ComposerNamespaceResolver;
use KaririCode\ClassDiscovery\Core\Scanner\FileScanner;

echo "\n";
echo "╔══════════════════════════════════════════════════════════╗\n";
echo "║  Example 01: Basic FileScanner                           ║\n";
echo "╚══════════════════════════════════════════════════════════╝\n\n";

$scanner = new FileScanner();

$result = $scanner->scan([__DIR__ . '/../src']);

echo "📦 Discovered " . count($result) . " class(es) in src/\n\n";

foreach ($result as $fqcn => $metadata) {
    echo "  ✔ {$fqcn}\n";
    echo "    Attributes: " . implode(', ', array_keys($metadata->attributes)) . "\n";
    echo "    File:       " . basename($metadata->filePath) . "\n";
    echo "    Structure:  "
        . ($metadata->isFinal ? 'final ' : '')
        . ($metadata->isAbstract ? 'abstract ' : '')
        . ($metadata->isReadonly ? 'readonly ' : '')
        . ($metadata->isInterface ? 'interface' : ($metadata->isEnum ? 'enum' : ($metadata->isTrait ? 'trait' : 'class')))
        . ($metadata->parent !== null ? " extends {$metadata->parent}" : '')
        . "\n";
    echo "    Members:    " . implode(', ', [
        ...array_map(static fn (string $method): string => "{$method}()", array_keys($metadata->methods)),
        ...array_map(static fn (string $property): string => "\${$property}", array_keys($metadata->properties)),
    ]) . "\n";
    // NOTE: FileScanner reads member names, modifiers and attributes from the tokens,
    // but no declared types and no attribute arguments (token-based parsing).
    // Use ReflectionScanner (example 06) for types and attribute values.
}

echo "\n  ⏱  Scan duration: " . round($result->getScanDuration() * 1000, 2) . "ms\n";

// ── PSR-4 cross-check ───────────────────────────────────────────
// FileScanner read each FQCN from the file itself; ComposerNamespaceResolver
// tells which FQCN composer.json maps that file to. A mismatch is a misplaced class.
$resolver = new ComposerNamespaceResolver(
    composerJsonPath: __DIR__ . '/../composer.json',
    includeDevAutoload: false,
);

$mapped = 0;
foreach ($result as $fqcn => $metadata) {
    if ($resolver->resolve($metadata->filePath) === $fqcn) {
        ++$mapped;
    } else {
        echo "  ⚠  {$fqcn} is not where composer.json maps it\n";
    }
}

echo "  🧭 PSR-4 cross-check: {$mapped}/" . count($result) . " class(es) where composer.json maps them\n";
echo "\n  ✅ FileScanner: OK\n\n";
