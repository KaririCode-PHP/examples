<?php

declare(strict_types=1);

namespace BooksLab;

use InvalidArgumentException;
use KaririCode\Contract\Exception\Validation;
use KaririCode\Contract\Result\ValidationResult;

/** The arguments of a call do not fit the operation. Each door says why in its own words. */
final class InvalidArguments extends InvalidArgumentException implements Validation
{
    private function __construct(public readonly ValidationResult $result)
    {
        parent::__construct('The arguments do not fit the operation.');
    }

    public static function because(ValidationResult $result): self
    {
        return new self($result);
    }
}
