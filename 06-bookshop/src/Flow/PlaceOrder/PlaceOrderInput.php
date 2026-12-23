<?php

declare(strict_types=1);

namespace App\Flow\PlaceOrder;

use KaririCode\Sanitizer\Attribute\Sanitize;
use KaririCode\Validator\Attribute\Validate;

/**
 * Data Preparation Object for PlaceOrderInput.
 *
 * Immutable command carrier validated and sanitized via the
 * KaririCode\ProcessorPipeline before reaching domain services.
 * All fields are set once in the constructor and sealed by PHP 8.4.
 *
 * ARFA 1.3: P1 (immutable state). Spec V4.3.3: DPO, final readonly.
 *
 * Preconditions: values passed the #[Validate] rules of each field.
 * Thread-safety: immutable; safe to share between fibers.
 * Side effects: none.
 *
 * Example:
 *   $dpo = new PlaceOrderInput(...);
 *
 * References:
 * @see https://www.php.net/manual/en/language.oop5.properties.php#language.oop5.properties.readonly-properties
 */
final readonly class PlaceOrderInput
{
    public function __construct(
        #[Validate('required', 'email')]
        #[Sanitize('trim', 'lower_case')]
        public string $email,
        public int $book,
        #[Validate('required', 'positive')]
        public int $quantity,
    ) {}
}
