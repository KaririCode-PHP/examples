<?php

declare(strict_types=1);

/**
 * Example 10: DirectoryScanner — depth control, glob pattern, symlink policy.
 *
 * Demonstrates:
 *   - DirectoryScanner::setMaxDepth() — bound the recursion depth (fails closed)
 *   - DirectoryScanner::setPattern()  — custom file glob matching
 *   - DirectoryScanner::setFollowSymlinks() — symlink containment
 *   - A depth the tree fits in (src/, depth 1) vs one it exceeds (the project root)
 *
 * !! PARAMETER REFERENCE (confirmed from implementations):
 *
 *  DirectoryScanner() — no constructor arguments (no NamespaceResolver since 2.0.0):
 *    $scanner->setMaxDepth(depth: int)         — directory levels below the scan root
 *                                                (default 10; values below 1 become 1);
 *                                                a deeper directory throws
 *                                                ScanLimitExceededException (8710):
 *                                                the limit refuses, it never truncates
 *    $scanner->setPattern(pattern: string)     — fnmatch() glob on the file name,
 *                                                e.g. '*.php', '*Service.php'
 *    $scanner->setFollowSymlinks(follow: bool) — default false (prevents loops); when true,
 *                                                a link resolving outside the scan root
 *                                                throws SymlinkEscapeException (8702)
 *    Every setter returns the scanner, so calls chain.
 */

require_once __DIR__ . '/../vendor/autoload.php';

use KaririCode\ClassDiscovery\Exception\ScanLimitExceededException;
use KaririCode\ClassDiscovery\Core\Scanner\DirectoryScanner;

echo "\n";
echo "╔══════════════════════════════════════════════════════════╗\n";
echo "║  Example 10: DirectoryScanner — Depth, Pattern, Symlinks ║\n";
echo "╚══════════════════════════════════════════════════════════╝\n\n";

$src = [__DIR__ . '/../src'];

// ── Default behavior: maxDepth=10, pattern=*.php, no symlinks ───
echo "── Default scan (maxDepth=10, *.php) ──────────────────────\n";
$scanner = new DirectoryScanner();
$result  = $scanner->scan($src);
echo "  📦 Discovered: " . count($result) . " class(es)\n";
foreach ($result as $fqcn => $meta) {
    echo "    ✔ {$fqcn}\n";
}

// ── setMaxDepth(1): src/<Folder>/*.php sits one level below src/ ─
echo "\n── setMaxDepth(1): one level below the scan root ──────────\n";
$shallowScanner = new DirectoryScanner();
$shallowScanner->setMaxDepth(1);
$shallowResult = $shallowScanner->scan($src);
echo "  📦 Discovered (depth=1): " . count($shallowResult) . " class(es) (src/<Folder>/ is depth 1)\n";
foreach ($shallowResult as $fqcn => $meta) {
    echo "    ✔ {$fqcn}\n";
}

// The project root goes two levels down (src/Controller/): depth 1 refuses it
try {
    $shallowScanner->scan([__DIR__ . '/..']);
    throw new RuntimeException('The scan accepted a tree deeper than its configured limit.');
} catch (ScanLimitExceededException $e) {
    // Use the typed data rather than parsing a human-readable message.
    if ($e->getCode() !== ScanLimitExceededException::DEPTH || $e->limit !== 1 || $e->reached <= $e->limit) {
        throw new RuntimeException('Expected structured evidence of the configured depth limit.', previous: $e);
    }
    echo "  🛑 Project root refused [{$e->getCode()}]: reached depth {$e->reached}, limit {$e->limit}\n";
}

// ── setPattern: only files matching *Service.php ────────────────
// '*' also matches nothing, so Attribute/Service.php is included
echo "\n── setPattern('*Service.php') ─────────────────────────────\n";
$patternScanner = new DirectoryScanner();
$patternScanner->setPattern('*Service.php');
$patternResult = $patternScanner->scan($src);
echo "  📦 Matching *Service.php: " . count($patternResult) . " class(es)\n";
foreach ($patternResult as $fqcn => $meta) {
    echo "    ✔ {$fqcn}\n";
}

// ── Fluent chaining: setMaxDepth(2)->setPattern('*.php') ─────────
echo "\n── setPattern('*.php') + maxDepth(2) ──────────────────────\n";
$mixedScanner = new DirectoryScanner();
$mixedScanner->setMaxDepth(2)->setPattern('*.php');
$mixedResult = $mixedScanner->scan($src);
echo "  📦 Discovered (depth=2, *.php): " . count($mixedResult) . " class(es)\n";

// ── setFollowSymlinks: disabled (default, safe) ──────────────────
echo "\n── setFollowSymlinks(false) — default, symlinks skipped ───\n";
$symScanner = new DirectoryScanner();
$symScanner->setFollowSymlinks(false);
$symResult = $symScanner->scan($src);
echo "  🔒 Symlinks ignored. Discovered: " . count($symResult) . " class(es)\n";

echo "\n  ✅ DirectoryScanner (maxDepth, setPattern, setFollowSymlinks): OK\n\n";
