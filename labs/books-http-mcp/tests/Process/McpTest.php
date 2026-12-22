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
        $process = proc_open(
            [PHP_BINARY, dirname(__DIR__, 2) . '/vendor/bin/mcp-supervise', '--call-seconds=2', '--memory-mib=256', '--written-mib=1', '--processes=0', '--', PHP_BINARY, dirname(__DIR__, 2) . "/{$script}", $argument],
            [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']],
            $pipes,
            env_vars: ['PATH' => (string) getenv('PATH'), 'BOOKS_DSN' => $this->dsn, 'BOOKS_DB_USER' => (string) getenv('BOOKS_TEST_USER'), 'BOOKS_API_KEY' => $argument],
        );
        self::assertIsResource($process);
        fwrite($pipes[0], ($messages ?? McpCall::of('add_book', self::IRACEMA, self::KEY)) . "\n");
        fclose($pipes[0]);
        [$output, $errors] = [(string) stream_get_contents($pipes[1]), (string) stream_get_contents($pipes[2])];

        return ['output' => $output, 'errors' => $errors, 'exit' => proc_close($process)];
    }
}
