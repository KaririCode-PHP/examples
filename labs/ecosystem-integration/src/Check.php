<?php

declare(strict_types=1);

namespace EcosystemLab;

/** Assertions of the lab: each one throws with what it found. */
final readonly class Check
{
    public static function same(mixed $expected, mixed $actual, string $what): void
    {
        if ($expected !== $actual) {
            throw new \RuntimeException($what . ': expected ' . json_encode($expected) . ', got ' . json_encode($actual) . '.');
        }
    }

    public static function that(bool $holds, string $what): void
    {
        self::same(true, $holds, $what);
    }

    /**
     * @param class-string<\Throwable> $class the failure, or the cause a boot failure chains
     * @param \Closure(): mixed        $work
     */
    public static function refused(string $class, \Closure $work, string $what): \Throwable
    {
        try {
            $work();
        } catch (\Throwable $failure) {
            for ($cause = $failure; $cause !== null; $cause = $cause->getPrevious()) {
                if ($cause instanceof $class) {
                    return $cause;
                }
            }

            throw new \RuntimeException($what . ': refused with ' . $failure::class . ' (' . $failure->getMessage() . ') instead of ' . $class . '.', previous: $failure);
        }

        throw new \RuntimeException($what . ': accepted.');
    }
}
