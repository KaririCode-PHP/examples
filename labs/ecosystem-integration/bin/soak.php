<?php

declare(strict_types=1);

// Long runs of what a persistent worker keeps in memory. Each scenario runs in ten equal
// stages and reports the memory after each; the retained memory is compared between the
// third stage, when caches and pools are warm, and the last. A scenario fails when it
// retains more than its limit or when one request sees the state of another.
//
//     php bin/soak.php [requests per stage]

use EcosystemLab\Check;
use EcosystemLab\LabApplication;
use EcosystemLab\LabConfiguration;
use KaririCode\Cache\Cache;
use KaririCode\Cache\Core\Adapter\ArrayAdapter;
use KaririCode\CircuitBreaker\Core\CircuitBreakerRegistry;
use KaririCode\Observability\Configuration\MetricView;
use KaririCode\Observability\Contract\Observability;
use KaririCode\Observability\Core\Metrics\MetricRegistry;
use KaririCode\Observability\Enum\LogLevel;
use KaririCode\RateLimiter\Core\Algorithm\TokenBucket;
use KaririCode\RateLimiter\Core\RateLimiterRegistry;
use KaririCode\RateLimiter\Core\Store\InMemoryStore;
use KaririCode\RateLimiter\ValueObject\Quota;
use KaririCode\Runtime\Core\Lifecycle\RequestCycle;
use KaririCode\Runtime\Core\Lifecycle\WorkerLifecycle;
use KaririCode\Runtime\Core\Sandbox\RequestSandbox;
use KaririCode\Tenancy\Core\Registry\TenantRegistry;
use KaririCode\Tenancy\Enum\TenantStatus;
use KaririCode\Tenancy\ValueObject\TenantContext;
use KaririCode\Tenancy\ValueObject\TenantId;
use Psr\Clock\ClockInterface;
use Psr\Log\NullLogger;

require_once __DIR__ . '/autoload.php';

putenv('RATE_LIMIT_SECRET=' . bin2hex(random_bytes(16)));
$perStage = max(100, (int) ($argv[1] ?? 20_000));
$config = LabConfiguration::build();
$container = LabApplication::boot($config);
$registry = $container->get(TenantRegistry::class);
$observability = $container->get(Observability::class);
$tenants = array_map(static fn(int $number): TenantContext => new TenantContext(
    id: TenantId::fromString(sprintf('0192f5e0-0000-7000-8000-%012d', $number)),
    name: 'Tenant ' . $number,
    status: TenantStatus::Active,
    schemaName: 'tenant_' . $number,
    cachePrefix: 't' . $number,
), range(1, 50));
$cycle = new RequestCycle($container->get(RequestSandbox::class), new WorkerLifecycle(new NullLogger()));
$cache = new Cache(new ArrayAdapter());
$serial = 0;
$clock = new class implements ClockInterface {
    private int $seconds = 1_798_000_000;

    public function advance(int $seconds): void
    {
        $this->seconds += $seconds;
    }

    #[Override]
    public function now(): DateTimeImmutable
    {
        return new DateTimeImmutable('@' . $this->seconds);
    }
};
$store = new InMemoryStore($clock);
$quota = Quota::perMinute(60, burst: 2);
$metrics = new MetricRegistry();
$metrics->addView(new MetricView('lab.*', allowedLabels: ['method']));

/** What one request does: a tenant, a span, a log, the cache of the tenant, the limiter and the breaker. */
$request = static function (TenantContext $tenant, ?Closure $pause = null) use ($registry, $observability, $cache, $container, &$serial): void {
    Check::same(null, $registry->currentOrNull(), 'A request starts without a tenant');
    Check::same(null, $observability->activeSpan()?->traceId, 'A request starts without a span');
    $registry->run($tenant, static function () use ($registry, $observability, $cache, $container, $tenant, $pause, &$serial): void {
        $number = ++$serial;
        $span = $observability->startSpan('request');
        $scoped = $cache->withScope($tenant->cachePrefix);
        $scoped->set('current', $tenant->name, 60);
        $pause === null || $pause();
        Check::same([$tenant->name, $tenant->name], [$registry->current()->name, $scoped->get('current')], 'The tenant and its cache');
        Check::same($span->traceId, $observability->activeSpan()?->traceId, 'The active span');
        $observability->log(LogLevel::Error, 'Handled', ['number' => $number]);
        $container->get(RateLimiterRegistry::class)->get('api')->attempt('client-' . $number % 1000);

        try {
            $container->get(CircuitBreakerRegistry::class)->get('stock')->execute(static fn(): bool => true);
            $number % 7 === 0 && throw new DomainException('One request in seven fails.');
        } finally {
            $span->end();
        }
    });
};

