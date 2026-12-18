<?php

declare(strict_types=1);

namespace FieldGuide\Arfa;

use Closure;
use KaririCode\Contract\Result\ValidationResult;
use KaririCode\Framework\Core\Preparation\{Preparation, PreparationError};
use KaririCode\PropertyInspector\Core\{ReflectionChangeApplier, ReflectionPropertyInspector};
use KaririCode\Sanitizer\Core\{AttributeSanitizer, SanitizerEngine};
use KaririCode\Transformer\Core\{AttributeTransformer, TransformerEngine};
use KaririCode\Validator\Core\{AttributeValidator, ValidatorEngine};

final readonly class Prepare
{
    private AttributeSanitizer $sanitizer;
    private AttributeValidator $validator;
    private AttributeTransformer $transformer;

    public function __construct(private Closure $decode)
    {
        $inspector = new ReflectionPropertyInspector();
        $changes = new ReflectionChangeApplier();
        $this->sanitizer = new AttributeSanitizer(new SanitizerEngine(), $inspector, $changes);
        $this->validator = new AttributeValidator(new ValidatorEngine(), $inspector);
        $this->transformer = new AttributeTransformer(new TransformerEngine(), $inspector, $changes);
    }

    public function phases(): Preparation
    {
        return new Preparation(
            sanitize: $this->sanitize(...),
            validate: $this->validate(...),
            transform: $this->transform(...),
            construct: self::accept(...),
        );
    }

    private function sanitize(mixed $wire): ?object
    {
        $input = ($this->decode)($wire);
        return $input === null ? null : $this->sanitizer->sanitize($input)->object;
    }

    private function validate(?object $input): ValidationResult|array
    {
        return $input === null
            ? [new PreparationError('input', 'shape', 'Unexpected fields or types')]
            : $this->validator->validate($input);
    }

    private function transform(object $input): object
    {
        return $this->transformer->transform($input)->object;
    }

    private static function accept(object $prepared): object
    {
        return $prepared;
    }
}
