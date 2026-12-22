<?php

declare(strict_types=1);

use EcosystemLab\Check;
use EcosystemLab\LabApplication;
use EcosystemLab\LabConfiguration;
use KaririCode\ClassDiscovery\Core\Analyzer\CircularDetector;
use KaririCode\ClassDiscovery\Core\Analyzer\DependencyAnalyzer;
use KaririCode\ClassDiscovery\Exception\InvalidConfigurationException as DiscoveryConfigurationException;
use KaririCode\ClassDiscovery\Provider\ClassDiscoveryServiceProvider;
use KaririCode\Configurator\Core\Environment\InMemoryEnvironmentResolver;
use KaririCode\Configurator\Exception\ImmutableViolationException;
use KaririCode\Configurator\Exception\SchemaViolationsException;
use KaririCode\Configurator\Exception\UndefinedVariableException;
use KaririCode\Console\Integration\ConfiguratorBridge;
use KaririCode\DependencyInjection\Core\Container;
use KaririCode\Exception\ConfigurationException;
use KaririCode\I18n\Exception\ConfigurationException as I18nConfigurationException;
use KaririCode\Logging\Exception\ConfigurationException as LoggingConfigurationException;
use KaririCode\Observability\Exception\InvalidSettingException;
use KaririCode\Observability\Provider\ObservabilityServiceProvider;
use KaririCode\Queue\Contract\QueueDriver;
use KaririCode\Queue\Core\JobQueue;
use KaririCode\Queue\Exception\InvalidConfigurationException;
use KaririCode\Queue\Provider\QueueServiceProvider;
use KaririCode\Queue\ValueObject\QueueConfiguration;
use KaririCode\Runtime\Provider\RuntimeServiceProvider;
use KaririCode\Runtime\ValueObject\WorkerConfig;
use KaririCode\Template\Core\TemplateEngine;
use KaririCode\Template\Exception\ExtensionException;
use KaririCode\Template\Provider\TemplateServiceProvider;
use KaririCode\Tenancy\Exception\ConfigurationException as TenancyConfigurationException;
use Psr\Log\LoggerInterface;

$boot = static fn(array $overrides): \Closure => static fn(): mixed => LabApplication::boot(LabConfiguration::build($overrides));

