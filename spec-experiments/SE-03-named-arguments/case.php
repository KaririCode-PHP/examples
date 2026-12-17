<?php

declare(strict_types=1);

/*
 * SE-03 workload: one call per item, with three or five parameters, its arguments passed by
 * position or by name. Variants of the same arity compute the same checksum.
 * Usage: php case.php <passes> <size> <variant>.
 */

namespace SpecExperiments\SE03;

require __DIR__ . '/../harness/workload.php';

final class Calls
{
    public function positional3(int $size): int
    {
        $sum = 0;
        for ($i = 0; $i < $size; ++$i) {
            $sum = $this->mix3($sum, $i, 7);
        }

        return $sum;
    }

    public function named3(int $size): int
    {
        $sum = 0;
        for ($i = 0; $i < $size; ++$i) {
            $sum = $this->mix3(accumulator: $sum, value: $i, weight: 7);
        }

        return $sum;
    }

    public function named3Reordered(int $size): int
    {
        $sum = 0;
        for ($i = 0; $i < $size; ++$i) {
            $sum = $this->mix3(weight: 7, value: $i, accumulator: $sum);
        }

        return $sum;
    }

    public function positional5(int $size): int
    {
        $sum = 0;
        for ($i = 0; $i < $size; ++$i) {
            $sum = $this->mix5($sum, $i, 7, 3, 1);
        }

        return $sum;
    }

    public function named5(int $size): int
    {
        $sum = 0;
        for ($i = 0; $i < $size; ++$i) {
            $sum = $this->mix5(accumulator: $sum, value: $i, weight: 7, shift: 3, bias: 1);
        }

        return $sum;
    }

    private function mix3(int $accumulator, int $value, int $weight): int
    {
        return ($accumulator + $value * $weight) & 0xFFFFFF;
    }

    private function mix5(int $accumulator, int $value, int $weight, int $shift, int $bias): int
    {
        return ($accumulator + ($value * $weight >> $shift) + $bias) & 0xFFFFFF;
    }
}

function mix3(int $accumulator, int $value, int $weight): int
{
    return ($accumulator + $value * $weight) & 0xFFFFFF;
}

$calls = new Calls();

\se_run([
    'positional3' => static fn(int $size): int => $calls->positional3($size),
    'named3' => static fn(int $size): int => $calls->named3($size),
    'named3-reordered' => static fn(int $size): int => $calls->named3Reordered($size),
    'positional5' => static fn(int $size): int => $calls->positional5($size),
    'named5' => static fn(int $size): int => $calls->named5($size),
    'fn-positional3' => static function (int $size): int {
        $sum = 0;
        for ($i = 0; $i < $size; ++$i) {
            $sum = mix3($sum, $i, 7);
        }

        return $sum;
    },
    'fn-named3' => static function (int $size): int {
        $sum = 0;
        for ($i = 0; $i < $size; ++$i) {
            $sum = mix3(accumulator: $sum, value: $i, weight: 7);
        }

        return $sum;
    },
    'internal-positional' => static function (int $size): int {
        $sum = 0;
        for ($i = 0; $i < $size; ++$i) {
            $padded = \str_pad((string) $i, 8, '0', \STR_PAD_LEFT);
            $sum = ($sum + \ord($padded[0]) + \ord($padded[7])) & 0xFFFFFF;
        }

        return $sum;
    },
    'internal-named' => static function (int $size): int {
        $sum = 0;
        for ($i = 0; $i < $size; ++$i) {
            $padded = \str_pad(string: (string) $i, length: 8, pad_string: '0', pad_type: \STR_PAD_LEFT);
            $sum = ($sum + \ord($padded[0]) + \ord($padded[7])) & 0xFFFFFF;
        }

        return $sum;
    },
]);
