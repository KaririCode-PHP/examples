<?php

declare(strict_types=1);

namespace KaririCode\Examples\CheckoutRecovery;


// The experiment modifies only the outward replay policy, never the durable transition.
final readonly class JourneyReplayPolicy
{
    public function __construct(private string $variant) {}

    /** @param array<string, mixed> $body @return array{int, array<string, mixed>} */
    public function project(int $status, array $body): array
    {
        return $status === 200 && $this->variant !== 'B'
            ? [409, ['error' => 'already_confirmed']]
            : [$status, $body];
    }
}
