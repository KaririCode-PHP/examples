<?php

declare(strict_types=1);

namespace App\Flow\ReserveStock;

use App\Stock\Clients;
use KaririCode\Configurator\Configuration;
use KaririCode\Console\Core\Formatter\AnsiFormatter;
use KaririCode\Console\Enum\ExitCode;
use KaririCode\Console\ValueObject\ArgumentDescriptor;
use KaririCode\Console\Contract\InputDefinition;
use KaririCode\Console\ValueObject\OptionDescriptor;
use KaririCode\Framework\Core\Flow\Flow;
use KaririCode\Framework\Core\Flow\FlowEdge;
use KaririCode\Framework\Core\Flow\FlowResult;
use KaririCode\Framework\Integration\Console\ConsoleCall;
use KaririCode\Framework\Integration\Console\FlowCommand;

/** stock:reserve: the caller from STOCK_OPERATOR_KEY, and the key from --key. */
final readonly class ReserveStockConsole
{
    public static function create(Flow $flow, Clients $clients, Configuration $settings): FlowCommand
    {
        return new FlowCommand(
            name: 'stock:reserve',
            description: 'Reserves units of an item, once for each key',
            edge: new FlowEdge(
                flow: $flow,
                decode: static fn(ConsoleCall $call): ReservationRequest => new ReservationRequest(
                    caller: $clients->byKey($settings->getString('stock.operator')),
                    key: self::text($call->input->getOption('key')),
                    payload: ['sku' => $call->input->getArgument('sku'), 'quantity' => self::integer($call->input->getArgument('quantity'))],
                ),
                encode: self::encode(...),
            ),
            configure: self::configure(...),
        );
    }

    public static function configure(InputDefinition $definition): void
    {
        $definition->addArgument(new ArgumentDescriptor(name: 'sku', description: 'The item', required: true));
        $definition->addArgument(new ArgumentDescriptor(name: 'quantity', description: 'How many units', required: true));
        $definition->addOption(new OptionDescriptor(name: 'key', description: 'The idempotency key: the same one to try again, a new one for another reservation'));
    }

    public static function text(mixed $value): string
    {
        return \is_string($value) ? $value : '';
    }

    public static function integer(mixed $value): mixed
    {
        return \is_string($value) && preg_match('/\A-?\d+\z/', $value) === 1 ? (int) $value : $value;
    }

    private static function encode(FlowResult $result, ConsoleCall $call): ExitCode
    {
        /** @var mixed $made */
        $made = $result->run?->state->data;

        if ($made instanceof ReservationMade) {
            $call->output->writeln(AnsiFormatter::escape($made->toJson()));
        }

        return FlowCommand::report($result, $call);
    }
}
