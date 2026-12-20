<?php

declare(strict_types=1);

namespace App\Tests\Resource;

use App\Resource\Book\BookResource;
use App\Resource\Book\BookStore;
use KaririCode\Http\Core\Message\ServerRequest;
use KaririCode\Http\Core\Message\Stream;
use KaririCode\RestApi\Exception\PreconditionFailedException;
use PHPUnit\Framework\Attributes\DataProvider;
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
    public function cacheRevalidationAndConditionalRemovalPreserveOtherBooks(): void
    {
        $store = new BookStore($this->file);
        $first = $store->add(['title' => 'Caminhos', 'price' => 3200]);
        $other = ['title' => 'Memórias', 'price' => 4500];
        $second = $store->add($other);
        $resource = BookResource::create($store);
        $path = '/books/' . $first;
        $shown = $resource->show(self::request('GET', $path, headers: ['Accept' => 'application/json'])->withAttribute('id', $first));
        $tag = $shown->getHeaderLine('ETag');
        self::assertNotSame('', $tag);
        $cached = $resource->show(self::request('GET', $path, headers: ['Accept' => 'application/json', 'If-None-Match' => $tag])->withAttribute('id', $first));
        self::assertSame(304, $cached->getStatusCode());
        self::assertSame('', (string) $cached->getBody());
        $removed = $resource->remove(self::request('DELETE', $path, headers: ['Accept' => 'application/json', 'If-Match' => $tag])->withAttribute('id', $first));
        self::assertSame(204, $removed->getStatusCode());
        self::assertSame('', (string) $removed->getBody());
        self::assertSame([$second => $other], new BookStore($this->file)->all());
        self::assertSame($second + 1, new BookStore($this->file)->add(['title' => 'Next', 'price' => 100]));
    }

    #[Test]
    public function aCorruptCatalogIsNeverOverwrittenByAnAdd(): void
    {
        $corrupt = '{"next":3,"records":';
        self::assertNotFalse(file_put_contents($this->file, $corrupt));
        $resource = BookResource::create(new BookStore($this->file));

        try {
            $resource->add(self::request('POST', '/books', ['title' => 'Book', 'price' => 100]));
            self::fail('The unreadable catalog must not be replaced with a new one.');
        } catch (\JsonException) {
            self::assertSame($corrupt, file_get_contents($this->file));
        }
    }

    #[Test]
    public function onlyWellFormedRecordsAreReturnedFromAnExistingCatalog(): void
    {
        $valid = ['title' => 'Valid Book', 'price' => 2500];
        self::assertNotFalse(file_put_contents($this->file, json_encode([
            'next' => 8,
            'records' => ['notes' => ['title' => 'Metadata'], 2 => 'not a record', 7 => $valid],
        ], JSON_THROW_ON_ERROR)));

        $store = new BookStore($this->file);
        self::assertSame([7 => $valid], $store->all());
        self::assertSame($valid, $store->find(7));
        self::assertNull($store->find(2));
        self::assertSame(8, $store->add(['title' => 'Next Book', 'price' => 3000]));
    }

    #[Test]
    public function aNewCatalogCanCreateItsDirectoryAndBeReopened(): void
    {
        $directory = $this->file . '.data';
        $file = $directory . '/catalog.json';
        $book = ['title' => 'Memórias', 'price' => 2500];

        try {
            self::assertSame(1, new BookStore($file)->add($book));
            self::assertFileExists($file);
            self::assertSame($book, new BookStore($file)->find(1));
        } finally {
            if (is_file($file)) {
                unlink($file);
            }
            if (is_dir($directory)) {
                rmdir($directory);
            }
        }
    }

    #[Test]
    public function theJsonApiRepresentationIdentifiesTheBookAndLinksToIt(): void
    {
        $store = new BookStore($this->file);
        $fields = ['title' => 'Memórias', 'price' => 2500];
        $key = $store->add($fields);
        $response = BookResource::create($store)->show(self::request(
            'GET',
            '/books/' . $key,
            headers: ['Accept' => 'application/vnd.api+json'],
        )->withAttribute('id', $key));

        self::assertSame('application/vnd.api+json', $response->getHeaderLine('Content-Type'));
        /** @var array{data: array<string, mixed>} $document */
        $document = json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);
        self::assertSame([
            'type' => 'books',
            'id' => (string) $key,
            'attributes' => $fields,
            'links' => ['self' => '/books/' . $key],
        ], $document['data']);
    }

    #[Test]
    public function answersAnInvalidRecordWith422(): void
    {
        $response = BookResource::create(new BookStore($this->file))->add(self::request('POST', '/books', ['title' => [], 'price' => []]));

        self::assertSame(422, $response->getStatusCode());
        self::assertSame('application/problem+json', $response->getHeaderLine('Content-Type'));
    }

    #[Test]
    public function aMergePatchPreservesOmittedFieldsAndRefreshesTheTag(): void
    {
        $store = new BookStore($this->file);
        $key = $store->add(['title' => 'Original', 'price' => 2500]);
        $resource = BookResource::create($store);
        $path = '/books/' . $key;
        $show = self::request('GET', $path)->withAttribute('id', (string) $key);
        $before = $resource->show($show);
        $tag = $before->getHeaderLine('ETag');
        self::assertNotSame('', $tag);
        $headers = ['Content-Type' => 'application/merge-patch+json', 'If-Match' => $tag];
        $updated = $resource->update(self::request('PATCH', $path, ['title' => '  revised book  '], $headers)->withAttribute('id', (string) $key));

        self::assertSame(200, $updated->getStatusCode());
        self::assertSame(['title' => 'Revised Book', 'price' => 2500], new BookStore($this->file)->find($key));
        self::assertNotSame($tag, $resource->show($show)->getHeaderLine('ETag'));
        try {
            $resource->update(self::request('PATCH', $path, ['price' => 3000], $headers)->withAttribute('id', (string) $key));
            self::fail('A stale PATCH must not be applied.');
        } catch (PreconditionFailedException) {
            self::assertSame(['title' => 'Revised Book', 'price' => 2500], new BookStore($this->file)->find($key));
        }
    }

    /** @param array<string, mixed> $payload */
    #[Test]
    #[DataProvider('invalidBooks')]
    public function rejectsInvalidFieldsWithoutCreatingTheStore(array $payload, string $field, string $code, string $detail): void
    {
        $response = BookResource::create(new BookStore($this->file))->add(self::request('POST', '/books', $payload));

        self::assertSame(422, $response->getStatusCode());
        /** @var array{errors: list<array{detail: string, pointer: string, code: string}>} $problem */
        $problem = json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);
        self::assertSame([['detail' => $detail, 'pointer' => '#/' . $field, 'code' => $code]], $problem['errors']);
        self::assertFileDoesNotExist($this->file);
    }

    /** @return iterable<string, array{array<string, mixed>, string, string, string}> */
    public static function invalidBooks(): iterable
    {
        yield 'title missing' => [['price' => 2500], 'title', 'required', 'The title is required.'];
        yield 'title not text' => [['title' => 7, 'price' => 2500], 'title', 'type', 'The title must be text.'];
        yield 'title blank after normalization' => [['title' => '   ', 'price' => 2500], 'title', 'logic.required', 'The title field is required.'];
        yield 'title too long' => [['title' => str_repeat('A', 256), 'price' => 2500], 'title', 'string.length_max', 'The title must be at most 255 characters.'];
        yield 'price missing' => [['title' => 'Book'], 'price', 'required', 'The price is required.'];
        yield 'price not an integer' => [['title' => 'Book', 'price' => '2500'], 'price', 'type', 'The price must be a whole number.'];
        yield 'price not positive' => [['title' => 'Book', 'price' => -1], 'price', 'numeric.positive', 'The price must be a positive number.'];
    }

    #[Test]
    public function aMissingBookDoesNotTurnIntoAnUpsert(): void
    {
        $store = new BookStore($this->file);
        $fields = ['title' => 'Unchanged', 'price' => 100];
        $store->add($fields);
        $resource = BookResource::create($store);
        $path = '/books/9';
        $patch = $resource->update(self::request('PATCH', $path, ['price' => 3000], ['Content-Type' => 'application/merge-patch+json'])->withAttribute('id', 9));
        $remove = $resource->remove(self::request('DELETE', $path)->withAttribute('id', 9));

        self::assertSame(404, $patch->getStatusCode());
        self::assertSame(404, $remove->getStatusCode());
        self::assertSame('application/problem+json', $patch->getHeaderLine('Content-Type'));
        self::assertSame([1 => $fields], new BookStore($this->file)->all());
    }

    #[Test]
    public function aMissingOrMalformedRouteIdentifierDoesNotSelectTheFirstBook(): void
    {
        $store = new BookStore($this->file);
        self::assertSame(1, $store->add(['title' => 'Book', 'price' => 100]));
        $resource = BookResource::create($store);
        $request = self::request('GET', '/books/unknown');

        self::assertSame(404, $resource->show($request)->getStatusCode());
        self::assertSame(404, $resource->show($request->withAttribute('id', 'unknown'))->getStatusCode());
    }

    #[Test]
    public function theCatalogUsesItsDefaultPageAndCapsClientPageSize(): void
    {
        $records = [];
        foreach (range(1, 101) as $id) {
            $records[$id] = ['title' => 'Book ' . $id, 'price' => $id];
        }
        self::assertNotFalse(file_put_contents($this->file, json_encode(['next' => 102, 'records' => $records], JSON_THROW_ON_ERROR)));
        $resource = BookResource::create(new BookStore($this->file));
        $request = self::request('GET', '/books', headers: ['Accept' => 'application/hal+json']);
        $pages = [
            [[], 20, 'Book 1', 'Book 20'],
            [['size' => 1, 'number' => 2], 1, 'Book 2', 'Book 2'],
            [['size' => 0, 'number' => -1], 20, 'Book 1', 'Book 20'],
            [['size' => 1000], 100, 'Book 1', 'Book 100'],
        ];
        foreach ($pages as [$page, $count, $first, $last]) {
            $response = $resource->list($request->withQueryParams(['page' => $page]));
            self::assertSame(200, $response->getStatusCode());
            /** @var array{_embedded: array{books: list<array{title: string}>}} $body */
            $body = json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);
            $items = $body['_embedded']['books'];
            self::assertCount($count, $items);
            self::assertSame($first, $items[0]['title']);
            self::assertSame($last, $items[$count - 1]['title']);
        }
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
