<?php

declare(strict_types=1);

namespace App\Tests\Flow;

use App\Flow\PlaceOrder\PlaceOrderConsole;
use App\Flow\PlaceOrder\PlaceOrderFlowProvider;
use App\Flow\PlaceOrder\PlacedOrder;
use App\Flow\PlaceOrder\PlaceOrderHttp;
use KaririCode\Console\Core\Input\ArrayInput;
use KaririCode\Console\Core\Output\BufferedOutput;
use KaririCode\Console\Enum\ExitCode;
use KaririCode\Console\Provider\ConsoleServiceProvider;
use KaririCode\Http\Core\Message\ServerRequest;
use KaririCode\Http\Core\Message\Stream;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class PlaceOrderFlowTest extends TestCase
{
    #[Test]
    public function pricesTheOrderFromTheCatalog(): void
    {
        $result = PlaceOrderFlowProvider::standalone()->run(['sku' => ' kc-mug ', 'quantity' => 3]);

        self::assertFalse($result->isRejected());
        self::assertEquals(new PlacedOrder(sku: 'KC-MUG', quantity: 3, unitPriceCents: 2500, totalCents: 7500), $result->run?->state->data);
    }

    #[Test]
    public function rejectsAnSkuOutOfTheCatalogAndAQuantityBelowOne(): void
    {
        $unknown = PlaceOrderFlowProvider::standalone()->run(['sku' => 'KC-HAT', 'quantity' => 1]);
        $none = PlaceOrderFlowProvider::standalone()->run(['sku' => 'KC-MUG', 'quantity' => 0]);

        self::assertSame(['unknown'], array_map(static fn (\KaririCode\Framework\Core\Preparation\PreparationError $error): string => $error->code, $unknown->errors));
        self::assertSame(['quantity'], array_map(static fn (\KaririCode\Framework\Core\Preparation\PreparationError $error): string => $error->field, $none->errors));
    }

    #[Test]
    public function rejectsEachFieldWhoseWireTypeIsWrong(): void
    {
        $result = PlaceOrderFlowProvider::standalone()->run(['sku' => [], 'quantity' => []]);

        self::assertTrue($result->isRejected());
        self::assertSame(['sku', 'quantity'], array_map(static fn (\KaririCode\Framework\Core\Preparation\PreparationError $error): string => $error->field, $result->errors));
    }

    #[Test]
    public function theHttpEdgeAnswersJsonOrProblemDetails(): void
    {
        $edge = new PlaceOrderHttp(PlaceOrderFlowProvider::standalone());
        $accepted = $edge(new ServerRequest('POST', '/orders', ['Content-Type' => 'application/json'], Stream::fromString(json_encode(['sku' => 'KC-MUG', 'quantity' => 1], JSON_THROW_ON_ERROR))));
        $rejected = $edge(new ServerRequest('POST', '/orders', ['Content-Type' => 'application/json'], Stream::fromString('{}')));

        self::assertSame(200, $accepted->getStatusCode());
        self::assertSame(422, $rejected->getStatusCode());
        self::assertSame('application/problem+json', $rejected->getHeaderLine('Content-Type'));
    }

    #[Test]
    public function theConsoleEdgeRunsTheSameFlow(): void
    {
        $console = ConsoleServiceProvider::buildApplication()->add(PlaceOrderConsole::create(PlaceOrderFlowProvider::standalone()));
        $result = $console->run('orders:place', new ArrayInput(['sku' => 'KC-MUG', 'quantity' => '1']), new BufferedOutput());

        self::assertSame(ExitCode::Success, $result->exitCode);
    }
}
