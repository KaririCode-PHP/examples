<?php

declare(strict_types=1);

namespace App\Tests\Resource;

use App\Resource\Book\BookFlow;
use App\Resource\Book\BookInput;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class BookFlowTest extends TestCase
{
    #[Test]
    public function acceptsAValidPayload(): void
    {
        $result = BookFlow::create()->run(['title' => 'text', 'price' => 1]);

        self::assertFalse($result->isRejected());
        self::assertInstanceOf(BookInput::class, $result->run?->state->data);
    }

    #[Test]
    public function rejectsEachFieldWhoseWireTypeIsWrong(): void
    {
        $result = BookFlow::create()->run(['title' => [], 'price' => []]);

        self::assertTrue($result->isRejected());
        self::assertSame(['title', 'price'], array_map(static fn (\KaririCode\Framework\Core\Preparation\PreparationError $error): string => $error->field, $result->errors));
    }
}
