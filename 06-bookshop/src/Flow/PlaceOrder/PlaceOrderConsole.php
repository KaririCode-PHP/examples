<?php

declare(strict_types=1);

namespace App\Flow\PlaceOrder;

use KaririCode\Console\Contract\InputDefinition;
use KaririCode\Console\Core\Formatter\AnsiFormatter;
use KaririCode\Console\Enum\ExitCode;
use KaririCode\Console\ValueObject\ArgumentDescriptor;
use KaririCode\Framework\Core\Flow\Flow;
use KaririCode\Framework\Core\Flow\FlowEdge;
use KaririCode\Framework\Core\Flow\FlowResult;
use KaririCode\Framework\Integration\Console\ConsoleCall;
use KaririCode\Framework\Integration\Console\FlowCommand;

/**
 * orders:place: the console edge of PlaceOrderFlow.
 *
 * Each field is an argument; a completed run prints the stage's result as
 * JSON and exits 0, a rejected one prints each error and exits 65.
 */
final readonly class PlaceOrderConsole
{
    public static function create(Flow $flow): FlowCommand
    {
        return new FlowCommand(
            name: 'orders:place',
            description: 'Runs the PlaceOrder flow.',
            edge: new FlowEdge(flow: $flow, decode: self::decode(...), encode: self::encode(...)),
            configure: static function (InputDefinition $definition): void {
                $definition->addArgument(new ArgumentDescriptor(name: 'email', description: 'email (string)', required: true));
                $definition->addArgument(new ArgumentDescriptor(name: 'book', description: 'book (int)', required: true));
                $definition->addArgument(new ArgumentDescriptor(name: 'quantity', description: 'quantity (int)', required: true));
            },
        );
    }

    /** @return array<string, mixed> */
    private static function decode(ConsoleCall $call): array
    {
        return [
            'email' => $call->input->getArgument('email'),
            'book' => self::integer($call->input->getArgument('book')),
            'quantity' => self::integer($call->input->getArgument('quantity')),
        ];
    }

    private static function encode(FlowResult $result, ConsoleCall $call): ExitCode
    {
        if ($result->run !== null) {
            $call->output->writeln(AnsiFormatter::escape(json_encode($result->run->state->data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)));
        }

        return FlowCommand::report($result, $call);
    }

    private static function integer(mixed $value): mixed
    {
        return \is_string($value) && preg_match('/\A-?\d+\z/', $value) === 1 ? (int) $value : $value;
    }
}
