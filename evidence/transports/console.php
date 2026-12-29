<?php

declare(strict_types=1);

use KaririCode\Console\Contract\{Command, Input, InputDefinition, Output};
use KaririCode\Console\Enum\{ExitCode, ExitCodePolicy};
use KaririCode\Console\Core\Input\ArgvInput;
use KaririCode\Console\Core\Output\ConsoleOutput;
use KaririCode\Console\Provider\ConsoleServiceProvider;
use KaririCode\Console\ValueObject\ArgumentDescriptor;

require __DIR__ . '/quote.php';

final class QuoteCommand implements Command
{
    public string $name { get => 'quote'; }
    public string $description { get => 'Quote a JSON order'; }

    public function configure(InputDefinition $definition): void
    {
        $definition->addArgument(new ArgumentDescriptor('input', 'JSON object'));
    }

    public function execute(Input $input, Output $output): ExitCode
    {
        $data = json_decode($input->getArgument('input'), true);
        try {
            $result = quote('Bearer ' . getenv('ORDERS_TOKEN'), (string) getenv('ORDERS_TENANT'),
                is_array($data) ? $data : [], 'console');
            $output->writeln(json_encode($result, JSON_THROW_ON_ERROR));
            return ExitCode::Success;
        } catch (QuoteError $error) {
            fwrite(STDERR, $error->clientMessage() . PHP_EOL);
            return match ($error->getCode()) {
                422=>ExitCode::DataError, 404=>ExitCode::NoInput, 401,403=>ExitCode::NoPermission,
                429=>ExitCode::TempFail, default=>ExitCode::Software,
            };
        }
    }
}

exit(ConsoleServiceProvider::buildApplication('Orders', '1.0.0', exitCodes: ExitCodePolicy::Sysexits)
    ->add(new QuoteCommand())->dispatch(new ArgvInput(), new ConsoleOutput()));