return [
    'an absent section keeps the defaults of its package' => static function (): string {
        $config = LabConfiguration::build();
        Check::same(512, $config->getInt('observability.tracing.batch_size'), 'A default of Observability');
        Check::same('app', $config->getString('logging.default'), 'A default of Logging');
        Check::same('json', LabConfiguration::build(['logging' => ['channels' => ['audit' => ['handlers' => [['type' => 'null', 'formatter' => 'json']]]]]])->get('logging.channels.audit.handlers.0.formatter'), 'A second channel');

        return 'and overrides merge over them';
    },
    'a value of the wrong type stops the build and names its key' => static function (): string {
        foreach (['queue.max_retries' => ['queue' => ['max_retries' => 'two']], 'observability.tracing.batch_size' => ['observability' => ['tracing' => ['batch_size' => 'many']]], 'logging.channels' => ['logging' => ['channels' => 'app']]] as $key => $overrides) {
            $failure = Check::refused(SchemaViolationsException::class, static fn() => LabConfiguration::build($overrides), $key);
            Check::that(str_contains($failure->getMessage(), $key), $key . ' is named');
        }

        return 'CFG_2850';
    },
    'a required key that is missing stops the build' => static function (): string {
        Check::refused(SchemaViolationsException::class, static fn() => KaririCode\Configurator\ConfigurationBuilder::create()->withSchema(['queue.name' => 'string'])->build(), 'queue.name');

        return 'CFG_2850';
    },
    'null passes a required key: SPEC-CONFIGURATOR §4 asks only that it exists' => static function (): string {
        Check::same(null, LabConfiguration::build(['queue' => ['name' => null]])->get('queue.name'), 'queue.name');

        return 'documented contract, not changed here';
    },
    'a value with the right type and no meaning stops the boot' => static function () use ($boot): string {
        Check::refused(InvalidSettingException::class, $boot(['observability' => ['logging' => ['level' => 'Warnig']]]), 'observability.logging.level');
        Check::refused(LoggingConfigurationException::class, $boot(['logging' => ['default' => 'nowhere']]), 'logging.default');
        Check::refused(\Throwable::class, $boot(['i18n' => ['default_locale' => 'pt-BR', 'supported_locales' => ['en']]]), 'i18n.supported_locales');
        Check::refused(I18nConfigurationException::class, $boot(['i18n' => ['default_locle' => 'en']]), 'i18n, an unknown option');
        Check::refused(TenancyConfigurationException::class, $boot(['tenancy' => ['strategy' => 'guess']]), 'tenancy.strategy');
        Check::refused(InvalidConfigurationException::class, $boot(['queue' => ['name' => '']]), 'queue.name');

        return '6 settings';
    },
    'a secret has no default' => static function (): string {
        Check::refused(UndefinedVariableException::class, static fn() => LabConfiguration::build(environment: new InMemoryEnvironmentResolver()), 'RATE_LIMIT_SECRET');

        return 'CFG_2830';
    },
    'no failure repeats the value it refused' => static function () use ($boot): string {
        $secret = bin2hex(random_bytes(16));

        foreach ([['queue' => ['max_retries' => $secret]], ['observability' => ['logging' => ['level' => $secret]]], ['tenancy' => ['strategy' => $secret]], ['i18n' => ['default_locale' => $secret]]] as $overrides) {
            $section = (string) array_key_first($overrides);
            $failure = Check::refused(\Throwable::class, $boot($overrides), $section);
            $messages = '';

            for ($cause = $failure; $cause !== null; $cause = $cause->getPrevious()) {
                $messages .= $cause->getMessage() . $cause::class;
            }
            Check::that(!str_contains($messages, $secret), $section . ' keeps the value out of its message');
            Check::that(stripos($messages, $section) !== false, 'The failure is the one of ' . $section);
        }

        return '4 sections';
    },
    'no secret of the configuration reaches a log or a dump' => static function (): string {
        $secret = 'hunter2' . bin2hex(random_bytes(8));
        $file = (string) tempnam(sys_get_temp_dir(), 'lab');
        $config = LabConfiguration::build(['database' => ['password' => $secret], 'logging' => ['channels' => ['app' => ['handlers' => [['type' => 'stream', 'path' => $file, 'formatter' => 'json']], 'processors' => ['host']]]]]);
        $container = LabApplication::boot($config);
        $settings = new KaririCode\ORM\Core\Connection\ConnectionConfig('sqlite::memory:', 'lab', $secret);
        $fields = ['password' => $secret, 'headers' => ['Authorization' => 'Basic ' . $secret, 'Cookie' => 'sid=' . $secret], 'smtp' => ['credentials' => ['password' => $secret]], 'private_key' => $secret, 'api_key' => $secret, 'connection' => $settings];
        $container->get(LoggerInterface::class)->error('Through the application logger', $fields);
        $container->get(KaririCode\Observability\Contract\Observability::class)->log(KaririCode\Observability\Enum\LogLevel::Error, 'Through Observability: pgsql://' . "lab:{$secret}@db/lab", $fields);
        $written = (string) file_get_contents($file);
        unlink($file);
        Check::same(2, substr_count($written, "\n"), 'Records written');
        $dumps = print_r([$config, $settings, new KaririCode\Cache\Configuration\RedisConnection(password: $secret)], true);

        foreach (['the logs' => $written, 'the dumps' => $dumps] as $place => $text) {
            Check::same(0, substr_count($text, $secret), 'Secrets in ' . $place);
        }

        return '2 loggers and 3 dumps, no processor named';
    },
    'a collaborator of the wrong type never becomes a default' => static function (): string {
        $container = LabApplication::boot(LabConfiguration::build());
        $container->instance(QueueDriver::class, new stdClass());
        Check::refused(InvalidConfigurationException::class, static fn() => $container->get(JobQueue::class), 'QueueDriver');
        $container = LabApplication::boot(LabConfiguration::build());
        $container->instance(\Psr\SimpleCache\CacheInterface::class, new stdClass());
        Check::refused(ExtensionException::class, static fn() => $container->get(TemplateEngine::class), 'The cache of the templates');

        return 'QU_4001, TM_7044';
    },
    // The three below need no Configurator, so they reach the component in every profile.
    'the provider of Queue alone refuses a driver of the wrong type' => static function (): string {
        $container = new Container();
        $container->instance(QueueDriver::class, new stdClass());
        (new QueueServiceProvider(new QueueConfiguration(name: 'lab')))->register($container);
        Check::refused(InvalidConfigurationException::class, static fn() => $container->get(JobQueue::class), 'QueueDriver');

        return 'QU_4001';
    },
    'the provider of Template alone refuses a logger of the wrong type' => static function (): string {
        $container = new Container();
        $container->instance(LoggerInterface::class, new stdClass());
        (new TemplateServiceProvider([dirname(__DIR__) . '/templates']))->register($container);
        Check::refused(ExtensionException::class, static fn() => $container->get(TemplateEngine::class), 'LoggerInterface');

        return 'TM_7044';
    },
    'the provider of Observability alone refuses an unknown level' => static function (): string {
        $container = new Container();
        $provider = new ObservabilityServiceProvider(['logging' => ['level' => 'Verbose']]);
        Check::refused(InvalidSettingException::class, static function () use ($provider, $container): void {
            $provider->register($container);
            $provider->boot();
        }, 'logging.level');

        return 'OB_8208';
    },
    'a failed build leaves nothing behind' => static function () use ($boot): string {
        for ($round = 0; $round < 5; ++$round) {
            Check::refused(\Throwable::class, $boot(['tenancy' => ['strategy' => 'guess']]), 'The broken configuration');
            $boot([])();
        }

        return '5 failures, 5 boots after them';
    },
    'a sealed configuration refuses changes' => static function (): string {
        $config = LabConfiguration::build();
        Check::refused(ImmutableViolationException::class, static fn() => $config->merge(['queue' => ['name' => 'other']]), 'merge() after the seal');
        $copy = $config->all();
        $copy['queue']['name'] = 'other';
        Check::same('lab', $config->getString('queue.name'), 'The name after the copy changed');

        return 'CFG_2801';
    },
    'booting opens no connection' => static function () use ($boot): string {
        // No server has this name: resolving Connection's parameters here would fail.
        $boot(['database' => ['dsn' => 'pgsql:host=lab.invalid;port=1']])();

        return 'the DSN of a server that does not exist';
    },
    'the console reads "false" as false and refuses a setting of another type' => static function (): string {
        $read = static fn(mixed $debug): bool => (new ConfiguratorBridge(static fn(): array => ['debug' => $debug]))->isDebug();
        Check::same(false, $read('false'), 'console.debug as text');
        $failure = Check::refused(ConfigurationException::class, static fn() => $read('maybe'), 'console.debug');
        Check::that(str_contains($failure->getMessage(), 'console.debug'), 'console.debug is named');

        return 'CN_9031';
    },
    'the runtime reads its variables from the resolver of the application' => static function (): string {
        $container = new Container();
        (new RuntimeServiceProvider(new InMemoryEnvironmentResolver(['KARIRICODE_RUNTIME_DRIVER' => 'phpfpm', 'KARIRICODE_MAX_REQUESTS' => '77'])))->register($container);
        Check::same(77, $container->get(WorkerConfig::class)->maxRequests, 'KARIRICODE_MAX_REQUESTS');

        return 'one EnvironmentResolver for every package';
    },
    'class-discovery refuses an analyzer of the wrong type' => static function (): string {
        $container = new Container();
        (new ClassDiscoveryServiceProvider())->register($container);
        $container->replace(DependencyAnalyzer::class, static fn(): \stdClass => new \stdClass());
        Check::refused(DiscoveryConfigurationException::class, static fn() => $container->get(CircularDetector::class), 'DependencyAnalyzer');

        return 'code 8740';
    },
];
