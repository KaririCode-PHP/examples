<?php

declare(strict_types=1);

/**
 * Example 03 — Brazilian Documents & Address (CPF, CNPJ, CEP)
 *
 * Real-world scenario: formatting Brazilian government IDs and postal codes
 * coming from APIs, imports, or user input.
 *
 * !! PARAMETER REFERENCE (confirmed from implementations, kariricode/sanitizer 2.0):
 *
 *  digits_only : no params — strips everything except 0-9
 *  format_cpf  : no params — exactly 11 digits once the rest is removed → 999.999.999-99;
 *                anything else comes back unchanged
 *                ℹ️ it removes the mask itself: digits_only first is optional (and harmless)
 *  format_cnpj : no params — keeps letters and digits, upper-cases the letters; 12 characters
 *                [0-9A-Z] then 2 digits → AA.AAA.AAA/AAAA-99 — numeric CNPJs and the
 *                alphanumeric ones of IN RFB nº 2.229/2024 (issued from July 2026)
 *                ⚠️ PIPELINE ORDER: NEVER run digits_only before format_cnpj — it deletes
 *                   the letters, and the formatter then leaves what remains unformatted
 *  format_cep  : no params — exactly 8 digits once the rest is removed → 99999-999
 *                ℹ️ like format_cpf, it removes the mask itself
 *  trim        : 'characters' (string, default " \t\n\r\0\x0B") — strips surrounding whitespace
 *  capitalize  : no params — capitalizes each word
 *  upper_case  : no params — converts to FULL UPPERCASE
 *
 *  The formatters do not check the verification digits: validate the sanitized
 *  value with kariricode/validator (cpf, cnpj, cep).
 *
 * Run: php examples/03-brazilian-documents.php
 */

require_once __DIR__ . '/../vendor/autoload.php';

use App\Support\Check;
use KaririCode\PropertyInspector\Core\ReflectionChangeApplier;
use KaririCode\PropertyInspector\Core\ReflectionPropertyInspector;
use KaririCode\Sanitizer\Attribute\Sanitize;
use KaririCode\Sanitizer\Core\AttributeSanitizer;
use KaririCode\Sanitizer\Core\SanitizerEngine;

// ── DTOs ─────────────────────────────────────────────────────────────────────

final class IndividualDto
{
    /**
     * digits_only → strips mask first: "529.982.247-25" → "52998224725"
     * format_cpf  → re-formats: "52998224725" → "529.982.247-25"
     * Both directions (formatted input OR raw digits) work correctly.
     */
    #[Sanitize('digits_only', 'format_cpf')]
    public string $cpf = '';

    #[Sanitize('trim', 'capitalize')]
    public string $name = '';

    /**
     * digits_only → strips mask: "63.050-210" → "63050210"
     * format_cep  → re-formats: "63050210" → "63050-210"
     */
    #[Sanitize('digits_only', 'format_cep')]
    public string $postalCode = '';

    public function __construct(string $cpf, string $name, string $postalCode)
    {
        $this->cpf        = $cpf;
        $this->name       = $name;
        $this->postalCode = $postalCode;
    }
}

final class CompanyDto
{
    /**
     * format_cnpj alone: it removes the separators, keeps letters and digits,
     * upper-cases the letters and formats:
     *   "11222333000181"     → "11.222.333/0001-81"  (numeric CNPJ)
     *   "12.abc.345/01de-35" → "12.ABC.345/01DE-35"  (alphanumeric CNPJ)
     * digits_only first would turn "12.abc.345/01de-35" into "123450135".
     */
    #[Sanitize('format_cnpj')]
    public string $cnpj = '';

    /** upper_case → "kariricode framework ltda" → "KARIRICODE FRAMEWORK LTDA" */
    #[Sanitize('trim', 'upper_case')]
    public string $tradeName = '';

    #[Sanitize('digits_only', 'format_cep')]
    public string $postalCode = '';

