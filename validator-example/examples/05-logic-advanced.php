<?php

declare(strict_types=1);

/**
 * Example 05 — Advanced Logic: Groups, Programmatic Engine, Custom Rules
 *
 * Real-world scenario: a multi-step checkout form where different validation
 * groups apply at each step, combined with custom callback rules and
 * programmatic engine usage without PHP Attributes.
 *
 * !! PARAMETER REFERENCE (confirmed from implementations — kariricode/validator 3.0):
 *
 *  ValidationGroup attribute:
 *    #[ValidationGroup(string ...$groups)] — property belongs to the named validation group(s)
 *    validate($dto, group: 'name') runs the properties of that group plus those
 *    without #[ValidationGroup]; validate($dto) runs every property.
 *
 *  not_null     : no params — value must not be null ('' and [] are allowed)
 *  nullable     : no params — always passes; when the value is null the engine skips the field's other rules
 *  equal_to     : 'expected'(mixed, null included) — value must === expected
 *  not_equal_to : 'expected'(mixed) — value must !== expected
 *  greater_than_or_equal : 'threshold'(number) — value >= threshold
 *  less_than_or_equal    : 'threshold'(number) — value <= threshold
 *  negative              : no params — value < 0
 *  negative_or_zero      : no params — value ≤ 0
 *  instance_of  : 'class'(string FQCN of an existing class, interface or enum) — value instanceof class
 *  json         : no params — string must be valid JSON (json_validate())
 *  uuid         : no params — 8-4-4-4-12 hexadecimal digits, any case, any version
 *  ulid         : no params — ULID (26 Crockford base32 characters, first one 0–7)
 *  ip           : 'version'(4 or 6, optional) — valid IPv4 or IPv6 address
 *  hostname     : no params — valid hostname (RFC 1123): labels of 1–63 [A-Za-z0-9-], no hyphen at either end
 *
 *  Engine API (no Attributes):
 *    $engine->validate($data, $fieldRules, group: 'partial')
 *
 *  Custom / Programmatic rules (built in code — they wrap closures or other rules):
 *    CallbackRule(Closure, errorCode, message) | CompositeRule(errorCode, message, ValidationRule ...)
 *    ConditionalRule(Closure condition, ValidationRule) | AtLeastOneOfRule(ValidationRule ...)
 *    EachRule(ValidationRule)
 *    Pass the instance directly in the fieldRules array, or register it under an
 *    alias of your own: $engine->registry->register('even_positive', $rule).
 *
 * Run: php examples/05-logic-advanced.php
 */

require_once __DIR__ . '/../vendor/autoload.php';

use KaririCode\PropertyInspector\Core\ReflectionPropertyInspector;
use KaririCode\Validator\Attribute\Validate;
use KaririCode\Validator\Attribute\ValidationGroup;
use KaririCode\Validator\Contract\ValidationContext;
use KaririCode\Validator\Core\AttributeValidator;
use KaririCode\Validator\Core\ValidatorEngine;
use KaririCode\Validator\Core\Result\ValidationResult;
use KaririCode\Validator\Core\Rule\Collection\EachRule;
use KaririCode\Validator\Core\Rule\Logic\AtLeastOneOfRule;
use KaririCode\Validator\Core\Rule\Logic\CallbackRule;
use KaririCode\Validator\Core\Rule\Logic\CompositeRule;
use KaririCode\Validator\Core\Rule\Logic\ConditionalRule;
use KaririCode\Validator\Core\Rule\Logic\RequiredRule;
use KaririCode\Validator\Core\Rule\String\EmailRule;
use KaririCode\Validator\Core\Rule\String\UrlRule;

// ── Setup ─────────────────────────────────────────────────────────────────────

$validator = new AttributeValidator(new ValidatorEngine(), new ReflectionPropertyInspector());

function printResult05(string $label, ValidationResult $result): void
{
    $valid = $result->isValid();
    echo "\n─── {$label} " . str_repeat('─', max(1, 55 - strlen($label))) . "\n";
    echo '  valid  : ' . ($valid ? '✅ true' : '❌ false') . PHP_EOL;
    if (! $valid) {
        // messages(): field => list of resolved messages, fields in the order they failed
        foreach ($result->messages() as $field => $messages) {
            foreach ($messages as $message) {
                printf("  ✗ %-20s %s\n", $field . ':', $message);
            }
        }
    }
    echo PHP_EOL;
}

// ┌──────────────────────────────────────────────────────────────────────────┐
// │  PART 1 — Validation Groups (multi-step checkout)                         │
// └──────────────────────────────────────────────────────────────────────────┘

