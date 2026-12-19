<?php

declare(strict_types=1);

/**
 * Example 06 — Complete Rule Coverage (All 57 Built-in Rules)
 *
 * Reference sheet demonstrating every rule kariricode/validator 3.0 ships: the
 * 52 aliases InMemoryRuleRegistry::withDefaults() registers (the registry
 * `new ValidatorEngine()` uses) and the 5 rules built in code because they wrap
 * closures or other rules. Each rule is exercised with a valid and an invalid
 * value, and the run fails unless every registered alias was exercised.
 *
 * !! RULE REFERENCE TABLE (57 rules — 52 aliases + 5 rule classes built in code):
 *
 * ──────────────────────────────────────────────────────────
 *  LOGIC (8)         registered aliases
 * ──────────────────────────────────────────────────────────
 *  required          — not null, not '' or whitespace only, not []; 0, "0" and false pass (no params)
 *  not_null          — value must not be null (no params)
 *  nullable          — always passes; a null value skips the field's other rules (no params)
 *  choice            — value === one of choices(non-empty list)
 *  [AtLeastOneOf]    — new AtLeastOneOfRule(ValidationRule ...$rules): any rule passes
 *  [Callback]        — new CallbackRule(Closure, errorCode, message): the closure returns true
 *  [Composite]       — new CompositeRule(errorCode, message, ValidationRule ...$rules): all pass, one error
 *  [Conditional]     — new ConditionalRule(Closure condition, ValidationRule): inner rule when condition is true
 *
 * ──────────────────────────────────────────────────────────
 *  STRING (15)
 * ──────────────────────────────────────────────────────────
 *  email             — valid e-mail address (FILTER_VALIDATE_EMAIL)
 *  url               — valid URL; schemes(list, default ['http', 'https'])
 *  length            — min(int) / max(int), at least one; UTF-8 characters, inclusive
 *  pattern           — pattern(string PCRE with delimiters)
 *  not_empty         — a string with a non-whitespace character
 *  alpha             — Unicode letters only
 *  alphanumeric      — Unicode letters and digits only
 *  uuid              — 8-4-4-4-12 hex digits, any case, any version
 *  ulid              — ULID (26-char Crockford base32)
 *  ip                — valid IPv4 or IPv6; version(4|6, optional)
 *  json              — valid JSON string
 *  hostname          — valid hostname (RFC 1123)
 *  slug              — a-z 0-9 groups joined by single hyphens
 *  starts_with       — prefix(non-empty string), case-sensitive
 *  ends_with         — suffix(non-empty string), case-sensitive
 *
 * ──────────────────────────────────────────────────────────
 *  NUMERIC (6)       a number: int, finite float or numeric string — never bool
 * ──────────────────────────────────────────────────────────
 *  integer           — FILTER_VALIDATE_INT (ints, integral floats, integer strings)
 *  decimal           — places(int ≥ 0, default 2) max decimal digits
 *  positive          — value > 0
 *  negative          — value < 0
 *  negative_or_zero  — value ≤ 0
 *  range             — min(number) / max(number), at least one; inclusive
 *
 * ──────────────────────────────────────────────────────────
 *  COMPARISON (7)
 * ──────────────────────────────────────────────────────────
 *  equal_to                  — expected(mixed), value === expected
 *  not_equal_to              — expected(mixed), value !== expected
 *  greater_than              — threshold(number)
 *  greater_than_or_equal     — threshold(number)
 *  less_than                 — threshold(number)
 *  less_than_or_equal        — threshold(number)
 *  between                   — min(number) / max(number), both required; exclusive
 *
 * ──────────────────────────────────────────────────────────
 *  DATE (4)          a string in format, or a DateTimeInterface; bounds likewise
 * ──────────────────────────────────────────────────────────
 *  date_format       — format(string, default 'Y-m-d')
 *  date_before       — before(date) / format(string), strictly earlier
 *  date_after        — after(date) / format(string), strictly later
 *  date_between      — after(date) / before(date) / format(string), strictly between
 *
 * ──────────────────────────────────────────────────────────
 *  TYPE (2)
 * ──────────────────────────────────────────────────────────
 *  type              — type(string): string, int/integer, float/double, bool/boolean,
 *                      array, object, null, numeric, scalar, callable
 *  instance_of       — class(string FQCN of an existing class, interface or enum)
 *
 * ──────────────────────────────────────────────────────────
 *  COLLECTION (4)
 * ──────────────────────────────────────────────────────────
 *  count             — min(int) / max(int), at least one; array or Countable
 *  unique            — no duplicate elements (by type and value; objects by identity)
 *  key_exists        — key(string|int) must exist in array
 *  [Each]            — new EachRule(ValidationRule): every item of an array passes
 *
 * ──────────────────────────────────────────────────────────
 *  CROSS-FIELD (4)
 * ──────────────────────────────────────────────────────────
 *  same_as           — other(string field path): exists and ===
 *  different_from    — other(string field path): absent or !==
 *  required_with     — other(string field path): required when the other is filled in
 *  required_without  — other(string field path): required when the other is not
 *
 * ──────────────────────────────────────────────────────────
 *  FINANCIAL (3)
 * ──────────────────────────────────────────────────────────
 *  luhn              — Luhn algorithm (card numbers, at least 8 digits)
 *  iban              — ISO 13616 IBAN (MOD 97-10 check digits)
 *  bic               — ISO 9362 BIC/SWIFT (8 or 11 characters)
 *
 * ──────────────────────────────────────────────────────────
 *  BRAZILIAN (4)     bare or formatted, nothing else
 * ──────────────────────────────────────────────────────────
 *  cpf               — Brazilian individual tax number (11 digits)
 *  cnpj              — Brazilian company tax number (12 [0-9A-Z] + 2 check digits; alphanumeric too)
 *  cep               — Brazilian postal code (8 digits, not all zeros)
 *  pis               — Brazilian social security number (PIS/PASEP/NIT, 11 digits)
 *
 * Run: php examples/06-all-rules-coverage.php
 */

