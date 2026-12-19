<?php

declare(strict_types=1);

/**
 * Example 03 — Brazilian Documents Validation
 *
 * Real-world scenario: validating the identity and tax documents required
 * by a Brazilian fintech onboarding flow.
 *
 * !! PARAMETER REFERENCE (confirmed from implementations — kariricode/validator 3.0):
 *
 *  cpf    : no params — validates a Brazilian CPF (11-digit individual tax number),
 *           bare or formatted as 000.000.000-00; two Módulo 11 check digits;
 *           one repeated digit (111.111.111-11) fails.
 *  cnpj   : no params — validates a Brazilian CNPJ (company tax number): 12 characters
 *           [0-9A-Z] and two numeric check digits (Módulo 11, each character counting
 *           its ASCII code − 48), bare or formatted as XX.XXX.XXX/XXXX-XX. Numeric CNPJs
 *           and the alphanumeric CNPJ issued from July 2026 (IN RFB nº 2.229/2024,
 *           e.g. 12.ABC.345/01DE-35) both pass; lower-case letters fail.
 *  cep    : no params — validates a Brazilian postal code (CEP): 8 digits,
 *           bare or formatted as XXXXX-XXX; all zeros fails.
 *  pis    : no params — validates a Brazilian PIS/PASEP/NIT social contribution number:
 *           11 digits, bare or formatted as 000.00000.00-0; Módulo 11 check digit.
 *  pattern: 'pattern'(string PCRE with delimiters) — regex the value must match; anchor with \A and \z
 *  length : 'min'(int), 'max'(int), at least one — character count bounds, inclusive
 *
 *  The document rules accept the bare or the formatted value and nothing else:
 *  text around a number ("CPF 529.982.247-25") fails instead of being stripped.
 *
 * Run: php examples/03-brazilian-documents.php
 */

require_once __DIR__ . '/../vendor/autoload.php';

use KaririCode\PropertyInspector\Core\ReflectionPropertyInspector;
use KaririCode\Validator\Attribute\Validate;
use KaririCode\Validator\Core\AttributeValidator;
use KaririCode\Validator\Core\ValidatorEngine;
use KaririCode\Validator\Core\Result\ValidationResult;

// ── DTO ───────────────────────────────────────────────────────────────────────

/**
 * Onboarding DTO for Brazilian individual (Pessoa Física).
 */
final class BrazilianPersonInput
{
    /**
     * cpf → validates the CPF check digits (accepts "000.000.000-00" or "00000000000")
     */
    #[Validate('required', 'cpf')]
    public string $cpf = '';

    /**
     * pis → validates the PIS/PASEP/NIT (social contribution number)
     */
    #[Validate('required', 'pis')]
    public string $pis = '';

    /**
     * cep → validates the postal code (8 digits, optional hyphen)
     */
    #[Validate('required', 'cep')]
    public string $cep = '';

    /** length + pattern → simple phone check (10–11 digits, no formatting) */
    #[Validate('required', ['length', ['min' => 10, 'max' => 11]], ['pattern', ['pattern' => '/\A\d+\z/']])]
    public string $phone = '';

    public function __construct(
        string $cpf,
        string $pis,
        string $cep,
        string $phone,
    ) {
        $this->cpf   = $cpf;
        $this->pis   = $pis;
        $this->cep   = $cep;
        $this->phone = $phone;
    }
}

/**
 * Onboarding DTO for Brazilian company (Pessoa Jurídica).
 */
final class BrazilianCompanyInput
{
    /**
     * cnpj → validates the CNPJ check digits
     *         Accepts numeric and alphanumeric CNPJs, bare or formatted:
     *         "11.222.333/0001-81", "11222333000181", "12.ABC.345/01DE-35"
     */
    #[Validate('required', 'cnpj')]
    public string $cnpj = '';

    #[Validate('required', 'not_empty', ['length', ['min' => 5, 'max' => 200]])]
    public string $companyName = '';

    #[Validate('required', 'cep')]
    public string $cep = '';

    public function __construct(string $cnpj, string $companyName, string $cep)
    {
        $this->cnpj        = $cnpj;
        $this->companyName = $companyName;
        $this->cep         = $cep;
    }
}

// ── Setup ─────────────────────────────────────────────────────────────────────

$engine    = new ValidatorEngine();
$validator = new AttributeValidator($engine, new ReflectionPropertyInspector());

function printResult03(string $label, ValidationResult $result): void
{
    $valid = $result->isValid();
    echo "\n─── {$label} " . str_repeat('─', max(1, 55 - strlen($label))) . "\n";
    echo '  valid  : ' . ($valid ? '✅ true' : '❌ false') . PHP_EOL;
    if (! $valid) {
        foreach ($result->errors as $err) {
            printf("  ✗ %-12s %s [%s]\n", $err->field . ':', $err->message, $err->errorCode);
        }
    }
    echo PHP_EOL;
}

