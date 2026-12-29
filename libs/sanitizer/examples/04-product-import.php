<?php

declare(strict_types=1);

/**
 * Example 04 — E-commerce Product Import Sanitization
 *
 * Real-world scenario: processing a product CSV/API import with mixed data
 * quality. Sanitizes prices, stock, titles and descriptions in bulk.
 *
 * !! PARAMETER REFERENCE (confirmed from implementations, kariricode/sanitizer 3.3):
 *
 *  trim          : 'characters' (string, default " \t\n\r\0\x0B")
 *  capitalize    : no params — capitalizes first letter of each word, also after a dash
 *                  ("T-SHIRT" → "T-Shirt"), and lower-cases the rest
 *  html_purify   : no params — decodes entities, removes <script>/<style> WITH their
 *                  content and every other tag: the result is plain text
 *  normalize_whitespace: no params — collapses whitespace sequences
 *  lower_case    : no params
 *  slug          : 'separator' (string, default '-') — spaces→dash, special chars removed
 *  to_float      : no params — converts a number or numeric string to float; surrounding
 *                  spaces are accepted ("  29.9  " → 29.9); anything else is left unchanged,
 *                  and so is a whole number that a float cannot hold ("9007199254740993")
 *  to_int        : no params — converts only WITHOUT LOSS: "150.0" → 150, "1e3" → 1000,
 *                  but "12.9" stays "12.9" — round first to drop decimals (see example 05)
 *  round         : 'precision' (int, default 2), 'mode' ('round' | 'ceil' | 'floor',
 *                  default 'round': half away from zero) — returns a float
 *  clamp         : 'min' (float|int), 'max' (float|int) — at least one, min ≤ max
 *                  — clamps value to [min, max] range, returning the bound as given
 *                  — negative price → 0.01, price > 99999.99 → 99999.99
 *                  — negative stock → 0,  stock > 99999 → 99999
 *  truncate      : 'max' (int, default 255), 'suffix' (string, default '...')
 *
 * Run: php examples/04-product-import.php
 */

require_once __DIR__ . '/../vendor/autoload.php';

use App\Support\Check;
use KaririCode\PropertyInspector\Core\ReflectionChangeApplier;
use KaririCode\PropertyInspector\Core\ReflectionPropertyInspector;
use KaririCode\Sanitizer\Attribute\Sanitize;
use KaririCode\Sanitizer\Core\AttributeSanitizer;
use KaririCode\Sanitizer\Core\SanitizerEngine;

// ── DTO ──────────────────────────────────────────────────────────────────────

final class ProductDto
{
    /** trim → capitalize → truncate (max: 80) */
    #[Sanitize('trim', 'capitalize', ['truncate', ['max' => 80]])]
    public string $title = '';

    /**
     * html_purify → strips <script>, <iframe>, every tag (XSS protection); script
     *               content goes too: "<script>track()</script>" leaves nothing
     * normalize_whitespace → collapses remaining whitespace
     * truncate → max: 500 chars for description
     */
    #[Sanitize('html_purify', 'normalize_whitespace', ['truncate', ['max' => 500]])]
    public string $description = '';

    /**
     * Price pipeline (ORDER MATTERS):
     *   1. trim     → strip whitespace ("  29.9  " → "29.9"; to_float would accept it too)
     *   2. to_float → parse as float (29.9)
     *   3. round    → precision: 2 → round to 2 decimals (29.90)
     *   4. clamp    → min: 0.01, max: 99999.99 → enforce bounds
     *      "-5" → 0.01   "199999.99" → 99999.99
     */
    #[Sanitize('trim', 'to_float', ['round', ['precision' => 2]], ['clamp', ['min' => 0.01, 'max' => 99999.99]])]
    public mixed $price = 0.0;

