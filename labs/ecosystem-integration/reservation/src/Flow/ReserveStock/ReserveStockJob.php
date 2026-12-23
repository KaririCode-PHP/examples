<?php

declare(strict_types=1);

namespace App\Flow\ReserveStock;

use App\Stock\Clients;
use KaririCode\Framework\Core\Flow\Flow;
use KaririCode\Framework\Integration\Queue\FlowJobHandler;
use KaririCode\Framework\Integration\Queue\QueueDelivery;
use KaririCode\Queue\Contract\Job;

/** A reservation through the queue. The job names the client, and its role is read when the job runs. */
final readonly class ReserveStockJob implements Job
{
    public const string HANDLER = self::class . ':handler';

    public function __construct(
        public string $client,
        public string $key,
        public string $sku,
        public int $quantity,
    ) {}

    public static function handler(Flow $flow, Clients $clients): FlowJobHandler
    {
        return FlowJobHandler::forFlow($flow, static function (QueueDelivery $delivery) use ($clients): ReservationRequest {
            $job = $delivery->job;
            \assert($job instanceof self);

            return new ReservationRequest(caller: $clients->byId($job->client), key: $job->key, payload: ['sku' => $job->sku, 'quantity' => $job->quantity]);
        });
    }
}