// ┌──────────────────────────────────────────────────────────────────────────┐
// │  CPF / PIS / CEP — Pessoa Física                                          │
// └──────────────────────────────────────────────────────────────────────────┘

echo "═══ Brazilian Person (Pessoa Física) ═══\n";

// Valid CPF: 529.982.247-25 (a well-known test CPF)
$person = new BrazilianPersonInput(
    cpf:   '529.982.247-25',
    pis:   '12345678919',   // valid PIS with correct check digit
    cep:   '60820-210',     // Fortaleza, CE
    phone: '88999998888',
);
$result = $validator->validate($person);
printResult03('Person A — valid documents', $result);
assert($result->isValid(), 'Person A: valid Brazilian person should pass');

// Invalid CPF (wrong check digits)
$badPerson = new BrazilianPersonInput(
    cpf:   '111.111.111-11', // sequential — invalid by definition
    pis:   '00000000000',    // all zeros — invalid
    cep:   '00000-00X',     // non-numeric — invalid
    phone: '123',            // too short (< 10 digits)
);
$result = $validator->validate($badPerson);
printResult03('Person B — invalid documents', $result);
assert(! $result->isValid(), 'Person B: invalid docs should fail');
assert($result->failedFields() === ['cpf', 'pis', 'cep', 'phone'], 'Person B: every document fails');

// ┌──────────────────────────────────────────────────────────────────────────┐
// │  CNPJ — Pessoa Jurídica                                                   │
// └──────────────────────────────────────────────────────────────────────────┘

echo "═══ Brazilian Company (Pessoa Jurídica) ═══\n";

// Valid CNPJ: 11.222.333/0001-81 (test CNPJ with correct check digits)
$company = new BrazilianCompanyInput(
    cnpj:        '11.222.333/0001-81',
    companyName: 'KaririCode Tecnologia Ltda',
    cep:         '01310100',  // Av. Paulista, SP
);
$result = $validator->validate($company);
printResult03('Company A — valid CNPJ', $result);
assert($result->isValid(), 'Company A: should pass');

$badCompany = new BrazilianCompanyInput(
    cnpj:        '00.000.000/0000-00', // all zeros — invalid
    companyName: 'A',                   // too short
    cep:         '99999-999',          // may or may not exist — just format check
);
$result = $validator->validate($badCompany);
printResult03('Company B — invalid CNPJ', $result);
assert(! $result->isValid(), 'Company B: invalid CNPJ should fail');
assert($result->failedFields() === ['cnpj', 'companyName'], 'Company B: the CEP is well formed');

// ┌──────────────────────────────────────────────────────────────────────────┐
// │  Engine API — batch validate CPFs and CNPJs (numeric and alphanumeric)    │
// └──────────────────────────────────────────────────────────────────────────┘

echo "─── Engine API: batch CPF / CNPJ validation ──────────────────────────────\n\n";

$cpfs = [
    ['529.982.247-25', true],  // ✅ valid
    ['111.111.111-11', false], // ❌ sequential
    ['000.000.000-00', false], // ❌ all zeros
];

foreach ($cpfs as [$cpf, $expected]) {
    $r = $engine->validate(['cpf' => $cpf], ['cpf' => ['cpf']]);
    $icon = $r->isValid() ? '✅' : '❌';
    printf("  cpf  %-20s %s\n", $cpf, $icon);
    assert($r->isValid() === $expected, "Batch: unexpected result for CPF {$cpf}");
}

// From July 2026 the Receita Federal also issues alphanumeric CNPJs: the twelve
// characters of root and order may be letters, the two check digits stay numeric.
$cnpjs = [
    ['11.222.333/0001-81', true],  // ✅ numeric
    ['12.ABC.345/01DE-35', true],  // ✅ alphanumeric (the Receita Federal's example)
    ['12ABC34501DE35',     true],  // ✅ alphanumeric, bare
    ['12.abc.345/01de-35', false], // ❌ lower-case letters
    ['12.ABC.345/01DE-36', false], // ❌ wrong check digit
];

foreach ($cnpjs as [$cnpj, $expected]) {
    $r = $engine->validate(['cnpj' => $cnpj], ['cnpj' => ['cnpj']]);
    $icon = $r->isValid() ? '✅' : '❌';
    printf("  cnpj %-20s %s\n", $cnpj, $icon);
    assert($r->isValid() === $expected, "Batch: unexpected result for CNPJ {$cnpj}");
}

echo PHP_EOL;
echo "═══════════════════════════════════════════════════════\n";
echo "✅ Example 03 — Brazilian Documents validation complete!\n";
echo "═══════════════════════════════════════════════════════\n\n";
