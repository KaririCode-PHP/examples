<?php

declare(strict_types=1);

namespace App\Stock;

use KaririCode\DependencyInjection\Attribute\Singleton;
use KaririCode\Idempotency\Core\Idempotency;
use KaririCode\Idempotency\Core\Store\PdoStore;
use KaririCode\ORM\Core\Connection\ConnectionConfig;

/**
 * The PDO of the process. The ORM and the keys of idempotency share it, so the
 * stock, the reservation, its event and its key are in one transaction.
 */
#[Singleton]
final class Database
{
    private ?\PDO $pdo = null;

    public function __construct(private readonly ConnectionConfig $config) {}

    /** What the ORM calls for its first connection, and again after the server ended one. */
    public function open(): \PDO
    {
        return $this->pdo = new \PDO($this->config->dsn, $this->config->username, $this->config->password);
    }

    /** On the connection that is open now: one made before could hold an old one. */
    public function idempotency(): Idempotency
    {
        return new Idempotency(new PdoStore($this->pdo ?? $this->open()));
    }
}
