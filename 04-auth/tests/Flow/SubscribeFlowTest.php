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
use KaririCode\DependencyInjection\Core\Container;
use KaririCode\Framework\Integration\Console\FlowCommand;
use KaririCode\Http\Core\Message\ServerRequest;
use KaririCode\Http\Core\Message\Stream;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class SubscribeFlowTest extends TestCase
{
    #[Test]
    public function acceptsAValidPayload(): void
    {
        $result = SubscribeFlowProvider::standalone()->run(['email' => ' ANA@Example.COM ', 'name' => '  ana  ']);

        $run = $result->run;
        self::assertNotNull($run);
        /** @var mixed $prepared */
        $prepared = $run->state->data;
        self::assertInstanceOf(SubscribeInput::class, $prepared);
        self::assertSame('ana@example.com', $prepared->email);
        self::assertSame('Ana', $prepared->name);
        self::assertSame([], $run->state->history);
        self::assertSame(1.0, $run->metric('processor.handle.success'));
    }

    /**
     * @param array<string, mixed> $payload
     * @param list<array{string, string}> $errors
     */
    #[Test]
    #[DataProvider('invalidWireInputs')]
    public function rejectsEachFieldWhoseWireTypeIsWrong(array $payload, array $errors): void
    {
        $result = SubscribeFlowProvider::standalone()->run($payload);

        self::assertTrue($result->isRejected());
        self::assertSame($errors, array_map(static fn(\KaririCode\Framework\Core\Preparation\PreparationError $error): array => [$error->field, $error->code], $result->errors));
    }

    /** @return iterable<string, array{array<string, mixed>, list<array{string, string}>}> */
    public static function invalidWireInputs(): iterable
    {
        yield 'invalid email only' => [['email' => false, 'name' => 'Ana'], [['email', 'type']]];
        yield 'invalid name only' => [['email' => 'ana@example.com', 'name' => 7], [['name', 'type']]];
        yield 'both invalid' => [['email' => [], 'name' => []], [['email', 'type'], ['name', 'type']]];
        yield 'email absent' => [['name' => 'Ana'], [['email', 'required']]];
        yield 'name absent' => [['email' => 'ana@example.com'], [['name', 'required']]];
    }

    #[Test]
    public function acceptsTheMaximumNameLengthButNotOneMoreCharacter(): void
    {
        $flow = SubscribeFlowProvider::standalone();
        $maximum = 'A' . str_repeat('a', 254);
        $accepted = $flow->run(['email' => 'ana@example.com', 'name' => $maximum]);
        /** @var mixed $prepared */
        $prepared = $accepted->run?->state->data;
        self::assertInstanceOf(SubscribeInput::class, $prepared);
        self::assertSame($maximum, $prepared->name);

        $rejected = $flow->run(['email' => 'ana@example.com', 'name' => $maximum . 'A']);
        self::assertTrue($rejected->isRejected());
        self::assertNull($rejected->run);
        self::assertSame(['name'], array_map(static fn(\KaririCode\Framework\Core\Preparation\PreparationError $error): string => $error->field, $rejected->errors));
    }

    #[Test]
    public function theHttpEdgeAnswersJsonOrProblemDetails(): void
    {
        $edge = new SubscribeHttp(SubscribeFlowProvider::standalone());
        $accepted = $edge(new ServerRequest('POST', '/subscriptions', ['Content-Type' => 'application/json'], Stream::fromString(json_encode(['email' => 'ana@example.com', 'name' => 'text', 'campaign' => 'local'], JSON_THROW_ON_ERROR))));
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
        /** @var array{container: Container} $services */
        $services = require \dirname(__DIR__, 2) . '/config/container.php';
        $command = $services['container']->get(SubscribeConsole::class);
        self::assertInstanceOf(FlowCommand::class, $command);
        $console = ConsoleServiceProvider::buildApplication()->add($command);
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