require_once __DIR__ . '/../vendor/autoload.php';

use KaririCode\Validator\Contract\ValidationContext;
use KaririCode\Validator\Core\ValidatorEngine;
use KaririCode\Validator\Core\Result\ValidationResult;
use KaririCode\Validator\Core\Rule\Brazilian\CnpjRule;
use KaririCode\Validator\Core\Rule\Brazilian\CpfRule;
use KaririCode\Validator\Core\Rule\Collection\EachRule;
use KaririCode\Validator\Core\Rule\Logic\AtLeastOneOfRule;
use KaririCode\Validator\Core\Rule\Logic\CallbackRule;
use KaririCode\Validator\Core\Rule\Logic\CompositeRule;
use KaririCode\Validator\Core\Rule\Logic\ConditionalRule;
use KaririCode\Validator\Core\Rule\String\AlphanumericRule;
use KaririCode\Validator\Core\Rule\String\EmailRule;
use KaririCode\Validator\Core\Rule\String\LengthRule;

$engine = new ValidatorEngine(); // InMemoryRuleRegistry::withDefaults(): the 52 aliases

// ── Helpers ───────────────────────────────────────────────────────────────────

$passed  = 0;
$failed  = 0;
$covered = []; // rule name => true, for the coverage check in the summary

// Safe display: avoid cast errors for objects
function display(mixed $value): string
{
    return match (true) {
        $value === null   => 'null',
        $value === ''     => "''",
        is_bool($value)   => $value ? 'true' : 'false',
        is_object($value) => $value::class . '{}',
        is_array($value)  => (string) json_encode($value),
        default           => (string) $value,
    };
}

/**
 * Prints one line per rule and counts both outcomes: the valid input must
 * pass, the invalid input must fail.
 */
