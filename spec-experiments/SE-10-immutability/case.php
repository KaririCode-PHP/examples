<?php

declare(strict_types=1);

/*
 * SE-10 workload: `size` updates of one property of an object of three or ten properties, by a
 * setter on a mutable object, by a wither that builds a new readonly object (arguments by
 * position, or by name as §30 asks), and on PHP 8.5 by clone() with new values (clone-with.php).
 * Usage: php case.php <passes> <size> <variant>.
 */

namespace SpecExperiments\SE10;

require __DIR__ . '/../harness/workload.php';

final class Mutable3
{
    public function __construct(
        private int $a,
        private int $b,
        private int $c,
    ) {}

    public function setA(int $a): void
    {
        $this->a = $a;
    }

    public function total(): int
    {
        return $this->a + $this->b + $this->c;
    }
}

final readonly class Immutable3
{
    public function __construct(
        public int $a,
        public int $b,
        public int $c,
    ) {}

    public function withA(int $a): self
    {
        return new self($a, $this->b, $this->c);
    }

    public function withANamed(int $a): self
    {
        return new self(a: $a, b: $this->b, c: $this->c);
    }

    public function total(): int
    {
        return $this->a + $this->b + $this->c;
    }
}

final class Mutable10
{
    public function __construct(
        private int $a,
        private int $b,
        private int $c,
        private int $d,
        private int $e,
        private int $f,
        private int $g,
        private int $h,
        private int $i,
        private int $j,
    ) {}

    public function setA(int $a): void
    {
        $this->a = $a;
    }

    public function total(): int
    {
        return $this->a + $this->b + $this->c + $this->d + $this->e + $this->f + $this->g + $this->h + $this->i + $this->j;
    }
}

final readonly class Immutable10
{
    public function __construct(
        public int $a,
        public int $b,
        public int $c,
        public int $d,
        public int $e,
        public int $f,
        public int $g,
        public int $h,
        public int $i,
        public int $j,
    ) {}

    public function withA(int $a): self
    {
        return new self($a, $this->b, $this->c, $this->d, $this->e, $this->f, $this->g, $this->h, $this->i, $this->j);
    }

    public function withANamed(int $a): self
    {
        return new self(a: $a, b: $this->b, c: $this->c, d: $this->d, e: $this->e, f: $this->f, g: $this->g, h: $this->h, i: $this->i, j: $this->j);
    }

    public function total(): int
    {
        return $this->a + $this->b + $this->c + $this->d + $this->e + $this->f + $this->g + $this->h + $this->i + $this->j;
    }
}

$variants = [
    'setter3' => static function (int $size): int {
        $object = new Mutable3(a: 1, b: 2, c: 3);
        for ($i = 0; $i < $size; ++$i) {
            $object->setA($i);
        }

        return $object->total();
    },
    'wither3' => static function (int $size): int {
        $object = new Immutable3(a: 1, b: 2, c: 3);
        for ($i = 0; $i < $size; ++$i) {
            $object = $object->withA($i);
        }

        return $object->total();
    },
    'wither3-named' => static function (int $size): int {
        $object = new Immutable3(a: 1, b: 2, c: 3);
        for ($i = 0; $i < $size; ++$i) {
            $object = $object->withANamed($i);
        }

        return $object->total();
    },
    'setter10' => static function (int $size): int {
        $object = new Mutable10(a: 1, b: 2, c: 3, d: 4, e: 5, f: 6, g: 7, h: 8, i: 9, j: 10);
        for ($i = 0; $i < $size; ++$i) {
            $object->setA($i);
        }

        return $object->total();
    },
    'wither10' => static function (int $size): int {
        $object = new Immutable10(a: 1, b: 2, c: 3, d: 4, e: 5, f: 6, g: 7, h: 8, i: 9, j: 10);
        for ($i = 0; $i < $size; ++$i) {
            $object = $object->withA($i);
        }

        return $object->total();
    },
    'wither10-named' => static function (int $size): int {
        $object = new Immutable10(a: 1, b: 2, c: 3, d: 4, e: 5, f: 6, g: 7, h: 8, i: 9, j: 10);
        for ($i = 0; $i < $size; ++$i) {
            $object = $object->withANamed($i);
        }

        return $object->total();
    },
];

if (\PHP_VERSION_ID >= 80500) {
    $variants += require __DIR__ . '/clone-with.php';
}

\se_run($variants);
