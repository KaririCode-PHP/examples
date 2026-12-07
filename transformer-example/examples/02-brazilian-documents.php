<?php

declare(strict_types=1);

/**
 * Example 02 — Brazilian Documents: cpf_to_digits, cnpj_to_digits, cep_to_digits, phone_format
 *
 * Real-world scenario: Brazilian e-commerce normalizes customer documents before
 * sending to payment gateways (digits-only) and displaying in the UI (formatted).
 *
 * Demonstrates:
 *   - All 4 Brazilian rules with correct inputs
 *   - AttributeTransformer (readonly DTO mode) vs Engine API (raw array mode)
 *   - string.repeat alongside Brazilian rules
 *   - phone_format: 10 digits → "(DD) XXXX-XXXX", 11 digits → "(DD) 9XXXX-XXXX",
 *     with an optional "+55" country code
 *   - cnpj_to_digits on the alphanumeric CNPJ (IN RFB nº 2.229/2024): letters kept
 *   - The document rules convert only the shapes kariricode/validator accepts;
 *     anything else comes back unchanged, so isFieldTransformed() is false
 *
 * Run: php examples/02-brazilian-documents.php
 */

require_once __DIR__ . '/../vendor/autoload.php';

use KaririCode\PropertyInspector\Core\ReflectionChangeApplier;
use KaririCode\PropertyInspector\Core\ReflectionPropertyInspector;
use KaririCode\Transformer\Attribute\Transform;
use KaririCode\Transformer\Core\AttributeTransformer;
use KaririCode\Transformer\Core\TransformerEngine;

$engine = new TransformerEngine();

// ── Mode 1: AttributeTransformer with a readonly DTO ──────────────────────────

final readonly class CustomerDto
{
    public function __construct(
        /** "123.456.789-09" → "12345678909" (000.000.000-00 or 11 digits) */
        #[Transform('cpf_to_digits')]
        public string $cpf,

        /** "11.222.333/0001-81" → "11222333000181" (00.000.000/0000-00 or 14 characters) */
        #[Transform('cnpj_to_digits')]
        public string $cnpj,

        /** "60175-110" → "60175110" (00000-000 or 8 digits; "60.175-110" stays as it is) */
        #[Transform('cep_to_digits')]
        public string $cep,

        /**
         * 10 digits → "(DD) XXXX-XXXX"
         * 11 digits → "(DD) 9XXXX-XXXX"
         * Digits with spaces, dots, hyphens or parentheses, optionally after "+55".
         */
        #[Transform('phone_format')]
        public string $mobile,        // 11 digits

        #[Transform('phone_format')]
        public string $landline,      // 10 digits

        /** Badge code repeated 5x using string.repeat (separator defaults to '') */
        #[Transform(['repeat', ['times' => 5]])]
        public string $badgeCode,
    ) {}
}

$dto = new CustomerDto(
    cpf: '123.456.789-09',
    cnpj: '11.222.333/0001-81',
    cep: '60175-110',
    mobile: '88999998888',      // 11 digits (no country code)
    landline: '8530304040',     // 10 digits (no country code)
    badgeCode: 'KC',
);

$transformer = new AttributeTransformer($engine, new ReflectionPropertyInspector(), new ReflectionChangeApplier());
$transformed = $transformer->transform($dto);

/** @var CustomerDto $customer */
$customer = $transformed->object;   // the transformed copy; $dto keeps the input

echo "\n═══ Mode 1: AttributeTransformer (DTO) ══════════════════════════\n";
printf("  cpf       : %-20s → %s\n", $dto->cpf,       $customer->cpf);       // 12345678909
printf("  cnpj      : %-20s → %s\n", $dto->cnpj,      $customer->cnpj);      // 11222333000181
printf("  cep       : %-20s → %s\n", $dto->cep,       $customer->cep);       // 60175110
printf("  mobile    : %-20s → %s\n", $dto->mobile,    $customer->mobile);    // (88) 99999-8888
printf("  landline  : %-20s → %s\n", $dto->landline,  $customer->landline);  // (85) 3030-4040
printf("  badgeCode : %-20s → %s\n", $dto->badgeCode, $customer->badgeCode); // KCKCKCKCKC
printf("  fields changed: %d\n", $transformed->result->transformationCount());

// ── Mode 2: Engine API (raw array, no DTO) ────────────────────────────────────

$rawData = [
    'customer_cpf'   => '987.654.321-00',
    'company_cnpj'   => '99.888.777/0001-99',
    'new_cnpj'       => '12.ABC.345/01DE-35',  // alphanumeric CNPJ (IN RFB nº 2.229/2024)
    'address_cep'    => '01310-100',
    'legacy_cep'     => '01.310-100',          // dotted CEP: not a shape the rule converts
    'whatsapp'       => '+55 11 98765-4321',   // 11 digits after the +55 country code
    'phone'          => '1130304040',          // 10 digits
];

$result2 = $engine->transform($rawData, [
    'customer_cpf'   => ['cpf_to_digits'],
    'company_cnpj'   => ['cnpj_to_digits'],
    'new_cnpj'       => ['cnpj_to_digits'],
    'address_cep'    => ['cep_to_digits'],
    'legacy_cep'     => ['cep_to_digits'],
    'whatsapp'       => ['phone_format'],
    'phone'          => ['phone_format'],
]);

echo "\n═══ Mode 2: Engine API (raw array) ═════════════════════════════\n";
printf("  customer_cpf   : %s\n", $result2->get('customer_cpf'));   // 98765432100
printf("  company_cnpj   : %s\n", $result2->get('company_cnpj'));   // 99888777000199
printf("  new_cnpj       : %s\n", $result2->get('new_cnpj'));       // 12ABC34501DE35
printf("  address_cep    : %s\n", $result2->get('address_cep'));    // 01310100
printf("  legacy_cep     : %s\n", $result2->get('legacy_cep'));     // 01.310-100 (unchanged)
printf("  whatsapp       : %s\n", $result2->get('whatsapp'));       // (11) 98765-4321
printf("  phone          : %s\n", $result2->get('phone'));          // (11) 3030-4040
printf("  wasTransformed : %s\n", $result2->wasTransformed() ? 'true' : 'false');
printf("  isFieldTransformed('customer_cpf') : %s\n",
    $result2->isFieldTransformed('customer_cpf') ? 'true' : 'false');
printf("  isFieldTransformed('legacy_cep')   : %s\n",
    $result2->isFieldTransformed('legacy_cep') ? 'true' : 'false');
echo "═════════════════════════════════════════════════════════════════\n\n";
