<?php

declare(strict_types=1);

use KaririCode\GraphQL\Core\DataLoader\DataLoader;
use KaririCode\GraphQL\Core\Definition\FieldDefinition;
use KaririCode\GraphQL\Core\Execution\Deferred;
use KaririCode\GraphQL\Core\Execution\Executor;
use KaririCode\GraphQL\Core\Language\Field;
use KaririCode\GraphQL\Core\Language\Operation;
use KaririCode\GraphQL\Core\Schema\Schema;
use KaririCode\GraphQL\Core\Type\ListType;
use KaririCode\GraphQL\Core\Type\NonNullType;
use KaririCode\GraphQL\Core\Type\ObjectType;
use KaririCode\GraphQL\Enum\OperationType;

final class OrderHistory
{
    public int $selects = 0;

    /** @var list<int> */
    public array $batchSizes = [];

    public function __construct(private readonly PDO $db) {}

    /** @return list<array{id:int,shipment_id:int}> */
    public function orders(int $size): array
    {
        $query = $this->db->prepare('SELECT id, shipment_id FROM orders ORDER BY id LIMIT ?');
        $query->bindValue(1, $size, PDO::PARAM_INT);
        $query->execute();
        ++$this->selects;

        return $query->fetchAll(PDO::FETCH_ASSOC);
    }

    /** @param list<int|string> $ids @return array<int,array{tracking:string}> */
    public function shipments(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $marks = implode(', ', array_fill(0, count($ids), '?'));
        $query = $this->db->prepare('SELECT id, tracking FROM shipments WHERE id IN (' . $marks . ')');
        $query->execute($ids);
        ++$this->selects;
        $this->batchSizes[] = count($ids);

        $result = [];
        foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $result[(int) $row['id']] = ['tracking' => (string) $row['tracking']];
        }

        return $result;
    }
}

final readonly class OrderHistoryRequest
{
    public ?DataLoader $loader;

    public function __construct(public OrderHistory $history, public int $size, bool $batch, int $maxBatch = 100)
    {
        $this->loader = $batch ? new DataLoader($history->shipments(...), $maxBatch) : null;
    }

    /** @return array{tracking:string}|Deferred|null */
    public function shipment(int $id): array|Deferred|null
    {
        if ($this->loader !== null) {
            return $this->loader->load($id);
        }

        return $this->history->shipments([$id])[$id] ?? null;
    }
}

function historyExecutor(): Executor
{
    $shipment = new ObjectType('Shipment', [new FieldDefinition('tracking', new NonNullType('String'))]);
    $order = new ObjectType('Order', [
        new FieldDefinition('id', new NonNullType('Int')),
        new FieldDefinition('shipment', 'Shipment', resolver: static fn (array $row, array $_, OrderHistoryRequest $request): array|Deferred|null => $request->shipment($row['shipment_id'])),
    ]);
    $query = new ObjectType('Query', [
        new FieldDefinition('orders', new NonNullType(new ListType(new NonNullType('Order'))),
            resolver: static fn (mixed $_, array $args, OrderHistoryRequest $request): array => $request->history->orders($request->size)),
    ]);

    return new Executor(new Schema(query: $query, types: [$shipment, $order]));
}

function historyOperation(bool $withShipment): Operation
{
    $fields = [new Field('id')];
    if ($withShipment) {
        $fields[] = new Field('shipment', selectionSet: [new Field('tracking')]);
    }

    return new Operation(OperationType::Query, [new Field('orders', selectionSet: $fields)]);
}
