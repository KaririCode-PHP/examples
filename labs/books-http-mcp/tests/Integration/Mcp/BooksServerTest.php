<?php

declare(strict_types=1);

namespace BooksLab\Tests\Integration\Mcp;

use BooksLab\ApiKeys;
use BooksLab\Application;
use BooksLab\Mcp\AddBookTool;
use BooksLab\Mcp\BooksServer;
use BooksLab\Mcp\NewBook;
use BooksLab\Mcp\ReadShelfTool;
use BooksLab\Mcp\Shelf;
use BooksLab\Mcp\ShelfPolicy;
use BooksLab\Tests\Support\LostConnection;
use BooksLab\Tests\Support\ManualClock;
use BooksLab\Tests\Support\McpCall;
use BooksLab\Tests\Support\UsesLab;
use KaririCode\Contract\Security\Identity;
use KaririCode\Idempotency\Core\Idempotency;
use KaririCode\Idempotency\ValueObject\Claim;
use KaririCode\Mcp\Core\Wire;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/** The MCP door over the use case, the ORM and the database of the lab. */
#[CoversClass(AddBookTool::class)]
#[CoversClass(ApiKeys::class)]
#[CoversClass(BooksServer::class)]
#[CoversClass(NewBook::class)]
#[CoversClass(ReadShelfTool::class)]
#[CoversClass(Shelf::class)]
#[CoversClass(ShelfPolicy::class)]
final class BooksServerTest extends TestCase
{
    use UsesLab;

    #[Test]
    public function aBookIsAddedOnceForEachKeyAndStandsOnTheShelf(): void
    {
        $first = $this->say(McpCall::of('add_book', self::IRACEMA, self::KEY));

        self::assertSame(['id' => 1, 'price' => 2500, 'title' => 'Iracema'], McpCall::read($first, 'result', 'structuredContent'));
        self::assertSame($first, $this->say(McpCall::of('add_book', '{"price": 2500, "title": "Iracema"}', self::KEY)));
        self::assertSame([1, 1], $this->stored());
        self::assertSame([['id' => 1, 'price' => 2500, 'title' => 'Iracema']], McpCall::read($this->say(McpCall::of('read_shelf', '{}')), 'result', 'structuredContent', 'books'));
    }

    /** One use case, one scope, one digest: the key is of the operation, and not of the door. */
    #[Test]
    public function aKeyIsOneOperationAtBothDoors(): void
    {
        $http = $this->add();
        self::assertSame($http->id, McpCall::read($this->say(McpCall::of('add_book', self::IRACEMA, self::KEY)), 'result', 'structuredContent', 'id'));

        $mcp = McpCall::read($this->say(McpCall::of('add_book', '{"title": "Senhora", "price": 1800}', 'the-key-of-the-mcp-door')), 'result', 'structuredContent', 'id');
        self::assertSame($mcp, $this->add('{"title": "Senhora", "price": 1800}', 'the-key-of-the-mcp-door')->id);
        self::assertSame([2, 2], $this->stored());
    }

    /** @param list<string> $tools */
    #[Test]
    #[TestWith(['crato-editor-demo-key', ['read_shelf', 'add_book']])]
    #[TestWith(['crato-reader-demo-key', ['read_shelf']])]
    public function theListHasWhatTheCallerMayDo(string $key, array $tools): void
    {
        $list = McpCall::read($this->say(McpCall::message('tools/list'), $key), 'result', 'tools');

        self::assertIsArray($list);
        self::assertSame($tools, array_column($list, 'name'));
    }

    #[Test]
    public function whoLostTheRightGetsNoStoredResult(): void
    {
        $this->say(McpCall::of('add_book', self::IRACEMA, self::KEY));
        $clients = [...self::clients(), 'crato-editor' => [...self::clients()['crato-editor'], 'roles' => []]];

        $answer = $this->say(McpCall::of('add_book', self::IRACEMA, self::KEY), application: $this->application(clients: $clients), clients: $clients);

        self::assertSame(['code' => -32602, 'message' => 'Unknown tool.'], McpCall::read($answer, 'error'));
        self::assertSame([1, 1], $this->stored());
    }

    #[Test]
    #[TestWith(['{"title": "Iracema", "price": "2500"}'])]
    #[TestWith(['{"title": "Iracema", "price": 0}'])]
    #[TestWith(['{"title": " \t ", "price": 2500}'])]
    #[TestWith(['{"title": "", "price": 2500}'])]
    #[TestWith(['{"title": "Iracema", "price": 2500, "tenant_id": "b81e5d4c-2a6f-4f0d-8c77-51d9e3a4c902"}'])]
    public function argumentsThatDoNotFitStoreNothing(string $arguments): void
    {
        $answer = $this->say(McpCall::of('add_book', $arguments, self::KEY));

        self::assertTrue(McpCall::read($answer, 'result', 'isError'));
        self::assertStringStartsWith('Invalid arguments: ', self::text($answer));
        self::assertSame([0, 0], $this->stored());
    }

