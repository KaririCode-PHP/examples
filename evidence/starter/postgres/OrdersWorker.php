<?php

declare(strict_types=1);

use KaririCode\DependencyInjection\Core\Container;

/** One PDO connection and one active request at most. */
final class OrdersWorker
{
    private Container $container;
    private bool $busy = false;
    private bool $retired = false;

    public function __construct(private readonly PDO $db, private readonly Closure $restore)
    {
        $this->container = new Container();
        $this->container->scoped(TenantOrders::class, static fn() => new TenantOrders($db));
    }

    public function serve(?AuthorizedOrders $scope, Closure $handler, Closure $emit): void
    {
        if ($this->retired || $this->busy) {
            throw new LogicException('Worker unavailable');
        }
        $this->busy = true;
        $opened = false;
        $session = null;
        try {
            if ($this->db->inTransaction()) {
                $this->retired = true;
                throw new LogicException('Dirty connection');
            }
            $this->container->beginScope('request');
            $opened = true;
            if ($scope === null) {
                throw new DomainException('Tenant required');
            }
            $session = $this->container->get(TenantOrders::class);
            foreach ($handler($scope, $session) as $chunk) {
                $emit($chunk);
            }
        } finally {
            $failure = null;
            foreach ([
                fn() => $this->db->inTransaction() && $this->db->rollBack(),
                fn() => $session?->reset(),
                $this->restore,
                function () use ($opened) {
                    if ($opened) {
                        $this->container->endScope('request');
                    }
                },
            ] as $cleanup) {
                try {
                    $cleanup();
                } catch (Throwable $error) {
                    $failure ??= $error;
                    $this->retired = true;
                }
            }
            $this->busy = false;
            if ($failure !== null) {
                throw new RuntimeException('Worker retired after cleanup failure', previous: $failure);
            }
        }
    }
}
