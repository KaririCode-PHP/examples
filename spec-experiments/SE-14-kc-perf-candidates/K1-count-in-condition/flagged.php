<?php

declare(strict_types=1);

/*
 * Proof workload of control K1 (SE-14) in the form a rule would have to flag: count() in the condition of a for loop (control: E-067 found it linear).
 * Layout of Devkit's tests/Fixtures/performance/<rule>/; the variant also returns a checksum so the
 * flagged and the clean form can be shown to compute the same result.
 * Usage: php flagged.php <passes> <n> <variant>. Each pass runs the variant once on n items.
 */

$variants = [
    'local' => static function (int $n): int {
        $items = \range(0, $n - 1);
        $sum = 0;
        for ($i = 0; $i < \count($items); ++$i) {
            $sum = ($sum * 31 + $items[$i]) & 0x7FFFFFFF;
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
