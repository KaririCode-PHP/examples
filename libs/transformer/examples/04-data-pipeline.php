<?php

declare(strict_types=1);

/**
 * Example 04 — Data Pipeline: Structure, Dot Notation & Advanced Engine Features
 *
 * Demonstrates the most advanced Engine API capabilities:
 *   - flatten / unflatten: nested array ↔ flat dotted keys
 *   - pluck: extract one field from a list of records
 *   - group_by: partition a list by a field value
 *   - rename_keys: remap field names (useful for schema migrations)
 *   - Dot notation field access: 'user.profile.name' reads nested values,
 *     and the result is written back at the same nested path
 *   - Inline rule objects: pass a TransformationRule instance directly,
 *     alone or as [rule, parameters]
 *   - Multi-rule ordered pipeline: rules run sequentially per field
 *   - Combining two engine passes into one immutable TransformationResult
 *     (TransformationResult::merge() was removed in v3)
 *   - TransformationResult::transformationsFor(field): per-field change log
 *
 * Run: php examples/04-data-pipeline.php
 */

require_once __DIR__ . '/../vendor/autoload.php';

use KaririCode\Transformer\Core\TransformerEngine;
use KaririCode\Transformer\Core\Result\TransformationResult;
use KaririCode\Transformer\Core\Rule\String\CamelCaseRule;
use KaririCode\Transformer\Core\Rule\String\MaskRule;
use KaririCode\Transformer\Core\Rule\String\SnakeCaseRule;

$engine = new TransformerEngine();

// ── 1. flatten / unflatten ────────────────────────────────────────────────────

$nested = [
    'user' => [
        'id'      => 42,
        'profile' => [
            'name'    => 'Walmir Silva',
            'contact' => ['email' => 'walmir@kariricode.org', 'phone' => '88999998888'],
        ],
        'settings' => ['theme' => 'dark', 'language' => 'pt-BR'],
    ],
];

// flatten: convert nested array to flat dotted keys
$flatResult = $engine->transform($nested, ['user' => [['flatten', ['separator' => '.']]]]);
$flat = (array) $flatResult->get('user');

echo "\n═══ 1. Structure: flatten nested → flat ════════════════════════\n";
foreach ($flat as $key => $value) {
    printf("  %-35s = %s\n", $key, $value);
}

// unflatten: reverse — flat dotted keys back to nested array. Like every rule,
// it transforms the value of one field, so the flat map goes in as a field.
$restored = $engine->transform(['user' => $flat], ['user' => [['unflatten', ['separator' => '.']]]])->get('user');
printf("  unflatten round-trip == original user : %s\n", $restored === $nested['user'] ? 'true' : 'false');

$flatInput = ['a.b.c' => 42, 'a.b.d' => 'hello', 'x.y' => true];
$unflat = $engine->transform(['v' => $flatInput], ['v' => [['unflatten', ['separator' => '.']]]])->get('v');
echo "  unflatten → " . json_encode($unflat, JSON_UNESCAPED_UNICODE) . "\n";

// ── 2. Dot notation field access ─────────────────────────────────────────────

$payload = [
    'order' => [
        'id'       => 5001,
        'customer' => ['name' => 'alice santos', 'city' => 'São Paulo'],
    ],
];

$dotResult = $engine->transform($payload, [
    'order.customer.name' => ['pascal_case'],
    'order.customer.city' => ['camel_case'],
]);

echo "\n═══ 2. Dot notation field access ═══════════════════════════════\n";
printf("  order.customer.name : %s\n", $dotResult->get('order.customer.name')); // AliceSantos
printf("  order.customer.city : %s\n", $dotResult->get('order.customer.city')); // sãoPaulo
// Values are written back where they were read, so the output stays nested
printf("  transformed         : %s\n", json_encode($dotResult->transformed, JSON_UNESCAPED_UNICODE));

// ── 3. Inline rule objects (TransformationRule instances) ─────────────────────

$inlineResult = $engine->transform(
    ['slug' => 'My Article Title', 'code' => 'Hello World', 'card' => '4111111111111111'],
    [
        'slug' => [new SnakeCaseRule()],     // inline instance — no registry alias needed
        'code' => [new CamelCaseRule()],
        'card' => [[new MaskRule(), ['keep_start' => 0, 'keep_end' => 4]]], // [rule, parameters]
    ],
);

