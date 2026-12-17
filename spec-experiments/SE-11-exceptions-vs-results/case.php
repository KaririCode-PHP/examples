<?php

declare(strict_types=1);

/*
 * SE-11 workload: `size` validations, half of them failing, reported at a depth of 1, 10 or 50
 * frames either by a Result object or by an exception caught by the loop. The Result and the
 * exception variant of a depth compute the same checksum.
 * Usage: php case.php <passes> <size> <variant>.
 */

namespace SpecExperiments\SE11;

require __DIR__ . '/../harness/workload.php';

final readonly class Accepted
{
    public function __construct(
        public int $value,
    ) {}
}

final readonly class Rejected
{
    public function __construct(
        public string $reason,
    ) {}
}

final class ValidationFailed extends \DomainException {}

final class Validator
{
    public function result(int $value, int $depth): Accepted|Rejected
    {
        if ($depth > 1) {
            return $this->result($value, $depth - 1);
        }

        return $value % 2 === 0 ? new Accepted(value: $value) : new Rejected(reason: 'odd');
    }

    public function exception(int $value, int $depth): int
    {
        if ($depth > 1) {
            return $this->exception($value, $depth - 1);
        }
        if ($value % 2 !== 0) {
            throw new ValidationFailed('odd');
        }

        return $value;
    }
}

$validator = new Validator();

$results = static function (int $depth) use ($validator): \Closure {
    return static function (int $size) use ($validator, $depth): int {
        $sum = 0;
        $rejected = 0;
        for ($i = 0; $i < $size; ++$i) {
            $outcome = $validator->result($i, $depth);
            if ($outcome instanceof Accepted) {
                $sum += $outcome->value;
            } else {
                ++$rejected;
            }
        }

        return ($sum + $rejected * 7) & 0x7FFFFFFF;
    };
};

$exceptions = static function (int $depth) use ($validator): \Closure {
    return static function (int $size) use ($validator, $depth): int {
        $sum = 0;
        $rejected = 0;
        for ($i = 0; $i < $size; ++$i) {
            try {
                $sum += $validator->exception($i, $depth);
            } catch (ValidationFailed) {
                ++$rejected;
            }
        }

        return ($sum + $rejected * 7) & 0x7FFFFFFF;
    };
};

\se_run([
    'result-d1' => $results(1),
    'result-d10' => $results(10),
    'result-d50' => $results(50),
    'exception-d1' => $exceptions(1),
    'exception-d10' => $exceptions(10),
    'exception-d50' => $exceptions(50),
]);
