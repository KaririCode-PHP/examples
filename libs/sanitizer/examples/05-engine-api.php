<?php

declare(strict_types=1);

/**
 * Example 05 — SanitizerEngine (Programmatic API, no attributes)
 *
 * Real-world scenario: sanitizing raw associative arrays from API payloads or
 * database results without DTOs.
 *
 * SanitizerEngine.sanitize() signature:
 *   sanitize(array $data, array $fieldRules): SanitizationResult
 *
 * SanitizationResult is immutable:
 *   ->sanitized, ->original          the cleaned copy and the input as given
 *   ->get('customer.name')           one cleaned value, by dotted path
 *   ->modifiedFields(), ->modificationsFor($field), ->modificationCount()
 *                                    the record of changes (FieldModification:
 *                                    field, ruleName, before, after)
 *
 * !! PARAMETER REFERENCE for this example (kariricode/sanitizer 2.0):
 *
 *  normalize_date  : 'from' (string, default 'd/m/Y'), 'to' (string, default 'Y-m-d')
 *                    — parses ONE format, strictly: a value in another format, or an
 *                      impossible date (31/02), is returned unchanged
 *                    — to accept several formats, chain one normalize_date per format
 *  timestamp_to_date: 'format' (string, default 'Y-m-d H:i:s'), 'timezone' (default 'UTC')
 *                    — param is 'format' (not 'to')
 *  replace         : 'search' (non-empty string, required), 'replace' (string, default '')
 *                    — plain string replacement (no regex)
 *  regex_replace   : 'pattern' (string, required), 'replacement' (string, default '')
 *                    — PCRE pattern replacement (e.g. '/\+[^@]+/')
 *  clamp           : 'min' (float|int), 'max' (float|int) — at least one
 *  round           : 'precision' (int, default 2), 'mode' ('round' | 'ceil' | 'floor')
 *  to_int          : no params — converts only without loss ("100.7" stays "100.7"):
 *                    round first when the decimals must go
 *
 *  Dot-notation support:
 *    Engine resolves 'customer.name' as $data['customer']['name'] and writes the
 *    cleaned value back at the same place: $result->sanitized['customer']['name'],
 *    or $result->get('customer.name'). Fields the input lacks are not created.
 *
 * Run: php examples/05-engine-api.php
 */

require_once __DIR__ . '/../vendor/autoload.php';

use App\Support\Check;
use KaririCode\Sanitizer\Core\SanitizerEngine;

// No provider or container needed: new SanitizerEngine() knows the 33 built-in rules
$engine = new SanitizerEngine();

// ── 5a: API search / user profile payload ────────────────────────────────────

echo "═══ 5a: User Profile Payload ═══════════════════════════════════\n";

$payload = [
    'name'    => '  walmir silva  ',
    'email'   => '  WALMIR@KARIRICODE.ORG  ',
    'bio'     => "<p>PHP   developer.<br>Loves   clean code.</p><script>evil()</script>",
    'website' => '  https://kariricode.org  ',
];

$result = $engine->sanitize($payload, [
    'name'    => ['trim', 'capitalize'],
    'email'   => ['trim', 'lower_case', 'email_filter'],
    'bio'     => ['strip_tags', 'normalize_whitespace', ['truncate', ['max' => 100]]],
    'website' => ['trim'],
]);

$data = $result->sanitized;
printf("  name    : '%s'\n", $data['name']);    // 'Walmir Silva'
printf("  email   : '%s'\n", $data['email']);   // 'walmir@kariricode.org'
printf("  bio     : '%s'\n", $data['bio']);     // plain text: <br> removed, <script> gone with its content
printf("  website : '%s'\n", $data['website']); // 'https://kariricode.org'

// Every change a rule made is recorded; rules that changed nothing record nothing
printf("  changes : %d, in %s\n", $result->modificationCount(), implode(', ', $result->modifiedFields()));
foreach ($result->modificationsFor('email') as $change) {
    printf("    email: %-17s '%s' → '%s'\n", $change->ruleName, $change->before, $change->after);
}

