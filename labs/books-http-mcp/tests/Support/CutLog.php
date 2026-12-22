<?php

declare(strict_types=1);

namespace BooksLab\Tests\Support;

use Psr\Log\AbstractLogger;

/** A log that cuts the process off when the package tells how a call ended. */
final class CutLog extends AbstractLogger
{
    /** @param \Closure(): mixed $cut */
    public function __construct(private readonly \Closure $cut) {}

    /** @param array<array-key, mixed> $context */
    #[\Override]
    public function log(mixed $level, string|\Stringable $message, array $context = []): void
    {
        if ((string) $message === 'MCP tool call') {
            ($this->cut)();
        }
    }
}
