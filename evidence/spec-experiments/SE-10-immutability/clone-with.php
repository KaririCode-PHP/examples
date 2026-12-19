<?php

declare(strict_types=1);

/*
 * SE-10 variants that need PHP 8.5: clone() with new property values (RFC clone_with_v2).
 */

namespace SpecExperiments\SE10;

final readonly class Cloned3
{
    public function __construct(
        public int $a,
        public int $b,
        public int $c,
    ) {}

    public function withA(int $a): self
    {
        return clone($this, ['a' => $a]);
    }

    public function total(): int
    {
        return $this->a + $this->b + $this->c;
    }
}

final readonly class Cloned10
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
        return clone($this, ['a' => $a]);
    }

    public function total(): int
    {
        return $this->a + $this->b + $this->c + $this->d + $this->e + $this->f + $this->g + $this->h + $this->i + $this->j;
    }
}

return [
    'clone-with3' => static function (int $size): int {
        $object = new Cloned3(a: 1, b: 2, c: 3);
        for ($i = 0; $i < $size; ++$i) {
            $object = $object->withA($i);
        }

        return $object->total();
    },
    'clone-with10' => static function (int $size): int {
        $object = new Cloned10(a: 1, b: 2, c: 3, d: 4, e: 5, f: 6, g: 7, h: 8, i: 9, j: 10);
        for ($i = 0; $i < $size; ++$i) {
            $object = $object->withA($i);
        }

        return $object->total();
    },
];