Check::that($data['name']  === 'Walmir Silva',          "name should be capitalized");
Check::that($data['email'] === 'walmir@kariricode.org', "email should be lowercased");
Check::that(!str_contains($data['bio'], '<'),            "bio should have no HTML");
Check::that(!str_contains($data['bio'], 'evil()'),       "bio should lose the script content");
Check::that($result->original === $payload,              "the result keeps the input as given");
Check::that(array_map(static fn ($change) => $change->ruleName, $result->modificationsFor('email')) === ['string.trim', 'string.lower_case'], "email changed by trim and lower_case");
echo "✅ Passed\n\n";

// ── 5b: Numeric normalization (prices + stock) ────────────────────────────────

echo "═══ 5b: Price & Stock Normalization ═══════════════════════════\n";

$products = [
    ['price' => '  29.999  ', 'stock' => '100.7'],   // trim + to_float + round + clamp
    ['price' => '-100',        'stock' => '-5'],       // negative → clamp to min
    ['price' => '150000',      'stock' => '999999'],   // over max → clamp to max
];
$expectedRows = [[30.0, 100], [0.01, 0], [9999.99, 9999]];   // [price, stock]

// Pipeline order: trim → to_float → round(precision:2) → clamp(min:0.01, max:9999.99)
// Stock: to_int converts only without loss ("100.7" would stay "100.7"), so round down
// to whole units first: round(precision:0, mode:floor) → to_int → clamp(min:0, max:9999)
$fieldRules = [
    'price' => ['trim', 'to_float', ['round', ['precision' => 2]], ['clamp', ['min' => 0.01, 'max' => 9999.99]]],
    'stock' => [['round', ['precision' => 0, 'mode' => 'floor']], 'to_int', ['clamp', ['min' => 0, 'max' => 9999]]],
];

foreach ($products as $i => $raw) {
    $res  = $engine->sanitize($raw, $fieldRules);
    $data = $res->sanitized;
    printf("  price='%s' → %.2f   stock='%s' → %d\n",
        $raw['price'], $data['price'],
        $raw['stock'], $data['stock']);
    Check::that([$data['price'], $data['stock']] === $expectedRows[$i], "row {$i}: price is a float, stock an int, both clamped");
}
echo "✅ Passed\n\n";

// ── 5c: Date normalization ────────────────────────────────────────────────────

echo "═══ 5c: Date Normalization (normalize_date) ════════════════════\n";
echo "  normalize_date reads ONE format ('from', default d/m/Y), strictly.\n";
echo "  Chained once per format, it accepts several: a value that does not\n";
echo "  match passes unchanged to the next rule. If none match — or the date\n";
echo "  does not exist — the original value comes back unchanged.\n\n";

$records = [
    ['created_at' => '2024/03/15'],    // Y/m/d format
    ['created_at' => '15-03-2024'],    // d-m-Y format
    ['created_at' => '03.15.2024'],    // m.d.Y format
    ['created_at' => '31-02-2024'],    // d-m-Y, but February has no 31st
];
$expectedDates = ['2024-03-15', '2024-03-15', '2024-03-15', '31-02-2024'];

// from: the format to read; to: the output format (default 'Y-m-d')
$dateRules = ['created_at' => [
    ['normalize_date', ['from' => 'Y/m/d', 'to' => 'Y-m-d']],
    ['normalize_date', ['from' => 'd-m-Y', 'to' => 'Y-m-d']],
    ['normalize_date', ['from' => 'm.d.Y', 'to' => 'Y-m-d']],
]];

foreach ($records as $i => $raw) {
    $date = $engine->sanitize($raw, $dateRules)->get('created_at');
    printf("  '%s' → '%s'\n", $raw['created_at'], $date);
    Check::that($date === $expectedDates[$i], "'{$raw['created_at']}' should become '{$expectedDates[$i]}'");
}
echo "✅ Passed\n\n";

// ── 5d: Brazilian documents (CPF, CNPJ, CEP) ─────────────────────────────────

