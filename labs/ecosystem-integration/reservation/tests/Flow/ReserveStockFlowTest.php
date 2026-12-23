<?php

declare(strict_types=1);

namespace App\Tests\Flow;

use App\Flow\ReserveStock\ReservationMade;
use App\Flow\ReserveStock\ReserveStockJob;
use App\Stock\PickList;
use App\Stock\SqlInbox;
use App\Stock\StockReserved;
use App\Tests\Support\StockApplication;
use KaririCode\Queue\Core\JobEnvelope;
use KaririCode\Queue\Core\JobIdentifier;
use KaririCode\Queue\Integration\OutboxConsumer;
use KaririCode\Queue\Integration\OutboxJob;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The rule through its three edges, in the application that boots. Many processes
 * and real servers are in bin/reservation.sh of the lab.
 */
final class ReserveStockFlowTest extends TestCase
{
    private const array ONE_RESERVATION = ['left' => 3, 'reservations' => 1, 'events' => 1, 'keys' => 1];
    private const array NOTHING = ['left' => 5, 'reservations' => 0, 'events' => 0, 'keys' => 0];

    #[Test]
    public function aReservationTakesTheUnitsAndLeavesItsEvent(): void
    {
        $stock = StockApplication::boot();
        $response = $stock->post('{"sku":" cajuina ","quantity":2}');

        self::assertSame(201, $response->getStatusCode());
        self::assertSame('CAJUINA', ReservationMade::fromJson((string) $response->getBody())->sku);
        self::assertSame(self::ONE_RESERVATION, $stock->written());
    }

    #[Test]
    public function theSameKeyGivesTheSameReservationOnEveryEdge(): void
    {
        $stock = StockApplication::boot();
        $first = (string) $stock->post('{"sku":"CAJUINA","quantity":2}')->getBody();

        self::assertSame($first, (string) $stock->post('{"quantity":2,"sku":"cajuina"}')->getBody());
        self::assertSame($first, $stock->reserve('cajuina', '2'));
        self::assertSame('0 left, 0 dead', $stock->work(new ReserveStockJob(client: 'crato-clerk', key: StockApplication::KEY, sku: 'CAJUINA', quantity: 2)));
        self::assertSame(self::ONE_RESERVATION, $stock->written());
    }

    #[Test]
    public function theQueueRunsTheSameRule(): void
    {
        $stock = StockApplication::boot();

        self::assertSame('0 left, 1 dead', $stock->work(new ReserveStockJob(client: 'crato-reader', key: StockApplication::KEY, sku: 'CAJUINA', quantity: 2)), 'the role is read when the job runs');
        self::assertSame('0 left, 1 dead', $stock->work(new ReserveStockJob(client: 'crato-clerk', key: StockApplication::KEY, sku: 'RAPADURA', quantity: 2)));
        self::assertSame('0 left, 1 dead', $stock->work(new ReserveStockJob(client: 'crato-clerk', key: 'short', sku: 'CAJUINA', quantity: 2)));
        self::assertSame(self::NOTHING, $stock->written());

        self::assertSame('0 left, 0 dead', $stock->work(new ReserveStockJob(client: 'crato-clerk', key: StockApplication::KEY, sku: 'CAJUINA', quantity: 2)));
        self::assertSame(self::ONE_RESERVATION, $stock->written());
    }

    /** @return iterable<string, array{string, string, string, int}> body, API key, idempotency key and status */
    public static function refusals(): iterable
    {
        yield 'no API key' => ['{"sku":"CAJUINA","quantity":1}', '', StockApplication::KEY, 401];
        yield 'the API key of nobody' => ['{"sku":"CAJUINA","quantity":1}', 'another-key', StockApplication::KEY, 401];
        yield 'a role that does not reserve' => ['{"sku":"CAJUINA","quantity":1}', 'crato-reader-key', StockApplication::KEY, 403];
        yield 'an item of another tenant' => ['{"sku":"RAPADURA","quantity":1}', 'crato-clerk-key', StockApplication::KEY, 404];
        yield 'more than there is' => ['{"sku":"CAJUINA","quantity":6}', 'crato-clerk-key', StockApplication::KEY, 409];
        yield 'no idempotency key' => ['{"sku":"CAJUINA","quantity":1}', 'crato-clerk-key', '', 422];
        yield 'a quantity that is text' => ['{"sku":"CAJUINA","quantity":"1"}', 'crato-clerk-key', StockApplication::KEY, 422];
        yield 'no units' => ['{"sku":"CAJUINA","quantity":0}', 'crato-clerk-key', StockApplication::KEY, 422];
        yield 'an item without a name' => ['{"sku":"  ","quantity":1}', 'crato-clerk-key', StockApplication::KEY, 422];
        yield 'not JSON' => ['sku=CAJUINA', 'crato-clerk-key', StockApplication::KEY, 422];
    }

