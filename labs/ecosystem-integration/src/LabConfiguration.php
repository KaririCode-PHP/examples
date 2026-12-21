<?php

declare(strict_types=1);

namespace EcosystemLab;

use KaririCode\Configurator\Configuration;
use KaririCode\Configurator\ConfigurationBuilder;
use KaririCode\Contract\Configuration\ConfigProvider;
use KaririCode\Contract\Environment\EnvironmentResolver;
use KaririCode\Logging\Integration\LoggingConfigProvider;
use KaririCode\Observability\Configuration\ObservabilityConfigProvider;

/** The one place that loads configuration: providers, files, overrides, then the seal. */
final readonly class LabConfiguration
{
    private const array SCHEMA = [
        'cache.directory' => 'string',
        'database.dsn' => 'string',
        'database.username' => 'string',
        'database.password' => 'string',
        'queue.name' => 'string',
        'queue.max_retries' => 'int',
        'rate_limiter.per_minute' => 'int',
        'rate_limiter.burst' => 'int',
        'rate_limiter.secret' => 'string',
        'circuit_breaker.failure_threshold' => 'int',
        'circuit_breaker.recovery_seconds' => 'float',
        'template.paths' => 'array',
        'events.listeners' => 'array',
        'i18n' => '?array',
        'tenancy' => '?array',
    ];

    /**
     * @param array<string, mixed> $overrides
     * @param list<ConfigProvider>|null $providers in the order to register them
     */
    public static function build(array $overrides = [], ?EnvironmentResolver $environment = null, ?array $providers = null): Configuration
    {
        $builder = ConfigurationBuilder::create()
            ->withDirectory(dirname(__DIR__) . '/config')
            ->withEnvInterpolation($environment)
            ->withSchema(self::SCHEMA)
            ->withOverrides($overrides);

        foreach ($providers ?? self::providers() as $provider) {
            $builder->withProvider($provider);
        }

        return $builder->build();
    }

    /** @return list<ConfigProvider> */
    public static function providers(): array
    {
        return [new LoggingConfigProvider(), new ObservabilityConfigProvider()];
    }
}