function report(string $rule, string $validLabel, string $invalidLabel, ValidationResult $r1, ValidationResult $r2): void
{
    global $passed, $failed, $covered;

    $okValid   = $r1->isValid();
    $okInvalid = ! $r2->isValid();

    // mb_str_pad: printf pads by bytes, which misaligns labels such as 'new≠old'
    printf(
        "  %-30s valid:%s invalid:%s %s %s\n",
        $rule,
        mb_str_pad(mb_substr($validLabel, 0, 24), 25),
        mb_str_pad(mb_substr($invalidLabel, 0, 18), 20),
        $okValid   ? '✅' : '❌',
        $okInvalid ? '✅' : '❌',
    );

    $okValid   ? $passed++ : $failed++;
    $okInvalid ? $passed++ : $failed++;
    $covered[$rule] = true;
}

/**
 * Validates one field holding a valid and an invalid value against a rule list,
 * written as a rule map takes it.
 *
 * @param list<mixed> $rules
 */
function checkRules(string $rule, array $rules, mixed $validValue, mixed $invalidValue): void
{
    global $engine;

    $r1 = $engine->validate(['v' => $validValue],   ['v' => $rules]);
    $r2 = $engine->validate(['v' => $invalidValue], ['v' => $rules]);

    report($rule, display($validValue), display($invalidValue), $r1, $r2);
}

/**
 * One registered alias, with its parameters.
 *
 * @param array<string, mixed> $params
 */
function check(string $rule, mixed $validValue, mixed $invalidValue, array $params = []): void
{
    $definition = $params === [] ? $rule : [$rule, $params];

    checkRules($rule, [$definition], $validValue, $invalidValue);
}

/**
 * Rules that read other fields: validates a whole valid and invalid data set.
 *
 * @param array<string, list<mixed>> $fieldRules
 * @param array<string, mixed>       $validData
 * @param array<string, mixed>       $invalidData
 */
function checkData(string $rule, array $fieldRules, array $validData, array $invalidData, string $validLabel, string $invalidLabel): void
{
    global $engine;

    report($rule, $validLabel, $invalidLabel, $engine->validate($validData, $fieldRules), $engine->validate($invalidData, $fieldRules));
}

// ┌──────────────────────────────────────────────────────────────────────────┐
// │  LOGIC                                                                    │
// └──────────────────────────────────────────────────────────────────────────┘

echo "\n═══ Logic Rules ═══\n\n";
check('required',   'hello',  '');
check('not_null',   'hello',  null);
checkRules('nullable', ['nullable', 'email'], null, 'not-an-email');
echo "    ↳ nullable never fails: null skips the field's other rules, any other value meets them (email here)\n";
check('choice',     'editor', 'superadmin', ['choices' => ['admin', 'editor', 'viewer']]);

// The logic rules built in code — they wrap other rules or closures
checkRules('AtLeastOneOfRule', [new AtLeastOneOfRule(new CpfRule(), new CnpjRule())], '529.982.247-25', '123.456');
checkRules('CallbackRule', [new CallbackRule(
    static fn (mixed $v): bool => is_int($v) && $v % 2 === 0,
    errorCode: 'custom.even',
    message:   'The {field} must be even.',
)], 42, 7);
// A composite's parameters reach the rules it wraps: min and max go to LengthRule
checkRules('CompositeRule', [[
    new CompositeRule('custom.username', 'The {field} must be 3 to 20 letters or digits.', new AlphanumericRule(), new LengthRule()),
    ['min' => 3, 'max' => 20],
]], 'walmir42', 'w!');
checkData(
    'ConditionalRule',
    ['document' => [new ConditionalRule(
        static fn (mixed $v, ValidationContext $context): bool => $context->fieldValue('type') === 'company',
        new CnpjRule(),
    )]],
    ['type' => 'company', 'document' => '12.ABC.345/01DE-35'],
    ['type' => 'company', 'document' => '529.982.247-25'],
    'company + CNPJ',
    'company + CPF',
);

