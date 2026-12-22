<?php

declare(strict_types=1);

use KaririCode\DependencyInjection\Core\Container;
use KaririCode\DependencyInjection\Integration\DiscoveredContainer;
use Lab\Ledger;

/** What config/container.php of an application does: the same lines whether the file exists or not. */
return static function (string $file, string $source = __DIR__ . '/src'): Container {
    $container = new DiscoveredContainer(directories: [$source], file: $file)->load();
    $container->singleton(Ledger::class, static fn(): Ledger => new Ledger('php://memory'));

    return $container;
};
