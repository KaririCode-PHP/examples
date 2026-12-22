# The service works on my machine. Is it the same one in production?

In development a shop declares its services with attributes and the container
finds them. In production the container is compiled, so that no request scans
a directory. Two ways to build the same objects can differ, and the difference
shows only after a deployment. Does the checkout get the same things?

## Run the lab

Requires PHP 8.4+ and Composer 2. From this directory:

```sh
composer install --no-interaction --no-plugins --no-scripts
composer test
```

[boot.php](boot.php) is what `config/container.php` of an application does,
and it does not know whether the file exists:

```php
$container = new DiscoveredContainer(directories: [$source], file: $file)->load();
$container->singleton(Ledger::class, static fn(): Ledger => new Ledger('php://memory'));
```

`verify.php` runs each request in a process of its own and compares what
[Checkout](src/Checkout.php) received.

| Question | Observed |
| --- | --- |
| Is the graph the same scanned and compiled? | Yes: the class behind `Rates`, its decorator, one basket per request, a new checkout each time, and the ledger that the application binds |
| Does the compiled request scan? | No: the scanner's class is not even loaded, and 31 files are loaded instead of 52 |
| Does compiling from the compiled application lose anything? | No: the file is the same, byte for byte |
| What does a service that needs what nothing provides do? | It stops `container:compile` with code 3134, and no file is written |
| Two Fibers ask for a service whose constructor waits. Is that a cycle? | No: both constructors run, and both Fibers get the same object |

**Predict first:** remove `#[Decorator(Rates::class)]` from
[RoundedRates](src/RoundedRates.php) after compiling. Which price does the
next request show? The old one: nobody compares the file with the code. That
is why compiling belongs to the deployment, and why development has no file.

## What it does not show

A [sample run](observations-sample.jsonl) is kept for reading, not as a
measurement. The times against other containers and scanners, with their
protocol, are in `benchmarks/competition` of
[dependency-injection](https://github.com/KaririCode-PHP/dependency-injection)
and [class-discovery](https://github.com/KaririCode-PHP/class-discovery). The
constructor of `RemoteRates` waits with `Fiber::suspend()`; there is no
network, and a Swoole coroutine is not a Fiber.

Both packages are pinned to commits of branches that no release has yet.
Replace them with `^5.2` and `^3.3` when 5.2.0 and 3.3.0 are published.
