<?php

declare(strict_types=1);

use EcosystemLab\Check;
use EcosystemLab\LabApplication;
use EcosystemLab\LabConfiguration;
use KaririCode\Contract\Context\ContextStorage;
use KaririCode\Observability\Contract\Observability;
use KaririCode\Runtime\Core\Sandbox\RequestSandbox;
use KaririCode\Tenancy\Core\Registry\TenantRegistry;
use KaririCode\Tenancy\Enum\TenantStatus;
use KaririCode\Tenancy\ValueObject\TenantContext;
use KaririCode\Tenancy\ValueObject\TenantId;

$tenant = static fn(int $number): TenantContext => new TenantContext(
    id: TenantId::fromString(sprintf('0192f5e0-0000-7000-8000-%012d', $number)),
    name: 'Tenant ' . $number,
    status: TenantStatus::Active,
    schemaName: 'tenant_' . $number,
    cachePrefix: 't' . $number,
);

return [
    'two fibers never see the tenant of each other' => static function () use ($tenant): string {
        $registry = LabApplication::boot(LabConfiguration::build())->get(TenantRegistry::class);
        $seen = [];
        $fibers = array_map(static fn(int $number): Fiber => new Fiber(static function () use ($registry, $tenant, $number, &$seen): void {
            $registry->run($tenant($number), static function () use ($registry, $number, &$seen): void {
                for ($step = 0; $step < 3; ++$step) {
                    Fiber::suspend();
                    $seen[$number][] = $registry->current()->name;
                }
            });
        }), range(1, 20));

        array_walk($fibers, static fn(Fiber $fiber) => $fiber->start());
        while (array_filter($fibers, static fn(Fiber $fiber): bool => !$fiber->isTerminated()) !== []) {
            array_walk($fibers, static fn(Fiber $fiber) => $fiber->isTerminated() ?: $fiber->resume());
        }

        foreach ($seen as $number => $names) {
            Check::same(array_fill(0, 3, 'Tenant ' . $number), $names, 'Fiber ' . $number);
        }
        Check::same(null, $registry->currentOrNull(), 'The main flow has no tenant');

        return '20 fibers, 60 reads';
    },
    'a span started and ended inside a tenant keeps the tenant' => static function () use ($tenant): string {
        $container = LabApplication::boot(LabConfiguration::build());
        $registry = $container->get(TenantRegistry::class);
        $observability = $container->get(Observability::class);
        $registry->run($tenant(1), static function () use ($registry, $observability): void {
            $span = $observability->startSpan('reserve');
            Check::same('Tenant 1', $registry->current()->name, 'Inside the span');
            $span->end();
            Check::same('Tenant 1', $registry->current()->name, 'After the span');
        });
        Check::same(null, $registry->currentOrNull(), 'After the tenant');

        return 'both share one ContextStorage';
    },
    'a request that throws leaves no tenant for the next one' => static function () use ($tenant): string {
        $container = LabApplication::boot(LabConfiguration::build());
        $registry = $container->get(TenantRegistry::class);
        $sandbox = $container->get(RequestSandbox::class);

        for ($request = 1; $request <= 50; ++$request) {
            Check::same(null, $registry->currentOrNull(), 'The start of request ' . $request);
            $before = $sandbox->before();
            $registry->set($tenant($request)); // a handler that never clears it
            $sandbox->after($before);
        }

        return '50 requests on one worker';
    },
    'two applications of one process share nothing' => static function () use ($tenant): string {
        $first = LabApplication::boot(LabConfiguration::build());
        $second = LabApplication::boot(LabConfiguration::build(['queue' => ['name' => 'other']]));
        $first->get(TenantRegistry::class)->set($tenant(1));
        Check::same(null, $second->get(TenantRegistry::class)->currentOrNull(), 'The tenant of the second');
        Check::that($first->get(ContextStorage::class) !== $second->get(ContextStorage::class), 'Each one has its storage');
        Check::same('other', $second->get(KaririCode\Queue\ValueObject\QueueConfiguration::class)->name, 'The queue of the second');
        Check::same('lab', $first->get(KaririCode\Queue\ValueObject\QueueConfiguration::class)->name, 'The queue of the first');

        return 'context and settings';
    },
    'booting again and again does not grow the process' => static function (): string {
        $config = LabConfiguration::build();

        for ($warm = 0; $warm < 50; ++$warm) {
            LabApplication::boot($config);
        }
        gc_collect_cycles();
        $before = memory_get_usage();

        for ($round = 0; $round < 200; ++$round) {
            LabApplication::boot($config);
        }
        gc_collect_cycles();
        $growth = intdiv(memory_get_usage() - $before, 200);
        Check::that($growth < 200_000, 'Bytes kept by each boot: ' . $growth);

        return $growth . ' bytes kept per boot, by the shutdown flush of Observability';
    },
];