echo "═══ Part 1 — Validation Groups ═══\n";

/**
 * Checkout DTO with two validation groups:
 *   'contact' → validated at step 1
 *   'payment' → validated at step 2
 */
final class CheckoutInput
{
    // ── Step 1: Contact ───────────────────────────────────────────────────
    #[ValidationGroup('contact', 'payment')]
    #[Validate('required', 'email')]
    public string $email = '';

    #[ValidationGroup('contact')]
    #[Validate('required', ['length', ['min' => 2, 'max' => 80]])]
    public string $firstName = '';

    #[ValidationGroup('contact')]
    #[Validate('required', ['length', ['min' => 2, 'max' => 80]])]
    public string $lastName = '';

    // ── Step 2: Payment ───────────────────────────────────────────────────
    #[ValidationGroup('payment')]
    #[Validate('required', 'luhn', ['length', ['min' => 13, 'max' => 19]])]
    public string $cardNumber = '';

    #[ValidationGroup('payment')]
    #[Validate('required', ['pattern', ['pattern' => '/\A(0[1-9]|1[0-2])\/\d{2}\z/']])]
    public string $cardExpiry = '';

    public function __construct(
        string $email,
        string $firstName,
        string $lastName,
        string $cardNumber,
        string $cardExpiry,
    ) {
        $this->email      = $email;
        $this->firstName  = $firstName;
        $this->lastName   = $lastName;
        $this->cardNumber = $cardNumber;
        $this->cardExpiry = $cardExpiry;
    }
}

// Step 1: Only 'contact' group — payment fields not validated yet
$checkout = new CheckoutInput(
    email:      'walmir@kariricode.org',
    firstName:  'Walmir',
    lastName:   'Silva',
    cardNumber: '',      // ignored in 'contact' group
    cardExpiry: '',      // ignored in 'contact' group
);

$result = $validator->validate($checkout, group: 'contact');
printResult05('Group contact — step 1 (payment fields blank)', $result);
assert($result->isValid(), 'Group contact: should pass even with blank card fields');

// Without a group every property is validated: the blank card fields fail
$result = $validator->validate($checkout);
printResult05('No group — every property (card still blank)', $result);
assert($result->failedFields() === ['cardNumber', 'cardExpiry'], 'No group: every property is validated');

// Step 2: Only 'payment' group — email (in both groups) and the card fields;
// the name fields are skipped
$checkout->cardNumber = '4539578763621486';
$checkout->cardExpiry = '08/27';

$result = $validator->validate($checkout, group: 'payment');
printResult05('Group payment — step 2 (card filled)', $result);
assert($result->isValid(), 'Group payment: valid card should pass');

// Bad card in payment group
$badCard           = clone $checkout;
$badCard->cardNumber = '4539578763621487'; // the card above with its check digit changed — fails Luhn
$result = $validator->validate($badCard, group: 'payment');
printResult05('Group payment — bad card number', $result);
assert(! $result->isValid(), 'Group payment: bad Luhn should fail');

// ┌──────────────────────────────────────────────────────────────────────────┐
// │  PART 2 — Engine API + Advanced String & Comparison Rules                 │
// └──────────────────────────────────────────────────────────────────────────┘

echo "═══ Part 2 — Engine API: uuid / ulid / ip / hostname / json ═══\n";

$engine = new ValidatorEngine();

$data = [
    'requestId'  => 'f47ac10b-58cc-4372-a567-0e02b2c3d479', // UUID v4
    'correlId'   => '01HQVMF5G3ZE7RZQB79VQP0T3M',            // ULID (26 chars)
    'clientIp'   => '203.0.113.42',                            // valid IPv4 (TEST-NET-3)
    'callbackUrl' => 'callback.kariricode.org',                // valid hostname
    'metadata'   => '{"env":"prod","version":"3.1.0"}',        // valid JSON
];

$result = $engine->validate($data, [
    'requestId'   => ['uuid'],
    'correlId'    => ['ulid'],
    'clientIp'    => ['ip'],
    'callbackUrl' => ['hostname'],
    'metadata'    => ['json'],
]);

echo "\n─── Network fields validation ─────────────────────────────────────────────\n";
foreach ($data as $k => $v) {
    $fieldOk = $result->errorsFor($k) === [];
    printf("  %-14s %-42s %s\n", $k . ':', mb_substr((string) $v, 0, 40), $fieldOk ? '✅' : '❌');
}
assert($result->isValid(), 'Network fields: all should pass');

