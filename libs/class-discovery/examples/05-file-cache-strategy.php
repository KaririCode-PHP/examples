<?php

declare(strict_types=1);

/**
 * Example 05: FileCacheStrategy — cache scan results to avoid re-scanning.
 *
 * Demonstrates: FileCacheStrategy, performance comparison cold vs warm cache.
 *
 * !! PARAMETER REFERENCE (confirmed from implementations):
 *
 *  FileCacheStrategy(cacheDirectory: string, clock: ClockInterface = new SystemClock()):
 *    - cacheDirectory : directory for the discovery_<hash>.cache files
 *                       (created automatically, mode 0700)
 *    - clock          : PSR-20 clock that decides expiry (default: the wall clock)
 *    ⚠️  The directory must be private: a symlink, a world-writable directory or one
 *        owned by another user is refused with InsecureCacheDirectoryException (8721)
 *    ⚠️  Entries live for their TTL — CacheStrategy::set(key, result, ttl: 3600) by
 *        default, 0 = never expires. Changed source files do NOT invalidate the
 *        cache: call $scanner->clearCache() (or $cache->clear()) on deploy.
 *    - unserialize() is restricted to the result classes (no object injection)
 *
 *  $scanner->setCacheStrategy(cache: CacheStrategy): self
 *    - Later scans of the same paths with the same filters are served from the
 *      cache, also by another scanner instance sharing the CacheStrategy
 */

require_once __DIR__ . '/../vendor/autoload.php';

use KaririCode\ClassDiscovery\Core\Cache\FileCacheStrategy;
use KaririCode\ClassDiscovery\Core\Scanner\FileScanner;

echo "\n";
echo "╔══════════════════════════════════════════════════════════╗\n";
echo "║  Example 05: File-based Cache Strategy                   ║\n";
echo "╚══════════════════════════════════════════════════════════╝\n\n";

$cacheDir = sys_get_temp_dir() . '/kariricode-classdiscovery-example-cache';
$cache    = new FileCacheStrategy($cacheDir);

// ── Cold scan (no cache) ────────────────────────────────────────
$cache->clear();
$scanner = new FileScanner();
$scanner->setCacheStrategy($cache);

$coldScanStart = hrtime(true);
$result = $scanner->scan([__DIR__ . '/../src']);
$coldMs = (hrtime(true) - $coldScanStart) / 1_000_000;

echo "❄  Cold scan  : " . count($result) . " class(es) in " . round($coldMs, 3) . "ms\n";

// ── Warm scan (from cache) ──────────────────────────────────────
$warmScanner = new FileScanner();
$warmScanner->setCacheStrategy($cache);

$warmScanStart = hrtime(true);
$warmResult = $warmScanner->scan([__DIR__ . '/../src']);
$warmMs = (hrtime(true) - $warmScanStart) / 1_000_000;

echo "🔥  Warm scan  : " . count($warmResult) . " class(es) in " . round($warmMs, 3) . "ms\n";

$speedup = $coldMs > 0 ? round($coldMs / max($warmMs, 0.001), 1) : '∞';
echo "⚡  Speedup    : {$speedup}×\n";

// ── Cleanup ─────────────────────────────────────────────────────
$cache->clear();
echo "\n  ✅ FileCacheStrategy: OK\n\n";
