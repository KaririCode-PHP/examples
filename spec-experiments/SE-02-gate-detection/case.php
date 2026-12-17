<?php

declare(strict_types=1);

/*
 * SE-02 workload: the mixed pass of SE-01 plus a regression injected on purpose. SE02_EXTRA sets
 * how many iterations of a cheap extra loop each pass runs; the harness calibrates it so that the
 * instructions of a pass grow by 0.5%, 2% or 5%. The extra work folds into the checksum, so the
 * variants do not compute the same value (PROTOCOL.md §3). Usage: php case.php <passes> <size> work.
 */

require __DIR__ . '/../harness/workload.php';

final readonly class Item
{
    public function __construct(
        public int $id,
        public string $label,
    ) {}
}

$extra = (int) (getenv('SE02_EXTRA') ?: 0);

se_run([
    'work' => static function (int $size) use ($extra): int {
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

        $regression = 0;
        for ($j = 0; $j < $extra; ++$j) {
            $regression = ($regression * 33 + $j) & 0xFFFFFF;
        }

        return ($sum + crc32(hash('sha256', $text)) + $regression) & 0x7FFFFFFF;
    },
]);
