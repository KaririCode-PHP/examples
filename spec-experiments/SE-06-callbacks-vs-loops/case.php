<?php

declare(strict_types=1);

/*
 * SE-06 workload: the same scans of `size` integers written as a foreach and as the array
 * callbacks §30 prefers. The searched value is the last element, so every form reads the whole
 * array. Usage: php case.php <passes> <size> <variant>.
 */

namespace SpecExperiments\SE06;

require __DIR__ . '/../harness/workload.php';

final class Mapper
{
    public static function triple(int $value): int
    {
        return $value * 3 + 1;
    }
}

/** @var array<int, list<int>> $arrays */
$arrays = [];
$data = static function (int $size) use (&$arrays): array {
    return $arrays[$size] ??= \range(0, $size - 1);
};

\se_run([
    'foreach-any' => static function (int $size) use ($data): int {
        $values = $data($size);
        $target = $size - 1;
        $found = false;
        foreach ($values as $value) {
            if ($value === $target) {
                $found = true;
                break;
            }
        }

        return $found ? 1 : 0;
    },
    'array-any' => static function (int $size) use ($data): int {
        $values = $data($size);
        $target = $size - 1;

        return \array_any($values, static function (int $value) use ($target): bool {
            return $value === $target;
        }) ? 1 : 0;
    },
    'array-any-arrow' => static function (int $size) use ($data): int {
        $values = $data($size);
        $target = $size - 1;

        return \array_any($values, static fn(int $value): bool => $value === $target) ? 1 : 0;
    },
    'foreach-find' => static function (int $size) use ($data): int {
        $values = $data($size);
        $target = $size - 1;
        $found = null;
        foreach ($values as $value) {
            if ($value === $target) {
                $found = $value;
                break;
            }
        }

        return $found ?? -1;
    },
    'array-find' => static function (int $size) use ($data): int {
        $values = $data($size);
        $target = $size - 1;

        return \array_find($values, static fn(int $value): bool => $value === $target) ?? -1;
    },
    'foreach-count' => static function (int $size) use ($data): int {
        $count = 0;
        foreach ($data($size) as $value) {
            if ($value % 2 === 0) {
                ++$count;
            }
        }

        return $count;
    },
    'array-filter-count' => static function (int $size) use ($data): int {
        return \count(\array_filter($data($size), static fn(int $value): bool => $value % 2 === 0));
    },
    'foreach-map' => static function (int $size) use ($data): int {
        $mapped = [];
        foreach ($data($size) as $value) {
            $mapped[] = $value * 3 + 1;
        }

        return \array_sum($mapped) & 0x7FFFFFFF;
    },
    'array-map-arrow' => static function (int $size) use ($data): int {
        $mapped = \array_map(static fn(int $value): int => $value * 3 + 1, $data($size));

        return \array_sum($mapped) & 0x7FFFFFFF;
    },
    'array-map-fcc' => static function (int $size) use ($data): int {
        $mapped = \array_map(Mapper::triple(...), $data($size));

        return \array_sum($mapped) & 0x7FFFFFFF;
    },
]);
