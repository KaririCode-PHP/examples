<?php

declare(strict_types=1);

/*
 * SE-05 workload: four constructs ADR-022 removed from the parser's hot frames, each next to the
 * rewritten form that computes the same value. Usage: php case.php <passes> <size> <variant>.
 */

namespace SpecExperiments\SE05;

require __DIR__ . '/../harness/workload.php';

final class Guarded
{
    private int $depth = 0;

    public function withFinally(int $size): int
    {
        $sum = 0;
        for ($i = 0; $i < $size; ++$i) {
            $sum += $this->enterFinally($i);
        }

        return $sum;
    }

    public function withRestore(int $size): int
    {
        $sum = 0;
        for ($i = 0; $i < $size; ++$i) {
            $sum += $this->enterRestore($i);
        }

        return $sum;
    }

    private function enterFinally(int $value): int
    {
        ++$this->depth;
        try {
            return ($value * 31 + $this->depth) & 0xFFFF;
        } finally {
            --$this->depth;
        }
    }

    private function enterRestore(int $value): int
    {
        ++$this->depth;
        $result = ($value * 31 + $this->depth) & 0xFFFF;
        --$this->depth;

        return $result;
    }
}

final readonly class Node
{
    public function __construct(
        private int $weight,
    ) {}

    public function value(): int
    {
        return $this->weight;
    }
}

$guarded = new Guarded();

$map = [];
for ($key = 0; $key < 1024; $key += 2) {
    $map[$key] = $key;
}

$nodes = [];
for ($index = 0; $index < 1024; ++$index) {
    $nodes[] = $index % 2 === 0 ? new Node(weight: $index) : null;
}

\se_run([
    'finally' => static fn(int $size): int => $guarded->withFinally($size),
    'restore' => static fn(int $size): int => $guarded->withRestore($size),
    'max-call' => static function (int $size): int {
        $sum = 0;
        for ($i = 0; $i < $size; ++$i) {
            $sum += \max($i & 0xFF, ($i >> 3) & 0xFF);
        }

        return $sum;
    },
    'compare' => static function (int $size): int {
        $sum = 0;
        for ($i = 0; $i < $size; ++$i) {
            $left = $i & 0xFF;
            $right = ($i >> 3) & 0xFF;
            $sum += $left > $right ? $left : $right;
        }

        return $sum;
    },
    'coalesce' => static function (int $size) use ($map): int {
        $sum = 0;
        for ($i = 0; $i < $size; ++$i) {
            $sum += $map[$i & 1023] ?? 0;
        }

        return $sum;
    },
    'isset' => static function (int $size) use ($map): int {
        $sum = 0;
        for ($i = 0; $i < $size; ++$i) {
            $key = $i & 1023;
            $sum += isset($map[$key]) ? $map[$key] : 0;
        }

        return $sum;
    },
    'nullsafe' => static function (int $size) use ($nodes): int {
        $sum = 0;
        for ($i = 0; $i < $size; ++$i) {
            $value = $nodes[$i & 1023]?->value();
            if ($value !== null) {
                $sum += $value;
            }
        }

        return $sum;
    },
    'null-check' => static function (int $size) use ($nodes): int {
        $sum = 0;
        for ($i = 0; $i < $size; ++$i) {
            $node = $nodes[$i & 1023];
            $value = $node !== null ? $node->value() : null;
            if ($value !== null) {
                $sum += $value;
            }
        }

        return $sum;
    },
]);
