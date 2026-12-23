<?php

declare(strict_types=1);

namespace App\Flow\ReserveStock;

use App\Stock\Exception\ResultUnreadableException;

/** The result: what every edge answers, and what is kept under the key. */
final readonly class ReservationMade
{
    public function __construct(
        public string $id,
        public string $sku,
        public int $quantity,
    ) {}

    public function toJson(): string
    {
        return json_encode($this, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    public static function fromJson(string $json): self
    {
        /** @var mixed $kept */
        $kept = json_decode($json, true);

        return \is_array($kept)
            ? new self(id: self::text($kept['id'] ?? null), sku: self::text($kept['sku'] ?? null), quantity: self::number($kept['quantity'] ?? null))
            : throw ResultUnreadableException::ofKey();
    }

    private static function text(mixed $value): string
    {
        return \is_string($value) ? $value : throw ResultUnreadableException::ofKey();
    }

    private static function number(mixed $value): int
    {
        return \is_int($value) ? $value : throw ResultUnreadableException::ofKey();
    }
}
