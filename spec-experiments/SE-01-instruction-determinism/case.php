<?php

declare(strict_types=1);

/*
 * SE-01 workload: a mixed pass of object construction, sorting with a closure, string building,
 * hashing and closure calls over `size` items, so that each part of the engine a component uses
 * contributes to the count. Usage: php case.php <passes> <size> mixed.
 */

require __DIR__ . '/../harness/workload.php';

final readonly class Item
{
    public function __construct(
        public int $id,
        public string $label,
    ) {}
}

se_run([
    'mixed' => static function (int $size): int {
        $items = [];
        for ($i = 0; $i < $size; ++$i) {
            $items[] = new Item(id: ($i * 7919) % $size, label: 'item-' . $i);
        }

        usort($items, static fn(Item $left, Item $right): int => $left->id <=> $right->id);

        $text = '';
        foreach ($items as $item) {
            $text .= $item->label;
        }

        $weight = static fn(Item $item): int => $item->id & 0xFF;
        $sum = 0;
        foreach ($items as $item) {
            $sum += $weight($item);
        }

        return ($sum + crc32(hash('sha256', $text))) & 0x7FFFFFFF;
    },
]);
