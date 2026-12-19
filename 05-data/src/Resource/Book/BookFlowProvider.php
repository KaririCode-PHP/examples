<?php

declare(strict_types=1);

namespace App\Resource\Book;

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

/** Wires Book at the application boundary, not in the business stage. */
final readonly class BookFlowProvider implements ServiceProvider
{
    public const string FLOW = self::class . ':flow';

    #[\Override]
    public function register(BindableContainer $container): void
    {
        $container->bind(abstract: self::FLOW, concrete: self::fromContainer(...), singleton: true);
    }

    #[\Override]
    public function boot(): void
    {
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
                sanitize: static fn (array $payload): BookInput|array => self::sanitize($payload, $sanitizer),
                validate: static fn (BookInput|array $clean): ValidationResult|array => $clean instanceof BookInput ? $validator->validate($clean) : $clean,
                transform: static fn (mixed $clean): mixed => $clean,
                construct: static fn (mixed $ready): mixed => $ready,
            ),
            pipeline: new StatePipeline([Stage::data('handle', BookFlow::handle(...))]),
            retention: RetentionPolicy::disabled(),
        );
    }

    /**
     * Reads the payload into the input, or lists the fields whose wire type is wrong.
     *
     * @param array<array-key, mixed> $payload
     *
     * @return BookInput|list<PreparationError>
     */
    private static function sanitize(array $payload, AttributeSanitizer $sanitizer): BookInput|array
    {
        $titleValue = $payload['title'] ?? null;
        $priceValue = $payload['price'] ?? null;

        if (! \is_string($titleValue) || ! \is_int($priceValue)) {
            return [
                ...(\is_string($titleValue) ? [] : [self::wrongType('title', $titleValue, 'text')]),
                ...(\is_int($priceValue) ? [] : [self::wrongType('price', $priceValue, 'a whole number')]),
            ];
        }

        $input = $sanitizer->sanitize(new BookInput(title: $titleValue, price: $priceValue))->object;
        \assert($input instanceof BookInput);

        return $input;
    }


    private static function wrongType(string $field, mixed $value, string $expected): PreparationError
    {
        return $value === null
            ? new PreparationError(field: $field, code: 'required', message: "The {$field} is required.")
            : new PreparationError(field: $field, code: 'type', message: "The {$field} must be {$expected}.");
    }
}
