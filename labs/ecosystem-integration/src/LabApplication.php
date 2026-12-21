<?php

declare(strict_types=1);

namespace EcosystemLab;

use KaririCode\Async\Provider\AsyncServiceProvider;
use KaririCode\Cache\Cache;
use KaririCode\Cache\Core\Adapter\ArrayAdapter;
use KaririCode\Cache\Core\Adapter\FilesystemAdapter;
use KaririCode\Cache\Core\Registry\CacheRegistry;
use KaririCode\Cache\Provider\CacheServiceProvider;
use KaririCode\CircuitBreaker\Configuration\CircuitBreakerConfig;
use KaririCode\CircuitBreaker\Provider\CircuitBreakerServiceProvider;
use KaririCode\Configurator\Configuration;
use KaririCode\Contract\DI\ServiceProvider;
use KaririCode\DependencyInjection\Core\Container;
use KaririCode\ErrorHandling\Provider\ErrorHandlingServiceProvider;
use KaririCode\Framework\Core\Application\Application;
use KaririCode\Framework\Enum\Environment;
use KaririCode\I18n\Provider\I18nServiceProvider;
use KaririCode\I18n\Provider\TranslationServiceProvider;
use KaririCode\Observability\Provider\ObservabilityServiceProvider;
use KaririCode\ORM\Core\Connection\ConnectionConfig;
use KaririCode\ORM\Provider\OrmServiceProvider;
use KaririCode\Queue\Provider\QueueServiceProvider;
use KaririCode\Queue\ValueObject\QueueConfiguration;
use KaririCode\RateLimiter\Core\Algorithm\TokenBucket;
use KaririCode\RateLimiter\Core\Policy\FixedQuota;
use KaririCode\RateLimiter\Core\RateLimiter;
use KaririCode\RateLimiter\Core\RateLimiterRegistry;
use KaririCode\RateLimiter\Core\Store\InMemoryStore;
use KaririCode\RateLimiter\Core\SystemClock;
use KaririCode\RateLimiter\Provider\RateLimiterServiceProvider;
use KaririCode\RateLimiter\ValueObject\KeySecret;
use KaririCode\RateLimiter\ValueObject\Quota;
use KaririCode\RestApi\Provider\RestApiServiceProvider;
use KaririCode\Runtime\Provider\RuntimeServiceProvider;
use KaririCode\Template\Provider\TemplateServiceProvider;
use KaririCode\Tenancy\Configuration\TenancyConfiguration;
use KaririCode\Tenancy\Provider\TenancyServiceProvider;

/** Turns the sealed configuration into typed settings, once, and boots every provider in one application. */
final readonly class LabApplication
{
    /** @param list<ServiceProvider>|null $providers */
    public static function boot(Configuration $config, ?array $providers = null): Container
    {
        $container = new Container();
        Application::create(
            basePath: dirname(__DIR__),
            environment: Environment::Testing,
            container: $container,
            providers: $providers ?? self::providers($config),
        )->boot();

        return $container;
    }

    /** @return list<ServiceProvider> */
    public static function providers(Configuration $config): array
    {
        return [
            new LoggingProvider($config->getArray('logging')),
            new EventsProvider($config->getArray('events')),
            ...self::independent($config),
        ];
    }

    /**
     * Providers whose contract does not depend on the order they register in.
     *
     * @return list<ServiceProvider>
     */
    public static function independent(Configuration $config): array
    {
        return [
            ObservabilityServiceProvider::fromConfigReader($config->get(...)),
            new TranslationServiceProvider(I18nServiceProvider::create($config->getArray('i18n'))),
            new CacheServiceProvider(static fn(): CacheRegistry => (new CacheRegistry())->register('default', new Cache(
                $config->getString('cache.directory') === '' ? new ArrayAdapter() : new FilesystemAdapter($config->getString('cache.directory')),
            ))),
            new OrmServiceProvider(static fn(): ConnectionConfig => new ConnectionConfig(
                dsn: $config->getString('database.dsn'),
                username: $config->getString('database.username'),
                password: $config->getString('database.password'),
            )),
            new QueueServiceProvider(new QueueConfiguration(name: $config->getString('queue.name'), defaultMaxRetries: $config->getInt('queue.max_retries'))),
            new RateLimiterServiceProvider(static fn(): RateLimiterRegistry => new RateLimiterRegistry(api: new RateLimiter(
                name: 'api',
                algorithm: new TokenBucket(),
                quotas: new FixedQuota(Quota::perMinute($config->getInt('rate_limiter.per_minute'), burst: $config->getInt('rate_limiter.burst'))),
                store: new InMemoryStore(new SystemClock()),
                secret: new KeySecret($config->getString('rate_limiter.secret')),
            ))),
            new CircuitBreakerServiceProvider(new CircuitBreakerConfig(
                failureThreshold: $config->getInt('circuit_breaker.failure_threshold'),
                recoveryTimeout: $config->getFloat('circuit_breaker.recovery_seconds'),
            )),
            new TenancyServiceProvider(TenancyConfiguration::fromConfig($config->getArray('tenancy'))),
            new TemplateServiceProvider(self::paths($config)),
            new ErrorHandlingServiceProvider(),
            new RestApiServiceProvider(),
            new AsyncServiceProvider(),
            new RuntimeServiceProvider(),
        ];
    }

    /** @return list<string> */
    private static function paths(Configuration $config): array
    {
        return array_values(array_filter($config->getArray('template.paths'), is_string(...)));
    }
}
