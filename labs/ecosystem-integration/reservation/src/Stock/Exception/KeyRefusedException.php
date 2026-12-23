<?php

declare(strict_types=1);

namespace App\Stock\Exception;

use KaririCode\Contract\Exception\ClientSafe;
use KaririCode\Exception\ConflictException;

/** What is under the idempotency key says that this reservation does not run. */
final class KeyRefusedException extends ConflictException implements ClientSafe
{
    private function __construct(private readonly string $text)
    {
        parent::__construct(errorCode: StockCode::KeyRefused, message: $text);
    }

    public static function ofAnotherReservation(): self
    {
        return new self('This key belongs to another reservation. Send this one with a new key.');
    }

    /** It ran and its result is no longer kept, or it was cut off before its end. */
    public static function withoutResult(): self
    {
        return new self('A reservation with this key was already asked for. It does not run again.');
    }

    #[\Override]
    public function clientMessage(): string
    {
        return $this->text;
    }
}
