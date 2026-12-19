<?php

declare(strict_types=1);

use KaririCode\Http\Core\Message\Response;

final readonly class OrderDelivery
{
    use TenantTransaction;

    public function __construct(private PDO $db) {}

    private function query(string $sql, array $values): PDOStatement
    {
        $statement = $this->db->prepare($sql);
        $statement->execute($values);
        return $statement;
    }

    public function create(AuthorizedOrders $scope, string $key, array $input,
        ?Closure $beforeCommit = null, ?Closure $encode = null): Response
    {
        if ($key === '' || strlen($key) > 128) {
            return new Response(400);
        }
        $quantity = $input['quantidade'] ?? null;
        if (count($input) !== 2 || ($input['sku'] ?? null) !== 'LIVRO-1'
            || !is_int($quantity) || $quantity < 1 || $quantity > 100) {
            return new Response(422);
        }
        $tenant = $scope->tenant;
        $index = [$tenant, hash('sha256', $scope->actor), 'orders.create.v1', hash('sha256', $key)];
        $digest = hash('sha256', json_encode([$input['sku'], $quantity], JSON_THROW_ON_ERROR));
        $total = 1250 * $quantity;
        try {
            $receipt = $this->transaction($tenant, function () use ($tenant, $index, $digest, $total, $quantity, $beforeCommit) {
                $this->db->exec("SET LOCAL lock_timeout = '5s'");
                $id = $this->query('INSERT INTO receipts
                    (tenant,actor_hash,operation,key_hash,fingerprint,total) VALUES (?,?,?,?,?,?)
                    ON CONFLICT DO NOTHING RETURNING order_id', [...$index, $digest, $total])->fetchColumn();
                if ($id === false) {
                    $row = $this->query('SELECT order_id, fingerprint, total FROM receipts
                        WHERE tenant=? AND actor_hash=? AND operation=? AND key_hash=?', $index)->fetch(PDO::FETCH_ASSOC);
                    return $row['fingerprint'] === $digest ? [$row['order_id'], $row['total']] : null;
                }
                $this->query('INSERT INTO orders(tenant,id,total,sku,quantity) VALUES (?,?,?,?,?)', [$tenant, $id, $total, 'LIVRO-1', $quantity]);
                $this->query('INSERT INTO outbox(tenant,event_id,order_id) VALUES (?,?,?)',
                    [$tenant, bin2hex(random_bytes(16)), $id]);
                $beforeCommit?->__invoke();
                return [$id, $total];
            });
        } catch (PDOException $error) {
            if ($error->getCode() === '55P03') {
                return new Response(409, '', ['Retry-After'=>'1']);
            }
            throw $error;
        }
        if ($receipt === null) {
            return new Response(409);
        }
        $body = ['id'=>(string) $receipt[0], 'totalCentavos'=>$receipt[1], 'moeda'=>'BRL'];
        return new Response(201, '', ['Content-Type'=>'application/json'],
            \KaririCode\Http\Core\Message\Stream::fromString($encode ? $encode($body) : json_encode($body, JSON_THROW_ON_ERROR)));
    }

    public function deliverNext(AuthorizedOrders $scope, ?Closure $beforeAck = null): ?string
    {
        $tenant = $scope->tenant;
        $event = $this->transaction($tenant, function () use ($tenant) {
            $row = $this->query('SELECT event_id, order_id FROM outbox WHERE tenant=? AND delivered_at IS NULL
                ORDER BY order_id LIMIT 1 FOR UPDATE SKIP LOCKED', [$tenant])->fetch(PDO::FETCH_ASSOC);
            if (!$row) {
                return null;
            }
            $this->query('INSERT INTO fulfillment(tenant,event_id,order_id) VALUES (?,?,?)
                ON CONFLICT (tenant,event_id) DO NOTHING', [$tenant, $row['event_id'], $row['order_id']]);
            return $row['event_id'];
        });
        if ($event !== null) {
            $beforeAck?->__invoke($event);
            $this->transaction($tenant, fn() => $this->query('UPDATE outbox SET delivered_at=now()
                WHERE tenant=? AND event_id=? AND delivered_at IS NULL', [$tenant, $event]));
        }
        return $event;
    }
}
