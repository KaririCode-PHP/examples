<?php

declare(strict_types=1);

namespace App\Tests\Resource;

use App\Resource\Book\BookResource;
use App\Resource\Book\BookStore;
use KaririCode\Http\Core\Message\ServerRequest;
use KaririCode\Http\Core\Message\Stream;
use KaririCode\RestApi\Exception\PreconditionFailedException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class BookResourceTest extends TestCase
{
    private string $file = '';

    #[\Override]
    protected function setUp(): void
    {
        $this->file = sys_get_temp_dir() . '/books-' . bin2hex(random_bytes(6)) . '.json';
    }

    #[\Override]
    protected function tearDown(): void
    {
        if (is_file($this->file)) {
            unlink($this->file);
        }
    }

    #[Test]
    public function addsShowsUpdatesListsAndRemovesARecord(): void
    {
        $resource = BookResource::create(new BookStore($this->file));

        $added = $resource->add(self::request('POST', '/books', ['title' => 'text', 'price' => 1]));
        self::assertSame(201, $added->getStatusCode());
        self::assertSame('/books/1', $added->getHeaderLine('Location'));

        $shown = $resource->show(self::request('GET', '/books/1')->withAttribute('id', 1));
        self::assertSame(200, $shown->getStatusCode());

        $patch = ['Content-Type' => 'application/merge-patch+json', 'If-Match' => $shown->getHeaderLine('ETag')];
        $updated = $resource->update(self::request('PATCH', '/books/1', ['title' => 'text', 'price' => 1], $patch)->withAttribute('id', 1));
        self::assertSame(200, $updated->getStatusCode());

        $listed = $resource->list(self::request('GET', '/books'));
        self::assertSame(200, $listed->getStatusCode());
        self::assertStringContainsString('"books"', (string) $listed->getBody());

        self::assertSame(204, $resource->remove(self::request('DELETE', '/books/1')->withAttribute('id', 1))->getStatusCode());
        self::assertSame(404, $resource->show(self::request('GET', '/books/1')->withAttribute('id', 1))->getStatusCode());
    }

    #[Test]
    public function answersAnInvalidRecordWith422(): void
    {
        $response = BookResource::create(new BookStore($this->file))->add(self::request('POST', '/books', ['title' => [], 'price' => []]));

        self::assertSame(422, $response->getStatusCode());
        self::assertSame('application/problem+json', $response->getHeaderLine('Content-Type'));
    }

    #[Test]
    public function refusesAChangeToAnOlderVersion(): void
    {
        $resource = BookResource::create(new BookStore($this->file));
        $resource->add(self::request('POST', '/books', ['title' => 'text', 'price' => 1]));

        $this->expectException(PreconditionFailedException::class);
        $resource->remove(self::request('DELETE', '/books/1', [], ['If-Match' => '"an-older-version"'])->withAttribute('id', 1));
    }

    /**
     * @param array<string, mixed>  $payload
     * @param array<string, string> $headers
     */
    private static function request(string $method, string $path, array $payload = [], array $headers = ['Content-Type' => 'application/json']): ServerRequest
    {
        return new ServerRequest($method, $path, $headers, Stream::fromString(json_encode($payload, JSON_THROW_ON_ERROR)));
    }
}
