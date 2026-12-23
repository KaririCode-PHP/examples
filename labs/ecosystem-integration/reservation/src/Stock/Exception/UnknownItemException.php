<?php

declare(strict_types=1);

namespace App\Stock\Exception;

use KaririCode\Exception\NotFoundException;

/** The tenant of the caller has no such item. That another one has it is not said. */
final class UnknownItemException extends NotFoundException
{
    private function __construct(string $message)
    {
        parent::__construct(errorCode: StockCode::UnknownItem, message: $message);
    }

    public static function ofTenant(): self
    {
        return new self('There is no such item.');
    }
}
