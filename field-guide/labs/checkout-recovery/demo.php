<?php

declare(strict_types=1);

use KaririCode\Examples\CheckoutRecovery\Checkout;

require __DIR__ . '/src/Checkout.php';

$command = $argv[1] ?? null;
$path = $argv[2] ?? __DIR__ . '/checkout.sqlite';
if ($command === 'init' && !file_exists($path)) {
    $file = fopen($path, 'x');
    if ($file === false) {
        exit(1);
    }
    fclose($file);
    $db = Checkout::open($path);
    $db->exec('PRAGMA journal_mode = WAL');
    $db->beginTransaction();
    $db->exec(file_get_contents(__DIR__ . '/src/schema.sql'));
    $db->commit();
    echo "Seeded ORDER-01 (pending)\n";
    exit(0);
}
if ($command === 'receipt' && isset($argv[3])) {
    $receipt = (new Checkout(Checkout::open($path, readOnly: true)))->receiptFor($argv[3]);
    echo json_encode($receipt, JSON_THROW_ON_ERROR) . PHP_EOL;
    exit($receipt === null ? 1 : 0);
}
fwrite(STDERR, "Usage: php demo.php init NEW_DB | php demo.php receipt DB ORDER_ID\n");
exit(2);
