<?php

declare(strict_types=1);

namespace EcosystemLab;

use KaririCode\ORM\Contract\DatabaseConnection;
use KaririCode\Queue\Contract\Job;
use KaririCode\Queue\Contract\JobHandler;
use KaririCode\Queue\Core\JobEnvelope;

/** Writes the reserved item through the connection the application configured. */
final readonly class ReserveHandler implements JobHandler
{
    public function __construct(private DatabaseConnection $connection) {}

    #[\Override]
    public function handle(Job $job, JobEnvelope $envelope): void
    {
        if ($job instanceof ReserveJob) {
            $this->connection->execute('INSERT INTO reservation (sku) VALUES (?)', [$job->sku]);
        }
    }
}
