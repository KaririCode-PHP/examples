<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Flow\ReserveStock\EnqueueReservationCommand;
use App\Flow\ReserveStock\ReserveStockConsole;
use App\Flow\ReserveStock\ReserveStockJob;
use KaririCode\Console\Core\Input\ArrayInput;
use KaririCode\Console\Core\Output\BufferedOutput;
use KaririCode\Console\Provider\ConsoleServiceProvider;
use KaririCode\DependencyInjection\Core\Container;
use KaririCode\Framework\Integration\Console\FlowCommand;
use KaririCode\Framework\Integration\Queue\FlowJobHandler;
use KaririCode\Http\Core\Message\ServerRequest;
use KaririCode\Http\Core\Message\Stream;
use KaririCode\ORM\Core\Connection\Connection;
use KaririCode\ORM\Core\Migration\MigrationDirectory;
use KaririCode\ORM\Core\Migration\MigrationExecutor;
use KaririCode\Queue\Core\Driver\MemoryDriver;
use KaririCode\Queue\Provider\QueueServiceProvider;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Server\RequestHandlerInterface;

/** The application as it boots, on a SQLite of its own, with the stock of two tenants. */
final readonly class StockApplication
{
    public const string CRATO = '3f0c1a52-7d1e-4c55-9a3e-0f6a2f1c7b01';
    public const string EXU = 'b81e5d4c-2a6f-4f0d-8c77-51d9e3a4c902';
    public const string KEY = '8e03978e-40d5-43e8-bc93-6894a57f9324';

    public Connection $database;

    private function __construct(
        private string $file,
        private Container $container,
        private RequestHandlerInterface $http,
    ) {
        $this->database = $this->service(Connection::class);
    }

    public static function boot(): self
    {
        $file = (string) tempnam(sys_get_temp_dir(), 'stock');
        putenv('DATABASE_URL=sqlite:' . $file);

        /** @var array{container: Container} $services */
        $services = require \dirname(__DIR__, 2) . '/config/container.php';
        /** @var RequestHandlerInterface $http */
        $http = require \dirname(__DIR__, 2) . '/config/http.php';

        $application = new self($file, $services['container'], $http);
        $application->service(MigrationExecutor::class)->migrate($application->service(MigrationDirectory::class)->migrations());

        foreach ([[self::CRATO, 'CAJUINA', 5], [self::EXU, 'CAJUINA', 1], [self::EXU, 'RAPADURA', 9]] as [$tenant, $sku, $units]) {
            $application->database->execute('INSERT INTO stock_items VALUES (:tenant, :sku, :units)', ['tenant' => $tenant, 'sku' => $sku, 'units' => $units]);
        }

        return $application;
    }

    public function __destruct()
    {
        putenv('DATABASE_URL');
        unlink($this->file);
    }

    /** POST /reservations through the whole HTTP pipeline. */
    public function post(string $body, string $client = 'crato-clerk-key', string $key = self::KEY): ResponseInterface
    {
        $headers = ['Content-Type' => 'application/json', ...($client === '' ? [] : ['X-API-Key' => $client]), ...($key === '' ? [] : ['Idempotency-Key' => '"' . $key . '"'])];

        return $this->http->handle(new ServerRequest('POST', '/reservations', $headers, Stream::fromString($body)));
    }

    /** stock:reserve, and what it printed. */
    public function reserve(string $sku, string $quantity): string
    {
        $output = new BufferedOutput();
        $console = ConsoleServiceProvider::buildApplication()->add($this->service(FlowCommand::class, ReserveStockConsole::class));
        $console->run('stock:reserve', new ArrayInput(['sku' => $sku, 'quantity' => $quantity], ['key' => self::KEY]), $output);

        return trim($output->fetch());
    }

    /** stock:enqueue: its exit code, and what the user reads, on a terminal when decorated. */
    public function enqueue(string $sku, string $quantity, bool $decorated): string
    {
        $output = new BufferedOutput(decorated: $decorated);
        $console = ConsoleServiceProvider::buildApplication()->add($this->service(EnqueueReservationCommand::class));
        $result = $console->run('stock:enqueue', new ArrayInput(['sku' => $sku, 'quantity' => $quantity], ['key' => self::KEY]), $output);

        return $result->exitCode->exitCode() . ' ' . $output->fetch();
    }

    /** One job through a queue of this process, with the handler of the worker: how many are left, and how many are dead. */
    public function work(ReserveStockJob $job): string
    {
        $driver = new MemoryDriver();
        $queue = QueueServiceProvider::create($driver);
        $queue->registerHandler(ReserveStockJob::class, $this->service(FlowJobHandler::class, ReserveStockJob::HANDLER));
        $queue->dispatch($job);
        $queue->processNext();

        return $driver->size('default') . ' left, ' . \count($driver->failed('default')) . ' dead';
    }

    /**
     * The units left for the first tenant, and the rows of every tenant.
     *
     * @return array<string, mixed>
     *
     * @phpstan-impure
     */
    public function written(): array
    {
        return $this->database->fetchOne(
            'SELECT (SELECT available FROM stock_items WHERE tenant_id = :tenant) AS "left", (SELECT COUNT(*) FROM reservations) AS reservations,'
            . ' (SELECT COUNT(*) FROM orm_outbox) AS events, (SELECT COUNT(*) FROM idempotency_keys) AS "keys"',
            ['tenant' => self::CRATO],
        ) ?? [];
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $type
     *
     * @return T
     */
    public function service(string $type, ?string $id = null): object
    {
        /** @var mixed $service */
        $service = $this->container->get($id ?? $type);
        \assert($service instanceof $type);

        return $service;
    }
}
