<?php

declare(strict_types=1);

/**
 * Example 13: Container integration — ClassDiscoveryServiceProvider + ConfiguratorBridge.
 *
 * Demonstrates the integration helpers designed for framework/container use:
 *   - ClassDiscoveryServiceProvider::register()  — lazy bindings in any BindableContainer
 *   - $container->get(Scanner::class)            — the default (token-mode) scanner
 *   - $container->get(AttributeScanner::class)   — the same instance, attribute API
 *   - $container->get(ReflectionScanner::class)  — full reflection metadata
 *   - $container->get(CircularDetector::class)   — non-throwing cycle detector
 *   - ConfiguratorBridge::createScanner()        — build scanner from config array
 *   - ConfiguratorBridge::createCacheStrategy()  — build ChainCacheStrategy from config
 *
 * 2.0.0 removed PSR11Integration (static factories that only wrapped `new`).
 * Its replacement is a service provider (KaririCode\Contract\DI\ServiceProvider)
 * that binds into a KaririCode\Contract\DI\BindableContainer, whose get()/has()
 * repeat PSR-11's signatures. Use the released KaririCode DI container.
 *
 * !! PARAMETER REFERENCE (confirmed from implementations):
 *
 *  ClassDiscoveryServiceProvider(config: array = []):
 *    - config: the ConfiguratorBridge keys below, validated when the scanner is
 *      first built (InvalidConfigurationException 8740 on a wrong type)
 *    ->register(container: BindableContainer): void — only binds, builds nothing
 *    ->boot(): void
 *    Bindings (all singletons, built on the first get()):
 *      Contract\AttributeScanner → ConfiguratorBridge::createScanner($config)
 *      Contract\Scanner          → the same AttributeScanner instance
 *      ReflectionScanner         → new ReflectionScanner() (autoloads: trusted code only)
 *      DependencyAnalyzer        → new DependencyAnalyzer()
 *      CircularDetector          → new CircularDetector(<the bound analyzer>), never throws
 *
 *  ConfiguratorBridge (static factory from config array):
 *    ::createScanner(config: array): Contract\AttributeScanner
 *      config keys: max_file_size (int, 10485760), max_files (int, 10000),
 *                   cache.enabled (bool, true), cache.dir (string,
 *                   <sys temp>/kariricode_discovery_<uid>)
 *      numeric and boolean strings are accepted (environment values);
 *      any other wrong type throws InvalidConfigurationException (8740)
 *    ::createCacheStrategy(cacheConfig: array): CacheStrategy — the 'cache' section
 *      always ChainCacheStrategy(MemoryCacheStrategy, FileCacheStrategy(cache.dir))
 *    (1.x keys composer_json and include_dev are gone with the resolver)
 */

require_once __DIR__ . '/../vendor/autoload.php';

use KaririCode\ClassDiscovery\Core\Analyzer\CircularDetector;
use KaririCode\ClassDiscovery\Core\Analyzer\DependencyAnalyzer;
use KaririCode\ClassDiscovery\Core\Cache\ChainCacheStrategy;
use KaririCode\ClassDiscovery\Contract\AttributeScanner;
use KaririCode\ClassDiscovery\Contract\Scanner;
use KaririCode\ClassDiscovery\Example\Attribute\Route;
use KaririCode\ClassDiscovery\Integration\ConfiguratorBridge;
use KaririCode\ClassDiscovery\Provider\ClassDiscoveryServiceProvider;
use KaririCode\ClassDiscovery\Core\Scanner\ReflectionScanner;
use KaririCode\DependencyInjection\Core\Container;

echo "\n";
echo "╔══════════════════════════════════════════════════════════╗\n";
echo "║  Example 13: Service Provider + ConfiguratorBridge       ║\n";
echo "╚══════════════════════════════════════════════════════════╝\n\n";

$src      = [__DIR__ . '/../src'];
$cacheDir = sys_get_temp_dir() . '/kariricode-configurator-bridge-cache';

