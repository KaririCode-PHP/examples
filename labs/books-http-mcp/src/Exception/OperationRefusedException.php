<?php

declare(strict_types=1);

namespace BooksLab\Exception;

use KaririCode\Contract\Exception\ClientSafe;
use KaririCode\Exception\ConflictException;

/**
 * What is under the key says that nothing may run now. HTTP answers 409. The
 * texts are fixed and repeat nothing that was sent, so any door can show them.
 */
final class OperationRefusedException extends ConflictException implements ClientSafe
{
    private function __construct(private readonly string $text)
    {
        parent::__construct(errorCode: BooksCode::OperationRefused, message: $text);
    }

    public static function keyOfAnotherCall(): self
    {
        return new self('This key belongs to another call. Send this one with a new key.');
    }

    public static function stillRunning(): self
    {
        return new self('The call of this key is still running. Send it again later.');
    }

    public static function alreadyRan(): self
    {
        return new self('The call of this key already ran, and its result is no longer kept. It does not run again.');
    }

    public static function outcomeUnknown(): self
    {
        return new self('The call of this key was cut off, and nobody knows yet whether it ran. It does not run again until that is settled.');
    }

    public static function nothingToSettle(): self
    {
        return new self('No call with this key and these arguments was cut off, so there is nothing to settle.');
    }

    #[\Override]
    public function clientMessage(): string
    {
        return $this->text;
    }
}
