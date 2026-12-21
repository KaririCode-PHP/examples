<?php

declare(strict_types=1);

namespace App\Tests;

use App\Console\OpenApiExportCommand;
use KaririCode\Console\Contract\Command;
use KaririCode\Console\Core\Input\ArgvInput;
use KaririCode\Console\Core\Output\BufferedOutput;
use KaririCode\Console\Provider\ConsoleServiceProvider;
use KaririCode\DependencyInjection\Core\Container;
use KaririCode\OpenApi\Attribute\Operation;
use KaririCode\Router\Core\RouteRegistry;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class OpenApiExportTest extends TestCase
{
    #[Test]
    public function printsAnOpenApiDocumentWithoutProgressMessages(): void
    {
        $json = self::export('-');
        $document = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($document);
        /** @var mixed $version */
        $version = $document['openapi'] ?? null;
        self::assertIsString($version);
        self::assertStringStartsWith('3.1.', $version);
        self::assertIsArray($document['info'] ?? null);
        self::assertIsString($document['info']['title'] ?? null);
        self::assertIsString($document['info']['version'] ?? null);
    }

    #[Test]
    #[DataProvider('outputPaths')]
    public function writesTheSameDocumentAndCreatesTheOutputDirectory(bool $absolute): void
    {
        $relative = 'tests/.openapi-export-' . bin2hex(random_bytes(8)) . '/openapi.json';
        $path = \dirname(__DIR__) . '/' . $relative;

        try {
            $json = self::export('-');
            $target = $absolute ? $path : $relative;
            self::assertStringContainsString($target, self::export($target));
            self::assertFileExists($path);
            self::assertSame($json, file_get_contents($path));
        } finally {
            if (is_file($path)) {
                unlink($path);
            }

            if (is_dir(\dirname($path))) {
                rmdir(\dirname($path));
            }
        }
    }

    #[Test]
    public function reportsFailureWhenTheDestinationIsADirectory(): void
    {
        $target = 'tests/.openapi-blocked-' . bin2hex(random_bytes(8));
        $path = \dirname(__DIR__) . '/' . $target;
        self::assertTrue(mkdir($path));

        try {
            $message = self::export($target, expectedStatus: 1);
            self::assertSame('Could not write the OpenAPI document to ' . $target . "\n", $message);
            self::assertDirectoryExists($path);
        } finally {
            rmdir($path);
        }
    }

    #[Test]
    public function reportsFailureWhenAnOutputDirectoryCannotBeCreated(): void
    {
        $relative = 'tests/.openapi-blocked-' . bin2hex(random_bytes(8));
        $path = \dirname(__DIR__) . '/' . $relative;
        self::assertSame(4, file_put_contents($path, 'keep'));

        try {
            $target = $relative . '/nested/openapi.json';
            $message = self::export($target, expectedStatus: 1);
            self::assertSame('Could not create the OpenAPI output directory for ' . $target . "\n", $message);
            self::assertSame('keep', file_get_contents($path));
        } finally {
            unlink($path);
        }
    }

    #[Test]
    public function writesTheDefaultDocumentAndReplacesAnOlderExport(): void
    {
        self::withOutputRoot(static function (string $root): void {
            $routes = new RouteRegistry()->get('/preview', static fn (): null => null, 'preview.get');
            $command = OpenApiExportCommand::forRoutes($routes, $root);
            $json = self::export('-', command: $command);
            self::assertStringContainsString('"preview.get"', $json);

            $file = $root . '/public/openapi.json';
            $mask = umask(0o022);

            try {
                self::assertSame("  wrote  public/openapi.json\n", self::export(null, command: $command));
            } finally {
                umask($mask);
            }

            // A separate web server account can traverse a newly created public directory.
            if (PHP_OS_FAMILY === 'Linux') {
                $permissions = fileperms($root . '/public');
                self::assertIsInt($permissions);
                self::assertSame(0o001, $permissions & 0o001);
            }
            self::assertSame($json, file_get_contents($file));

            self::assertSame(3, file_put_contents($file, 'old'));
            self::assertStringContainsString('wrote  public/openapi.json', self::export('', command: $command));
            self::assertSame($json, file_get_contents($file));
        });
    }

    #[Test]
    public function rejectsDuplicateOperationsWithoutReplacingTheExistingDocument(): void
    {
        self::withOutputRoot(static function (string $root): void {
            $handler = self::duplicateOperation(...);
            $routes = new RouteRegistry()
                ->get('/first', $handler, 'first.get')
                ->get('/second', $handler, 'second.get');
            self::assertTrue(mkdir($root . '/public'));
            $file = $root . '/public/openapi.json';
            self::assertSame(3, file_put_contents($file, 'old'));

            $command = OpenApiExportCommand::forRoutes($routes, $root);
            $message = self::export(null, expectedStatus: 65, command: $command);
            self::assertStringStartsWith('✗ ', $message);
            self::assertStringContainsString('duplicate.example', $message);
            self::assertStringContainsString('must be unique', $message);

            $decorated = self::export(null, expectedStatus: 65, command: $command, decorated: true);
            self::assertMatchesRegularExpression('/^\x1b\[[0-9;]+m✗ /', $decorated);
            self::assertStringEndsWith("\e[0m\n", $decorated);
            self::assertStringNotContainsString('wrote', $message);
            self::assertSame('old', file_get_contents($file));
        });
    }

    #[Operation(operationId: 'duplicate.example')]
    private static function duplicateOperation(): null
    {
        return null;
    }

    /** @param \Closure(string): void $verify */
    private static function withOutputRoot(\Closure $verify): void
    {
        $root = sys_get_temp_dir() . '/openapi-export-' . bin2hex(random_bytes(8));
        self::assertTrue(mkdir($root, 0o700));
        $public = $root . '/public';
        $document = $public . '/openapi.json';

        try {
            $verify($root);
        } finally {
            if (is_file($document)) {
                unlink($document);
            }

            if (is_dir($public)) {
                rmdir($public);
            }

            rmdir($root);
        }
    }

    /** @return iterable<string, array{bool}> */
    public static function outputPaths(): iterable
    {
        yield 'relative to the project root' => [false];

        if (DIRECTORY_SEPARATOR === '/') {
            yield 'absolute path' => [true];
        }
    }

    private static function export(?string $target, int $expectedStatus = 0, ?Command $command = null, bool $decorated = false): string
    {
        $application = ConsoleServiceProvider::buildApplication(name: 'app', version: '0.1.0');
        $application->add($command ?? self::registeredCommand());
        $output = new BufferedOutput(decorated: $decorated);
        $arguments = $target === null ? ['openapi:export'] : ['openapi:export', '--output=' . $target];
        $status = $application->dispatch(new ArgvInput($arguments), $output);
        self::assertSame($expectedStatus, $status, $output->buffer);

        return $output->buffer;
    }

    private static function registeredCommand(): Command
    {
        /** @var array{container: Container, commands: list<string>} $services */
        $services = require \dirname(__DIR__) . '/config/container.php';
        self::assertContains(OpenApiExportCommand::class, $services['commands']);
        $command = $services['container']->get(OpenApiExportCommand::class);
        self::assertInstanceOf(Command::class, $command);

        return $command;
    }
}
