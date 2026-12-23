<?php

declare(strict_types=1);

namespace App\Flow\PlaceOrder;

use KaririCode\ORM\Attribute as ORM;
use KaririCode\ORM\Contract\Entity;

/** An order and what it cost, in cents: the answer to the client, and a row of the orders table. */
#[ORM\Entity(table: 'orders')]
final class PlacedOrder implements Entity
{
    #[ORM\Id(strategy: 'identity')]
    public private(set) ?int $id = null;

    public function __construct(
        #[ORM\Column]
        public readonly string $email,
        #[ORM\Column]
        public readonly int $book,
        #[ORM\Column]
        public readonly int $quantity,
        #[ORM\Column]
        public readonly int $total,
    ) {}
}
