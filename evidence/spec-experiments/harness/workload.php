<?php

declare(strict_types=1);

/*
 * The workload contract of PROTOCOL.md §3: `php case.php <passes> <size> <variant>`.
 *
 * A case requires this file and calls se_run() with its variants. Each variant receives the size
 * and returns an int; the results of all passes are folded into a checksum printed at the end, so
 * the engine cannot drop the work and the harness can check that equivalent variants compute the
 * same thing. With SE_TIME_WARMUP set, the run also times its passes after that many untimed
 * warm-up passes and prints the nanoseconds per pass (PROTOCOL.md §5).
 */

/**
 * @param array<string, callable(int): int> $variants
 */
function se_run(array $variants): void
{
    global $argv;

    $passes = (int) ($argv[1] ?? 1);
    $size = (int) ($argv[2] ?? 1);
    $name = (string) ($argv[3] ?? '');
    if (! isset($variants[$name])) {
        fwrite(STDERR, 'unknown variant: ' . $name . "\n");
        exit(2);
    }

    $variant = $variants[$name];
    $checksum = 0;
    $warmup = getenv('SE_TIME_WARMUP');
    if ($warmup !== false && $warmup !== '') {
        for ($i = 0; $i < (int) $warmup; ++$i) {
            $checksum = se_mix($checksum, $variant($size));
        }
        $start = hrtime(true);
        for ($i = 0; $i < $passes; ++$i) {
            $checksum = se_mix($checksum, $variant($size));
        }
        $elapsed = hrtime(true) - $start;
        printf("checksum=%d ns_per_pass=%.1f\n", $checksum, $elapsed / max(1, $passes));

        return;
    }

    for ($i = 0; $i < $passes; ++$i) {
        $checksum = se_mix($checksum, $variant($size));
    }
    printf("checksum=%d\n", $checksum);
}

function se_mix(int $accumulator, int $value): int
{
    return ($accumulator * 31 + $value) & 0x7FFFFFFF;
}
