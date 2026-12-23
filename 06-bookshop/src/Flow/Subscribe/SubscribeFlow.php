<?php

declare(strict_types=1);

namespace App\Flow\Subscribe;

/** The business stage of Subscribe; every transport uses this rule. */
final readonly class SubscribeFlow
{
    public static function handle(SubscribeInput $input): SubscribeInput
    {
        return $input;
    }
}