// ┌──────────────────────────────────────────────────────────────────────────┐
// │  STRING                                                                   │
// └──────────────────────────────────────────────────────────────────────────┘

echo "\n═══ String Rules ═══\n\n";
check('email',       'walmir@kariricode.org', 'not-an-email');
check('url',         'https://kariricode.org', 'not a url at all');
check('length',      'Hello',                  'Hi',            ['min' => 3, 'max' => 50]);
check('pattern',     'walmir2024',             'has spaces!',   ['pattern' => '/\A[a-z0-9]+\z/']);
check('not_empty',   'value',                  '');
check('alpha',       'Walmir',                 'Walmir42');
check('alphanumeric','Walmir42',               'Walmir-42!');
check('uuid',        'f47ac10b-58cc-4372-a567-0e02b2c3d479', 'not-uuid-at-all');
check('ulid',        '01HQVMF5G3ZE7RZQB79VQP0T3M',           'tooshort');
check('ip',          '203.0.113.42',           '999.0.0.1');
check('json',        '{"key":"value"}',         '{bad json');
check('hostname',    'api.kariricode.org',      '-invalid-host..');
check('slug',        'my-endpoint-v2',          'My Endpoint V2!');
check('starts_with', 'foobar',                  'barfoo',        ['prefix' => 'foo']);
check('ends_with',   'foobar',                  'foobar!',       ['suffix' => 'bar']);

// ┌──────────────────────────────────────────────────────────────────────────┐
// │  NUMERIC                                                                  │
// └──────────────────────────────────────────────────────────────────────────┘

echo "\n═══ Numeric Rules ═══\n\n";
check('range',           50,    200,   ['min' => 0, 'max' => 100]);
check('positive',        1,     0);
check('integer',         42,    3.14);
check('negative',       -1,     0);
check('negative_or_zero', 0,    1);
check('decimal',         9.99,  9.999, ['places' => 2]);

// ┌──────────────────────────────────────────────────────────────────────────┐
// │  COMPARISON                                                               │
// └──────────────────────────────────────────────────────────────────────────┘

echo "\n═══ Comparison Rules ═══\n\n";
check('equal_to',             42,  99, ['expected' => 42]);
check('not_equal_to',          0,  42, ['expected' => 42]);
check('greater_than',         11,   9, ['threshold' => 10]);
check('greater_than_or_equal',10,   9, ['threshold' => 10]);
check('less_than',             9,  11, ['threshold' => 10]);
check('less_than_or_equal',   10,  11, ['threshold' => 10]);
check('between',               5,  10, ['min' => 1, 'max' => 10]); // exclusive: 10 is out

// ┌──────────────────────────────────────────────────────────────────────────┐
// │  DATE                                                                     │
// └──────────────────────────────────────────────────────────────────────────┘

echo "\n═══ Date Rules ═══\n\n";
check('date_format', '2025-01-15', '15/01/2025');
check('date_before', '2024-12-31', '2026-01-01', ['before' => '2025-06-01']);
check('date_after',  '2025-07-01', '2024-01-01', ['after'  => '2025-06-01']);
check('date_between','2025-06-15', '2027-01-01', ['after' => '2025-01-01', 'before' => '2025-12-31']);

// ┌──────────────────────────────────────────────────────────────────────────┐
// │  TYPE                                                                     │
// └──────────────────────────────────────────────────────────────────────────┘

echo "\n═══ Type Rules ═══\n\n";
check('type', 42, 'not-int', ['type' => 'integer']);

// instance_of: use a real object as valid value and a plain string as invalid
check('instance_of', new DateTimeImmutable('2025-01-01'), 'string', ['class' => DateTimeImmutable::class]);

// ┌──────────────────────────────────────────────────────────────────────────┐
// │  COLLECTION                                                               │
// └──────────────────────────────────────────────────────────────────────────┘

