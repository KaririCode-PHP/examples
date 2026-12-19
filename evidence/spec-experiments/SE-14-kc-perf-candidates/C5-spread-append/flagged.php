<?php

declare(strict_types=1);

/*
 * Proof workload of candidate C5 (SE-14) in the form the candidate rule would flag: $items = [...$items, $item] in a loop, which builds a new array of every element each time.
 * Layout of Devkit's tests/Fixtures/performance/<rule>/; the variant also returns a checksum so the
 * flagged and the clean form can be shown to compute the same result.
 * Usage: php flagged.php <passes> <n> <variant>. Each pass runs the variant once on n items.
 */

function fold(array $items): int
{
    $sum = 0;
    foreach ($items as $key => $value) {
        $sum = ($sum * 31 + \crc32((string) $key) + $value) & 0x7FFFFFFF;
    }

    return $sum;
}

$variants = [
    'local' => static function (int $n): int {
        $items = [];
        for ($i = 0; $i < $n; ++$i) {
            $items = [...$items, $i];
        }

        return fold($items);
    },
];

[, $passes, $n, $variant] = $argv;
$checksum = 0;
for ($pass = 0; $pass < (int) $passes; ++$pass) {
    $checksum = ($checksum * 31 + $variants[$variant]((int) $n)) & 0x7FFFFFFF;
}
echo 'checksum=', $checksum, "\n";
