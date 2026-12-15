<?php

declare(strict_types=1);

namespace FieldGuide\Sqlite;

use Closure;
use FieldGuide\Arfa\Decision;
use PDO;
use PDOStatement;
use Throwable;

final readonly class Database
{
    public function __construct(private PDO $connection)
    {
        $connection->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $connection->exec('PRAGMA foreign_keys = ON');
        $connection->exec('PRAGMA busy_timeout = 1000');
    }

    public static function demo(): self
    {
        $db = new self(new PDO('sqlite::memory:'));
        $db->connection->exec(file_get_contents(__DIR__ . '/../../schema.sql'));
        return $db;
    }

    public function query(string $sql, int|string ...$values): PDOStatement
    {
        $statement = $this->connection->prepare($sql);
        $statement->execute($values);
        return $statement;
    }

    /** A business refusal after a partial write must undo that write too. */
    public function transaction(Closure $work, mixed ...$arguments): Decision
    {
        $this->connection->beginTransaction();
        try {
            $decision = $work(...$arguments);
            $this->connection->commit();
            return $decision;
        } catch (Throwable $failure) {
            if ($this->connection->inTransaction()) {
                $this->connection->rollBack();
            }
            throw $failure;
        }
    }
}
