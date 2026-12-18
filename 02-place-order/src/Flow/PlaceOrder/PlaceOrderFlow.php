<?php

declare(strict_types=1);

namespace App\Flow\PlaceOrder;

use KaririCode\Contract\Result\ValidationResult;
use KaririCode\Framework\Core\Flow\Flow;
use KaririCode\Framework\Core\Pipeline\Stage;
use KaririCode\Framework\Core\Pipeline\StatePipeline;
use KaririCode\Framework\Core\Preparation\Preparation;
use KaririCode\Framework\Core\Preparation\PreparationError;
use KaririCode\Framework\Core\State\RetentionPolicy;
use KaririCode\PropertyInspector\Core\ReflectionChangeApplier;
use KaririCode\PropertyInspector\Core\ReflectionPropertyInspector;
use KaririCode\Sanitizer\Core\AttributeSanitizer;
use KaririCode\Sanitizer\Core\SanitizerEngine;
use KaririCode\Validator\Core\AttributeValidator;
use KaririCode\Validator\Core\ValidatorEngine;

/**
 * PlaceOrder: one ARFA flow; the HTTP, console and other edges run this same flow.
 *
 * The preparation reads the wire payload into PlaceOrderInput, applies its
 * #[Sanitize] rules and then its #[Validate] rules; a rejected input never
 * reaches handle(), the stage that holds the business rule.
 */
final readonly class PlaceOrderFlow
{
    private function __construct(
        private AttributeSanitizer $sanitizer,
        private AttributeValidator $validator,
    ) {
    }

    public static function create(): Flow
    {
        $inspector = new ReflectionPropertyInspector();
        $preparation = new self(
            sanitizer: new AttributeSanitizer(new SanitizerEngine(), $inspector, new ReflectionChangeApplier()),
            validator: new AttributeValidator(new ValidatorEngine(), $inspector),
        );

        return new Flow(
            preparation: new Preparation(
                sanitize: $preparation->sanitize(...),
                validate: $preparation->validate(...),
                transform: static fn (mixed $clean): mixed => $clean,
                construct: static fn (mixed $ready): mixed => $ready,
            ),
            pipeline: new StatePipeline([Stage::data('handle', self::handle(...))]),
            retention: RetentionPolicy::disabled(),
        );
    }

    /** Unit prices in cents; validate() admits only these SKUs. */
    public const array PRICES_IN_CENTS = [
        'KC-MUG' => 2500,
        'KC-SHIRT' => 4990,
        'KC-STICKERS' => 900,
    ];

    /** Prices the order: the unit price of the SKU times the quantity. */
    public static function handle(PlaceOrderInput $input): PlacedOrder
    {
        $unitPrice = self::PRICES_IN_CENTS[$input->sku] ?? throw new \LogicException('validate() admits only SKUs of the catalog.');

        return new PlacedOrder(sku: $input->sku, quantity: $input->quantity, unitPriceCents: $unitPrice, totalCents: $unitPrice * $input->quantity);
    }

    /**
     * Reads the payload into the input, or lists the fields whose wire type is wrong.
     *
     * @param array<array-key, mixed> $payload
     *
     * @return PlaceOrderInput|list<PreparationError>
     */
    public function sanitize(array $payload): PlaceOrderInput|array
    {
        $skuValue = $payload['sku'] ?? null;
        $quantityValue = $payload['quantity'] ?? null;

        if (! \is_string($skuValue) || ! \is_int($quantityValue)) {
            return [
                ...(\is_string($skuValue) ? [] : [self::wrongType('sku', $skuValue, 'text')]),
                ...(\is_int($quantityValue) ? [] : [self::wrongType('quantity', $quantityValue, 'a whole number')]),
            ];
        }

        $input = $this->sanitizer->sanitize(new PlaceOrderInput(sku: $skuValue, quantity: $quantityValue))->object;
        \assert($input instanceof PlaceOrderInput);

        return $input;
    }

    /**
     * @param PlaceOrderInput|list<PreparationError> $clean
     *
     * @return ValidationResult|list<PreparationError>
     */
    public function validate(PlaceOrderInput|array $clean): ValidationResult|array
    {
        if (! $clean instanceof PlaceOrderInput) {
            return $clean;
        }

        $result = $this->validator->validate($clean);

        if ($result->isValid && ! \array_key_exists($clean->sku, self::PRICES_IN_CENTS)) {
            return [new PreparationError(field: 'sku', code: 'unknown', message: 'No product in the catalog has this SKU.')];
        }

        return $result;
    }

    private static function wrongType(string $field, mixed $value, string $expected): PreparationError
    {
        return $value === null
            ? new PreparationError(field: $field, code: 'required', message: "The {$field} is required.")
            : new PreparationError(field: $field, code: 'type', message: "The {$field} must be {$expected}.");
    }
}