// ── ClassDiscoveryServiceProvider: register → boot ──────────────
echo "── ClassDiscoveryServiceProvider::register() ──────────────\n";
$container = new Container();
$provider  = new ClassDiscoveryServiceProvider([
    'max_files' => 5000,
    'cache'     => ['dir' => $cacheDir],
]);
$provider->register($container); // binds factories only: nothing is built yet
$provider->boot();
foreach ([AttributeScanner::class, Scanner::class, ReflectionScanner::class, DependencyAnalyzer::class, CircularDetector::class] as $id) {
    echo "  " . ($container->has($id) ? '✔' : '✗') . " {$id}\n";
}

// ── Scanner (was PSR11Integration::createDefaultScanner()) ──────
echo "\n── \$container->get(Scanner::class) ────────────────────────\n";
$scanner = $container->get(Scanner::class);
echo "  Scanner class: " . $scanner::class . "\n";
$result  = $scanner->scan($src);
echo "  Discovered: " . count($result) . " class(es)\n";

// ── AttributeScanner (was PSR11Integration::createAttributeScanner()) ─
echo "\n── \$container->get(AttributeScanner::class) ───────────────\n";
$attrScanner = $container->get(AttributeScanner::class);
echo "  Scanner class: " . $attrScanner::class . "\n";
echo "  Same singleton as Scanner::class: " . ($attrScanner === $scanner ? 'YES' : 'NO') . "\n";
if ($attrScanner !== $scanner) {
    throw new LogicException('Expected both scanner contracts to share a singleton');
}
$attrResult = $attrScanner->scan($src);
echo "  Discovered: " . count($attrResult) . " class(es)\n";
echo "  discover(Route::class): " . implode(', ', $attrScanner->discover(Route::class, $src)) . "\n";

// ── ReflectionScanner (was PSR11Integration::createReflectionScanner()) ─
echo "\n── \$container->get(ReflectionScanner::class) ──────────────\n";
$refScanner = $container->get(ReflectionScanner::class);
echo "  Scanner class: " . $refScanner::class . "\n";
$refResult  = $refScanner->scan($src);
echo "  Discovered: " . count($refResult) . " class(es) (with full reflection metadata)\n";

// ── CircularDetector (was PSR11Integration::createCircularDetector()) ─
echo "\n── \$container->get(CircularDetector::class) ───────────────\n";
$detector = $container->get(CircularDetector::class); // built with throwOnDetection: false
$cycles   = $detector->check($refResult);
echo "  Circular dependencies detected: " . count($cycles) . "\n";

// ── ConfiguratorBridge::createScanner (array config) ────────────
echo "\n── ConfiguratorBridge::createScanner(config array) ────────\n";
$config = [
    'max_file_size' => 5 * 1024 * 1024, // 5MB
    'max_files'     => 5000,
    'cache'         => [
        'enabled' => true,
        'dir'     => $cacheDir,
    ],
];

$configuredScanner = ConfiguratorBridge::createScanner($config);
echo "  Scanner class: " . $configuredScanner::class . "\n";
$configuredResult  = $configuredScanner->scan($src);
echo "  Discovered: " . count($configuredResult) . " class(es)\n";

// ── ConfiguratorBridge::createCacheStrategy ─────────────────────
echo "\n── ConfiguratorBridge::createCacheStrategy(config) ────────\n";
$cacheStrategy = ConfiguratorBridge::createCacheStrategy(['dir' => $cacheDir]);
echo "  Strategy class: " . $cacheStrategy::class . "\n";
$isChain = $cacheStrategy instanceof ChainCacheStrategy;
echo "  Is ChainCacheStrategy (Memory+File): " . ($isChain ? 'YES' : 'NO') . "\n";

// ── ConfiguratorBridge with cache disabled ───────────────────────
echo "\n── ConfiguratorBridge::createScanner(cache disabled) ──────\n";
$configNocache  = ['cache' => ['enabled' => false]];
$noCacheScanner = ConfiguratorBridge::createScanner($configNocache);
$noCacheResult  = $noCacheScanner->scan($src);
echo "  Scanner class: " . $noCacheScanner::class . "\n";
echo "  Discovered: " . count($noCacheResult) . " class(es) (no cache)\n";

// Cleanup: clear() deletes the discovery_*.cache entries every scanner above wrote
$cacheStrategy->clear();
if (is_dir($cacheDir) && glob("{$cacheDir}/*") === []) {
    rmdir($cacheDir);
}

echo "\n  ✅ ClassDiscoveryServiceProvider + ConfiguratorBridge: OK\n\n";
