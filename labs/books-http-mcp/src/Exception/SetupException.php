<?php

declare(strict_types=1);

namespace BooksLab\Exception;

use KaririCode\Exception\ConfigurationException;

/** The application was put together in a way that cannot work. */
final class SetupException extends ConfigurationException
{
    private function __construct(string $message)
    {
        parent::__construct(errorCode: BooksCode::Setup, message: $message);
    }

    public static function connectionIsGiven(): self
    {
        return new self('The ORM uses the connection of the application, and opens none of its own.');
    }

    public static function noSession(): self
    {
        return new self('The ORM gave no session.');
    }
}
