<?php

declare(strict_types=1);

use Nyholm\Psr7\Response;

final class StaleOrder extends RuntimeException {}

/** One connection and one cache per sequential worker. */
final class TenantOrders
{
    private array $cache = [];

    public function __construct(private readonly PDO $db) {}

    public function reset(): void
    {
        $this->cache = [];
    }

    // Accept only the tenant supplied by the authorization callback.
    public function read(AuthorizedOrders $scope, int $id): ?array
    {
        $tenant = $scope->tenant;
        $order = $this->transaction($tenant, function () use ($tenant, $id) {
            $cached = $this->cache[$tenant][$id] ?? null;
            if ($cached !== null) {
                $check = $this->db->prepare('SELECT version FROM orders WHERE tenant = ? AND id = ?');
                $check->execute([$tenant, $id]);
                if ($check->fetchColumn() === $cached['version']) {
                    return $cached;
                }
            }
            $query = $this->db->prepare('SELECT total, version FROM orders WHERE tenant = ? AND id = ?');
            $query->execute([$tenant, $id]);
            return $query->fetch(PDO::FETCH_ASSOC) ?: null;
        });
        return $this->cache[$tenant][$id] = $order;
    }

    public function change(AuthorizedOrders $scope, int $id, int $version, int $total, ?Closure $beforeCommit = null): Response
    {
        $tenant = $scope->tenant;
        try {
            $this->transaction($tenant, function () use ($tenant, $id, $version, $total, $beforeCommit) {
                $update = $this->db->prepare('UPDATE orders SET total = ?, version = version + 1
                    WHERE tenant = ? AND id = ? AND version = ?');
                $update->execute([$total, $tenant, $id, $version]);
                if ($update->rowCount() !== 1) {
                    throw new StaleOrder();
                }
                $beforeCommit?->__invoke();
            });
        } catch (StaleOrder) {
            return new Response(409, ['Content-Type' => 'application/problem+json'],
                '{"status":409,"title":"Order conflict"}');
        }
        unset($this->cache[$tenant][$id]);
        return new Response(204);
    }

    private function transaction(string $tenant, Closure $work): mixed
    {
        if (!preg_match('/^[a-zA-Z0-9_-]{1,64}$/D', $tenant)) {
            throw new InvalidArgumentException('Missing or invalid tenant');
        }
        $this->db->beginTransaction();
        try {
            $set = $this->db->prepare("SELECT set_config('orders.tenant', ?, true)");
            $set->execute([$tenant]);
            $result = $work();
            $this->db->commit();
            return $result;
        } catch (Throwable $failure) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $failure;
        }
    }
}
