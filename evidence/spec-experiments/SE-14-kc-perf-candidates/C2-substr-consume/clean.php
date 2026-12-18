<?php

declare(strict_types=1);

/*
 * Proof workload of candidate C2 (SE-14) in the form the candidate rule would recommend: an offset that moves forward over the same string.
 * Layout of Devkit's tests/Fixtures/performance/<rule>/; the variant also returns a checksum so the
 * flagged and the clean form can be shown to compute the same result.
 * Usage: php clean.php <passes> <n> <variant>. Each pass runs the variant once on n items.
 */

$variants = [
    'local' => static function (int $n): int {
        $text = \substr(\str_repeat('abcdefgh', \intdiv($n, 8) + 1), 0, $n);
        $sum = 0;
        $length = \strlen($text);
        for ($offset = 0; $offset < $length; ++$offset) {
            $sum = ($sum * 31 + \ord($text[$offset])) & 0x7FFFFFFF;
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
