<?php

declare(strict_types=1);

namespace App\Flow\Subscribe;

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
 * subscribe: the console edge of SubscribeFlow.
 *
 * Each field is an argument; a completed run prints the stage's result as
 * JSON and exits 0, a rejected one prints each error and exits 65.
 */
final readonly class SubscribeConsole
{
    public static function create(?Flow $flow = null): FlowCommand
    {
        return new FlowCommand(
            name: 'subscribe',
            description: 'Runs the Subscribe flow.',
            edge: new FlowEdge(flow: $flow ?? SubscribeFlow::create(), decode: self::decode(...), encode: self::encode(...)),
            configure: static function (InputDefinition $definition): void {
                $definition->addArgument(new ArgumentDescriptor(name: 'email', description: 'email (string)', required: true));
                $definition->addArgument(new ArgumentDescriptor(name: 'name', description: 'name (string)', required: true));
            },
        );
    }

    /** @return array<string, mixed> */
    private static function decode(ConsoleCall $call): array
    {
        return [
            'email' => $call->input->getArgument('email'),
            'name' => $call->input->getArgument('name'),
        ];
    }

    private static function encode(FlowResult $result, ConsoleCall $call): ExitCode
    {
        if ($result->run !== null) {
            $call->output->writeln(AnsiFormatter::escape(json_encode($result->run->state->data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)));
        }

        return FlowCommand::report($result, $call);
    }
}
