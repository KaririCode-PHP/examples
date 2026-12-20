<?php

declare(strict_types=1);

namespace App\Tests\Resource;

use App\Resource\Book\BookFlowProvider;
use App\Resource\Book\BookInput;
use KaririCode\DependencyInjection\Core\Container;
use KaririCode\Framework\Core\Flow\Flow;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class BookFlowTest extends TestCase
{
    #[Test]
    public function acceptsAValidPayload(): void
    {
        /** @var array{container: Container} $services */
        $services = require \dirname(__DIR__, 2) . '/config/container.php';
        new BookFlowProvider()->register($services['container']);
        $flow = $services['container']->get(BookFlowProvider::FLOW);
        self::assertInstanceOf(Flow::class, $flow);
        $result = $flow->run(['title' => '  memórias  ', 'price' => 2500]);

        self::assertFalse($result->isRejected());
        /** @var mixed $prepared */
        $prepared = $result->run?->state->data;
        self::assertInstanceOf(BookInput::class, $prepared);
        self::assertSame('Memórias', $prepared->title);
        self::assertSame(2500, $prepared->price);
        self::assertSame(1.0, $result->run?->metric('processor.handle.success'));
    }

    #[Test]
    public function rejectsEachFieldWhoseWireTypeIsWrong(): void
    {
        $result = BookFlowProvider::standalone()->run(['title' => [], 'price' => []]);

        self::assertTrue($result->isRejected());
        self::assertSame(['title', 'price'], array_map(static fn(\KaririCode\Framework\Core\Preparation\PreparationError $error): string => $error->field, $result->errors));
    }
}
