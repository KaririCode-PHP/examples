<?php

declare(strict_types=1);

namespace BooksLab\Tests\Support;

/** A connection that the database closes at some moment. */
final class LostConnection extends \PDO
{
    public bool $isLost = false;

    /** @param array<array-key, mixed> $options */
    #[\Override]
    public function prepare(string $query, array $options = []): \PDOStatement|false
    {
        return $this->isLost ? throw new \PDOException('The server closed the connection.') : parent::prepare($query, $options);
    }

    #[\Override]
    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): \PDOStatement|false
    {
        return $this->isLost ? throw new \PDOException('The server closed the connection.') : parent::query($query, $fetchMode, ...$fetchModeArgs);
    }
}
