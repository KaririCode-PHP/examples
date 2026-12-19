<?php

declare(strict_types=1);

namespace App\Resource\Book;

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
 * Book: one ARFA flow; the HTTP, console and other edges run this same flow.
 *
 * The preparation reads the wire payload into BookInput, applies its
 * #[Sanitize] rules and then its #[Validate] rules; a rejected input never
 * reaches handle(), the stage that holds the business rule.
 */
final readonly class BookFlow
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

    /** The business rule of Book: write it here. */
    public static function handle(BookInput $input): BookInput
    {
        return $input;
    }

    /**
     * Reads the payload into the input, or lists the fields whose wire type is wrong.
     *
     * @param array<array-key, mixed> $payload
     *
     * @return BookInput|list<PreparationError>
     */
    public function sanitize(array $payload): BookInput|array
    {
        $titleValue = $payload['title'] ?? null;
        $priceValue = $payload['price'] ?? null;

        if (! \is_string($titleValue) || ! \is_int($priceValue)) {
            return [
                ...(\is_string($titleValue) ? [] : [self::wrongType('title', $titleValue, 'text')]),
                ...(\is_int($priceValue) ? [] : [self::wrongType('price', $priceValue, 'a whole number')]),
            ];
        }

        $input = $this->sanitizer->sanitize(new BookInput(title: $titleValue, price: $priceValue))->object;
        \assert($input instanceof BookInput);

        return $input;
    }

    /**
     * @param BookInput|list<PreparationError> $clean
     *
     * @return ValidationResult|list<PreparationError>
     */
    public function validate(BookInput|array $clean): ValidationResult|array
    {
        return $clean instanceof BookInput ? $this->validator->validate($clean) : $clean;
    }

    private static function wrongType(string $field, mixed $value, string $expected): PreparationError
    {
        return $value === null
            ? new PreparationError(field: $field, code: 'required', message: "The {$field} is required.")
            : new PreparationError(field: $field, code: 'type', message: "The {$field} must be {$expected}.");
    }
}
