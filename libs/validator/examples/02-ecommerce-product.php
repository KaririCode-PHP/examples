<?php

declare(strict_types=1);

/**
 * Example 02 — E-Commerce Product Catalog
 *
 * Real-world scenario: validating a product before inserting it into a catalog,
 * covering numeric constraints, date windows, type checking, and collection rules.
 *
 * !! PARAMETER REFERENCE (confirmed from implementations — kariricode/validator 3.0):
 *
 *  A number is an int, a finite float or a numeric string; booleans, INF and NAN are not.
 *
 *  positive             : no params — number > 0
 *  integer              : no params — FILTER_VALIDATE_INT: ints, integral floats, integer strings
 *  range                : 'min'(number), 'max'(number), at least one — INCLUSIVE bounds (min ≤ value ≤ max)
 *  decimal              : 'places'(int ≥ 0, default 2) — at most N decimal places
 *  greater_than         : 'threshold'(number) — value > threshold
 *  less_than            : 'threshold'(number) — value < threshold
 *  between              : 'min'(number), 'max'(number), both required — EXCLUSIVE bounds (min < value < max)
 *  date_format          : 'format'(string, default 'Y-m-d') — parses and prints back identically
 *  date_after           : 'after'(date in 'format' or DateTimeInterface), 'format'(default 'Y-m-d') — strictly later
 *  date_before          : 'before'(date in 'format' or DateTimeInterface), 'format' — strictly earlier
 *  date_between         : 'after', 'before', 'format' — strictly between the two bounds
 *  type                 : 'type'(string, int|integer, float|double, bool|boolean, array, object, null,
 *                         numeric, scalar, callable) — the matching is_*() check; an unknown name throws
 *  count                : 'min'(int), 'max'(int), at least one — items of an array or Countable, inclusive
 *  unique               : no params — no two identical items (1, "1" and 1.0 are three different items)
 *  key_exists           : 'key'(string|int) — key must exist in the array
 *  slug                 : no params — lower-case a-z / 0-9 groups joined by single hyphens
 *
 * Run: php examples/02-ecommerce-product.php
 */

require_once __DIR__ . '/../vendor/autoload.php';

use KaririCode\PropertyInspector\Core\ReflectionPropertyInspector;
use KaririCode\Validator\Attribute\Validate;
use KaririCode\Validator\Core\AttributeValidator;
use KaririCode\Validator\Core\ValidatorEngine;
use KaririCode\Validator\Core\Result\ValidationResult;

// ── DTO ───────────────────────────────────────────────────────────────────────

final class ProductInput
{
    /**
     * slug → URL-safe identifier: only a-z, 0-9 and single hyphens
     * length → 3 .. 80 chars
     */
    #[Validate('required', 'slug', ['length', ['min' => 3, 'max' => 80]])]
    public string $sku = '';

    /**
     * required + not_empty → must have a name
     * length → 5 .. 200 chars
     */
    #[Validate('required', 'not_empty', ['length', ['min' => 5, 'max' => 200]])]
    public string $name = '';

    /**
     * positive → price must be > 0
     * decimal → at most 2 decimal places (cents)
     */
    #[Validate('required', 'positive', ['decimal', ['places' => 2]])]
    public float|int $price = 0;

    /**
     * integer → stock count must be a whole number
     * range   → 0 .. 99 999, bounds included (an out-of-stock 0 is valid;
     *           'between' would exclude both bounds)
     */
    #[Validate('integer', ['range', ['min' => 0, 'max' => 99999]])]
    public int $stock = 0;

    /**
     * date_format → must be Y-m-d
     * date_after  → launch must be after 2020-01-01
     */
    #[Validate('required', ['date_format', ['format' => 'Y-m-d']], ['date_after', ['after' => '2020-01-01']])]
    public string $launchDate = '';

    /**
     * date_between → campaign must end strictly between 2024-01-01 and 2026-12-31
     */
    #[Validate(['date_format', ['format' => 'Y-m-d']], ['date_between', ['after' => '2024-01-01', 'before' => '2026-12-31']])]
    public string $campaignExpiry = '';

    /**
     * type → must be an actual PHP array (is_array())
     * count → 1 .. 10 tags
     * unique → no duplicated tags
     */
    #[Validate(['type', ['type' => 'array']], ['count', ['min' => 1, 'max' => 10]], 'unique')]
    public array $tags = [];

    public function __construct(
        string $sku,
        string $name,
        float|int $price,
        int $stock,
        string $launchDate,
        string $campaignExpiry,
        array $tags,
    ) {
        $this->sku            = $sku;
        $this->name           = $name;
        $this->price          = $price;
        $this->stock          = $stock;
        $this->launchDate     = $launchDate;
        $this->campaignExpiry = $campaignExpiry;
        $this->tags           = $tags;
    }
}

// ── Setup ─────────────────────────────────────────────────────────────────────

