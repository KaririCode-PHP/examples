## A withdrawn product came back from the cache

A storefront starts loading SKU 17. While that read is in flight, the operator withdraws the product and the catalog changes. The rule: once the withdrawal is confirmed, no later reader may get SKU 17 from the cache as available. Otherwise a customer can try to buy a product that is no longer for sale.

## Delete the key, or bind the read to the tag?

Deleting the cache key looks like enough: after the delete, the key is gone. But the earlier read is still running, and it stores its snapshot after the change. Predict what the first lookup after that late fill returns when you delete the key, when you invalidate the tag and attach it after the read, and when `remember()` reads the tag before calling the catalog.

## Run the four schedules

Use PHP 8.4+, Composer 2, curl and tar. No database, Redis, server or credentials are needed. The fixture controls the order of operations in a single process.

```sh
(
  set -eu
  revision=e65048562ed6e315fcaf736fa9e65569e2c15573
  work=$(mktemp -d)
  curl -fL "https://codeload.github.com/KaririCode-PHP/examples/tar.gz/$revision" -o "$work/examples.tar.gz"
  mkdir "$work/examples"
  tar -xzf "$work/examples.tar.gz" -C "$work/examples" --strip-components=1
  cd "$work/examples/labs/catalog-cache-invalidation"
  composer install --no-interaction --no-plugins --no-scripts
  composer test
)
```

The command prints one JSON line per policy and stops if any result differs from the expected one. Compare the lines with the [sample run](https://github.com/KaririCode-PHP/examples/blob/e65048562ed6e315fcaf736fa9e65569e2c15573/labs/catalog-cache-invalidation/observations-sample.jsonl):

| Policy | The old request gets | First lookup after the late fill | Source reads |
| --- | --- | --- | --- |
| Delete the key | Available | **Available**: a later reader sees a withdrawn product for sale | 2 |
| Invalidate the tag, then attach it after the read | Available | **Available**: the same stale listing | 2 |
| `remember()` with the tag around the source read | Available | **Miss**: the reload finds it withdrawn | 2 |
| Same, with a newer fill between the invalidation and the old fill | Available | **Miss**: the reload finds it withdrawn | 3 |

The [CI workflow](https://github.com/KaririCode-PHP/examples/blob/e65048562ed6e315fcaf736fa9e65569e2c15573/.github/workflows/catalog-cache-invalidation.yml) runs the same entry point. The read count is a fixture count, not a benchmark.

## Where the tag has to be read

The only difference between the second and third policies is the order in which the [verifier](https://github.com/KaririCode-PHP/examples/blob/e65048562ed6e315fcaf736fa9e65569e2c15573/labs/catalog-cache-invalidation/verify.php) reads the tag and the source:

```php
if ($policy === 'tag_at_write_time') {
    $oldRequest = $fill();
    $cache->setTagged(KEY, $oldRequest, TAGS);
} else {
    $oldRequest = $cache->remember(KEY, $fill, tags: TAGS);
}
```

`remember()` lets [TagAwareCache](https://github.com/KaririCode-PHP/cache/blob/338fcca73df63bebb447889f8f616a480191d077/src/Core/Tag/TagAwareCache.php) capture the tag generation before it computes the value. After the withdrawal invalidates that generation, later lookups reject the old fill. Computing first and calling `setTagged()` afterwards attaches the new generation to an old result. KaririCode Cache 6.1.0 provides the tagged cache, the application decides where the tag is read, and `ArrayAdapter` keeps everything in one process.

## Decide where the tag is read

All four schedules produced the expected results. Deleting the key and tagging after the read both served the withdrawn product as available. With `remember()` and the tag, the next lookup missed, even with a newer fill in between, at the cost of one extra source read. If a read can still be running when the source changes, read the tag before the source, as `remember()` does, and still check sellability against the catalog before accepting a purchase. Two limits remain: the request that had already started can still receive its old snapshot, and the stale entry can physically replace a newer one before it is rejected on read. Parallel workers, a network cache and backend costs were not measured.

What if the invalidation itself fails, or the catalog read comes from a lagging replica? Predict which guarantee breaks first; this lab covers only a successful invalidation over `ArrayAdapter`.