    #[Test]
    #[DataProvider('refusals')]
    public function aRefusalSaysWhyAndWritesNothing(string $body, string $client, string $key, int $status): void
    {
        $stock = StockApplication::boot();
        $response = $stock->post($body, $client, $key);

        self::assertSame($status, $response->getStatusCode());
        self::assertSame($status === 401, $response->hasHeader('WWW-Authenticate'));
        self::assertSame('application/problem+json', $response->getHeaderLine('Content-Type'));
        self::assertSame(self::NOTHING, $stock->written());
    }

    #[Test]
    public function aQuantityThatIsNoNumberIsRefusedBeforeTheQueue(): void
    {
        $stock = StockApplication::boot();

        self::assertSame("65 ✗ quantity: The quantity must be a whole number.\n", $stock->enqueue('CAJUINA', 'two', decorated: false));
        self::assertSame("65 \e[37;41m✗ quantity: The quantity must be a whole number.\e[0m\n", $stock->enqueue('CAJUINA', 'two', decorated: true));
    }

    #[Test]
    public function aKeyIsForOneReservationOfOneTenant(): void
    {
        $stock = StockApplication::boot();

        self::assertSame(201, $stock->post('{"sku":"CAJUINA","quantity":2}')->getStatusCode());
        self::assertSame(409, $stock->post('{"sku":"CAJUINA","quantity":1}')->getStatusCode());
        self::assertSame(self::ONE_RESERVATION, $stock->written());
        self::assertSame(201, $stock->post('{"sku":"CAJUINA","quantity":1}', 'exu-clerk-key')->getStatusCode());
        self::assertSame(['left' => 3, 'reservations' => 2, 'events' => 2, 'keys' => 2], $stock->written());
    }

    #[Test]
    public function aFailureAfterTheUnitsAreTakenGivesThemBack(): void
    {
        $stock = StockApplication::boot();
        $stock->database->execute('ALTER TABLE orm_outbox RENAME TO gone');
        $failed = $stock->post('{"sku":"CAJUINA","quantity":2}');
        $stock->database->execute('ALTER TABLE gone RENAME TO orm_outbox');

        self::assertSame(500, $failed->getStatusCode());
        self::assertStringNotContainsString('orm_outbox', (string) $failed->getBody());
        self::assertSame(self::NOTHING, $stock->written());
        self::assertSame(201, $stock->post('{"sku":"CAJUINA","quantity":2}')->getStatusCode(), 'the same key, once the cause is gone');
    }

    #[Test]
    public function anEventThatArrivesTwiceIsPickedOnce(): void
    {
        $stock = StockApplication::boot();
        $stock->post('{"sku":"CAJUINA","quantity":2}');
        ['event_id' => $id, 'payload' => $payload] = $stock->database->fetchOne('SELECT event_id, payload FROM orm_outbox') ?? ['event_id' => null, 'payload' => null];
        self::assertIsString($id);
        self::assertIsString($payload);
        $job = new OutboxJob(eventId: $id, eventType: StockReserved::TYPE, payload: $payload);
        $consumer = new OutboxConsumer(inbox: $stock->service(SqlInbox::class), consumer: PickList::CONSUMER, effects: [StockReserved::TYPE => $stock->service(PickList::class)->add(...)]);
        $now = new \DateTimeImmutable();

        foreach ([1, 2] as $_) {
            $consumer->handle($job, new JobEnvelope(job: $job, id: JobIdentifier::at($now), createdAt: $now, context: $job->context()));
        }

        self::assertSame([['sku' => 'CAJUINA', 'quantity' => 2]], $stock->database->fetchAll('SELECT sku, quantity FROM pick_list'));
    }
}
