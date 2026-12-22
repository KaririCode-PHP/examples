<?php

declare(strict_types=1);

namespace BooksLab;

use KaririCode\Idempotency\Core\Store\PdoStore;
use PDO;

/** The database of the lab: a file of SQLite, or what BOOKS_DSN names. */
final readonly class Database
{
    public static function connect(): PDO
    {
        return new PDO(self::setting('BOOKS_DSN') ?? 'sqlite:' . dirname(__DIR__) . '/var/books.sqlite', self::setting('BOOKS_DB_USER'), self::setting('BOOKS_DB_PASSWORD'));
    }

    /** The title has the 255 characters that BookInput accepts; the column of 05-data has 200. */
    public static function create(PDO $pdo): void
    {
        $name = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        $driver = is_string($name) ? $name : '';
        $id = $driver === 'sqlite' ? 'INTEGER PRIMARY KEY AUTOINCREMENT' : 'BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY';

        $pdo->exec("CREATE TABLE books (id {$id}, tenant_id VARCHAR(36) NOT NULL, title VARCHAR(255) NOT NULL, price INTEGER NOT NULL)");
        $pdo->exec('CREATE INDEX books_tenant ON books (tenant_id)');
        $pdo->exec(PdoStore::createTable($driver));
    }

    private static function setting(string $name): ?string
    {
        $value = getenv($name);

        return $value === false || $value === '' ? null : $value;
    }
}