// Bad values
$badNet = [
    'requestId'   => 'not-a-uuid',
    'correlId'    => 'tooshort',
    'clientIp'    => '999.0.0.1',
    'callbackUrl' => '-invalid-..',
    'metadata'    => '{bad json',
];
$result2 = $engine->validate($badNet, [
    'requestId'   => ['uuid'],
    'correlId'    => ['ulid'],
    'clientIp'    => ['ip'],
    'callbackUrl' => ['hostname'],
    'metadata'    => ['json'],
]);
echo "\n─── Bad network fields ────────────────────────────────────────────────────\n";
foreach ($badNet as $k => $v) {
    $fieldOk = $result2->errorsFor($k) === [];
    printf("  %-14s %-20s %s\n", $k . ':', $v, ! $fieldOk ? '✅ (correctly invalid)' : '❌');
}
assert(! $result2->isValid(), 'Network fields bad: should fail');
assert($result2->errorCount() === 5, 'Network fields bad: every field fails');

// ┌──────────────────────────────────────────────────────────────────────────┐
// │  PART 3 — Programmatic Rules (CallbackRule, CompositeRule, etc.)          │
// └──────────────────────────────────────────────────────────────────────────┘

echo "\n═══ Part 3 — Programmatic Rules (no Attributes) ═══\n";

$engine2 = new ValidatorEngine();

// ── CallbackRule ──────────────────────────────────────────────────────────────
// A closure that acts as an inline validation rule; only a return of exactly
// true passes. The error code and the message are yours.

$isEvenPositive = new CallbackRule(
    fn (mixed $v): bool => is_int($v) && $v > 0 && $v % 2 === 0,
    errorCode: 'not_even_positive',
    message:   'The {field} must be an even positive integer.',
);

$result = $engine2->validate(['quantity' => 4], ['quantity' => [$isEvenPositive]]);
echo "\n─── CallbackRule — even positive integer ─────────────────────────────────\n";
echo '  quantity 4  : ' . ($result->isValid() ? '✅' : '❌') . PHP_EOL;
assert($result->isValid(), 'Callback: 4 is even positive');

$result = $engine2->validate(['quantity' => 3], ['quantity' => [$isEvenPositive]]);
echo '  quantity 3  : ' . (! $result->isValid() ? '✅ (correctly invalid)' : '❌') . PHP_EOL;
echo '                ' . $result->firstErrorFor('quantity')?->message . ' [' . $result->firstErrorFor('quantity')?->errorCode . ']' . PHP_EOL;
assert(! $result->isValid(), 'Callback: 3 is odd — should fail');
assert($result->firstErrorFor('quantity')?->errorCode === 'not_even_positive', 'Callback: reports its own error code');

// Registered under an alias of your own, the rule is used like a built-in one
$engine2->registry->register('even_positive', $isEvenPositive);
$result = $engine2->validate(['quantity' => 8], ['quantity' => ['required', 'even_positive']]);
echo '  quantity 8  : ' . ($result->isValid() ? '✅' : '❌') . " (alias 'even_positive')" . PHP_EOL;
assert($result->isValid(), 'Callback: the registered alias works like a built-in one');

// ── CompositeRule ─────────────────────────────────────────────────────────────
// CompositeRule(errorCode, message, ValidationRule ...$rules)
// AND-composes multiple rules — all must pass for composite to pass,
// and a failure is reported once, with the composite's own code and message.

$composite = new CompositeRule(
    'contact_invalid',
    'The {field} must be a non-empty valid email address.',
    new RequiredRule(),
    new EmailRule(),
);

$resultC = $engine2->validate(
    ['contact' => 'walmir@kariricode.org'],
    ['contact' => [$composite]],
);
echo "\n─── CompositeRule — required + email ─────────────────────────────────────\n";
echo '  valid email   : ' . ($resultC->isValid() ? '✅' : '❌') . PHP_EOL;
assert($resultC->isValid(), 'Composite: valid email should pass');

$resultC2 = $engine2->validate(
    ['contact' => ''],
    ['contact' => [$composite]],
);
echo '  empty contact : ' . (! $resultC2->isValid() ? '✅ (correctly invalid)' : '❌') . PHP_EOL;
assert(! $resultC2->isValid(), 'Composite: empty contact should fail');
assert($resultC2->errorCount() === 1 && $resultC2->errors[0]->errorCode === 'contact_invalid', 'Composite: one error, its own code');


// ── ConditionalRule ───────────────────────────────────────────────────────────
// Only runs the inner rule when the condition closure returns true; otherwise
// it passes. When the inner rule fails, the inner rule's own error is reported.
// Condition receives: (mixed $value, ValidationContext $context)
// The context carries the whole input under validation: $context->fieldValue()
// reads a sibling field by its dotted path, so a condition can test the value
// itself or another field.

