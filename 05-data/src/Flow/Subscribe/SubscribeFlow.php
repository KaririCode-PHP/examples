<?php

declare(strict_types=1);

namespace App\Flow\Subscribe;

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
 * Subscribe: one ARFA flow; the HTTP, console and other edges run this same flow.
 *
 * The preparation reads the wire payload into SubscribeInput, applies its
 * #[Sanitize] rules and then its #[Validate] rules; a rejected input never
 * reaches handle(), the stage that holds the business rule.
 */
final readonly class SubscribeFlow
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

    /** The business rule of Subscribe: write it here. */
    public static function handle(SubscribeInput $input): SubscribeInput
    {
        return $input;
    }

    /**
     * Reads the payload into the input, or lists the fields whose wire type is wrong.
     *
     * @param array<array-key, mixed> $payload
     *
     * @return SubscribeInput|list<PreparationError>
     */
    public function sanitize(array $payload): SubscribeInput|array
    {
        $emailValue = $payload['email'] ?? null;
        $nameValue = $payload['name'] ?? null;

        if (! \is_string($emailValue) || ! \is_string($nameValue)) {
            return [
                ...(\is_string($emailValue) ? [] : [self::wrongType('email', $emailValue, 'text')]),
                ...(\is_string($nameValue) ? [] : [self::wrongType('name', $nameValue, 'text')]),
            ];
        }

        $input = $this->sanitizer->sanitize(new SubscribeInput(email: $emailValue, name: $nameValue))->object;
        \assert($input instanceof SubscribeInput);

        return $input;
    }

    /**
     * @param SubscribeInput|list<PreparationError> $clean
     *
     * @return ValidationResult|list<PreparationError>
     */
    public function validate(SubscribeInput|array $clean): ValidationResult|array
    {
        return $clean instanceof SubscribeInput ? $this->validator->validate($clean) : $clean;
    }

    private static function wrongType(string $field, mixed $value, string $expected): PreparationError
    {
        return $value === null
            ? new PreparationError(field: $field, code: 'required', message: "The {$field} is required.")
            : new PreparationError(field: $field, code: 'type', message: "The {$field} must be {$expected}.");
    }
}
