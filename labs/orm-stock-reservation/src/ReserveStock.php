<?php

declare(strict_types=1);

namespace ReservationLab;

use Closure;
use KaririCode\ORM\Core\Connection\Connection;
use KaririCode\ORM\Session;
use RuntimeException;

final readonly class ReserveStock
{
    private const int MAX_UNITS_PER_REQUEST = 2;

    public function __construct(private Connection $connection, private Session $session) {}

    /** @param ?Closure(): void $afterFlush Lab observer, not part of a production request. */
    public function reserve(string $requestId, int $quantity, ?Closure $afterFlush = null): string
    {
        if ($quantity < 1 || $quantity > self::MAX_UNITS_PER_REQUEST) {
            return 'invalid_quantity';
        }

        return $this->session->transactional(function (Session $session) use ($requestId, $quantity, $afterFlush): string {
            // One inventory item in this lab. Serialize changes and same-key requests before ORM reads.
            $this->connection->fetchOne('SELECT id FROM stock WHERE id = :id FOR UPDATE', ['id' => 1]);
            $previous = $session->getRepository(Reservation::class)->find($requestId);
            if ($previous instanceof Reservation) {
                return $previous->quantity === $quantity ? 'replayed' : 'conflict';
            }

            $stock = $session->getRepository(Stock::class)->find(1);
            if (!$stock instanceof Stock) {
                throw new RuntimeException('The lab stock row is missing.');
            }
            if ($stock->available < $quantity) {
                return 'out_of_stock';
            }

            $stock->available -= $quantity;
            $session->persist(new Reservation($requestId, $quantity));
            if ($afterFlush !== null) {
                $session->flush();
                $afterFlush();
            }

            return 'reserved';
        });
    }
}
