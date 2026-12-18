<?php

declare(strict_types=1);

/*
 * SE-07 workload: Muratori's shapes (2023). `size` shapes in a fixed pseudo-random order, the
 * sum of their areas computed by polymorphic dispatch, a match on a backed enum, a switch on its
 * value, or a table of coefficients. Every variant sums the same products in the same order, so
 * the sums are equal to the bit. Usage: php case.php <passes> <size> <variant>.
 */

namespace SpecExperiments\SE07;

require __DIR__ . '/../harness/workload.php';

interface Shape
{
    public function area(): float;
}

final readonly class Square implements Shape
{
    public function __construct(
        private float $side,
    ) {}

    public function area(): float
    {
        return $this->side * $this->side;
    }
}

final readonly class Rectangle implements Shape
{
    public function __construct(
        private float $width,
        private float $height,
    ) {}

    public function area(): float
    {
        return $this->width * $this->height;
    }
}

final readonly class Triangle implements Shape
{
    public function __construct(
        private float $base,
        private float $height,
    ) {}

    public function area(): float
    {
        return 0.5 * $this->base * $this->height;
    }
}

final readonly class Circle implements Shape
{
    public function __construct(
        private float $radius,
    ) {}

    public function area(): float
    {
        return \M_PI * $this->radius * $this->radius;
    }
}

enum Kind: int
{
    case Square = 0;
    case Rectangle = 1;
    case Triangle = 2;
    case Circle = 3;
}

final readonly class ShapeData
{
    public function __construct(
        public Kind $kind,
        public float $width,
        public float $height,
    ) {}
}

const COEFFICIENTS = [1.0, 1.0, 0.5, \M_PI];

/** @return array{list<Shape>, list<ShapeData>} */
function shapes(int $count): array
{
    $objects = [];
    $records = [];
    $seed = 12345;
    for ($i = 0; $i < $count; ++$i) {
        $seed = ($seed * 1103515245 + 12345) & 0x7FFFFFFF;
        $kind = Kind::from($seed % 4);
        $width = (float) (1 + ($seed >> 8) % 100);
        $height = $kind === Kind::Square || $kind === Kind::Circle ? $width : (float) (1 + ($seed >> 16) % 100);
        $records[] = new ShapeData(kind: $kind, width: $width, height: $height);
        $objects[] = match ($kind) {
            Kind::Square => new Square(side: $width),
            Kind::Rectangle => new Rectangle(width: $width, height: $height),
            Kind::Triangle => new Triangle(base: $width, height: $height),
            Kind::Circle => new Circle(radius: $width),
        };
    }

    return [$objects, $records];
}

$cache = [];
$prepared = static function (int $count) use (&$cache): array {
    return $cache[$count] ??= shapes($count);
};

\se_run([
    'polymorphic' => static function (int $size) use ($prepared): int {
        $sum = 0.0;
        foreach ($prepared($size)[0] as $shape) {
            $sum += $shape->area();
        }

        return (int) $sum;
    },
    'match-enum' => static function (int $size) use ($prepared): int {
        $sum = 0.0;
        foreach ($prepared($size)[1] as $shape) {
            $sum += match ($shape->kind) {
                Kind::Square => $shape->width * $shape->width,
                Kind::Rectangle => $shape->width * $shape->height,
                Kind::Triangle => 0.5 * $shape->width * $shape->height,
                Kind::Circle => \M_PI * $shape->width * $shape->width,
            };
        }

        return (int) $sum;
    },
    'switch' => static function (int $size) use ($prepared): int {
        $sum = 0.0;
        foreach ($prepared($size)[1] as $shape) {
            switch ($shape->kind->value) {
                case 0:
                    $sum += $shape->width * $shape->width;
                    break;
                case 1:
                    $sum += $shape->width * $shape->height;
                    break;
                case 2:
                    $sum += 0.5 * $shape->width * $shape->height;
                    break;
                default:
                    $sum += \M_PI * $shape->width * $shape->width;
            }
        }

        return (int) $sum;
    },
    'table' => static function (int $size) use ($prepared): int {
        $sum = 0.0;
        foreach ($prepared($size)[1] as $shape) {
            $sum += COEFFICIENTS[$shape->kind->value] * $shape->width * $shape->height;
        }

        return (int) $sum;
    },
]);
