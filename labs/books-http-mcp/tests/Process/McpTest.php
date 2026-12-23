<?php

declare(strict_types=1);

namespace BooksLab\Tests\Process;

use BooksLab\Tests\Support\McpCall;
use BooksLab\Tests\Support\UsesLab;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** The server of bin/mcp.php as a client starts it: a process, under its supervisor. */
#[CoversNothing]
#[RequiresPhpExtension('posix')]
final class McpTest extends TestCase
{
    use UsesLab;

    private const string BOOK = '{"id":1,"price":2500,"title":"Iracema"}';

    #[Test]
    public function aBookThatHttpAddedIsTheOneThatMcpAnswersWith(): void
    {
        self::assertStringStartsWith('201 ', self::finish($this->start('tests/Support/request.php', 'never', self::KEY, self::IRACEMA))['output']);

        $answer = $this->serve('bin/mcp.php', 'crato-editor-demo-key');

        self::assertSame(self::BOOK, McpCall::read($answer['output'], 'result', 'content', 0, 'text'));
        self::assertSame(0, $answer['exit']);
        self::assertStringContainsString('"outcome":"answered"', $answer['errors']);
        self::assertStringNotContainsString('Iracema', $answer['errors'], 'the log has nothing that was sent');
        self::assertSame([1, 1], $this->stored());
    }

    /** REUSE-NEG-05: the server dies when the book is stored and the client knows nothing yet. */
    #[Test]
    public function aServerThatDiesAfterTheCommitLosesNoBook(): void
    {
        self::assertSame('', $this->serve('tests/Support/mcp.php', 'dies')['output']);
        self::assertSame([1, 1], $this->stored());

        self::assertSame(self::BOOK, McpCall::read($this->serve('bin/mcp.php', 'crato-editor-demo-key')['output'], 'result', 'content', 0, 'text'));
        self::assertSame([1, 1], $this->stored());
    }

    #[Test]
    public function aServerThatHangsAfterTheCommitIsEndedAndLosesNoBook(): void
    {
        $hung = $this->serve('tests/Support/mcp.php', 'hangs');

        self::assertSame(['', 1], [$hung['output'], $hung['exit']]);
        self::assertStringContainsString('passed its limit of time', $hung['errors']);
        self::assertSame([1, 1], $this->stored());

        self::assertSame(self::BOOK, McpCall::read($this->serve('bin/mcp.php', 'crato-editor-demo-key')['output'], 'result', 'content', 0, 'text'));
        self::assertSame([1, 1], $this->stored());
    }

    /** The book was written and could not be undone. It ends with the connection of its server, and the next one adds it. */
    #[Test]
    public function aBookThatIsNotRolledBackEndsWithItsServer(): void
    {
        $stuck = $this->serve('tests/Support/mcp.php', 'stuck', McpCall::of('add_book', self::IRACEMA, self::KEY) . "\n" . McpCall::of('read_shelf', '{}'));

        self::assertSame([1, 0], [substr_count($stuck['output'], "\n"), $stuck['exit']], 'one answer, and the server ended by itself');
        self::assertSame(-32603, McpCall::read($stuck['output'], 'error', 'code'));
        self::assertSame([0, 0], $this->stored());

        self::assertSame('Iracema', McpCall::read($this->serve('bin/mcp.php', 'crato-editor-demo-key')['output'], 'result', 'structuredContent', 'title'));
        self::assertSame([1, 1], $this->stored());
    }

    /** A server over stdio lives as long as its client, and the deployment does not wait for that. */
    #[Test]
    public function aRoleThatIsTakenAwayEndsInTheServerThatRuns(): void
    {
        $file = (string) tempnam(sys_get_temp_dir(), 'books-clients-');
        $give = static fn(string ...$roles): int|false => file_put_contents($file, '<?php return ' . var_export([...self::clients(), 'crato-editor' => [...self::clients()['crato-editor'], 'roles' => $roles]], true) . ';');
        $add = McpCall::of('add_book', self::IRACEMA, self::KEY);

        try {
            $give('editor');
            $server = $this->serverOf('bin/mcp.php', 'crato-editor-demo-key', ['BOOKS_CLIENTS' => $file]);
            self::assertSame(self::BOOK, McpCall::read((string) self::ask($server, $add), 'result', 'content', 0, 'text'));

            $give();
            self::assertSame('Unknown tool.', McpCall::read((string) self::ask($server, $add), 'error', 'message'), 'not even the stored result');
            self::assertSame(['read_shelf'], array_column((array) McpCall::read((string) self::ask($server, McpCall::message('tools/list')), 'result', 'tools'), 'name'));

            $give('editor');
            self::assertSame(self::BOOK, McpCall::read((string) self::ask($server, $add), 'result', 'content', 0, 'text'));
            self::end($server);
        } finally {
            unlink($file);
        }

        self::assertSame([1, 1], $this->stored());
    }

