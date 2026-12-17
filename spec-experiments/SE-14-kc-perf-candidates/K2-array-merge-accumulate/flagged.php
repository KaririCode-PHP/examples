<?php

declare(strict_types=1);

/*
 * Proof workload of control K2 (SE-14; KC-PERF-002 itself) in the form KC-PERF-002 flags: $all = array_merge($all, $chunk) in a loop (control: KC-PERF-002, proved).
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
        $chunks = [];
        for ($i = 0; $i < $n; ++$i) {
            $chunks[] = [$i];
        }
        $all = [];
        foreach ($chunks as $chunk) {
            $all = \array_merge($all, $chunk);
        }

        return fold($all);
    },
];

[, $passes, $n, $variant] = $argv;
$checksum = 0;
for ($pass = 0; $pass < (int) $passes; ++$pass) {
    $checksum = ($checksum * 31 + $variants[$variant]((int) $n)) & 0x7FFFFFFF;
}
echo 'checksum=', $checksum, "\n";
