<?php

declare(strict_types=1);

use KaririCode\Framework\Flow\Flow;
use KaririCode\Framework\Pipeline\Stage;
use KaririCode\Framework\Pipeline\StatePipeline;
use KaririCode\Framework\Preparation\Preparation;
use KaririCode\Framework\State\RetentionPolicy;
use KaririCode\PropertyInspector\Core\ReflectionChangeApplier;
use KaririCode\PropertyInspector\Core\ReflectionPropertyInspector;
use KaririCode\Sanitizer\Attribute\Sanitize;
use KaririCode\Sanitizer\Core\AttributeSanitizer;
use KaririCode\Sanitizer\Core\SanitizerEngine;
use KaririCode\Transformer\Attribute\Transform;
use KaririCode\Transformer\Core\AttributeTransformer;
use KaririCode\Transformer\Core\TransformerEngine;
use KaririCode\Validator\Attribute\Validate;
use KaririCode\Validator\Attribute\ValidationGroup;
use KaririCode\Validator\Core\AttributeValidator;
use KaririCode\Validator\Core\ValidatorEngine;

final readonly class QuoteInput
{
    public function __construct(
        #[Sanitize('trim')]
        #[Validate('required', ['length', ['max' => 40]])]
        #[Transform('kebab_case')]
        public string $label,
        #[ValidationGroup('quote')]
        #[Validate(['range', ['min' => 1, 'max' => 100]])]
        public int $quantity,
    ) {}

    public static function decode(array $body): self
    {
        if (!is_string($body['label'] ?? null) || !is_int($body['quantity'] ?? null)) {
            throw new InvalidArgumentException('Expected a string label and an integer quantity.');
        }

        return new self($body['label'], $body['quantity']);
    }
}

final readonly class Quote
{
    public function __construct(public string $reference, public int $quantity) {}
}

function quoteFlow(): Flow
{
    $inspector = new ReflectionPropertyInspector();
    $changes = new ReflectionChangeApplier();
    $sanitizer = new AttributeSanitizer(new SanitizerEngine(), $inspector, $changes);
    $validator = new AttributeValidator(new ValidatorEngine(), $inspector);
    $transformer = new AttributeTransformer(new TransformerEngine(), $inspector, $changes);

    return new Flow(
        preparation: new Preparation(
            sanitize: static fn(QuoteInput $raw) => $sanitizer->sanitize($raw)->object,
            validate: static fn(QuoteInput $clean) => $validator->validate($clean, 'quote'),
            transform: static fn(QuoteInput $clean) => $transformer->transform($clean)->object,
            construct: static fn(QuoteInput $ready) => new Quote($ready->label, $ready->quantity),
        ),
        pipeline: new StatePipeline([
            Stage::data('quote', static fn(Quote $order): array => [
                'reference' => $order->reference,
                'totalCentavos' => 1250 * $order->quantity,
                'moeda' => 'BRL',
            ]),
        ]),
        retention: RetentionPolicy::disabled(),
    );
}
