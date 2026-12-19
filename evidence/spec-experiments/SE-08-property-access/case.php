<?php

declare(strict_types=1);

/*
 * SE-08 workload: `size` reads of a stored value through a readonly property, a property with
 * private(set), a plain public property and a getter; and of a derived value through a virtual
 * get hook and a query method. Usage: php case.php <passes> <size> <variant>.
 */

namespace SpecExperiments\SE08;

require __DIR__ . '/../harness/workload.php';

final readonly class ReadonlyBox
{
    public function __construct(
        public int $value,
    ) {}
}

final class PrivateSetBox
{
    public function __construct(
        public private(set) int $value,
    ) {}
}

final class PlainBox
{
    public function __construct(
        public int $value,
    ) {}
}

final class GetterBox
{
    public function __construct(
        private int $value,
    ) {}

    public function getValue(): int
    {
        return $this->value;
    }
}

final class HookBox
{
    public int $double {
        get => $this->base * 2;
    }

    public function __construct(
        private int $base,
    ) {}
}

final class QueryBox
{
    public function __construct(
        private int $base,
    ) {}

    public function double(): int
    {
        return $this->base * 2;
    }
}

$readonly = new ReadonlyBox(value: 21);
$privateSet = new PrivateSetBox(value: 21);
$plain = new PlainBox(value: 21);
$getter = new GetterBox(value: 21);
$hook = new HookBox(base: 21);
$query = new QueryBox(base: 21);

\se_run([
    'readonly-property' => static function (int $size) use ($readonly): int {
        $sum = 0;
        for ($i = 0; $i < $size; ++$i) {
            $sum += $readonly->value;
        }

        return $sum;
    },
    'private-set' => static function (int $size) use ($privateSet): int {
        $sum = 0;
        for ($i = 0; $i < $size; ++$i) {
            $sum += $privateSet->value;
        }

        return $sum;
    },
    'plain-property' => static function (int $size) use ($plain): int {
        $sum = 0;
        for ($i = 0; $i < $size; ++$i) {
            $sum += $plain->value;
        }

        return $sum;
    },
    'getter-method' => static function (int $size) use ($getter): int {
        $sum = 0;
        for ($i = 0; $i < $size; ++$i) {
            $sum += $getter->getValue();
        }

        return $sum;
    },
    'virtual-hook' => static function (int $size) use ($hook): int {
        $sum = 0;
        for ($i = 0; $i < $size; ++$i) {
            $sum += $hook->double;
        }

        return $sum;
    },
    'query-method' => static function (int $size) use ($query): int {
        $sum = 0;
        for ($i = 0; $i < $size; ++$i) {
            $sum += $query->double();
        }

        return $sum;
    },
]);
