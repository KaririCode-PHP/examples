<?php

declare(strict_types=1);

// Median of 9 samples for each step. Run both profiles on one machine, alternating,
// and compare the ratios: the absolute times belong to the machine.
//
//     for round in 1 2 3; do for p in stable candidate; do LAB_PROFILE=$p php bin/benchmark.php; done; done

use EcosystemLab\LabApplication;
use EcosystemLab\LabConfiguration;
use KaririCode\Configurator\ConfigurationBuilder;
use KaririCode\DependencyInjection\Core\Container;
use KaririCode\Logging\Integration\LoggingConfigProvider;
use KaririCode\Queue\Core\JobQueue;
use KaririCode\Queue\Provider\QueueServiceProvider;

require_once __DIR__ . '/autoload.php';

putenv('RATE_LIMIT_SECRET=' . str_repeat('s', 32));

/** @param Closure(): mixed $step */
$median = static function (Closure $step, int $times): float {
    $samples = [];
    for ($warm = 0; $warm < $times; ++$warm) {
        $step();
    }
    for ($sample = 0; $sample < 9; ++$sample) {
        $start = hrtime(true);
        for ($round = 0; $round < $times; ++$round) {
            $step();
        }
        $samples[] = (hrtime(true) - $start) / $times / 1_000;
    }
    sort($samples);

    return round($samples[4], 3);
};

$logging = ConfigurationBuilder::create()->withProvider(new LoggingConfigProvider())->build();
$result = [
    'profile' => getenv('LAB_PROFILE') ?: 'stable',
    'php' => PHP_VERSION,
    'build_one_provider_us' => $median(static fn() => ConfigurationBuilder::create()->withProvider(new LoggingConfigProvider())->build(), 500),
    'read_us' => $median(static fn() => $logging->get('logging.channels.app.level'), 20_000),
    'resolve_queue_us' => $median(static function (): void {
        $container = new Container();
        (new QueueServiceProvider())->register($container);
        $container->get(JobQueue::class);
    }, 500),
];

try {
    $config = LabConfiguration::build();
    $result += [
        'build_all_us' => $median(static fn() => LabConfiguration::build(), 50),
        'boot_all_us' => $median(static fn() => LabApplication::boot($config), 50),
    ];
} catch (Throwable $failure) {
    $result['build_all_us'] = $failure::class;
}
$result['peak_memory_mib'] = round(memory_get_peak_usage() / 1_048_576, 2);
echo json_encode($result, JSON_UNESCAPED_SLASHES), "\n";
