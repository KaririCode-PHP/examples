<?php

declare(strict_types=1);

/*
 * SE-09 workload: one call per item to a function of three parameters with no types, scalar
 * types, a union, nullable types or class types; and one property write per item to an untyped
 * and a typed property. Usage: php case.php <passes> <size> <variant>.
 */

namespace SpecExperiments\SE09;

require __DIR__ . '/../harness/workload.php';

final readonly class Number
{
    public function __construct(
        public int $value,
    ) {}
}

final class UntypedBox
{
    /** @var mixed */
    public $value = 0;
}

final class TypedBox
{
    public int $value = 0;
}

function untypedScalar($accumulator, $value, $weight)
{
    return ($accumulator + $value * $weight) & 0xFFFFFF;
}

function scalarTyped(int $accumulator, int $value, int $weight): int
{
    return ($accumulator + $value * $weight) & 0xFFFFFF;
}

function unionTyped(int|string $accumulator, int|string $value, int|string $weight): int
{
    return ($accumulator + $value * $weight) & 0xFFFFFF;
}

function nullableTyped(?int $accumulator, ?int $value, ?int $weight): ?int
{
    return ($accumulator + $value * $weight) & 0xFFFFFF;
}

function untypedObject($first, $second, $third)
{
    return ($first->value + $second->value * $third->value) & 0xFFFF;
}

function classTyped(Number $first, Number $second, Number $third): int
{
    return ($first->value + $second->value * $third->value) & 0xFFFF;
}

$first = new Number(value: 3);
$second = new Number(value: 5);
$third = new Number(value: 7);

\se_run([
    'untyped-scalar' => static function (int $size): int {
        $sum = 0;
        for ($i = 0; $i < $size; ++$i) {
            $sum = untypedScalar($sum, $i, 7);
        }

        return $sum;
    },
    'scalar' => static function (int $size): int {
        $sum = 0;
        for ($i = 0; $i < $size; ++$i) {
            $sum = scalarTyped($sum, $i, 7);
        }

        return $sum;
    },
    'union' => static function (int $size): int {
        $sum = 0;
        for ($i = 0; $i < $size; ++$i) {
            $sum = unionTyped($sum, $i, 7);
        }

        return $sum;
    },
    'nullable' => static function (int $size): int {
        $sum = 0;
        for ($i = 0; $i < $size; ++$i) {
            $sum = nullableTyped($sum, $i, 7);
        }

        return $sum;
    },
    'untyped-object' => static function (int $size) use ($first, $second, $third): int {
        $sum = 0;
        for ($i = 0; $i < $size; ++$i) {
            $sum = ($sum + untypedObject($first, $second, $third) + $i) & 0xFFFFFF;
        }

        return $sum;
    },
    'class' => static function (int $size) use ($first, $second, $third): int {
        $sum = 0;
        for ($i = 0; $i < $size; ++$i) {
            $sum = ($sum + classTyped($first, $second, $third) + $i) & 0xFFFFFF;
        }

        return $sum;
    },
    'prop-untyped' => static function (int $size): int {
        $box = new UntypedBox();
        for ($i = 0; $i < $size; ++$i) {
            $box->value = ($i * 7) & 0xFFFF;
        }

        return $box->value;
    },
    'prop-typed' => static function (int $size): int {
        $box = new TypedBox();
        for ($i = 0; $i < $size; ++$i) {
            $box->value = ($i * 7) & 0xFFFF;
        }

        return $box->value;
    },
]);
