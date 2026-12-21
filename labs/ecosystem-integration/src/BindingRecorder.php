<?php

declare(strict_types=1);

namespace EcosystemLab;

use KaririCode\Contract\DI\BindableContainer;

/** Records which provider binds each identifier, to find two that claim the same one. */
final class BindingRecorder implements BindableContainer
{
    public string $provider = '';

    /** @var array<string, list<string>> identifier => providers, in order */
    public private(set) array $owners = [];

    public function __construct(private readonly BindableContainer $container) {}

    #[\Override]
    public function get(string $id): mixed
    {
        return $this->container->get($id);
    }

    #[\Override]
    public function has(string $id): bool
    {
        return $this->container->has($id);
    }

    #[\Override]
    public function bind(string $abstract, callable|string|null $concrete, bool $singleton = false): void
    {
        $this->owners[$abstract][] = $this->provider;
        $this->container->bind(abstract: $abstract, concrete: $concrete, singleton: $singleton);
    }

    #[\Override]
    public function instance(string $abstract, mixed $value): void
    {
        $this->owners[$abstract][] = $this->provider;
        $this->container->instance($abstract, $value);
    }
}
