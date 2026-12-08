<?php

declare(strict_types=1);

namespace App\Support;

use AssertionError;

/**
 * The checks of these examples. assert() is compiled out where
 * zend.assertions = -1, the php.ini-production default, so a failing
 * assert() would let a script report success. Check::that() always runs
 * and throws the AssertionError assert() would have thrown: the script
 * stops with a non-zero exit code.
 */
final class Check
{
    public static function that(bool $condition, string $message): void
    {
        if (!$condition) {
            throw new AssertionError($message);
        }
    }
}
