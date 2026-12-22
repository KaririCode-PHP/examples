<?php

declare(strict_types=1);

namespace BooksLab\Tests\Support;

use BooksLab\Application;
use BooksLab\BookAdded;
use BooksLab\BookCall;
use BooksLab\Caller;
use BooksLab\Database;
use KaririCode\Idempotency\Contract\IdempotencyStore;
use KaririCode\Idempotency\Core\Store\PdoStore;
use KaririCode\Idempotency\ValueObject\IdempotencyKey;
use KaririCode\Serializer\Core\StrictJsonReader;
use KaririCode\Serializer\ValueObject\JsonObject;

/**
 * A lab with a database of its own for each test: a file of SQLite, or a
 * schema of the PostgreSQL that BOOKS_TEST_DSN names.
 *
 * @phpstan-import-type Client from Caller
 */
trait UsesLab
{
    private const string KEY = '8e03978e-40d5-43e8-bc93-6894a57f9324';

    private const string IRACEMA = '{"title": "Iracema", "price": 2500}';

    private \PDO $pdo;

    private string $dsn;

    private ?string $schema = null;

    #[\Override]
    protected function setUp(): void
    {
        $postgres = (string) getenv('BOOKS_TEST_DSN');

        if ($postgres === '') {
            $this->dsn = 'sqlite:' . sys_get_temp_dir() . '/books-lab-' . bin2hex(random_bytes(6)) . '.sqlite';
        } else {
            $this->schema = 'books_' . bin2hex(random_bytes(6));
            $this->open($postgres)->exec("CREATE SCHEMA {$this->schema}");
            $this->dsn = "{$postgres};options='-c search_path={$this->schema}'";
        }

        $this->pdo = $this->open($this->dsn);
        Database::create($this->pdo);
    }

    #[\Override]
    protected function tearDown(): void
    {
        // A shop that did not roll back holds its locks until its connection ends.
        gc_collect_cycles();

        if ($this->schema !== null) {
            $this->pdo->exec("DROP SCHEMA {$this->schema} CASCADE");
        } else {
            unlink(substr($this->dsn, strlen('sqlite:')));
        }
    }

    private function open(string $dsn): \PDO
    {
        $user = getenv('BOOKS_TEST_USER');

        return new \PDO($dsn, $user === false ? null : $user);
    }

    /** @return array<string, Client> */
    private static function clients(): array
    {
        /** @var array<string, Client> $clients */
        $clients = require dirname(__DIR__, 2) . '/config/clients.php';

        return [...$clients, 'crato-second' => [...$clients['crato-editor'], 'key' => 'crato-second-demo-key']];
    }

    /** @param array<string, Client>|null $clients */
    private function application(?IdempotencyStore $store = null, ?array $clients = null): Application
    {
        return Application::create($this->pdo, $clients ?? self::clients(), $store);
    }

    /** The shop over a connection of its own, which does not roll back. */
    private function withoutRollback(): Application
    {
        return Application::create(new StuckTransaction($this->dsn, (string) getenv('BOOKS_TEST_USER')), self::clients());
    }

    private function at(ManualClock $clock): PdoStore
    {
        return new PdoStore($this->pdo, clock: $clock);
    }

    private static function caller(string $client = 'crato-editor'): Caller
    {
        return Caller::ofClient($client, self::clients()[$client]);
    }

    private static function arguments(string $json = self::IRACEMA): JsonObject
    {
        $arguments = StrictJsonReader::read($json);
        self::assertInstanceOf(JsonObject::class, $arguments);

        return $arguments;
    }

    private static function call(string $json = self::IRACEMA, string $key = self::KEY, string $client = 'crato-editor'): BookCall
    {
        return BookCall::of(caller: self::caller($client), key: new IdempotencyKey($key), arguments: self::arguments($json));
    }

    private function add(string $json = self::IRACEMA, string $key = self::KEY, string $client = 'crato-editor', ?Application $on = null): BookAdded
    {
        return (($on ?? $this->application())->addBook)(self::caller($client), new IdempotencyKey($key), self::arguments($json));
    }

    /** @return array{int, int} the books and the keys that the database has */
    private function stored(): array
    {
        $count = function (string $table): int {
            $rows = $this->pdo->query("SELECT * FROM {$table}");
            self::assertNotFalse($rows);

            return count($rows->fetchAll());
        };

        return [$count('books'), $count(PdoStore::TABLE)];
    }

    /**
     * Starts a script in a process of its own, on the same database.
     *
     * @return array{resource, resource, resource}
     */
    private function start(string $script, string ...$arguments): array
    {
        $process = proc_open(
            [PHP_BINARY, dirname(__DIR__, 2) . '/' . $script, ...array_values($arguments)],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            env_vars: ['BOOKS_DSN' => $this->dsn, 'BOOKS_DB_USER' => (string) getenv('BOOKS_TEST_USER')],
        );
        self::assertIsResource($process);

        return [$process, $pipes[1], $pipes[2]];
    }

    /**
     * @param array{resource, resource, resource} $started
     *
     * @return array{signal: int, exit: int, output: string}
     */
    private static function finish(array $started): array
    {
        $output = stream_get_contents($started[1]) . stream_get_contents($started[2]);

        do {
            usleep(1_000);
            $status = proc_get_status($started[0]);
        } while ($status['running']);

        return ['signal' => $status['signaled'] ? $status['termsig'] : 0, 'exit' => $status['exitcode'], 'output' => $output];
    }
}
