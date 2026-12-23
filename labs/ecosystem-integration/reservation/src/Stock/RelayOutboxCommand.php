<?php

declare(strict_types=1);

namespace App\Stock;

use KaririCode\Console\Attribute\AsCommand;
use KaririCode\Console\Contract\Command;
use KaririCode\Console\Contract\Input;
use KaririCode\Console\Contract\Output;
use KaririCode\Console\Enum\ExitCode;
use KaririCode\Console\Contract\InputDefinition;
use KaririCode\DependencyInjection\Attribute\Singleton;
use KaririCode\ORM\Contract\DatabaseConnection;
use KaririCode\ORM\Core\Outbox\OutboxDelivery;
use KaririCode\ORM\Core\Outbox\OutboxRelay;
use KaririCode\Queue\Contract\QueueDriver;
use KaririCode\Queue\Core\Driver\RedisDriver;
use KaririCode\Queue\Integration\OutboxPublisher;
use KaririCode\Queue\ValueObject\DispatchOptions;
use KaririCode\Queue\ValueObject\QueueConfiguration;

/** Sends to the queue the events that are due, and ends. A scheduler runs it again. */
#[Singleton]
#[AsCommand(name: self::NAME, description: self::DESCRIPTION)]
final class RelayOutboxCommand implements Command
{
    private const string NAME = 'stock:relay';
    private const string DESCRIPTION = 'Sends the events of the outbox to the queue';

    public private(set) string $name = self::NAME;
    public private(set) string $description = self::DESCRIPTION;

    private readonly OutboxRelay $relay;
    private readonly OutboxPublisher $publisher;

    public function __construct(DatabaseConnection $connection, QueueDriver $driver, QueueConfiguration $queue)
    {
        \assert($driver instanceof RedisDriver);
        $this->relay = new OutboxRelay($connection);
        $this->publisher = new OutboxPublisher($driver, [StockReserved::TYPE => new DispatchOptions(queue: $queue->name)]);
    }

    #[\Override]
    public function configure(InputDefinition $definition): void {}

    /** Exit 75 when the queue took none of them: they wait in the outbox, and the next run sends them. */
    #[\Override]
    public function execute(Input $input, Output $output): ExitCode
    {
        $sent = $failed = 0;

        while (($outcome = $this->relay->poll($this->publisher->publish(...))) !== OutboxDelivery::Idle) {
            $outcome === OutboxDelivery::Published ? ++$sent : ++$failed;
        }

        $output->writeln("{$sent} sent, {$failed} failed");

        return $failed > 0 ? ExitCode::TempFail : ExitCode::Success;
    }
}
