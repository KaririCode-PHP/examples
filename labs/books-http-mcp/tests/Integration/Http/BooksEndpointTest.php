<?php

declare(strict_types=1);

namespace BooksLab\Tests\Integration\Http;

use BooksLab\Application;
use BooksLab\Http\BooksEndpoint;
use BooksLab\Http\TenantIdentityProvider;
use BooksLab\Tests\Support\CutStore;
use BooksLab\Tests\Support\UsesLab;
use KaririCode\Http\Core\Factory\HttpFactory;
use KaririCode\Idempotency\Core\Store\PdoStore;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;

#[CoversClass(BooksEndpoint::class)]
#[CoversClass(TenantIdentityProvider::class)]
#[CoversClass(Application::class)]
final class BooksEndpointTest extends TestCase
{
    use UsesLab;

    #[Test]
    public function aBookIsCreatedAndTheSameRequestGetsTheSameAnswer(): void
    {
        foreach (['"' . self::KEY . '"', '  "' . self::KEY . '"  '] as $key) {
            $response = $this->post(key: $key);

            self::assertSame(
                [201, 'application/json', '/books/1', '{"id":1,"title":"Iracema","price":2500}'],
                [$response->getStatusCode(), $response->getHeaderLine('Content-Type'), $response->getHeaderLine('Location'), (string) $response->getBody()],
            );
        }

        self::assertSame([1, 1], $this->stored());
    }

    #[Test]
    public function theUseCaseAnswersAnotherDoorWithTheBookThatHttpAdded(): void
    {
        $this->post();

        self::assertSame('{"id":1,"title":"Iracema","price":2500}', $this->add()->toJson(), 'the same key and the same arguments, without HTTP');
        self::assertSame([1, 1], $this->stored());
    }

    /** @return iterable<string, array{array<string, mixed>, int, string|null}> what is sent, the status, and the code of the problem */
    public static function refusals(): iterable
    {
        yield 'no credential' => [['credential' => null], 401, null];
        yield 'a credential that nobody has' => [['credential' => 'guessed'], 401, null];
        yield 'a reader' => [['credential' => 'crato-reader-demo-key'], 403, 'AZ_7370'];
        yield 'no key' => [['key' => null], 400, 'IDEM_5500'];
        yield 'a key without its quotes' => [['key' => self::KEY], 400, 'IDEM_5500'];
        yield 'a key with something after it' => [['key' => '"' . self::KEY . '", "another-key-00001"'], 400, 'IDEM_5500'];
        yield 'a key with something before it' => [['key' => 'x"' . self::KEY . '"'], 400, 'IDEM_5500'];
        yield 'a repeated name' => [['body' => '{"title": "Iracema", "price": 1, "price": 2500}'], 400, 'SER_3522'];
        yield 'a body that was cut' => [['body' => '{"title": "Iracema", "price": 25'], 400, 'SER_3522'];
        yield 'a list' => [['body' => '[]'], 422, null];
        yield 'eight levels, which are read' => [['body' => '{"title": ' . str_repeat('[', 7) . '1' . str_repeat(']', 7) . ', "price": 1}'], 422, null];
        yield 'nine levels, which are not' => [['body' => '{"title": ' . str_repeat('[', 8) . '1' . str_repeat(']', 8) . ', "price": 1}'], 400, 'SER_3522'];
    }

    /** @param array{credential?: string|null, key?: string|null, body?: string} $sent */
    #[Test]
    #[DataProvider('refusals')]
    public function whatIsRefusedStoresNothingAndSaysWhy(array $sent, int $status, ?string $code): void
    {
        $response = $this->post(...$sent);
        $problem = json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);

        self::assertIsArray($problem);
        self::assertSame([$status, 'application/problem+json', $status, $code], [$response->getStatusCode(), $response->getHeaderLine('Content-Type'), $problem['status'] ?? null, $problem['code'] ?? null]);
        self::assertSame([0, 0], $this->stored());
    }

    #[Test]
    public function eachFieldThatDoesNotFitIsNamed(): void
    {
        $response = $this->post(body: '{"title": "Iracema", "price": 2500, "tenant_id": "b81e5d4c-2a6f-4f0d-8c77-51d9e3a4c902"}');

        self::assertSame(422, $response->getStatusCode());
        self::assertStringContainsString('tenant_id', (string) $response->getBody());
        self::assertStringNotContainsString('b81e5d4c', (string) $response->getBody(), 'the name, and not what was sent under it');
        self::assertSame([0, 0], $this->stored());
    }

    #[Test]
    public function aKeyOfAnotherBookIsAConflict(): void
    {
        $this->post();
        $response = $this->post(body: '{"title": "Iracema", "price": 9900}');

        self::assertSame(409, $response->getStatusCode());
        self::assertStringContainsString('"code":"BOOK_7210"', (string) $response->getBody());
        self::assertStringContainsString('This key belongs to another call.', (string) $response->getBody());
    }

    #[Test]
    public function aFaultOfTheServerRollsBackAndTellsNoDetail(): void
    {
        $response = $this->post(on: $this->application(new CutStore(new PdoStore($this->pdo), static fn(): bool => false)));

        self::assertSame(500, $response->getStatusCode());
        self::assertStringNotContainsString('key', (string) $response->getBody());
        self::assertSame([0, 0], $this->stored());
    }

    /** A 409 says that nothing happened, and here nobody knows. */
    #[Test]
    public function aConflictThatIsNotRolledBackIsAFaultOfTheServer(): void
    {
        $this->post();
        $response = $this->post(body: '{"title": "Iracema", "price": 9900}', on: $this->withoutRollback());

        self::assertSame(500, $response->getStatusCode());
        self::assertStringNotContainsString('BOOK_7210', (string) $response->getBody());
        self::assertSame([1, 1], $this->stored());
    }

    #[Test]
    public function eachTenantSeesItsOwnBooks(): void
    {
        $this->post();
        $this->post(body: '{"title": "Os sertões", "price": 3000}', credential: 'exu-editor-demo-key');

        self::assertSame('[{"id":1,"title":"Iracema","price":2500}]', $this->list('crato-reader-demo-key'));
        self::assertStringContainsString('"title":"Os Sertões"', $this->list('exu-editor-demo-key'));
        self::assertStringNotContainsString('Iracema', $this->list('exu-editor-demo-key'));
    }

    private function post(string $body = self::IRACEMA, ?string $key = '"' . self::KEY . '"', ?string $credential = 'crato-editor-demo-key', ?Application $on = null): ResponseInterface
    {
        $factory = new HttpFactory();
        $request = $factory->createServerRequest('POST', 'http://127.0.0.1/books')->withBody($factory->createStream($body));
        $request = $credential === null ? $request : $request->withHeader('X-API-Key', $credential);

        return ($on ?? $this->application())->http->handle($key === null ? $request : $request->withHeader('Idempotency-Key', $key));
    }

    private function list(string $credential): string
    {
        $response = $this->application()->http->handle(new HttpFactory()->createServerRequest('GET', 'http://127.0.0.1/books')->withHeader('X-API-Key', $credential));
        self::assertSame(200, $response->getStatusCode());

        return (string) $response->getBody();
    }
}