    /** What the schema accepts, the use case accepts: the longest title, in characters. */
    #[Test]
    public function theLongestTitleIsAddedAtThisDoorToo(): void
    {
        $title = 'É' . str_repeat('é', 254);

        self::assertSame($title, McpCall::read($this->say(McpCall::of('add_book', json_encode(['title' => $title, 'price' => 1], JSON_THROW_ON_ERROR), self::KEY)), 'result', 'structuredContent', 'title'));
    }

    #[Test]
    public function eachAnswerSaysWhatIsUnderTheKey(): void
    {
        $clock = new ManualClock();
        $application = $this->application($this->at($clock));
        $state = fn(string $arguments, string $key): mixed => McpCall::read($this->say(McpCall::of('add_book', $arguments, $key), application: $application), 'result', '_meta', 'org.kariricode/idempotency', 'state');

        self::assertNull($state(self::IRACEMA, self::KEY));
        self::assertSame('conflict', $state('{"title": "Iracema", "price": 1}', self::KEY));
        $clock->advance('+10 years');
        self::assertSame('already_ran', $state(self::IRACEMA, self::KEY));

        $call = self::call(key: 'a-call-that-was-cut-off');
        $store = $this->at($clock);
        $store->transactional(static fn(): Claim => new Idempotency($store)->begin(key: $call->key, fingerprint: $call->digest(), scope: $call->scope()));
        self::assertSame('unknown', $state(self::IRACEMA, 'a-call-that-was-cut-off'), 'still in flight');
        $clock->advance('+1 day');
        self::assertSame('unknown', $state(self::IRACEMA, 'a-call-that-was-cut-off'), 'and after its lock');
        self::assertSame([1, 2], $this->stored());

        $application->reconciliation->didNotRun($call);
        self::assertNull($state(self::IRACEMA, 'a-call-that-was-cut-off'), 'until somebody settles it');
        self::assertSame([2, 2], $this->stored());
    }

    /** The server cannot use its connection any more, so it answers and ends. McpTest shows the next one. */
    #[Test]
    public function aTransactionThatStaysOpenEndsTheServer(): void
    {
        $this->say(McpCall::of('add_book', self::IRACEMA, self::KEY));

        $answers = $this->say(McpCall::of('add_book', '{"title": "Iracema", "price": 1}', self::KEY) . "\n" . McpCall::of('read_shelf', '{}'), application: $this->withoutRollback());

        self::assertSame(1, substr_count($answers, "\n"), 'one answer, and then the end');
        self::assertSame(['code' => -32603, 'message' => 'Internal error.'], McpCall::read($answers, 'error'));
    }

    /** The connection is gone, so every other call would fail like the first. McpTest does it with a real one. */
    #[Test]
    public function aConnectionThatIsLostEndsTheServer(): void
    {
        $pdo = new LostConnection($this->dsn, (string) getenv('BOOKS_TEST_USER'));
        $shop = Application::create($pdo, self::clients());
        self::assertTrue($shop->isHealthy());
        $pdo->isLost = true;

        $answers = $this->say(McpCall::of('read_shelf', '{}') . "\n" . McpCall::of('read_shelf', '{}'), application: $shop);

        self::assertSame(1, substr_count($answers, "\n"), 'one answer, and then the end');
        self::assertSame(-32603, McpCall::read($answers, 'error', 'code'));
    }

    #[Test]
    public function aTenantSeesItsOwnShelf(): void
    {
        $this->say(McpCall::of('add_book', self::IRACEMA, self::KEY));

        self::assertSame([], McpCall::read($this->say(McpCall::of('read_shelf', '{}'), 'exu-editor-demo-key'), 'result', 'structuredContent', 'books'));
        self::assertCount(1, (array) McpCall::read($this->say(McpCall::of('read_shelf', '{}'), 'crato-reader-demo-key'), 'result', 'structuredContent', 'books'));
    }

    #[Test]
    public function aKeyThatNobodyHasIsNobody(): void
    {
        $keys = new ApiKeys(self::clients());

        self::assertNull($keys->identity(''));
        self::assertNull($keys->identity('exu-editor'));
        self::assertSame(['exu-editor', ['editor']], [$keys->identity('exu-editor-demo-key')?->subject, $keys->identity('exu-editor-demo-key')?->roles]);
    }

    /** @param array<string, array{key: string, roles: list<string>, tenant: string}>|null $clients */
    private function say(string $message, string $key = 'crato-editor-demo-key', ?Application $application = null, ?array $clients = null): string
    {
        [$input, $output] = [tmpfile(), tmpfile()];
        $caller = static fn(): ?Identity => new ApiKeys($clients ?? self::clients())->identity($key);
        self::assertNotFalse($input);
        self::assertNotFalse($output);
        fwrite($input, $message . "\n");
        rewind($input);

        BooksServer::of($application ?? $this->application(), $caller, new NullLogger())->serve(Wire::of($input, $output));

        rewind($output);

        return (string) stream_get_contents($output);
    }

    private static function text(string $answer): string
    {
        $text = McpCall::read($answer, 'result', 'content', 0, 'text');

        return is_string($text) ? $text : '';
    }
}
