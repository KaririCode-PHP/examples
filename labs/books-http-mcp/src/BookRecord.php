<?php

declare(strict_types=1);

namespace BooksLab;

use KaririCode\ORM\Attribute as ORM;
use KaririCode\ORM\Contract\Entity;

/**
 * The row of 05-data with the tenant it belongs to. rlsEnabled makes the ORM
 * filter every read by the tenant of the session, and refuse a row of another.
 */
#[ORM\Entity(table: 'books', rlsEnabled: true)]
final class BookRecord implements Entity
{
    /** Null until the INSERT, then the id that the database gave. */
    #[ORM\Id(strategy: 'identity')]
    public private(set) ?int $id = null;

    public function __construct(
        #[ORM\Column(name: 'tenant_id')]
        public readonly string $tenantId,
        #[ORM\Column]
        public readonly string $title,
        #[ORM\Column]
        public readonly int $price,
    ) {}
}
