<?php

declare(strict_types=1);

namespace BooksLab\Tests\Support;

/** A connection that is lost when it has to roll back. The database undoes the transaction when the connection ends. */
final class StuckTransaction extends \PDO
{
    #[\Override]
    public function rollBack(): bool
    {
        throw new \PDOException('The connection was lost.');
    }
}
