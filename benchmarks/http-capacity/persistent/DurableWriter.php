<?php

declare(strict_types=1);

use React\EventLoop\Loop;
use React\Stream\ReadableResourceStream;
use React\Stream\WritableResourceStream;

/** Bounded, one-in-flight IPC for this benchmark's cooperative KaririCode HTTP worker. */
final class DurableWriter
{
    public const int MAX_FRAME = 8192;
    public const int MAX_BODY = 4096;
    private const int DEADLINE_NS = 1_500_000_000;

    private mixed $process;
    private ReadableResourceStream $from;
    private WritableResourceStream $to;
    private SplQueue $pending;
    private ?array $inflight = null;
    private string $buffer = '';
    private bool $ready = false;
    private bool $closed = false;
    private int $nextId = 1;
    private readonly int $started;
    private array $metrics = ['admitted' => 0, 'replied' => 0, 'rejected_full' => 0, 'deadline' => 0, 'writer_failures' => 0, 'peak_pending' => 0];

    public function __construct(private readonly int $capacity, private readonly Closure $onReady)
    {
        $this->started = hrtime(true);
        $this->pending = new SplQueue();
        $this->process = proc_open([PHP_BINARY, __DIR__ . '/writer-child.php'], [
            0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => STDERR,
        ], $pipes);
        if (!is_resource($this->process)) {
            throw new RuntimeException('Could not start the SQLite writer.');
        }
        $this->from = new ReadableResourceStream($pipes[1]);
        $this->to = new WritableResourceStream($pipes[0]);
        $this->from->on('data', $this->receive(...));
        $this->from->on('close', $this->fail(...));
        $this->to->on('error', $this->fail(...));
        Loop::addPeriodicTimer(0.025, $this->expire(...));
    }

    public static function unavailable(): array
    {
        return [503, ['error' => 'storage_temporarily_unavailable']];
    }

    public function reserve(string $key, string $body): array
    {
        $fiber = Fiber::getCurrent();
        if ($fiber === null) {
            throw new LogicException('Writer reservations require per-request coroutine isolation.');
        }
        if (strlen($body) > self::MAX_BODY || strlen($key) > 80) {
            return [400, ['error' => 'invalid_request']];
        }

        $depth = $this->pending->count() + (int) ($this->inflight !== null);
        if (!$this->ready || $this->closed || $depth >= $this->capacity) {
            if ($depth >= $this->capacity) {
                ++$this->metrics['rejected_full'];
            }
            return self::unavailable();
        }
        // Check deadline from admission, not from the time SQLite receives the command.
        $this->pending->enqueue([
            'id' => $this->nextId++, 'key' => base64_encode($key), 'body' => base64_encode($body),
            'until' => hrtime(true) + self::DEADLINE_NS, 'fiber' => $fiber,
        ]);
        ++$this->metrics['admitted'];
        $this->metrics['peak_pending'] = max($this->metrics['peak_pending'], $depth + 1);
        $this->sendNext();
        return Fiber::suspend();
    }

    private function sendNext(): void
    {
        if ($this->closed || !$this->ready || $this->inflight !== null) {
            return;
        }
        while (!$this->pending->isEmpty()) {
            $row = $this->pending->dequeue();
            if ($row['until'] <= hrtime(true)) {
                ++$this->metrics['deadline'];
                $this->deliver($row, self::unavailable());
                continue;
            }
            $this->inflight = $row;
            $this->to->write(json_encode([
                'id' => $row['id'], 'key' => $row['key'], 'body' => $row['body'],
            ], JSON_THROW_ON_ERROR) . "\n");
            return;
        }
    }

    private function receive(string $chunk): void
    {
        if ($this->closed) {
            return;
        }
        $this->buffer .= $chunk;
        while (($end = strpos($this->buffer, "\n")) !== false) {
            if ($end > self::MAX_FRAME) {
                $this->fail();
                return;
            }
            $row = json_decode(substr($this->buffer, 0, $end), true);
            $this->buffer = substr($this->buffer, $end + 1);
            if (!$this->ready && $row === ['ready' => true]) {
                $this->ready = true;
                ($this->onReady)();
                continue;
            }
            if (!is_array($row) || $this->inflight === null || ($row['id'] ?? null) !== $this->inflight['id']
                || !in_array($row['status'] ?? null, [200, 201, 400, 409, 500, 503], true)
                || !is_array($row['data'] ?? null)) {
                $this->fail();
                return;
            }
            $job = $this->inflight;
            if ($job['until'] <= hrtime(true)) {
                ++$this->metrics['deadline'];
                $this->fail();
                return;
            }
            $this->inflight = null;
            ++$this->metrics['replied'];
            $this->deliver($job, [$row['status'], $row['data']]);
            $this->sendNext();
        }
        if (strlen($this->buffer) > self::MAX_FRAME) {
            $this->fail();
        }
    }

    private function deliver(array $job, array $reply): void
    {
        Loop::futureTick(static function () use ($job, $reply): void {
            if ($job['fiber']->isSuspended()) {
                $job['fiber']->resume($reply);
            }
        });
    }

    private function expire(): void
    {
        if ($this->closed) {
            return;
        }
        $now = hrtime(true);
        if (!$this->ready && $now - $this->started > 5_000_000_000) {
            $this->fail();
        } elseif ($this->inflight !== null && $this->inflight['until'] <= $now) {
            ++$this->metrics['deadline'];
            // Indeterminate COMMIT: stop this writer, return no success, and retry by idempotency key.
            $this->fail();
        } else {
            while (!$this->pending->isEmpty() && $this->pending->bottom()['until'] <= $now) {
                ++$this->metrics['deadline'];
                $this->deliver($this->pending->dequeue(), self::unavailable());
            }
        }
    }

    private function fail(): void
    {
        if ($this->closed) {
            return;
        }
        ++$this->metrics['writer_failures'];
        $this->shutdown();
        if (!$this->ready) {
            fwrite(STDERR, "SQLite writer failed during startup.\n");
            Loop::stop();
        }
    }

    public function shutdown(): void
    {
        if ($this->closed) {
            return;
        }
        $this->closed = true;
        if ($this->inflight !== null) {
            $this->deliver($this->inflight, self::unavailable());
            $this->inflight = null;
        }
        while (!$this->pending->isEmpty()) {
            $this->deliver($this->pending->dequeue(), self::unavailable());
        }
        $this->from->close();
        $this->to->close();
        proc_terminate($this->process);
        fwrite(STDERR, 'writer_metrics=' . json_encode($this->metrics, JSON_THROW_ON_ERROR) . PHP_EOL);
    }
}