    /** What a restart of PostgreSQL does to it. The client that sees the end starts the next one. */
    #[Test]
    public function aServerWhoseDatabaseClosesTheConnectionAnswersAndEnds(): void
    {
        if ($this->schema === null) {
            self::markTestSkipped('SQLite has no connection that somebody else can close.');
        }

        $server = $this->serverOf('bin/mcp.php', 'crato-editor-demo-key');
        $shelf = McpCall::of('read_shelf', '{}');
        self::assertSame([], McpCall::read((string) self::ask($server, $shelf), 'result', 'structuredContent', 'books'));

        $this->pdo->exec('SELECT pg_terminate_backend(pid) FROM pg_stat_activity WHERE datname = current_database() AND backend_start > (SELECT backend_start FROM pg_stat_activity WHERE pid = pg_backend_pid())');

        self::assertSame(-32603, McpCall::read((string) self::ask($server, $shelf), 'error', 'code'));
        self::assertNull(self::ask($server, $shelf), 'it ended by itself');
        self::assertSame(0, self::end($server)['exit']);
    }

    #[Test]
    public function withoutAKeyOfTheShopThereIsNobodyToServe(): void
    {
        $answer = $this->serve('bin/mcp.php', 'crato-editor');

        self::assertSame(['', 1], [$answer['output'], $answer['exit']]);
        self::assertStringContainsString('BOOKS_API_KEY has no key of this shop', $answer['errors']);
    }

    /**
     * Sends one call to add Iracema, or the given messages, and waits for the end.
     *
     * @return array{output: string, errors: string, exit: int}
     */
    private function serve(string $script, string $argument, ?string $messages = null): array
    {
        $server = $this->serverOf($script, $argument);
        fwrite($server[1], ($messages ?? McpCall::of('add_book', self::IRACEMA, self::KEY)) . "\n");

        return self::end($server);
    }

    /**
     * @param array<string, string> $environment
     *
     * @return array{resource, resource, resource, resource} the process, and its input, output and errors
     */
    private function serverOf(string $script, string $argument, array $environment = []): array
    {
        $process = proc_open(
            [PHP_BINARY, dirname(__DIR__, 2) . '/vendor/bin/mcp-supervise', '--call-seconds=2', '--memory-mib=256', '--written-mib=1', '--processes=0', '--', PHP_BINARY, dirname(__DIR__, 2) . "/{$script}", $argument],
            [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']],
            $pipes,
            env_vars: ['PATH' => (string) getenv('PATH'), 'BOOKS_DSN' => $this->dsn, 'BOOKS_DB_USER' => (string) getenv('BOOKS_TEST_USER'), 'BOOKS_API_KEY' => $argument, ...$environment],
        );
        self::assertIsResource($process);

        return [$process, $pipes[0], $pipes[1], $pipes[2]];
    }

    /**
     * The answer to one message, or null when the server is over.
     *
     * @param array{resource, resource, resource, resource} $server
     */
    private static function ask(array $server, string $message): ?string
    {
        @fwrite($server[1], $message . "\n");
        $line = fgets($server[2]);

        return $line === false ? null : $line;
    }

    /**
     * @param array{resource, resource, resource, resource} $server
     *
     * @return array{output: string, errors: string, exit: int}
     */
    private static function end(array $server): array
    {
        fclose($server[1]);
        [$output, $errors] = [(string) stream_get_contents($server[2]), (string) stream_get_contents($server[3])];

        return ['output' => $output, 'errors' => $errors, 'exit' => proc_close($server[0])];
    }
}
