<?php

declare(strict_types=1);

use KaririCode\ClassDiscovery\Example\Attribute\Service;
use KaririCode\ClassDiscovery\Core\Filter\AttributeFilter;
use KaririCode\ClassDiscovery\Core\Scanner\ReflectionScanner;
use KaririCode\DependencyInjection\Core\Container;

require __DIR__ . '/../vendor/autoload.php';

// The lifetime comes from an attribute argument. Token scanning alone cannot
// tell a transient payment service from a singleton. Reflect trusted code only.
$scanner = new ReflectionScanner();
$scanner->addFilter(new AttributeFilter(Service::class));
$services = $scanner->scan([__DIR__ . '/../src/Service']);
if ($services->hasErrors() || count($services) !== 3) {
    throw new RuntimeException('Expected all three example services');
}

$container = new Container();
foreach ($services as $class => $metadata) {
    $service = $metadata->getAttribute(Service::class)?->instance;
    if (!$service instanceof Service || $service->id === '' || $container->has($service->id)) {
        throw new LogicException("Missing or duplicate service identifier for $class");
    }
    $container->bind($service->id, $class, singleton: $service->singleton);
}

foreach (['cache'=>true, 'mailer'=>true, 'payment'=>false] as $id => $singleton) {
    $first = $container->get($id);
    $second = $container->get($id);
    if (($first === $second) !== $singleton) {
        throw new LogicException("Incorrect service lifetime for $id");
    }
    printf("%s  %s  %s\n", $id, $singleton ? 'singleton' : 'transient', $first::class);
}