/** @var array<string, array{int, int, Closure(int): void}> $scenarios name => [divisor of the stage, limit in KiB, work of one round] */
$scenarios = [
    'one worker, 50 tenants, one failure in seven' => [1, 256, static function (int $round) use ($request, $tenants, $cycle, &$serial): void {
        $answered = 0;
        $cycle->run(static fn() => $request($tenants[$round * 31 % 50]), static function () use (&$answered): void {
            ++$answered;
        });
        // $serial is the number of the request: one in seven fails, and only those get the error answer.
        Check::same($serial % 7 === 0 ? 1 : 0, $answered, 'The error answers of request ' . $serial);
    }],
    'twenty fibers interleaved' => [20, 256, static function (int $round) use ($request, $tenants): void {
        $fibers = array_map(static fn(int $number): Fiber => new Fiber(static function () use ($request, $tenants, $round, $number): void {
            try {
                $request($tenants[($round + $number) % 50], static fn() => Fiber::suspend());
            } catch (DomainException) {
            }
        }), range(1, 20));
        array_walk($fibers, static fn(Fiber $fiber) => $fiber->start());
        shuffle($fibers);
        array_walk($fibers, static fn(Fiber $fiber) => $fiber->isTerminated() ?: $fiber->resume());
    }],
    // Observability flushes at the end of the process through register_shutdown_function(), which PHP never
    // releases: each application keeps about 7 KiB until then. The limit is 10 KiB for each of the 350 boots.
    'applications booted and dropped in one process' => [$perStage / 50, 3500, static function (): void {
        $config = LabConfiguration::build();
        LabApplication::boot($config)->get(TenantRegistry::class);
    }],
    'a client that never repeats its key at the limiter' => [1, 1024, static function (int $round) use ($store, $clock, $quota): void {
        // Ten requests each second: an entry lives for as long as its quota takes to refill, two seconds here.
        $round % 10 === 0 && $clock->advance(1);
        $store->evaluate('client-' . $round, new TokenBucket(), $quota, 1);
    }],
    'a metric label that never repeats, under a view' => [1, 64, static fn(int $round) => $metrics->increment('lab.requests', 1.0, ['path' => '/item/' . $round, 'method' => 'GET'])],
];
$failed = 0;
printf("PHP %s, profile %s, %d requests per stage\n", PHP_VERSION, getenv('LAB_PROFILE') ?: 'stable', $perStage);

foreach ($scenarios as $name => [$divisor, $limit, $work]) {
    $rounds = intdiv($perStage, (int) $divisor);
    $memory = [];
    $start = hrtime(true);

    try {
        for ($stage = 0; $stage < 10; ++$stage) {
            for ($round = 0; $round < $rounds; ++$round) {
                $work($stage * $rounds + $round);
            }
            gc_collect_cycles();
            $memory[] = intdiv(memory_get_usage(), 1024);
        }
        $retained = $memory[9] - $memory[2];
        $outcome = $retained <= $limit ? 'passed' : 'failed';
        $detail = sprintf('%+d KiB from stage 3 to 10, limit %d; %s', $retained, $limit, implode(' ', $memory));
    } catch (Throwable $failure) {
        $outcome = 'failed';
        $detail = $failure->getMessage();
    }
    $failed += $outcome === 'failed' ? 1 : 0;
    printf("%-8s %s (%d rounds in %.1f s: %s)\n", $outcome, $name, $rounds * 10, (hrtime(true) - $start) / 1e9, $detail);
}
Check::same($config->all(), LabConfiguration::build()->all(), 'The configuration after the runs');
printf("%d scenarios, %d failed, peak %.1f MiB\n", count($scenarios), $failed, memory_get_peak_usage() / 1_048_576);
exit($failed === 0 ? 0 : 1);
