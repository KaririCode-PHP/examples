<?php

declare(strict_types=1);

namespace App\Resource\Book;

use KaririCode\Sanitizer\Attribute\Sanitize;
use KaririCode\Validator\Attribute\Validate;

/**
 * Data Preparation Object for BookInput.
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
 *   $dpo = new BookInput(...);
 *
 * References:
 * @see https://www.php.net/manual/en/language.oop5.properties.php#language.oop5.properties.readonly-properties
 */
final readonly class BookInput
{
    public function __construct(
        #[Validate('required', ['length', ['max' => 255]])]
        #[Sanitize('trim', 'capitalize')]
        public string $title,
        #[Validate('required', 'positive')]
        public int $price,
    ) {
    }
}
