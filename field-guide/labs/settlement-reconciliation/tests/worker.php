<?php

declare(strict_types=1);

use KaririCode\Examples\Reconciliation\{Reconcile, Report};

require __DIR__ . '/../vendor/autoload.php';
require __DIR__ . '/../src/Report.php';
require __DIR__ . '/../src/Reconcile.php';

[, $db, $id, $file, $phase, $point, $marker] = $argv;
$observe = static function (string $at, int $rows) use ($phase, $point, $marker): void {
    if ($at !== $phase || $rows !== (int) $point || is_file($marker)) {
        return;
    }
    $tmp = $marker . '.tmp';
    file_put_contents($tmp, (string) getmypid());
    rename($tmp, $marker);
    $until = hrtime(true) + 8_000_000_000;
    do {
        if (is_file($marker . '.release')) {
            return;
        }
        usleep(2_000);
    } while (hrtime(true) < $until);
    throw new RuntimeException('Test barrier expired.');
};

$result = (new Reconcile(Reconcile::connect($db), $observe))->run($id, Report::read($file));
echo json_encode($result, JSON_THROW_ON_ERROR) . PHP_EOL;
