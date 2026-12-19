<?php

declare(strict_types=1);

/**
 * Example 01 — User Registration Form Validation
 *
 * Real-world scenario: validating data coming from an HTTP form submission
 * (sign-up page) before creating a user account in the database.
 *
 * !! PARAMETER REFERENCE (confirmed from implementations — kariricode/validator 3.0):
 *
 *  required      : no params — fails for null, '' or whitespace only, and []; 0, "0" and false pass
 *  email         : no params — FILTER_VALIDATE_EMAIL syntax (at most 254 characters)
 *  length        : 'min'(int), 'max'(int), at least one — UTF-8 character count, inclusive
 *  pattern       : 'pattern'(string PCRE with delimiters) — must match; anchor whole-value formats with \A and \z
 *  not_empty     : no params — a string with at least one non-whitespace character
 *  alpha         : no params — Unicode letters only ('José' passes, 'Silva2' fails)
 *  alphanumeric  : no params — Unicode letters and digits only
 *  url           : 'schemes'(list<string>, default ['http', 'https']) — valid URL with an allowed scheme
 *  choice        : 'choices'(non-empty list) — value must be identical (===) to one of the options
 *
 * Run: php examples/01-user-registration.php
 */

require_once __DIR__ . '/../vendor/autoload.php';

use KaririCode\PropertyInspector\Core\ReflectionPropertyInspector;
use KaririCode\Validator\Attribute\Validate;
use KaririCode\Validator\Core\AttributeValidator;
use KaririCode\Validator\Core\ValidatorEngine;
use KaririCode\Validator\Core\Result\ValidationResult;

// ── DTO ──────────────────────────────────────────────────────────────────────

/**
 * User registration DTO — each property declares its validation rules
 * via #[Validate] attributes using the registered alias names.
 */
final class UserRegistrationInput
{
    /**
     * required → must not be null, blank or []
     * not_empty → must contain a non-whitespace character
     * length  → 2 ≤ name ≤ 80 characters
     * alpha   → Unicode letters only (accents allowed; no digits, spaces or symbols)
     */
    #[Validate('required', 'not_empty', ['length', ['min' => 2, 'max' => 80]], 'alpha')]
    public string $firstName = '';

    #[Validate('required', 'not_empty', ['length', ['min' => 2, 'max' => 80]], 'alpha')]
    public string $lastName = '';

    /**
     * required → must be present
     * email → must be a valid address: local@domain.tld
     * length → max 150 chars (common DB column limit)
     */
    #[Validate('required', 'email', ['length', ['max' => 150]])]
    public string $email = '';

    /**
     * required → must be present
     * length → 8 .. 72 chars (72: the bcrypt input limit)
     * pattern → must contain ≥1 digit (unanchored on purpose: "contains")
     */
    #[Validate('required', ['length', ['min' => 8, 'max' => 72]], ['pattern', ['pattern' => '/\d/']])]
    public string $password = '';

    /**
     * url → a valid URL whose scheme is http or https (the default 'schemes');
     *       ftp://, javascript: and file: URLs fail
     */
    #[Validate('url')]
    public string $website = '';

    /**
     * choice → must be one of the declared roles
     */
    #[Validate(['choice', ['choices' => ['admin', 'editor', 'viewer']]])]
    public string $role = '';

    public function __construct(
        string $firstName,
        string $lastName,
        string $email,
        string $password,
        string $website,
        string $role,
    ) {
        $this->firstName = $firstName;
        $this->lastName  = $lastName;
        $this->email     = $email;
        $this->password  = $password;
        $this->website   = $website;
        $this->role      = $role;
    }
}

// ── Setup ─────────────────────────────────────────────────────────────────────

// The engine comes with the 52 built-in aliases. AttributeValidator reads the
// #[Validate] attributes through the kariricode/contract PropertyInspector
// port, implemented by kariricode/property-inspector's
// ReflectionPropertyInspector (it caches the reflection per class).
// ValidatorServiceProvider binds both in a kariricode/contract container.
$validator = new AttributeValidator(new ValidatorEngine(), new ReflectionPropertyInspector());

// ── Helper ────────────────────────────────────────────────────────────────────

function printResult(string $label, ValidationResult $result): void
{
    $valid = $result->isValid();
    echo "\n─── {$label} " . str_repeat('─', max(1, 55 - strlen($label))) . "\n";
    echo '  valid  : ' . ($valid ? '✅ true' : '❌ false') . PHP_EOL;
    if (! $valid) {
        // ValidationError: field, errorCode (stable, e.g. 'string.email'), message, parameters
        foreach ($result->errors as $err) {
            printf("  ✗ %-14s %s [%s]\n", $err->field . ':', $err->message, $err->errorCode);
        }
    }
    echo PHP_EOL;
}

// ┌──────────────────────────────────────────────────────────────────────────┐
// │  SCENARIO A — all fields valid                                           │
// └──────────────────────────────────────────────────────────────────────────┘

$valid = new UserRegistrationInput(
    firstName: 'Walmir',
    lastName:  'Silva',
    email:     'walmir@kariricode.org',
    password:  'Secure123',
    website:   'https://kariricode.org',
    role:      'editor',
);

$result = $validator->validate($valid);
printResult('Scenario A — valid registration', $result);
assert($result->isValid(), 'A: all valid input should pass');

// ┌──────────────────────────────────────────────────────────────────────────┐
// │  SCENARIO B — multiple simultaneous errors                               │
// └──────────────────────────────────────────────────────────────────────────┘

$invalid = new UserRegistrationInput(
    firstName: 'W',           // too short (< 2 chars alpha)
    lastName:  '123Silva',    // contains digits → alpha fails
    email:     'not-an-email',
    password:  'short',       // < 8 chars and no digit
    website:   'ftp://wrong', // not http(s)
    role:      'superuser',   // not in choices
);

$result = $validator->validate($invalid);
printResult('Scenario B — multiple errors', $result);
assert(! $result->isValid(), 'B: invalid input must fail');
// Check that errors exist for the specific expected fields
$errorFields = $result->failedFields();
assert(in_array('firstName', $errorFields, true), 'B: firstName error expected');
assert(in_array('email',     $errorFields, true), 'B: email error expected');
assert(in_array('role',      $errorFields, true), 'B: role error expected');
// Collect-all: every failing rule of a field is reported, not only the first
assert(count($result->errorsFor('password')) === 2, 'B: password breaks length and pattern');

// ┌──────────────────────────────────────────────────────────────────────────┐
// │  SCENARIO C — boundary: minimum-length strings                           │
// └──────────────────────────────────────────────────────────────────────────┘

$boundary = new UserRegistrationInput(
    firstName: 'Jo',          // exactly 2 — minimum allowed
    lastName:  'Gu',          // exactly 2 — minimum allowed
    email:     'a@b.io',
    password:  'Pass1234',    // exactly 8 — minimum allowed
    website:   'https://a.io',
    role:      'viewer',
);

$result = $validator->validate($boundary);
printResult('Scenario C — boundary valid', $result);
assert($result->isValid(), 'C: boundary-minimum values should pass');

echo "═══════════════════════════════════════════════════════\n";
echo "✅ Example 01 — User Registration validation complete!\n";
echo "═══════════════════════════════════════════════════════\n\n";
