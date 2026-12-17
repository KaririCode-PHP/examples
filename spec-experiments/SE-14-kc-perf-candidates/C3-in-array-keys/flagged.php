<?php

declare(strict_types=1);

/*
 * Proof workload of candidate C3 (SE-14) in the form the candidate rule would flag: in_array($key, array_keys($map)) in a loop, which rebuilds and scans the keys each time.
 * Layout of Devkit's tests/Fixtures/performance/<rule>/; the variant also returns a checksum so the
 * flagged and the clean form can be shown to compute the same result.
 * Usage: php flagged.php <passes> <n> <variant>. Each pass runs the variant once on n items.
 */

$variants = [
    'local' => static function (int $n): int {
        $map = [];
        for ($i = 0; $i < $n; ++$i) {
            $map['k' . $i] = $i;
        }
        $hits = 0;
        for ($i = 0; $i < $n; ++$i) {
            if (\in_array('k' . (($i * 7) % ($n * 2)), \array_keys($map), true)) {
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
