<?php

declare(strict_types=1);

namespace App\Console;

use KaririCode\Console\Attribute\AsCommand;
use KaririCode\Console\Contract\Command;
use KaririCode\Console\Contract\Input;
use KaririCode\Console\Contract\InputDefinition;
use KaririCode\Console\Contract\Output;
use KaririCode\Console\Core\Formatter\AnsiFormatter;
use KaririCode\Console\Enum\ExitCode;
use KaririCode\Console\ValueObject\OptionDescriptor;
use KaririCode\OpenApi\Core\Model\Info;
use KaririCode\OpenApi\Core\Writer\JsonWriter;
use KaririCode\OpenApi\Document;
use KaririCode\OpenApi\Exception\OpenApiException;
use KaririCode\OpenApi\Integration\Router\RouteDescriber;
use KaririCode\Router\Core\RouteRegistry;

/**
 * openapi:export: the OpenAPI 3.1 document of the routes of config/routes.php.
 *
 * kcli add openapi wrote this command, and it is yours to change: document()
 * holds the title, version, servers and security schemes of the API, and the
 * #[OA\...] attributes of kariricode/openapi on each handler describe its
 * operation. A route whose handler declares nothing still appears, with its
 * path parameters.
 */
#[AsCommand(name: 'openapi:export', description: 'Write the OpenAPI document of the routes, to public/openapi.json by default')]
final class OpenApiExportCommand implements Command
{
    private const string DEFAULT_OUTPUT = 'public/openapi.json';

    public private(set) string $name = 'openapi:export';
    public private(set) string $description = 'Write the OpenAPI document of the routes, to public/openapi.json by default';

    private ?string $outputRoot = null;
    private ?RouteRegistry $routes = null;

    /** Export an explicitly supplied registry to another root without changing normal console wiring. */
    public static function forRoutes(RouteRegistry $routes, string $outputRoot): self
    {
        $command = new self();
        $command->routes = $routes;
        $command->outputRoot = $outputRoot;

        return $command;
    }

    #[\Override]
    public function configure(InputDefinition $definition): void
    {
        $definition->addOption(new OptionDescriptor(
            name: 'output',
            description: 'The file to write, from the application root; - writes to the standard output',
            default: self::DEFAULT_OUTPUT,
        ));
    }

    #[\Override]
    public function execute(Input $input, Output $output): ExitCode
    {
        $root = $this->outputRoot ?? \dirname(__DIR__, 2);

        /** @var RouteRegistry $routes */
        $routes = $this->routes ?? require \dirname(__DIR__, 2) . '/config/routes.php';

        try {
            $json = new JsonWriter()->write(new RouteDescriber()->describe($routes, self::document()));
        } catch (OpenApiException $error) {
            $output->errorOutput->writeln('<e>✗ ' . AnsiFormatter::escape($error->getMessage()) . '</e>');

            return ExitCode::DataError;
        }

        $target = self::outputTarget($input->getOption('output', self::DEFAULT_OUTPUT));
        if ($target === '-') {
            $output->writeln(AnsiFormatter::escape($json));

            return ExitCode::Success;
        }

        $path = str_starts_with($target, '/') ? $target : $root . '/' . $target;
        $directory = \dirname($path);
        if (! is_dir($directory) && ! @mkdir($directory, 0o775, true) && ! is_dir($directory)) {
            $output->errorOutput->writeln('<e>Could not create the OpenAPI output directory for ' . AnsiFormatter::escape($target) . '</e>');

            return ExitCode::Failure;
        }

        $contents = $json . "\n";
        if (@file_put_contents($path, $contents) !== \strlen($contents)) {
            $output->errorOutput->writeln('<e>Could not write the OpenAPI document to ' . AnsiFormatter::escape($target) . '</e>');

            return ExitCode::Failure;
        }

        $output->writeln('<info>  wrote</info>  ' . AnsiFormatter::escape($target));

        return ExitCode::Success;
    }

    private static function outputTarget(mixed $value): string
    {
        return is_string($value) && $value !== '' ? $value : self::DEFAULT_OUTPUT;
    }

    /** The API as a whole: its title and version, and its servers and security schemes. */
    private static function document(): Document
    {
        return new Document(new Info('Books API', '1.0.0'));
    }
}
