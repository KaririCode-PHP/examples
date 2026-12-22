<?php

declare(strict_types=1);

namespace BooksLab\Exception;

use KaririCode\Contract\Result\ValidationResult;
use KaririCode\Exception\ValidationException;

/** The arguments of a call do not fit the operation. Each door says which ones, in its own words. */
final class InvalidArgumentsException extends ValidationException
{
    private function __construct(string $message, public readonly ValidationResult $result)
    {
        parent::__construct(errorCode: BooksCode::InvalidArguments, message: $message);
    }

    public static function because(ValidationResult $result): self
    {
        return new self('The arguments do not fit the operation.', $result);
    }
}