// Scenario: token field is required only when it is a string
//           (the engine calls: condition($value, $context))
$requiresNonEmpty = fn (mixed $v, ValidationContext $ctx): bool => is_string($v);
$tokenIfString    = new ConditionalRule($requiresNonEmpty, new RequiredRule());

$ctx = ['authToken' => 'secret-admin-token'];
$r   = $engine2->validate($ctx, ['authToken' => [$tokenIfString]]);
echo "\n─── ConditionalRule — required when value is a string ────────────────────\n";
echo '  token string non-empty  : ' . ($r->isValid() ? '✅' : '❌') . PHP_EOL;
assert($r->isValid(), 'Conditional: string non-empty token passes');

$ctxEmpty = ['authToken' => ''];
$r2 = $engine2->validate($ctxEmpty, ['authToken' => [$tokenIfString]]);
echo '  token string empty      : ' . (! $r2->isValid() ? '✅ (correctly invalid)' : '❌') . PHP_EOL;
assert(! $r2->isValid(), 'Conditional: string but empty token fails required');

$ctxNull = ['authToken' => null];
$r3 = $engine2->validate($ctxNull, ['authToken' => [$tokenIfString]]);
echo '  token null (skip)       : ' . ($r3->isValid() ? '✅ (condition false — skipped)' : '❌') . PHP_EOL;
assert($r3->isValid(), 'Conditional: null is not a string — rule skipped → passes');

// Scenario: the token is required only for admins — a cross-field condition
$adminOnly = new ConditionalRule(
    static fn (mixed $v, ValidationContext $ctx): bool => $ctx->fieldValue('role') === 'admin',
    new RequiredRule(),
);

echo "\n─── ConditionalRule — required when role is admin ────────────────────────\n";
$r4 = $engine2->validate(['role' => 'admin', 'authToken' => ''], ['authToken' => [$adminOnly]]);
echo '  admin without token     : ' . (! $r4->isValid() ? '✅ (correctly invalid)' : '❌') . PHP_EOL;
assert(! $r4->isValid(), 'Conditional: an admin needs a token');

$r5 = $engine2->validate(['role' => 'viewer', 'authToken' => ''], ['authToken' => [$adminOnly]]);
echo '  viewer without token    : ' . ($r5->isValid() ? '✅ (condition false — skipped)' : '❌') . PHP_EOL;
assert($r5->isValid(), 'Conditional: a viewer needs no token');

// ── AtLeastOneOfRule ──────────────────────────────────────────────────────────
// AtLeastOneOfRule(ValidationRule ...$rules) — variadic args, not an array
// Passes if ANY of the provided rules passes (OR logic)

$atLeastOne = new AtLeastOneOfRule(
    new EmailRule(),
    new UrlRule(),
);

echo "\n─── AtLeastOneOfRule — email OR url ──────────────────────────────────────\n";
foreach (['walmir@kariricode.org' => true, 'https://kariricode.org' => true, 'neither-email-nor-url' => false] as $val => $expected) {
    $r    = $engine2->validate(['contact' => $val], ['contact' => [$atLeastOne]]);
    $icon = $r->isValid() === $expected ? ($expected ? '✅' : '✅ (correctly invalid)') : '❌ UNEXPECTED';
    printf("  %-35s %s\n", $val, $icon);
    assert($r->isValid() === $expected, "AtLeastOneOf: unexpected result for {$val}");
}

// ── EachRule ──────────────────────────────────────────────────────────────────
// EachRule(ValidationRule $innerRule) — applies one rule to every item of an
// array (an empty array passes) and reports a single error for the field.

$eachEmail = new EachRule(new EmailRule());

echo "\n─── EachRule — every backup e-mail ───────────────────────────────────────\n";
$r = $engine2->validate(['backupEmails' => ['ana@kariricode.org', 'bia@kariricode.org']], ['backupEmails' => [$eachEmail]]);
echo '  all items valid  : ' . ($r->isValid() ? '✅' : '❌') . PHP_EOL;
assert($r->isValid(), 'Each: every item is an e-mail');

$r = $engine2->validate(['backupEmails' => ['ana@kariricode.org', 'not-an-email']], ['backupEmails' => [$eachEmail]]);
echo '  one item invalid : ' . (! $r->isValid() ? '✅ (correctly invalid)' : '❌') . PHP_EOL;
assert(! $r->isValid(), 'Each: one bad item fails the field');

echo PHP_EOL;
echo "═══════════════════════════════════════════════════════\n";
echo "✅ Example 05 — Logic & Advanced validation complete!\n";
echo "═══════════════════════════════════════════════════════\n\n";
