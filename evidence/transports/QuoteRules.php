<?php

declare(strict_types=1);

use KaririCode\PropertyInspector\Core\ReflectionPropertyInspector;
use KaririCode\Validator\Attribute\Validate;
use KaririCode\Validator\Core\{AttributeValidator, ValidatorEngine};

final readonly class QuoteFields
{
    private function __construct(
        #[Validate('required', ['pattern', ['pattern'=>'/\A[A-Z0-9-]{1,32}\z/']])]
        public string $sku,
        #[Validate(['range', ['min'=>1, 'max'=>100]])]
        public int $quantity,
    ) {}

    public static function fromWire(array $input): ?self
    {
        if (count($input) !== 2 || !is_string($input['sku'] ?? null) || !is_int($input['quantity'] ?? null)) {
            return null;
        }
        return new self($input['sku'], $input['quantity']);
    }

    private bool $valid;

    public function valid(): bool
    {
        static $validator = new AttributeValidator(new ValidatorEngine(), new ReflectionPropertyInspector());
        return $this->valid ??= $validator->validate($this)->isValid();
    }
}

final readonly class QuoteRules
{
    private function __construct(private QuoteFields $fields) {}

    public static function checked(?QuoteFields $fields): ?self
    {
        return $fields?->valid() ? new self($fields) : null;
    }

    public static function decode(array $input): ?self
    {
        return self::checked(QuoteFields::fromWire($input));
    }

    public function price(): ?array
    {
        $price = ['LIVRO-1'=>1250][$this->fields->sku] ?? null;
        return $price === null ? null : ['totalCentavos'=>$price * $this->fields->quantity];
    }
}