echo "\n═══ 3. Inline Rule objects ══════════════════════════════════════\n";
printf("  slug : %s\n", $inlineResult->get('slug'));  // my_article_title
printf("  code : %s\n", $inlineResult->get('code'));  // helloWorld
printf("  card : %s\n", $inlineResult->get('card'));  // ************1111

// ── 4. Multi-rule ordered pipeline (sequential) ───────────────────────────────

$pipelineResult = $engine->transform(
    ['name' => 'hello world from kariricode'],
    [
        // Rules run IN ORDER: snake_case first, then reverse
        'name' => ['snake_case', 'reverse'],
    ],
);

echo "\n═══ 4. Ordered pipeline: snake_case → reverse ═══════════════════\n";
printf("  result : %s\n", $pipelineResult->get('name'));
echo "\n  Per-field transformation log:\n";
foreach ($pipelineResult->transformationsFor('name') as $t) {
    printf("    %-7s %-18s  before: %-31s  after: %s\n",
        "[$t->field]",
        $t->ruleName,
        json_encode($t->before, JSON_UNESCAPED_UNICODE),
        json_encode($t->after, JSON_UNESCAPED_UNICODE),
    );
}

// ── 5. Combining two engine passes ────────────────────────────────────────────

// TransformationResult is immutable, so merge() no longer exists. Results from
// separate passes combine into a new TransformationResult built from their
// public parts; when both rule maps are known up front, one pass does the same.
$r1 = $engine->transform(
    ['username' => 'walmir silva'],
    ['username' => ['camel_case']],
);
$r2 = $engine->transform(
    ['company' => 'kariri code framework'],
    ['company' => ['pascal_case']],
);
$merged = new TransformationResult(
    original: [...$r1->original, ...$r2->original],
    transformed: [...$r1->transformed, ...$r2->transformed],
    transformations: [...$r1->transformations, ...$r2->transformations],
);
$onePass = $engine->transform(
    ['username' => 'walmir silva', 'company' => 'kariri code framework'],
    ['username' => ['camel_case'], 'company' => ['pascal_case']],
);

echo "\n═══ 5. Combining two passes into one TransformationResult ══════\n";
printf("  username : %s\n", $merged->get('username'));    // walmirSilva
printf("  company  : %s\n", $merged->get('company'));     // KaririCodeFramework
printf("  fields   : %s\n", implode(', ', $merged->transformedFields()));
printf("  same as one pass with both rule maps : %s\n", $merged == $onePass ? 'true' : 'false');

// ── 6. pluck + group_by + rename_keys ─────────────────────────────────────────

$orders = [
    ['id' => 1, 'customer' => 'Alice', 'status' => 'paid',     'total' => 199.9],
    ['id' => 2, 'customer' => 'Bob',   'status' => 'pending',  'total' => 49.9],
    ['id' => 3, 'customer' => 'Carol', 'status' => 'paid',     'total' => 320.0],
    ['id' => 4, 'customer' => 'Dave',  'status' => 'refunded', 'total' => 89.5],
];

// 'field' is required by pluck and group_by (a dotted path into each record)
$pluck  = $engine->transform(['list' => $orders], ['list' => [['pluck',    ['field' => 'customer']]]])->get('list');
$group  = $engine->transform(['list' => $orders], ['list' => [['group_by', ['field' => 'status']]]])->get('list');

echo "\n═══ 6. Structure: pluck + group_by + rename_keys ═══════════════\n";
printf("  pluck(customer)    : %s\n", implode(', ', (array) $pluck));
echo "  group_by(status):\n";
foreach ((array) $group as $status => $items) {
    printf("    %-10s → %s\n", $status, implode(', ', array_column((array) $items, 'customer')));
}
// rename_keys: renames the top-level keys of the field's array value, in order
$renameResult = $engine->transform(
    ['order' => $orders[0]],
    ['order' => [['rename_keys', ['map' => ['id' => 'order_id']]]]],
);
printf("  rename_keys result : %s  (isFieldTransformed=%s)\n",
    implode(', ', array_keys((array) $renameResult->get('order'))),
    $renameResult->isFieldTransformed('order') ? 'true' : 'false');
echo "═════════════════════════════════════════════════════════════════\n\n";
