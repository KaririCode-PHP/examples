<?php

declare(strict_types=1);

namespace App\Tests\Flow;

use App\Flow\Subscribe\SubscribeConsole;
use App\Flow\Subscribe\SubscribeFlowProvider;
use App\Flow\Subscribe\SubscribeHttp;
use App\Flow\Subscribe\SubscribeInput;
use KaririCode\Console\Core\Input\ArrayInput;
use KaririCode\Console\Core\Output\BufferedOutput;
use KaririCode\Console\Enum\ExitCode;
use KaririCode\Console\Provider\ConsoleServiceProvider;
use KaririCode\Http\Core\Message\ServerRequest;
use KaririCode\Http\Core\Message\Stream;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class SubscribeFlowTest extends TestCase
{
    #[Test]
    public function acceptsAValidPayload(): void
    {
        $result = SubscribeFlowProvider::standalone()->run(['email' => ' ANA@Example.COM ', 'name' => '  ana  ']);

        self::assertFalse($result->isRejected());
        /** @var mixed $prepared */
        $prepared = $result->run?->state->data;
        self::assertInstanceOf(SubscribeInput::class, $prepared);
        self::assertSame('ana@example.com', $prepared->email);
        self::assertSame('Ana', $prepared->name);
    }

    #[Test]
    public function rejectsEachFieldWhoseWireTypeIsWrong(): void
    {
        $result = SubscribeFlowProvider::standalone()->run(['email' => [], 'name' => []]);

        self::assertTrue($result->isRejected());
        self::assertSame(['email', 'name'], array_map(static fn(\KaririCode\Framework\Core\Preparation\PreparationError $error): string => $error->field, $result->errors));
    }

    #[Test]
    public function theHttpEdgeAnswersJsonOrProblemDetails(): void
    {
        $edge = new SubscribeHttp(SubscribeFlowProvider::standalone());
        $accepted = $edge(new ServerRequest('POST', '/subscriptions', ['Content-Type' => 'application/json'], Stream::fromString(json_encode(['email' => 'ana@example.com', 'name' => 'text'], JSON_THROW_ON_ERROR))));
        $rejected = $edge(new ServerRequest('POST', '/subscriptions', ['Content-Type' => 'application/json'], Stream::fromString('"not an object"')));

        self::assertSame(200, $accepted->getStatusCode());
        self::assertSame('application/json; charset=utf-8', $accepted->getHeaderLine('Content-Type'));
        self::assertSame(['email' => 'ana@example.com', 'name' => 'Text'], json_decode((string) $accepted->getBody(), true, flags: JSON_THROW_ON_ERROR));
        self::assertSame(422, $rejected->getStatusCode());
        self::assertSame('application/problem+json', $rejected->getHeaderLine('Content-Type'));
        /** @var array{errors: list<array{pointer: string, code: string}>} $problem */
        $problem = json_decode((string) $rejected->getBody(), true, flags: JSON_THROW_ON_ERROR);
        self::assertSame(['#/email', '#/name'], array_column($problem['errors'], 'pointer'));
        self::assertSame(['required', 'required'], array_column($problem['errors'], 'code'));
    }

    #[Test]
    public function theConsoleEdgeRunsTheSameFlow(): void
    {
        $console = ConsoleServiceProvider::buildApplication()->add(SubscribeConsole::create(SubscribeFlowProvider::standalone()));
        $output = new BufferedOutput();
        $result = $console->run('subscribe', new ArrayInput(['email' => ' ANA@Example.COM ', 'name' => '  text ']), $output);

        self::assertSame(ExitCode::Success, $result->exitCode);
        self::assertSame(['email' => 'ana@example.com', 'name' => 'Text'], json_decode(trim($output->fetch()), true, flags: JSON_THROW_ON_ERROR));

        $denied = new BufferedOutput();
        $invalid = $console->run('subscribe', new ArrayInput(['email' => 'not-an-email', 'name' => 'Text']), $denied);

        self::assertSame(ExitCode::DataError, $invalid->exitCode);
        self::assertStringContainsString('email', $denied->fetch());
        self::assertStringNotContainsString('{"email":', $denied->fetch());
    }
}
