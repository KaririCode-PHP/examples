<?php

declare(strict_types=1);

/**
 * Example 01 — User Registration Form Sanitization
 *
 * Real-world scenario: sanitizing data coming from an HTTP form submission
 * before persisting to the database.
 *
 * AttributeSanitizer::sanitize() never modifies the DTO it receives: it returns
 * a SanitizedObject with a sanitized copy (->object) and the SanitizationResult
 * that records every change (->result).
 *
 * !! PARAMETER REFERENCE (confirmed from implementations, kariricode/sanitizer 2.0):
 *
 *  trim          : 'characters' (string, default " \t\n\r\0\x0B") — strips both ends
 *  capitalize    : no params — first letter of each word upper case, the rest lower case
 *  lower_case    : no params — converts the entire string to lowercase (UTF-8)
 *  upper_case    : no params — converts the entire string to uppercase (UTF-8)
 *  email_filter  : no params — lower-cases, then FILTER_SANITIZE_EMAIL: removes whitespace
 *                  anywhere and every character an address cannot hold (ASCII only)
 *  digits_only   : no params — strips everything except 0-9
 *  normalize_whitespace: no params — collapses every whitespace run (\r\n, tabs, Unicode
 *                  spaces) to a single space and trims the ends
 *  truncate      : 'max' (int, default 255), 'suffix' (string, default '...')
 *                  — a longer string is cut to exactly max characters, suffix included
 *
 * Run: php examples/01-user-registration.php
 */

require_once __DIR__ . '/../vendor/autoload.php';

use App\Support\Check;
use KaririCode\PropertyInspector\Core\ReflectionChangeApplier;
use KaririCode\PropertyInspector\Core\ReflectionPropertyInspector;
use KaririCode\Sanitizer\Attribute\Sanitize;
use KaririCode\Sanitizer\Core\AttributeSanitizer;
use KaririCode\Sanitizer\Core\SanitizerEngine;

// ── DTO ──────────────────────────────────────────────────────────────────────

final class UserRegistrationDto
{
    /**
     * trim → removes surrounding whitespace
     * capitalize → "walmir" → "Walmir"
     */
    #[Sanitize('trim', 'capitalize')]
    public string $firstName = '';

    #[Sanitize('trim', 'capitalize')]
    public string $lastName = '';

    /**
     * trim → strips spaces
     * lower_case → "WALMIR@..." → "walmir@..."
     * email_filter → keeps only what FILTER_SANITIZE_EMAIL allows (letters, digits and
     *                !#$%&'*+-=?^_`{|}~@.[]); it also lower-cases and drops whitespace
     *                anywhere, so on its own it would clean this input too
     */
    #[Sanitize('trim', 'lower_case', 'email_filter')]
    public string $email = '';

    /**
     * digits_only → strips every non-digit character
     * "+55 (88) 9.9999-8888" → "5588999998888"
     */
    #[Sanitize('digits_only')]
    public string $phone = '';

    /**
     * trim → removes surrounding whitespace
     * normalize_whitespace → collapses \r\n and multiple spaces to single space
     * truncate → max: 150 cuts the string to at most 150 characters
     */
    #[Sanitize('trim', 'normalize_whitespace', ['truncate', ['max' => 150]])]
    public string $bio = '';

    public function __construct(
        string $firstName,
        string $lastName,
        string $email,
        string $phone,
        string $bio,
    ) {
        $this->firstName = $firstName;
        $this->lastName  = $lastName;
        $this->email     = $email;
        $this->phone     = $phone;
        $this->bio       = $bio;
    }
}

// ── Dirty input simulating a form POST ───────────────────────────────────────

$dto = new UserRegistrationDto(
    firstName: '  walmir   ',
    lastName:  '   SILVA  ',
    email:     '  WALMIR@KARIRICODE.ORG  ',
    phone:     '+55 (88) 9.9999-8888',
    bio:       "PHP   developer.\r\nPHP lead at KaririCode.   Loves   clean   code.",
);

// ── Sanitize ─────────────────────────────────────────────────────────────────

// The engine runs the rules. The kariricode/property-inspector inspector reads #[Sanitize],
// and its applier writes the results into a copy.
$sanitizer = new AttributeSanitizer(
    new SanitizerEngine(),
    new ReflectionPropertyInspector(),
    new ReflectionChangeApplier(),
);

$sanitized = $sanitizer->sanitize($dto);

/** @var UserRegistrationDto $clean */
$clean = $sanitized->object;   // the sanitized copy; $dto keeps the raw input

// ── Print result ─────────────────────────────────────────────────────────────

echo "\n═══ User Registration Form Sanitization ════════════════════════\n";
printf("  firstName : '%s'\n", $clean->firstName);  // 'Walmir'
printf("  lastName  : '%s'\n", $clean->lastName);   // 'Silva'
printf("  email     : '%s'\n", $clean->email);      // 'walmir@kariricode.org'
printf("  phone     : '%s'\n", $clean->phone);      // '5588999998888' (digits only)
printf("  bio       : '%s'\n", $clean->bio);        // normalized, no double spaces or \r\n
echo "─────────────────────────────────────────────────────────────────\n";
printf("  original  : '%s' (the DTO passed in is never modified)\n", $dto->firstName);
printf("  changes   : %d, in %s\n", $sanitized->result->modificationCount(), implode(', ', $sanitized->result->modifiedFields()));
echo "═════════════════════════════════════════════════════════════════\n";

Check::that($clean->firstName === 'Walmir',               "firstName should be 'Walmir'");
Check::that($clean->lastName  === 'Silva',                "lastName should be 'Silva'");
Check::that($clean->email     === 'walmir@kariricode.org', "email should be lowercased");
Check::that($clean->phone     === '5588999998888',         "phone should be digits only");
Check::that($clean->bio       === 'PHP developer. PHP lead at KaririCode. Loves clean code.', "bio normalized");
Check::that($dto->firstName   === '  walmir   ',           "the original DTO should be untouched");
Check::that($sanitized->result->modifiedFields() === ['firstName', 'lastName', 'email', 'phone', 'bio'], "every field changed");
Check::that($sanitized->result->modificationCount() === 8, "8 rule changes recorded (rules that changed nothing record nothing)");

echo "\n✅ All assertions passed!\n\n";
