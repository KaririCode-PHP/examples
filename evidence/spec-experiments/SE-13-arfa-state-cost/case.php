<?php

declare(strict_types=1);

/*
 * SE-13 workload: ARFA state transitions measured on kariricode/framework, in the version the
 * framework-orders example pins. One pass is one transform() of a PayloadState.
 *
 *   size-disabled      data of `size` records, retention disabled (H13a)
 *   history-full       data of 16 records, a history of `size` transitions, full retention (H13b)
 *   history-bounded    the same with bounded(8) retention
 *   history-disabled   the same with retention disabled
 *
 * The state is built in the first pass, which the steady-pass difference removes; a fixed PSR-20
 * clock keeps the timestamps out of the count. Usage: php case.php <passes> <size> <variant>.
 */

namespace SpecExperiments\SE13;

use DateTimeImmutable;
use KaririCode\Framework\Core\State\PayloadState;
use KaririCode\Framework\Core\State\RetentionPolicy;
use Psr\Clock\ClockInterface;

require __DIR__ . '/../harness/workload.php';
require __DIR__ . '/../../framework-orders/vendor/autoload.php';

final readonly class FixedClock implements ClockInterface
{
    public function __construct(
        private DateTimeImmutable $instant,
    ) {}

    public function now(): DateTimeImmutable
    {
        return $this->instant;
    }
}

/** @return list<array{id: int, name: string, price: int}> */
function records(int $count): array
{
    $records = [];
    for ($i = 0; $i < $count; ++$i) {
        $records[] = ['id' => $i, 'name' => 'item-' . $i, 'price' => $i * 3];
    }

    return $records;
}

$clock = new FixedClock(new DateTimeImmutable('2026-12-17T00:00:00+00:00'));
$reprice = static function (array $data): array {
    $data[0]['price'] = $data[0]['price'] + 1;

    return $data;
};

$transitions = static function (RetentionPolicy $retention) use ($clock, $reprice): \Closure {
    $state = null;

    return static function (int $size) use (&$state, $retention, $clock, $reprice): int {
        if ($state === null) {
            $state = PayloadState::create(data: records(16), retention: $retention, clock: $clock);
            for ($i = 0; $i < $size; ++$i) {
                $state = $state->transform($reprice);
            }
        }
        $state = $state->transform($reprice);

        return $state->version + \count($state->history);
    };
};

$sized = static function () use ($clock, $reprice): \Closure {
    $state = null;

    return static function (int $size) use (&$state, $clock, $reprice): int {
        $state ??= PayloadState::create(data: records($size), retention: RetentionPolicy::disabled(), clock: $clock);
        $state = $state->transform($reprice);

        return $state->version + \strlen($state->hash);
    };
};

\se_run([
    'size-disabled' => $sized(),
    'history-full' => $transitions(RetentionPolicy::full()),
    'history-bounded' => $transitions(RetentionPolicy::bounded(8)),
    'history-disabled' => $transitions(RetentionPolicy::disabled()),
]);
