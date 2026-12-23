<?php

declare(strict_types=1);

namespace App\Flow\PlaceOrder;

use KaririCode\Contract\DI\BindableContainer;
use KaririCode\Contract\DI\ServiceProvider;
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

/** Wires PlaceOrder at the application boundary, not in the business stage. */
final readonly class PlaceOrderFlowProvider implements ServiceProvider
{
    public const string FLOW = self::class . ':flow';

    #[\Override]
    public function register(BindableContainer $container): void
    {
        $container->bind(abstract: self::FLOW, concrete: self::fromContainer(...), singleton: true);
        $container->bind(abstract: PlaceOrderHttp::class, concrete: static fn(BindableContainer $services): PlaceOrderHttp => new PlaceOrderHttp(self::resolveFlow($services)), singleton: true);
        $container->bind(abstract: PlaceOrderConsole::class, concrete: static fn(BindableContainer $services): \KaririCode\Framework\Integration\Console\FlowCommand => PlaceOrderConsole::create(self::resolveFlow($services)), singleton: true);
    }

    #[\Override]
    public function boot(): void {}

    private static function resolveFlow(BindableContainer $services): Flow
    {
        $flow = $services->get(self::FLOW);
        \assert($flow instanceof Flow);

        return $flow;
    }

    private static function fromContainer(BindableContainer $services): Flow
    {
        $sanitizer = $services->get(AttributeSanitizer::class);
        $validator = $services->get(AttributeValidator::class);
        \assert($sanitizer instanceof AttributeSanitizer && $validator instanceof AttributeValidator);

        return self::compose(sanitizer: $sanitizer, validator: $validator);
    }

    /** Standalone composition for direct tests and the one-edge resource factory. */
    public static function standalone(): Flow
    {
        $inspector = new ReflectionPropertyInspector();

        return self::compose(
            sanitizer: new AttributeSanitizer(engine: new SanitizerEngine(), inspector: $inspector, applier: new ReflectionChangeApplier()),
            validator: new AttributeValidator(new ValidatorEngine(), $inspector),
        );
    }

    private static function compose(AttributeSanitizer $sanitizer, AttributeValidator $validator): Flow
    {
        return new Flow(
            preparation: new Preparation(
                sanitize: static fn(array $payload): PlaceOrderInput|array => self::sanitize($payload, $sanitizer),
                validate: static fn(PlaceOrderInput|array $clean): ValidationResult|array => $clean instanceof PlaceOrderInput ? self::validate($clean, $validator) : $clean,
                transform: static fn(mixed $clean): mixed => $clean,
                construct: static fn(mixed $ready): mixed => $ready,
            ),
            pipeline: new StatePipeline([Stage::data('handle', PlaceOrderFlow::handle(...))]),
            retention: RetentionPolicy::disabled(),
        );
    }

    /**
     * Reads the payload into the input, or lists the fields whose wire type is wrong.
     *
     * @param array<array-key, mixed> $payload
     *
     * @return PlaceOrderInput|list<PreparationError>
     */
    private static function sanitize(array $payload, AttributeSanitizer $sanitizer): PlaceOrderInput|array
    {
        $skuValue = $payload['sku'] ?? null;
        $quantityValue = $payload['quantity'] ?? null;

        if (! \is_string($skuValue) || ! \is_int($quantityValue)) {
            return [
                ...(\is_string($skuValue) ? [] : [self::wrongType('sku', $skuValue, 'text')]),
                ...(\is_int($quantityValue) ? [] : [self::wrongType('quantity', $quantityValue, 'a whole number')]),
            ];
        }

        $input = $sanitizer->sanitize(new PlaceOrderInput(sku: $skuValue, quantity: $quantityValue))->object;
        \assert($input instanceof PlaceOrderInput);

        return $input;
    }

    /**
     * The rules of the input, then the catalog: an SKU that nobody sells is an invalid field too.
     *
     * @return ValidationResult|list<PreparationError>
     */
    private static function validate(PlaceOrderInput $input, AttributeValidator $validator): ValidationResult|array
    {
        $result = $validator->validate($input);

        return $result->isValid && ! PlaceOrderFlow::sells($input->sku)
            ? [new PreparationError(field: 'sku', code: 'unknown', message: 'No product in the catalog has this SKU.')]
            : $result;
    }

    private static function wrongType(string $field, mixed $value, string $expected): PreparationError
    {
        return $value === null
            ? new PreparationError(field: $field, code: 'required', message: "The {$field} is required.")
            : new PreparationError(field: $field, code: 'type', message: "The {$field} must be {$expected}.");
    }
}