// One engine serves both APIs: AttributeValidator for DTOs (Scenarios A and B)
// and $engine->validate() for raw arrays (Scenario C).
$engine    = new ValidatorEngine();
$validator = new AttributeValidator($engine, new ReflectionPropertyInspector());

// ── Helper ────────────────────────────────────────────────────────────────────

function printResult02(string $label, ValidationResult $result): void
{
    $valid = $result->isValid();
    echo "\n─── {$label} " . str_repeat('─', max(1, 55 - strlen($label))) . "\n";
    echo '  valid  : ' . ($valid ? '✅ true' : '❌ false') . PHP_EOL;
    if (! $valid) {
        foreach ($result->errors as $err) {
            printf("  ✗ %-20s %s [%s]\n", $err->field . ':', $err->message, $err->errorCode);
        }
    }
    echo PHP_EOL;
}

// ┌──────────────────────────────────────────────────────────────────────────┐
// │  SCENARIO A — valid product                                              │
// └──────────────────────────────────────────────────────────────────────────┘

$product = new ProductInput(
    sku:            'iphone-16-pro-256gb',
    name:           'Apple iPhone 16 Pro 256 GB Titanium',
    price:          8999.99,
    stock:          150,
    launchDate:     '2025-01-15',
    campaignExpiry: '2025-06-30',
    tags:           ['smartphone', 'apple', 'iphone', 'pro'],
);

$result = $validator->validate($product);
printResult02('Scenario A — valid product', $result);
assert($result->isValid(), 'A: valid product should pass');

// ┌──────────────────────────────────────────────────────────────────────────┐
// │  SCENARIO B — invalid price, out-of-range stock, duplicate tags          │
// └──────────────────────────────────────────────────────────────────────────┘

$bad = new ProductInput(
    sku:            'bad sku with spaces', // slug fails (spaces not allowed)
    name:           'X',                   // too short (< 5 chars)
    price:          -9.99,                 // negative — positive fails
    stock:          100000,                // exceeds max 99 999
    launchDate:     '1999-12-31',          // before 2020-01-01
    campaignExpiry: '2030-01-01',          // outside 2024–2026 window
    tags:           ['phone', 'phone'],    // duplicate → unique fails; count ok
);

$result = $validator->validate($bad);
printResult02('Scenario B — invalid product', $result);
assert(! $result->isValid(), 'B: invalid product must fail');
assert(count($result->failedFields()) === 7, 'B: every field breaks one rule');

// ┌──────────────────────────────────────────────────────────────────────────┐
// │  SCENARIO C — Engine API: validate raw arrays (no DTO/attributes)        │
// └──────────────────────────────────────────────────────────────────────────┘

echo "─── Scenario C — Engine API (raw data array) ─────────────────────────────\n";

$data = [
    'discount'    => 0.15,    // 15 % — strictly between 0 and 1
    'rating'      => 4.5,     // 0 .. 5, bounds included
    'reviewCount' => 120,
];

$result = $engine->validate($data, [
    'discount'    => [['decimal', ['places' => 2]], ['between', ['min' => 0, 'max' => 1]]],
    'rating'      => [['range', ['min' => 0, 'max' => 5]]],
    'reviewCount' => ['integer', 'positive'],
]);

echo '  good metrics valid : ' . ($result->isValid() ? '✅' : '❌') . PHP_EOL;
assert($result->isValid(), 'C: discount/rating/reviewCount should pass');

$badData = ['discount' => 1.555, 'rating' => 6.0, 'reviewCount' => -1];
$result2 = $engine->validate($badData, [
    'discount'    => [['between', ['min' => 0, 'max' => 1]]],
    'rating'      => [['range', ['min' => 0, 'max' => 5]]],
    'reviewCount' => ['positive'],
]);
echo '  bad metrics valid  : ' . (! $result2->isValid() ? '✅ (correctly invalid)' : '❌') . PHP_EOL;
assert(! $result2->isValid(), 'C: bad metrics should fail');

// range includes its bounds, between excludes them: a 5-star rating is fine,
// a 100 % discount is not.
$edge = $engine->validate(['discount' => 1, 'rating' => 5], [
    'discount' => [['between', ['min' => 0, 'max' => 1]]],
    'rating'   => [['range', ['min' => 0, 'max' => 5]]],
]);
echo '  edge values        : rating 5 ' . ($edge->errorsFor('rating') === [] ? '✅ passes range' : '❌')
    . ', discount 1 ' . ($edge->errorsFor('discount') !== [] ? '✅ fails between' : '❌') . PHP_EOL;
assert($edge->failedFields() === ['discount'], 'C: range is inclusive, between exclusive');

echo PHP_EOL;
echo "═══════════════════════════════════════════════════════\n";
echo "✅ Example 02 — E-Commerce Product validation complete!\n";
echo "═══════════════════════════════════════════════════════\n\n";
