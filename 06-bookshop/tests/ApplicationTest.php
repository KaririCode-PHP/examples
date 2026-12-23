<?php

declare(strict_types=1);

namespace App\Tests;

use KaririCode\Console\Contract\Command;
use KaririCode\Console\Core\Application as ConsoleApplication;
use KaririCode\Console\Core\Input\ArrayInput;
use KaririCode\Console\Core\Output\BufferedOutput;
use KaririCode\Console\Enum\ExitCode;
use KaririCode\Console\Provider\ConsoleServiceProvider;
use KaririCode\DependencyInjection\Core\Container;
use KaririCode\Framework\Core\Http\HttpKernel;
use KaririCode\Http\Core\Message\ServerRequest;
use KaririCode\Http\Core\Message\Stream;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ApplicationTest extends TestCase
{
    #[Test]
    public function answersTheHealthCheck(): void
    {
        $response = self::kernel()->handle(new ServerRequest('GET', '/health'));

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('{"status":"ok"}', (string) $response->getBody());
    }

    #[Test]
    public function answersAnUnknownRouteWithProblemDetails(): void
    {
        $response = self::kernel()->handle(new ServerRequest('GET', '/missing'));

        self::assertSame(404, $response->getStatusCode());
        self::assertSame('application/problem+json', $response->getHeaderLine('Content-Type'));
    }

    #[Test]
    public function resolvesTheRegisteredSubscriptionFlow(): void
    {
        $response = self::kernel()->handle(new ServerRequest(
            'POST',
            '/subscriptions',
            ['Content-Type' => 'application/json'],
            Stream::fromString('{"email":" Ana@Example.COM ","name":" Élodie "}'),
        ));

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('application/json; charset=utf-8', $response->getHeaderLine('Content-Type'));
        self::assertStringContainsString('Élodie', (string) $response->getBody());
        self::assertSame(
            ['email' => 'ana@example.com', 'name' => 'Élodie'],
            json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR),
        );
    }

    #[Test]
    public function theRegisteredConsoleReturnsTheNormalizedSubscription(): void
    {
        $console = self::subscriptionConsole();
        $output = new BufferedOutput();

        $result = $console->run('subscribe', new ArrayInput(['email' => ' Ana@Example.COM ', 'name' => ' Élodie ']), $output);

        self::assertSame(ExitCode::Success, $result->exitCode);
        self::assertStringContainsString('Élodie', $output->buffer);
        self::assertSame(
            ['email' => 'ana@example.com', 'name' => 'Élodie'],
            json_decode($output->buffer, true, flags: JSON_THROW_ON_ERROR),
        );
    }

    #[Test]
    public function theConsoleRejectsAnOmittedArgumentBeforeRunningTheFlow(): void
    {
        $output = new BufferedOutput();
        $result = self::subscriptionConsole()->run('subscribe', new ArrayInput(['email' => 'ana@example.com']), $output);

        self::assertSame(ExitCode::Invalid, $result->exitCode);
        self::assertStringContainsString('name', $output->buffer);
    }

    #[Test]
    public function bothRegisteredEdgesRejectAnInvalidEmail(): void
    {
        $response = self::kernel()->handle(new ServerRequest(
            'POST',
            '/subscriptions',
            ['Content-Type' => 'application/json'],
            Stream::fromString('{"email":"not-an-email","name":"Ana"}'),
        ));
        self::assertSame(422, $response->getStatusCode());
        self::assertSame('application/problem+json', $response->getHeaderLine('Content-Type'));

        $output = new BufferedOutput();
        $result = self::subscriptionConsole()->run('subscribe', new ArrayInput(['email' => 'not-an-email', 'name' => 'Ana']), $output);

        self::assertNotSame(ExitCode::Success, $result->exitCode);
        self::assertStringContainsString('email', $output->buffer);
    }

    #[Test]
    public function reportsMissingAndWrongTypeFieldsIndividually(): void
    {
        $kernel = self::kernel();
        foreach ([
            ['{"email":"ana@example.com"}', 'The name is required.'],
            ['{"email":"ana@example.com","name":1}', 'The name must be text.'],
            ['{"email":1,"name":"Ana"}', 'The email must be text.'],
        ] as [$body, $message]) {
            $response = $kernel->handle(new ServerRequest('POST', '/subscriptions', ['Content-Type' => 'application/json'], Stream::fromString($body)));
            self::assertSame(422, $response->getStatusCode());
            self::assertStringContainsString($message, (string) $response->getBody());
        }
    }

    #[Test]
    public function appliesTheMaximumNameLengthInclusively(): void
    {
        $kernel = self::kernel();
        foreach ([255 => 200, 256 => 422] as $length => $status) {
            $body = json_encode(['email' => 'ana@example.com', 'name' => str_repeat('A', $length)], JSON_THROW_ON_ERROR);
            $response = $kernel->handle(new ServerRequest('POST', '/subscriptions', ['Content-Type' => 'application/json'], Stream::fromString($body)));

            self::assertSame($status, $response->getStatusCode());
        }
    }

    private static function subscriptionConsole(): ConsoleApplication
    {
        /** @var array{container: Container} $services */
        $services = require \dirname(__DIR__) . '/config/container.php';
        /** @var list<class-string> $commands */
        $commands = require \dirname(__DIR__) . '/config/commands.php';
        $console = ConsoleServiceProvider::buildApplication();

        foreach ($commands as $command) {
            $entry = $services['container']->get($command);
            self::assertInstanceOf(Command::class, $entry);
            $console->add($entry);
        }

        return $console;
    }


    private static function kernel(): HttpKernel
    {
        $kernel = require \dirname(__DIR__) . '/config/http.php';
        self::assertInstanceOf(HttpKernel::class, $kernel);

        return $kernel;
    }
}