echo "═══ 5d: Brazilian Documents ═══════════════════════════════════\n";

$customerData = [
    'cpf'        => '529.982.247-25',
    'cnpj'       => '11222333000181',
    'cep'        => '63050210',
    'phone'      => '+55 (88) 9.9999-8888',
    'trade_name' => '  kariricode framework ltda  ',
];

// The format_* rules remove the mask themselves; digits_only first is optional for CPF
// and CEP, and wrong for CNPJ: it deletes the letters of an alphanumeric CNPJ (example 03)
$res  = $engine->sanitize($customerData, [
    'cpf'        => ['digits_only', 'format_cpf'],   // → 529.982.247-25
    'cnpj'       => ['format_cnpj'],                 // → 11.222.333/0001-81
    'cep'        => ['digits_only', 'format_cep'],   // → 63050-210
    'phone'      => ['digits_only'],                 // → only digits (no format_phone rule)
    'trade_name' => ['trim', 'upper_case'],
]);
$data = $res->sanitized;

printf("  CPF        : %s\n", $data['cpf']);        // 529.982.247-25
printf("  CNPJ       : %s\n", $data['cnpj']);       // 11.222.333/0001-81
printf("  CEP        : %s\n", $data['cep']);        // 63050-210
printf("  phone      : %s\n", $data['phone']);      // digits only
printf("  trade_name : %s\n", $data['trade_name']); // UPPERCASE

Check::that($data['cpf']        === '529.982.247-25',            "CPF formatted");
Check::that($data['cnpj']       === '11.222.333/0001-81',        "CNPJ formatted");
Check::that($data['cep']        === '63050-210',                 "CEP formatted");
Check::that($data['phone']      === '5588999998888',             "phone digits only");
Check::that($data['trade_name'] === 'KARIRICODE FRAMEWORK LTDA', "trade_name uppercase");
echo "✅ Passed\n\n";

// ── 5e: Dot-notation nested field access ──────────────────────────────────────

echo "═══ 5e: Dot-notation Nested Field Access ═══════════════════════\n";
echo "  'customer.name' reads \$data['customer']['name'] at execution time\n";
echo "  and writes the clean value back there: ->sanitized['customer']['name'],\n";
echo "  or ->get('customer.name'). A field the input lacks is not created.\n\n";

$order = [
    'customer' => ['name' => '  walmir silva  ', 'email' => '  WALMIR@KARIRICODE.ORG  '],
    'shipping' => ['cep' => '01310100'],
    'notes'    => '  <b>fragile</b>   handle with care  ',
];

$res  = $engine->sanitize($order, [
    'customer.name'  => ['trim', 'capitalize'],
    'customer.email' => ['trim', 'lower_case', 'email_filter'],
    'customer.phone' => ['digits_only'],                    // absent from this order
    'shipping.cep'   => ['digits_only', 'format_cep'],
    'notes'          => ['strip_tags', 'trim', 'normalize_whitespace'],
]);
$data = $res->sanitized;

printf("  customer.name  : '%s'\n", $res->get('customer.name'));   // 'Walmir Silva'
printf("  customer.email : '%s'\n", $res->get('customer.email'));  // 'walmir@kariricode.org'
printf("  shipping.cep   : '%s'\n", $res->get('shipping.cep'));    // '01310-100'
printf("  notes          : '%s'\n", $res->get('notes'));           // 'fragile handle with care'
printf("  customer keys  : %s\n", implode(', ', array_keys($data['customer'])));   // no 'phone'

Check::that($data['customer']['name']  === 'Walmir Silva',             "name capitalized, written back nested");
Check::that($data['customer']['email'] === 'walmir@kariricode.org',    "email lowercased");
Check::that($data['shipping']['cep']   === '01310-100',                "CEP formatted");
Check::that($data['notes']             === 'fragile handle with care', "notes stripped");
Check::that(!array_key_exists('customer.name', $data),                 "no flat 'customer.name' key");
Check::that(!array_key_exists('phone', $data['customer']),             "absent field not created");
echo "✅ All engine assertions passed!\n\n";
