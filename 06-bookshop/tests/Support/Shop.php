<?php

declare(strict_types=1);

namespace App\Tests\Support;

use KaririCode\Console\Contract\Command;
use KaririCode\Console\Core\Input\ArrayInput;
use KaririCode\Console\Core\Output\BufferedOutput;
use KaririCode\Console\Provider\ConsoleServiceProvider;
use KaririCode\DependencyInjection\Core\Container;
use KaririCode\Http\Core\Message\ServerRequest;
use KaririCode\Http\Core\Message\Stream;
use KaririCode\Http\Core\Message\Uri;
use KaririCode\ORM\Core\Migration\MigrationDirectory;
use KaririCode\ORM\Core\Migration\MigrationExecutor;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Server\RequestHandlerInterface;

/** The application as it runs, over a database of its own. */
final readonly class Shop
{
    private string $database;

    private Container $services;

    private RequestHandlerInterface $http;

    public function __construct()
    {
        $this->database = (string) tempnam(sys_get_temp_dir(), 'bookshop');
        putenv('DATABASE_URL=sqlite:' . $this->database);

        /** @var array{container: Container} $application */
        $application = require \dirname(__DIR__, 2) . '/config/container.php';
        $this->services = $application['container'];
        $this->service(MigrationExecutor::class)->migrate($this->service(MigrationDirectory::class)->migrations());

        /** @var RequestHandlerInterface $http */
        $http = require \dirname(__DIR__, 2) . '/config/http.php';
        $this->http = $http;
    }

    public function __destruct()
    {
        putenv('DATABASE_URL');
        unlink($this->database);
    }

    /**
     * One request through the whole HTTP pipeline.
     *
     * @param array<string, mixed>  $fields
     * @param array<string, string> $headers
     */
    public function send(string $method, string $path, array $fields = [], array $headers = []): ResponseInterface
    {
        $headers += ['Content-Type' => $method === 'PATCH' ? 'application/merge-patch+json' : 'application/json', 'X-API-Key' => 'admin-key'];

        return $this->http->handle(new ServerRequest($method, new Uri()->withPath($path), $headers, Stream::fromString(json_encode($fields, JSON_THROW_ON_ERROR))));
    }

    /**
     * One console command, and what it printed.
     *
     * @param array<string, string> $arguments
     */
    public function run(string $name, array $arguments): string
    {
        $console = ConsoleServiceProvider::buildApplication();
        /** @var list<class-string> $commands */
        $commands = require \dirname(__DIR__, 2) . '/config/commands.php';
        foreach ($commands as $command) {
            $console->add($this->service(Command::class, $command));
        }

        $output = new BufferedOutput();
        $console->run($name, new ArrayInput($arguments), $output);

        return trim($output->fetch());
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $type
     *
     * @return T
     */
    private function service(string $type, ?string $id = null): object
    {
        $service = $this->services->get($id ?? $type);
        \assert($service instanceof $type);

        return $service;
    }
}
