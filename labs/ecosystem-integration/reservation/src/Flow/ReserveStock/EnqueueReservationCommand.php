<?php

declare(strict_types=1);

namespace App\Flow\ReserveStock;

use App\Stock\Clients;
use KaririCode\Configurator\Configuration;
use KaririCode\Console\Attribute\AsCommand;
use KaririCode\Console\Contract\Command;
use KaririCode\Console\Contract\Input;
use KaririCode\Console\Contract\Output;
use KaririCode\Console\Enum\ExitCode;
use KaririCode\Console\Contract\InputDefinition;
use KaririCode\DependencyInjection\Attribute\Singleton;
use KaririCode\Queue\Core\JobQueue;

/** Leaves a reservation for the worker, which runs the same flow. */
#[Singleton]
#[AsCommand(name: self::NAME, description: self::DESCRIPTION)]
final class EnqueueReservationCommand implements Command
{
    private const string NAME = 'stock:enqueue';
    private const string DESCRIPTION = 'Leaves a reservation for the worker of the queue';

    public private(set) string $name = self::NAME;
    public private(set) string $description = self::DESCRIPTION;
    public function __construct(
        private readonly Clients $clients,
        private readonly Configuration $settings,
        private readonly JobQueue $queue,
    ) {}

    #[\Override]
    public function configure(InputDefinition $definition): void
    {
        ReserveStockConsole::configure($definition);
    }

    #[\Override]
    public function execute(Input $input, Output $output): ExitCode
    {
        $quantity = ReserveStockConsole::integer($input->getArgument('quantity'));

        if (! \is_int($quantity)) {
            $output->writeln('<error>✗ quantity: The quantity must be a whole number.</error>');

            return ExitCode::DataError;
        }

        $this->queue->dispatch(new ReserveStockJob(
            client: $this->clients->byKey($this->settings->getString('stock.operator'))->identity->subject,
            key: ReserveStockConsole::text($input->getOption('key')),
            sku: ReserveStockConsole::text($input->getArgument('sku')),
            quantity: $quantity,
        ));

        return ExitCode::Success;
    }
}
