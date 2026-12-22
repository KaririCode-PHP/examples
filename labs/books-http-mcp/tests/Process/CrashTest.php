<?php

declare(strict_types=1);

namespace BooksLab\Tests\Process;

use BooksLab\Tests\Support\UsesLab;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** Every request here is a process of its own, and the ones that die are killed with SIGKILL. */
#[CoversNothing]
final class CrashTest extends TestCase
{
    use UsesLab;

    #[Test]
    public function aProcessKilledBeforeTheCommitLeavesNothing(): void
    {
        self::assertSame(['signal' => 9, 'exit' => -1, 'output' => ''], $this->request('before-commit'));
        self::assertSame([0, 0], $this->stored());

        self::assertStringStartsWith('201 ', $this->request('never')['output'], 'so the same call runs for the first time');
        self::assertSame([1, 1], $this->stored());
    }

    #[Test]
    public function aProcessKilledBetweenTheCommitAndTheAnswerLeavesTheResult(): void
    {
        self::assertSame(['signal' => 9, 'exit' => -1, 'output' => ''], $this->request('after-commit'));
        self::assertSame([1, 1], $this->stored());

        self::assertSame('201 {"id":1,"title":"Iracema","price":2500}', $this->request('never')['output'], 'so the same call gets it');
        self::assertSame([1, 1], $this->stored());
    }

    #[Test]
    public function eightProcessesThatSendOneCallAddOneBook(): void
    {
        $started = array_map(fn(): array => $this->start('tests/Support/request.php', 'never', self::KEY, self::IRACEMA), range(1, 8));
        $answers = array_map(static fn(array $process): string => self::finish($process)['output'], $started);

        self::assertSame(array_fill(0, 8, '201 {"id":1,"title":"Iracema","price":2500}'), $answers);
        self::assertSame([1, 1], $this->stored());
    }

    #[Test]
    public function aCallThatWasCutOffWaitsUntilAnotherProcessSaysThatItDidNotRun(): void
    {
        $this->cutOff();
        self::assertStringStartsWith('409 ', $answer = $this->request('never')['output']);
        self::assertStringContainsString('nobody knows yet whether it ran', $answer, 'its lock ended, and its key is not free');
        self::assertSame([0, 1], $this->stored());

        self::assertSame(['signal' => 0, 'exit' => 0, 'output' => "Settled: the next call like it runs.\n"], $this->settle('did-not-run'));

        self::assertStringStartsWith('201 ', $this->request('never')['output']);
        self::assertSame([1, 1], $this->stored());
        self::assertSame(1, $this->settle('did-not-run')['exit'], 'a call that has its result is not settled');
        self::assertSame([1, 1], $this->stored());
    }

    #[Test]
    public function aCallThatWasCutOffGetsTheBookThatAnotherProcessFound(): void
    {
        $this->cutOff();

        self::assertSame(0, $this->settle('ran', '{"id":41,"title":"Iracema","price":2500}')['exit']);

        self::assertSame('201 {"id":41,"title":"Iracema","price":2500}', $this->request('never')['output']);
        self::assertSame([0, 1], $this->stored(), 'and nothing ran again');
    }

    #[Test]
    public function theCommandSettlesNothingThatItDoesNotUnderstand(): void
    {
        $this->cutOff();

        self::assertSame([2, 2, 1, 1], [
            $this->settle('perhaps')['exit'],
            self::finish($this->start('bin/settle.php', 'nobody', self::KEY, self::IRACEMA, 'did-not-run'))['exit'],
            $this->settle('ran', 'not a book')['exit'],
            self::finish($this->start('bin/settle.php', 'crato-editor', self::KEY, '{"title": "Senhora", "price": 1}', 'did-not-run'))['exit'],
        ]);
        self::assertSame([0, 1], $this->stored());
    }

    /** @return array{signal: int, exit: int, output: string} */
    private function request(string $dies): array
    {
        return self::finish($this->start('tests/Support/request.php', $dies, self::KEY, self::IRACEMA));
    }

    /** @return array{signal: int, exit: int, output: string} */
    private function settle(string ...$answer): array
    {
        return self::finish($this->start('bin/settle.php', 'crato-editor', self::KEY, self::IRACEMA, ...array_values($answer)));
    }

    private function cutOff(): void
    {
        self::assertSame(['signal' => 9, 'exit' => -1, 'output' => 'Acquired'], self::finish($this->start('tests/Support/cut-off.php', self::KEY, self::IRACEMA)));
        usleep(1_100_000);
    }
}
