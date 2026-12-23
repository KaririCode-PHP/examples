<?php

declare(strict_types=1);

namespace App\Tests\Auth;

use App\Tests\Support\Shop;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class GuardedWritesTest extends TestCase
{
    #[Test]
    #[TestWith(['POST', '/books', '', 401])]
    #[TestWith(['POST', '/books', 'guess', 401])]
    #[TestWith(['PATCH', '/books/1', '', 401])]
    #[TestWith(['DELETE', '/books/1', '', 401])]
    #[TestWith(['DELETE', '//books/1', '', 401])]
    #[TestWith(['DELETE', '/books/1', 'editor-key', 403])]
    public function aRefusedWriteChangesNothing(string $method, string $path, string $key, int $status): void
    {
        $shop = new Shop();
        $shop->send('POST', '/books', ['title' => 'Vidas Secas', 'price' => 4500]);
        $before = (string) $shop->send('GET', '/books')->getBody();

        $refused = $shop->send($method, $path, ['title' => 'Refused', 'price' => 1], ['X-API-Key' => $key]);

        self::assertSame($status, $refused->getStatusCode());
        self::assertSame($before, (string) $shop->send('GET', '/books')->getBody());
    }

    #[Test]
    public function anEditorAddsAndUpdates(): void
    {
        $shop = new Shop();
        $editor = ['X-API-Key' => 'editor-key'];

        self::assertSame(201, $shop->send('POST', '/books', ['title' => 'Vidas Secas', 'price' => 4500], $editor)->getStatusCode());
        self::assertSame(200, $shop->send('PATCH', '/books/1', ['price' => 3900], $editor)->getStatusCode());
    }
}
