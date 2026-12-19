<?php

declare(strict_types=1);

/*
 * Proof workload of candidate C3 (SE-14) in the form the candidate rule would recommend: isset($map[$key]).
 * Layout of Devkit's tests/Fixtures/performance/<rule>/; the variant also returns a checksum so the
 * flagged and the clean form can be shown to compute the same result.
 * Usage: php clean.php <passes> <n> <variant>. Each pass runs the variant once on n items.
 */

$variants = [
    'local' => static function (int $n): int {
        $map = [];
        for ($i = 0; $i < $n; ++$i) {
            $map['k' . $i] = $i;
        }
        $hits = 0;
        for ($i = 0; $i < $n; ++$i) {
            if (isset($map['k' . (($i * 7) % ($n * 2))])) {
                ++$hits;
            }
        }

        return $hits;
    },
];

[, $passes, $n, $variant] = $argv;
$checksum = 0;
for ($pass = 0; $pass < (int) $passes; ++$pass) {
    $checksum = ($checksum * 31 + $variants[$variant]((int) $n)) & 0x7FFFFFFF;
}
echo 'checksum=', $checksum, "\n";
