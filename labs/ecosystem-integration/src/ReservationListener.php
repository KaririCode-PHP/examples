<?php

declare(strict_types=1);

namespace EcosystemLab;

/** A listener the `events` section names by class. */
final class ReservationListener
{
    public static int $calls = 0;

    public function __invoke(ReserveJob $event): void
    {
        ++self::$calls;
    }
}
