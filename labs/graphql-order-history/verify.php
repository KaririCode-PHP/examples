<?php

declare(strict_types=1);

require __DIR__ . '/vendor/autoload.php';
require __DIR__ . '/OrderHistory.php';

function identical(mixed $expected, mixed $actual, string $message): void
{
    if ($expected !== $actual) {
        throw new RuntimeException($message . ': ' . json_encode($actual, JSON_THROW_ON_ERROR));
    }
}

function fixtureShipmentId(int $orderId): int
{
    return $orderId % 10 === 0 ? 999 : 1 + ($orderId - 1) % 7;
}

$db = new PDO('sqlite::memory:');
$db->exec('CREATE TABLE orders (id INTEGER PRIMARY KEY, shipment_id INTEGER NOT NULL)');
$db->exec('CREATE TABLE shipments (id INTEGER PRIMARY KEY, tracking TEXT NOT NULL)');
$shipment = $db->prepare('INSERT INTO shipments VALUES (?, ?)');
for ($id = 1; $id <= 7; ++$id) {
    $shipment->execute([$id, 'TRACK-' . $id]);
}
$order = $db->prepare('INSERT INTO orders VALUES (?, ?)');
for ($id = 50; $id >= 1; --$id) {
    $order->execute([$id, fixtureShipmentId($id)]);
}

$executor = historyExecutor();
$operation = historyOperation(true);
foreach ([1, 10, 50] as $size) {
    $individual = new OrderHistory($db);
    $batch = new OrderHistory($db);
    $one = $executor->execute($operation, context: new OrderHistoryRequest($individual, $size, batch: false))->toResponse();
    $many = $executor->execute($operation, context: new OrderHistoryRequest($batch, $size, batch: true))->toResponse();

    $expected = [];
    for ($id = 1; $id <= $size; ++$id) {
        $shipmentId = fixtureShipmentId($id);
        $expected[] = ['id' => $id, 'shipment' => $shipmentId === 999 ? null : ['tracking' => 'TRACK-' . $shipmentId]];
    }
    identical(['data' => ['orders' => $expected]], $one, 'Order, tracking or nullable relation changed');
    identical($one, $many, 'The two GraphQL responses differ');
    identical(1 + $size, $individual->selects, 'Unexpected individual query count');
    identical(2, $batch->selects, 'Orders and shipments should each use one query');
    identical([$size === 1 ? 1 : 8], $batch->batchSizes, 'A repeated or missing key was dispatched more than once');

    echo json_encode(['orders' => $size, 'individual_selects' => $individual->selects,
        'batched_selects' => $batch->selects, 'distinct_shipment_keys' => $batch->batchSizes[0],
        'nullable_shipments' => intdiv($size, 10)], JSON_THROW_ON_ERROR) . PHP_EOL;
}

$bounded = new OrderHistory($db);
$boundedResult = $executor->execute($operation, context: new OrderHistoryRequest($bounded, 50, batch: true, maxBatch: 3))->toResponse();
identical($many, $boundedResult, 'Chunking changed the GraphQL response');
identical([3, 3, 2], $bounded->batchSizes, 'The requested batch bound is not respected');
identical(4, $bounded->selects, 'Expected one order query plus three batches');
$withoutShipment = new OrderHistory($db);
$withoutResult = $executor->execute(historyOperation(false), context: new OrderHistoryRequest($withoutShipment, 50, batch: true))->toResponse();
identical(['data' => ['orders' => array_map(static fn (int $id): array => ['id' => $id], range(1, 50))]], $withoutResult, 'Order-only projection differs');
identical(1, $withoutShipment->selects, 'An unrequested relation must not be fetched');

$db->exec("UPDATE shipments SET tracking = 'NEW-TRACK-1' WHERE id = 1");
$fresh = new OrderHistory($db);
$after = $executor->execute($operation, context: new OrderHistoryRequest($fresh, 1, batch: true))->toResponse();
identical(['data' => ['orders' => [['id' => 1, 'shipment' => ['tracking' => 'NEW-TRACK-1']]]]], $after, 'A new request used the previous request cache');
identical(2, $fresh->selects, 'A new request must read the current tracking code');
echo json_encode(['bounded_batch_sizes' => $bounded->batchSizes, 'bounded_selects' => $bounded->selects,
    'no_shipment_selects' => $withoutShipment->selects, 'next_request_sees_updated_tracking' => true], JSON_THROW_ON_ERROR) . PHP_EOL;
