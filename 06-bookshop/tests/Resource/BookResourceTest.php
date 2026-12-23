<?php

declare(strict_types=1);

namespace App\Tests\Resource;

use App\Tests\Support\Shop;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class BookResourceTest extends TestCase
{
    #[Test]
    public function addsShowsUpdatesListsAndRemovesABook(): void
    {
        $shop = new Shop();

        $added = $shop->send('POST', '/books', ['title' => ' vidas secas ', 'price' => 4500]);
        self::assertSame(201, $added->getStatusCode());
        self::assertSame('/books/1', $added->getHeaderLine('Location'));

        $updated = $shop->send('PATCH', '/books/1', ['price' => 3900], ['If-Match' => $added->getHeaderLine('ETag')]);
        self::assertSame(200, $updated->getStatusCode());
        self::assertStringContainsString('{"title":"Vidas Secas","price":3900', (string) $updated->getBody());

        self::assertSame((string) $updated->getBody(), (string) $shop->send('GET', '/books/1')->getBody());
        self::assertStringContainsString('"Vidas Secas"', (string) $shop->send('GET', '/books')->getBody());
        self::assertSame(204, $shop->send('DELETE', '/books/1')->getStatusCode());
        self::assertSame(404, $shop->send('GET', '/books/1')->getStatusCode());
    }

    #[Test]
    public function answersAnInvalidBookWith422(): void
    {
        $refused = new Shop()->send('POST', '/books', ['title' => '', 'price' => 0]);

        self::assertSame(422, $refused->getStatusCode());
        self::assertSame('application/problem+json', $refused->getHeaderLine('Content-Type'));
    }

    #[Test]
    public function refusesAChangeToAnOlderVersion(): void
    {
        $shop = new Shop();
        $first = $shop->send('POST', '/books', ['title' => 'Vidas Secas', 'price' => 4500])->getHeaderLine('ETag');
        $shop->send('PATCH', '/books/1', ['price' => 3900]);

        self::assertSame(412, $shop->send('PATCH', '/books/1', ['price' => 5200], ['If-Match' => $first])->getStatusCode());
        self::assertStringContainsString('"price":3900', (string) $shop->send('GET', '/books/1')->getBody());
    }
}
