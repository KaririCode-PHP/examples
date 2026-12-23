<?php

declare(strict_types=1);

namespace App\Resource\Book;

use KaririCode\ORM\Attribute as ORM;
use KaririCode\ORM\Contract\Entity;

/** A row of the books table. */
#[ORM\Entity(table: 'books')]
final class BookRecord implements Entity
{
    #[ORM\Id(strategy: 'identity')]
    public private(set) ?int $id = null;

    public function __construct(
        #[ORM\Column]
        public string $title,
        #[ORM\Column]
        public int $price,
    ) {}
}
