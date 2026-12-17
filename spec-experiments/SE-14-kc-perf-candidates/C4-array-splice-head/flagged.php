<?php

declare(strict_types=1);

/*
 * Proof workload of candidate C4 (SE-14) in the form the candidate rule would flag: a queue drained by array_splice($queue, 0, 1), which renumbers every element left.
 * Layout of Devkit's tests/Fixtures/performance/<rule>/; the variant also returns a checksum so the
 * flagged and the clean form can be shown to compute the same result.
 * Usage: php flagged.php <passes> <n> <variant>. Each pass runs the variant once on n items.
 */

$variants = [
    'local' => static function (int $n): int {
        $queue = \range(0, $n - 1);
        $sum = 0;
        while ($queue !== []) {
            $item = $queue[0];
            \array_splice($queue, 0, 1);
            $sum = ($sum * 31 + $item) & 0x7FFFFFFF;
        }

        return $sum;
    },
];

[, $passes, $n, $variant] = $argv;
$checksum = 0;
for ($pass = 0; $pass < (int) $passes; ++$pass) {
    $checksum = ($checksum * 31 + $variants[$variant]((int) $n)) & 0x7FFFFFFF;
}
echo 'checksum=', $checksum, "\n";
