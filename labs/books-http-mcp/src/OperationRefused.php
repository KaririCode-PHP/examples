<?php

declare(strict_types=1);

namespace BooksLab;

use KaririCode\Contract\Exception\ClientSafe;
use KaririCode\Contract\Exception\Conflict;
use RuntimeException;

/**
 * What is under the key says that nothing may run now. HTTP answers 409. The
 * texts are fixed and repeat nothing that was sent, so any door can show them.
 */
final class OperationRefused extends RuntimeException implements Conflict, ClientSafe
{
    #[\Override]
    public function clientMessage(): string
    {
        return $this->getMessage();
    }

    public static function keyUsedByAnotherRequest(): self
    {
        return new self('This key belongs to another request. Send this one with a new key.');
    }

    public static function alreadyRan(): self
    {
        return new self('The request of this key already ran, and its result is no longer kept. It does not run again.');
    }

    public static function outcomeUnknown(): self
    {
        return new self('The request of this key started and left no result. Nobody knows yet whether it ran, so it does not run again.');
    }
}