    /**
     * Stock pipeline:
     *   1. to_int  → "150.0" → 150, "-3" → -3 (lossless only: "7.5" would stay "7.5")
     *   2. clamp   → min: 0, max: 99999 → negative stock → 0
     */
    #[Sanitize('to_int', ['clamp', ['min' => 0, 'max' => 99999]])]
    public mixed $stock = 0;

    /** trim → lower_case → slug → "Clothing & Apparel" → "clothing-apparel" */
    #[Sanitize('trim', 'lower_case', 'slug')]
    public string $category = '';

    public function __construct(
        string $title,
        string $description,
        mixed $price,
        mixed $stock,
        string $category,
    ) {
        $this->title       = $title;
        $this->description = $description;
        $this->price       = $price;
        $this->stock       = $stock;
        $this->category    = $category;
    }
}

// ── Simulate dirty import rows ────────────────────────────────────────────────

$sanitizer = new AttributeSanitizer(new SanitizerEngine(), new ReflectionPropertyInspector(), new ReflectionChangeApplier());

$rows = [
    new ProductDto(
        title:       '  kariricode T-SHIRT  ',
        description: '<p>100% cotton <strong>premium</strong> shirt.</p><script>track()</script>',
        price:       '  29.9  ',         // whitespace → to_float → round → 29.90
        stock:       '150.0',             // float string → to_int → 150
        category:    '  Clothing & Apparel  ',
    ),
    new ProductDto(
        title:       'LAPTOP STAND Pro 2024',
        description: '<div>Ergonomic stand for <em>laptops</em> up to 17".</div>',
        price:       '-5',               // negative → clamp min 0.01
        stock:       '-3',               // negative → clamp min 0
        category:    'Accessories/Hardware',
    ),
    new ProductDto(
        title:       'wireless keyboard   ',
        description: '<script>evil()</script>Bluetooth. 2.4GHz. 12-month battery.',
        price:       '199999.99',        // over max → clamp to 99999.99
        stock:       '0',
        category:    '  KEYBOARDS  ',
    ),
];

// sanitize() returns a SanitizedObject: ->object is the sanitized copy of each row
/** @var list<ProductDto> $products */
$products = [];
foreach ($rows as $row) {
    $products[] = $sanitizer->sanitize($row)->object;
}

// ── Print result ─────────────────────────────────────────────────────────────

echo "\n═══ E-commerce Product Import ═══════════════════════════════════\n";
foreach ($products as $i => $p) {
    printf("\n  Product %d:\n", $i + 1);
    printf("    title       : %s\n",   $p->title);
    printf("    description : %s\n",   $p->description);
    printf("    price       : %.2f\n", $p->price);
    printf("    stock       : %d\n",   $p->stock);
    printf("    category    : %s\n",   $p->category);
}
echo "\n═════════════════════════════════════════════════════════════════\n";

Check::that($products[0]->title       === 'Kariricode T-Shirt',         "title should be capitalized");
Check::that($products[0]->description === '100% cotton premium shirt.', "description should be purified, script content included");
Check::that($products[0]->price       === 29.9,                         "price should be 29.90");
Check::that($products[0]->stock       === 150,                          "stock should be int 150");
Check::that($products[0]->category    === 'clothing-apparel',           "category should be slug");

Check::that($products[1]->price    === 0.01,                   "negative price clamped to 0.01");
Check::that($products[1]->stock    === 0,                      "negative stock clamped to 0");
Check::that($products[1]->category === 'accessories-hardware', "category should be slug");

Check::that($products[2]->title       === 'Wireless Keyboard',                    "title should be trimmed and capitalized");
Check::that($products[2]->description === 'Bluetooth. 2.4GHz. 12-month battery.', "description should lose the script");
Check::that($products[2]->price       === 99999.99,                               "price clamped to max");
Check::that($products[2]->category    === 'keyboards',                            "category should be slug");

Check::that($rows[0]->price === '  29.9  ', "the imported rows themselves are never modified");

echo "\n✅ All assertions passed!\n\n";
