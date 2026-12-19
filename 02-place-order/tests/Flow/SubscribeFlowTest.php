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
        $result = SubscribeFlowProvider::standalone()->run(['email' => 'ana@example.com', 'name' => 'text']);

        self::assertFalse($result->isRejected());
        self::assertInstanceOf(SubscribeInput::class, $result->run?->state->data);
    }

    #[Test]
    public function rejectsEachFieldWhoseWireTypeIsWrong(): void
    {
        $result = SubscribeFlowProvider::standalone()->run(['email' => [], 'name' => []]);

        self::assertTrue($result->isRejected());
        self::assertSame(['email', 'name'], array_map(static fn (\KaririCode\Framework\Core\Preparation\PreparationError $error): string => $error->field, $result->errors));
    }

    #[Test]
    public function theHttpEdgeAnswersJsonOrProblemDetails(): void
    {
        $edge = new SubscribeHttp(SubscribeFlowProvider::standalone());
        $accepted = $edge(new ServerRequest('POST', '/subscriptions', ['Content-Type' => 'application/json'], Stream::fromString(json_encode(['email' => 'ana@example.com', 'name' => 'text'], JSON_THROW_ON_ERROR))));
        $rejected = $edge(new ServerRequest('POST', '/subscriptions', ['Content-Type' => 'application/json'], Stream::fromString('{}')));

        self::assertSame(200, $accepted->getStatusCode());
        self::assertSame(422, $rejected->getStatusCode());
        self::assertSame('application/problem+json', $rejected->getHeaderLine('Content-Type'));
    }

    #[Test]
    public function theConsoleEdgeRunsTheSameFlow(): void
    {
        $console = ConsoleServiceProvider::buildApplication()->add(SubscribeConsole::create(SubscribeFlowProvider::standalone()));
        $result = $console->run('subscribe', new ArrayInput(['email' => 'ana@example.com', 'name' => 'text']), new BufferedOutput());

        self::assertSame(ExitCode::Success, $result->exitCode);
    }
}