echo "\n═══ Collection Rules ═══\n\n";
check('count',      ['a', 'b', 'c'], ['a'],     ['min' => 2, 'max' => 5]);
check('unique',     ['a', 'b', 'c'], ['a', 'a', 'b']);
check('key_exists', ['name' => 'W'], ['age' => 30], ['key' => 'name']);
checkRules('EachRule', [new EachRule(new EmailRule())], ['a@kariricode.org', 'b@kariricode.org'], ['a@kariricode.org', 'nope']);

// ┌──────────────────────────────────────────────────────────────────────────┐
// │  CROSS-FIELD  (use engine with two fields)                                │
// └──────────────────────────────────────────────────────────────────────────┘

echo "\n═══ Cross-Field Rules ═══\n\n";

checkData(
    'same_as',
    ['confirm' => [['same_as', ['other' => 'pass']]]],
    ['pass' => 'abc', 'confirm' => 'abc'],
    ['pass' => 'abc', 'confirm' => 'xyz'],
    'confirm=pass',
    'confirm≠pass',
);

checkData(
    'different_from',
    ['new' => [['different_from', ['other' => 'old']]]],
    ['old' => 'old1', 'new' => 'new2'],
    ['old' => 'same', 'new' => 'same'],
    'new≠old',
    'new=old',
);

checkData(
    'required_with',
    ['coupon' => [['required_with', ['other' => 'discountType']]]],
    ['coupon' => 'PROMO10', 'discountType' => 'pct'],
    ['coupon' => '', 'discountType' => 'pct'],
    'coupon+discountType',
    'missing coupon',
);

checkData(
    'required_without',
    ['phone' => [['required_without', ['other' => 'email']]]],
    ['phone' => '', 'email' => 'w@k.org'],
    ['phone' => '', 'email' => ''],
    'email present',
    'both empty',
);

// ┌──────────────────────────────────────────────────────────────────────────┐
// │  FINANCIAL                                                                │
// └──────────────────────────────────────────────────────────────────────────┘

echo "\n═══ Financial Rules ═══\n\n";
check('luhn', '4539578763621486', '1234567890123456');
check('iban', 'GB82WEST12345698765432', 'INVALIDIBAN000');
check('bic',  'DEUTDEDB',  '12345');   // '12345' — too short, digits in bank code → fails

// ┌──────────────────────────────────────────────────────────────────────────┐
// │  BRAZILIAN                                                                │
// └──────────────────────────────────────────────────────────────────────────┘

echo "\n═══ Brazilian Rules ═══\n\n";
check('cpf',  '529.982.247-25', '111.111.111-11');
check('cnpj', '11.222.333/0001-81', '00.000.000/0000-00');
check('cep',  '60820-210',     '00000-00X');
check('pis',  '12345678919',   '00000000000');

// ┌──────────────────────────────────────────────────────────────────────────┐
// │  Summary                                                                  │
// └──────────────────────────────────────────────────────────────────────────┘

$aliases     = $engine->registry->aliases();                              // what the registry ships
$uncovered   = array_values(array_diff($aliases, array_keys($covered)));   // aliases never exercised
$builtInCode = array_values(array_diff(array_keys($covered), $aliases));   // the rules built in code

echo PHP_EOL;
echo "═══════════════════════════════════════════════════════\n";
printf("  Checks passed : %d\n", $passed);
printf("  Checks failed : %d\n", $failed);
printf("  Rules covered : %d (%d of %d aliases + %d built in code)\n", count($covered), count($aliases) - count($uncovered), count($aliases), count($builtInCode));
echo "═══════════════════════════════════════════════════════\n";

if ($uncovered !== []) {
    printf("❌ Aliases never exercised: %s\n", implode(', ', $uncovered));
}

if ($failed > 0 || $uncovered !== []) {
    echo "❌ Some checks failed — review output above.\n\n";
    exit(1);
}

printf("✅ All %d rules exercised — %d aliases + %d built in code (%s)!\n\n", count($covered), count($aliases), count($builtInCode), implode(', ', $builtInCode));
