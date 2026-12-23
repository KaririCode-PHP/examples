<?php

declare(strict_types=1);

namespace App\Tests\Flow;

use App\Tests\Support\Shop;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class PlaceOrderFlowTest extends TestCase
{
    #[Test]
    #[TestWith([1, 4500])]
    #[TestWith([9, 40500])]
    #[TestWith([10, 40500])]
    public function takesThePriceOfTheBook(int $quantity, int $total): void
    {
        $shop = new Shop();
        $shop->send('POST', '/books', ['title' => 'Vidas Secas', 'price' => 4500]);

        $order = $shop->send('POST', '/orders', ['email' => 'ana@example.com', 'book' => 1, 'quantity' => $quantity]);

        self::assertSame(200, $order->getStatusCode());
        self::assertSame(
            ['id' => 1, 'email' => 'ana@example.com', 'book' => 1, 'quantity' => $quantity, 'total' => $total],
            json_decode((string) $order->getBody(), true, flags: JSON_THROW_ON_ERROR),
        );
    }

    #[Test]
    public function theConsoleGivesTheAnswerOfHttp(): void
    {
        $shop = new Shop();
        $shop->send('POST', '/books', ['title' => 'Vidas Secas', 'price' => 4500]);

        self::assertSame(
            '{"id":1,"email":"ana@example.com","book":1,"quantity":2,"total":9000}',
            $shop->run('orders:place', ['email' => 'ana@example.com', 'book' => '1', 'quantity' => '2']),
        );
    }

    #[Test]
    public function refusesABookThatIsNotInTheCatalog(): void
    {
        self::assertSame(404, new Shop()->send('POST', '/orders', ['email' => 'ana@example.com', 'book' => 99, 'quantity' => 1])->getStatusCode());
    }

    #[Test]
    public function namesEveryInvalidField(): void
    {
        $refused = new Shop()->send('POST', '/orders', ['email' => 'ana', 'book' => 1, 'quantity' => 0]);

        self::assertSame(422, $refused->getStatusCode());
        self::assertStringContainsString('"pointer":"#/email"', (string) $refused->getBody());
        self::assertStringContainsString('"pointer":"#/quantity"', (string) $refused->getBody());
    }
}
