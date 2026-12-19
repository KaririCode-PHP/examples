# The product was withdrawn. Why is it back in the cache?

A storefront begins loading a SKU. The operator withdraws it while that read is in flight. Should deleting the cache key be enough, or can the earlier read fill that key again after the change?

## Run from a clean checkout or extracted archive

Use PHP 8.4 or newer and Composer 2. No database, Redis, server or credentials are needed. From this directory:

```sh
composer install --no-interaction --no-plugins --no-scripts
composer test
```

The lock pins KaririCode Cache 6.1.0 at `338fcca73df63bebb447889f8f616a480191d077`. The same PHP entry point runs in CI. The fixture controls the order of operations in a single process; it does not measure parallel workers or a network cache.

| Policy | Result already held by the old request | First cache lookup after the late fill | Source reads through repair |
| --- | --- | --- | --- |
| Delete the key | Available | **Available**, incorrectly | 2 |
| Invalidate the tag, then attach it after the old read | Available | **Available**, incorrectly | 2 |
| Use `remember()` with the tag around the source read | Available | **Miss**; reload finds withdrawn | 2 |
| Same, with a newer fill between invalidation and completion of the old fill | Available | **Miss**; reload finds withdrawn | 3 |

## Where the tag has to be read

```php
// illustrative
$listing = $cache->remember('catalog:sku-17', $readSource, tags: ['catalog:products']);
```

Wrapping the source read lets [TagAwareCache](https://github.com/KaririCode-PHP/cache/blob/338fcca73df63bebb447889f8f616a480191d077/src/Core/Tag/TagAwareCache.php) capture the tag generation **before** computing the value. After a withdrawal invalidates that generation, later cache lookups reject the old fill. Computing first and calling `setTagged()` afterwards attaches the new generation to an old result, which this negative control demonstrates.

Distinguish the two guarantees: **later readers do not see the obsolete fill**, but the already-started reader can still receive its old snapshot. The stale entry can also replace a newer cached entry physically; it is then rejected on read, costing an extra fill. This is correctness by invalidation on read, not a conditional write that avoids the extra miss. The application must enforce sellability against the authoritative state before accepting a purchase.

## What to try next

Predict what happens if the invalidation fails, the backend loses a version key, or the source itself is a lagging replica. Those are separate contracts; this lab only covers successful invalidation over `ArrayAdapter`. Start with the same outcome tests before comparing backend costs. The read count in the table is a fixture count, not a benchmark.

A [sample run](observations-sample.jsonl) records the four results. As a negative control, moving generation capture after the factory in an isolated copy made the protected case fail.
