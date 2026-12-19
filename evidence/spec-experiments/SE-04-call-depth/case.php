<?php

declare(strict_types=1);

/*
 * SE-04 workload: the same expression per item, written inline or behind one, two or four
 * levels of private methods, a static method, a closure kept in a property, or a first-class
 * callable taken once per pass. Every variant computes the same checksum.
 * Usage: php case.php <passes> <size> <variant>.
 */

namespace SpecExperiments\SE04;

use Closure;

require __DIR__ . '/../harness/workload.php';

final class Loop
{
    private Closure $step;

    public function __construct()
    {
        $this->step = static fn(int $value): int => ($value * 31 + 7) & 0xFFFF;
    }

    public function inline(int $size): int
    {
        $sum = 0;
        for ($i = 0; $i < $size; ++$i) {
            $sum += ($i * 31 + 7) & 0xFFFF;
        }

        return $sum;
    }

    public function method1(int $size): int
    {
        $sum = 0;
        for ($i = 0; $i < $size; ++$i) {
            $sum += $this->step1($i);
        }

        return $sum;
    }

    public function method2(int $size): int
    {
        $sum = 0;
        for ($i = 0; $i < $size; ++$i) {
            $sum += $this->step2($i);
        }

        return $sum;
    }

    public function method4(int $size): int
    {
        $sum = 0;
        for ($i = 0; $i < $size; ++$i) {
            $sum += $this->step4($i);
        }

        return $sum;
    }

    public function static1(int $size): int
    {
        $sum = 0;
        for ($i = 0; $i < $size; ++$i) {
            $sum += self::stepStatic($i);
        }

        return $sum;
    }

    public function closure1(int $size): int
    {
        $step = $this->step;
        $sum = 0;
        for ($i = 0; $i < $size; ++$i) {
            $sum += $step($i);
        }

        return $sum;
    }

    public function fcc1(int $size): int
    {
        $step = $this->step1(...);
        $sum = 0;
        for ($i = 0; $i < $size; ++$i) {
            $sum += $step($i);
        }

        return $sum;
    }

    private function step1(int $value): int
    {
        return ($value * 31 + 7) & 0xFFFF;
    }

    private function step2(int $value): int
    {
        return $this->step1($value);
    }

    private function step3(int $value): int
    {
        return $this->step2($value);
    }

    private function step4(int $value): int
    {
        return $this->step3($value);
    }

    private static function stepStatic(int $value): int
    {
        return ($value * 31 + 7) & 0xFFFF;
    }
}

$loop = new Loop();

\se_run([
    'inline' => static fn(int $size): int => $loop->inline($size),
    'method1' => static fn(int $size): int => $loop->method1($size),
    'method2' => static fn(int $size): int => $loop->method2($size),
    'method4' => static fn(int $size): int => $loop->method4($size),
    'static1' => static fn(int $size): int => $loop->static1($size),
    'closure1' => static fn(int $size): int => $loop->closure1($size),
    'fcc1' => static fn(int $size): int => $loop->fcc1($size),
]);