    public function __construct(string $cnpj, string $tradeName, string $postalCode)
    {
        $this->cnpj       = $cnpj;
        $this->tradeName  = $tradeName;
        $this->postalCode = $postalCode;
    }
}

// ── Sanitize ─────────────────────────────────────────────────────────────────

// sanitize() returns a SanitizedObject; ->object is the sanitized copy
$engine    = new SanitizerEngine();
$sanitizer = new AttributeSanitizer($engine, new ReflectionPropertyInspector(), new ReflectionChangeApplier());

$person = new IndividualDto(
    cpf:        '529.982.247-25',   // formatted input — digits_only strips mask first
    name:       '  walmir silva  ',
    postalCode: '63.050-210',
);
/** @var IndividualDto $person */
$person = $sanitizer->sanitize($person)->object;

$company = new CompanyDto(
    cnpj:      '11222333000181',   // raw digits input — both work
    tradeName: '  kariricode framework ltda  ',
    postalCode: '63050210',
);
/** @var CompanyDto $company */
$company = $sanitizer->sanitize($company)->object;

$newCompany = new CompanyDto(
    cnpj:      '12.abc.345/01de-35',   // alphanumeric CNPJ, typed in lower case
    tradeName: '  cariri tech ltda  ',
    postalCode: '63100-000',
);
/** @var CompanyDto $newCompany */
$newCompany = $sanitizer->sanitize($newCompany)->object;

// ⚠️ The 1.x pipeline, digits_only → format_cnpj, applied to the alphanumeric CNPJ
$digitsFirst = $engine->sanitize(
    ['cnpj' => '12.abc.345/01de-35'],
    ['cnpj' => ['digits_only', 'format_cnpj']],
)->get('cnpj');

// ── Print result ─────────────────────────────────────────────────────────────

echo "\n═══ Brazilian Documents ════════════════════════════════════════\n";
printf("  Person CPF         : %s\n", $person->cpf);        // 529.982.247-25
printf("  Person Name        : %s\n", $person->name);        // Walmir Silva
printf("  Person CEP         : %s\n", $person->postalCode);  // 63050-210
echo "\n";
printf("  Company CNPJ       : %s\n", $company->cnpj);       // 11.222.333/0001-81
printf("  Company Trade Name : %s\n", $company->tradeName);  // KARIRICODE FRAMEWORK LTDA
printf("  Company CEP        : %s\n", $company->postalCode); // 63050-210
echo "\n";
printf("  New Company CNPJ   : %s\n", $newCompany->cnpj);       // 12.ABC.345/01DE-35
printf("  New Company Name   : %s\n", $newCompany->tradeName);  // CARIRI TECH LTDA
printf("  New Company CEP    : %s\n", $newCompany->postalCode); // 63100-000
echo "\n";
printf("  ⚠️  digits_only → format_cnpj : %s (letters lost, left unformatted)\n", $digitsFirst);
echo "═════════════════════════════════════════════════════════════════\n";

Check::that($person->cpf            === '529.982.247-25',            "CPF should be formatted");
Check::that($person->name           === 'Walmir Silva',               "name should be capitalized");
Check::that($person->postalCode     === '63050-210',                  "CEP should be formatted");
Check::that($company->cnpj          === '11.222.333/0001-81',         "CNPJ should be formatted");
Check::that($company->tradeName     === 'KARIRICODE FRAMEWORK LTDA',  "tradeName should be uppercase");
Check::that($company->postalCode    === '63050-210',                  "company CEP should be formatted");
Check::that($newCompany->cnpj       === '12.ABC.345/01DE-35',         "alphanumeric CNPJ should keep its letters");
Check::that($newCompany->postalCode === '63100-000',                  "CEP should keep its format");
Check::that($digitsFirst            === '123450135',                  "digits_only before format_cnpj loses the letters");

echo "\n✅ All assertions passed!\n\n";
