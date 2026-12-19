<?php

declare(strict_types=1);

use KaririCode\Framework\Core\Flow\Flow;
use KaririCode\Framework\Core\Pipeline\Stage;
use KaririCode\Framework\Core\Pipeline\StatePipeline;
use KaririCode\Framework\Core\Preparation\Preparation;
use KaririCode\Framework\Core\State\RetentionPolicy;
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

final readonly class PrepareQuote
{
    public function __construct(
        private AttributeSanitizer $sanitizer,
        private AttributeValidator $validator,
        private AttributeTransformer $transformer,
    ) {}

    public function sanitize(QuoteInput $input): QuoteInput
    {
        return $this->sanitizer->sanitize($input)->object;
    }

    public function validate(QuoteInput $input): KaririCode\Contract\Result\ValidationResult
    {
        return $this->validator->validate($input, 'quote');
    }

    public function transform(QuoteInput $input): QuoteInput
    {
        return $this->transformer->transform($input)->object;
    }

    public function construct(QuoteInput $input): Quote
    {
        return new Quote($input->label, $input->quantity);
    }
}

final class PriceQuote
{
    public static function handle(Quote $order): array
    {
        return [
            'reference' => $order->reference,
            'totalCentavos' => 1250 * $order->quantity,
            'moeda' => 'BRL',
        ];
    }
}

function quoteFlow(): Flow
{
    $inspector = new ReflectionPropertyInspector();
    $changes = new ReflectionChangeApplier();
    $prepare = new PrepareQuote(
        new AttributeSanitizer(new SanitizerEngine(), $inspector, $changes),
        new AttributeValidator(new ValidatorEngine(), $inspector),
        new AttributeTransformer(new TransformerEngine(), $inspector, $changes),
    );

    return new Flow(
        preparation: new Preparation(
            sanitize: $prepare->sanitize(...),
            validate: $prepare->validate(...),
            transform: $prepare->transform(...),
            construct: $prepare->construct(...),
        ),
        pipeline: new StatePipeline([Stage::data('quote', PriceQuote::handle(...))]),
        retention: RetentionPolicy::disabled(),
    );
}
