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
use KaririCode\Sanitizer\Core\AttributeSanitizer;
use KaririCode\Validator\Core\AttributeValidator;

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
        $rule = $services->get(PlaceOrderFlow::class);
        \assert($sanitizer instanceof AttributeSanitizer && $validator instanceof AttributeValidator && $rule instanceof PlaceOrderFlow);

        return self::compose(sanitizer: $sanitizer, validator: $validator, rule: $rule);
    }

    private static function compose(AttributeSanitizer $sanitizer, AttributeValidator $validator, PlaceOrderFlow $rule): Flow
    {
        return new Flow(
            preparation: new Preparation(
                sanitize: static fn(array $payload): PlaceOrderInput|array => self::sanitize($payload, $sanitizer),
                validate: static fn(PlaceOrderInput|array $clean): ValidationResult|array => $clean instanceof PlaceOrderInput ? $validator->validate($clean) : $clean,
                transform: static fn(mixed $clean): mixed => $clean,
                construct: static fn(mixed $ready): mixed => $ready,
            ),
            pipeline: new StatePipeline([Stage::data('handle', $rule->handle(...))]),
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
        $emailValue = $payload['email'] ?? null;
        $bookValue = $payload['book'] ?? null;
        $quantityValue = $payload['quantity'] ?? null;

        if (! \is_string($emailValue) || ! \is_int($bookValue) || ! \is_int($quantityValue)) {
            return [
                ...(\is_string($emailValue) ? [] : [self::wrongType('email', $emailValue, 'text')]),
                ...(\is_int($bookValue) ? [] : [self::wrongType('book', $bookValue, 'a whole number')]),
                ...(\is_int($quantityValue) ? [] : [self::wrongType('quantity', $quantityValue, 'a whole number')]),
            ];
        }

        $input = $sanitizer->sanitize(new PlaceOrderInput(email: $emailValue, book: $bookValue, quantity: $quantityValue))->object;
        \assert($input instanceof PlaceOrderInput);

        return $input;
    }


    private static function wrongType(string $field, mixed $value, string $expected): PreparationError
    {
        return $value === null
            ? new PreparationError(field: $field, code: 'required', message: "The {$field} is required.")
            : new PreparationError(field: $field, code: 'type', message: "The {$field} must be {$expected}.");
    }
}
