<?php

declare(strict_types=1);

use KaririCode\Cache\Core\Adapter\ArrayAdapter;
use KaririCode\Cache\Core\Tag\TagAwareCache;

require __DIR__ . '/vendor/autoload.php';

const KEY = 'catalog:sku-17';
const TAGS = ['catalog:products'];
const CACHE_MISS = 'miss';

function expect(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

/**
 * Complete the original cache fill only after the authoritative listing changes.
 * The callback is a deterministic interleaving, not a parallel backend test.
 *
 * @return array{old_request:string, next_get:string, after_refresh:string, source_reads:int}
 */
function runCase(string $policy): array
{
    $cache = new TagAwareCache(new ArrayAdapter());
    $listing = 'available';
    $sourceReads = 0;
    $source = static function () use (&$listing, &$sourceReads): string {
        ++$sourceReads;

        return $listing;
    };

    $fill = static function () use ($cache, $source, $policy, &$listing): string {
        $snapshot = $source();
        $listing = 'withdrawn';

        $changed = $policy === 'delete_key' ? $cache->delete(KEY) : $cache->invalidateTags(TAGS);
        expect($changed, 'The withdrawal must acknowledge cache invalidation.');
        expect($cache->get(KEY, CACHE_MISS) === CACHE_MISS, 'The old fill has not yet completed.');

        if ($policy === 'tag_with_intervening_refresh') {
            expect($cache->remember(KEY, $source, tags: TAGS) === 'withdrawn', 'A newer fill must see the withdrawal.');
            expect($cache->get(KEY) === 'withdrawn', 'The newer entry must initially be visible.');
        }

        return $snapshot;
    };
    if ($policy === 'tag_at_write_time') {
        $oldRequest = $fill();
        $cache->setTagged(KEY, $oldRequest, TAGS);
    } else {
        $oldRequest = $cache->remember(KEY, $fill, tags: TAGS);
    }

    $next = $cache->get(KEY, CACHE_MISS);
    if ($next !== CACHE_MISS) {
        // Leave the observed result intact, then repair the control explicitly.
        $cache->delete(KEY);
    }
    $refresh = $cache->remember(KEY, $source, tags: TAGS);
    expect($cache->get(KEY) === 'withdrawn', 'The refreshed value must be visible as a cache hit.');

    return ['old_request' => $oldRequest, 'next_get' => $next, 'after_refresh' => $refresh, 'source_reads' => $sourceReads];
}

$warm = new TagAwareCache(new ArrayAdapter());
$warm->remember(KEY, static fn (): string => 'available', tags: TAGS);
expect($warm->get(KEY) === 'available', 'An unchanged listing must hit.');
expect($warm->invalidateTags(TAGS), 'Warm invalidation must succeed.');
expect($warm->get(KEY, CACHE_MISS) === CACHE_MISS, 'An old warm entry must not survive invalidation.');

$expected = [
    'delete_key' => ['available', 'available', 'withdrawn', 2],
    'tag_at_write_time' => ['available', 'available', 'withdrawn', 2],
    'tag_before_read' => ['available', CACHE_MISS, 'withdrawn', 2],
    'tag_with_intervening_refresh' => ['available', CACHE_MISS, 'withdrawn', 3],
];
foreach ($expected as $policy => $oracle) {
    $outcome = runCase($policy);
    expect(array_values($outcome) === $oracle, "Unexpected catalog result for $policy.");
    echo json_encode(['policy' => $policy, ...$outcome], JSON_THROW_ON_ERROR) . PHP_EOL;
}
