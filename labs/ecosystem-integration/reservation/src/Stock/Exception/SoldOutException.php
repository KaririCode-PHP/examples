<?php

declare(strict_types=1);

namespace App\Stock\Exception;

use KaririCode\Contract\Exception\ClientSafe;
use KaririCode\Exception\ConflictException;

/** Fewer units are left than the reservation asks for. Nothing was written. */
final class SoldOutException extends ConflictException implements ClientSafe
{
    private function __construct(private readonly string $text)
    {
        parent::__construct(errorCode: StockCode::SoldOut, message: $text);
    }

    public static function item(): self
    {
        return new self('There are not enough units left.');
    }

    #[\Override]
    public function clientMessage(): string
    {
        return $this->text;
    }
}
