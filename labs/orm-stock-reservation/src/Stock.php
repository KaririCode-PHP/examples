<?php

declare(strict_types=1);

namespace ReservationLab;

use KaririCode\ORM\Attribute as ORM;
use KaririCode\ORM\Contract\Entity;

#[ORM\Entity(table: 'stock')]
final class Stock implements Entity
{
    public function __construct(
        #[ORM\Id]
        public readonly int $id,
        #[ORM\Column]
        public int $available,
    ) {}
}
