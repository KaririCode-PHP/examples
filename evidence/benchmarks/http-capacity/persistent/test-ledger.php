<?php

declare(strict_types=1);

require dirname(__DIR__) . '/catalog.php';

$dir = $argv[1] ?? '';
if (!str_starts_with($dir, '/') || !mkdir($dir, 0700)) {
    throw new RuntimeException('Provide an absolute fresh test directory.');
}
$path = "$dir/test.db";
Catalog::seed($path);
$db = Catalog::connect($path);
$app = new Catalog();
foreach (['warm', 'measure'] as $phase) {
    file_put_contents("$dir/$phase.json", json_encode([
        'run' => 'ledger-test', 'phase' => $phase, 'rate' => 40, 'seconds' => 1,
        'profile' => 'mixed', 'mode' => 'smoke', 'vus' => 1,
    ], JSON_THROW_ON_ERROR));
    foreach ([19, 39] as $n) {
        [$status] = $app->respond($db, 'POST', '/reservations', "ledger-test-$phase-$n",
            json_encode(['product_id' => 1 + (($n * 7919) % Catalog::PRODUCTS), 'qty' => 1], JSON_THROW_ON_ERROR));
        if ($status !== 201) {
            throw new RuntimeException("Fixture write failed: $status");
        }
    }
}
$verify = static function (int $expected) use ($path, $dir): void {
    $cmd = implode(' ', array_map(escapeshellarg(...), [
        PHP_BINARY, __DIR__ . '/verify-ledger.php', $path, "$dir/warm.json", "$dir/measure.json",
    ]));
    exec($cmd . ' 2>&1', $lines, $rc);
    if ($rc !== $expected) {
        throw new RuntimeException('Unexpected verification status: ' . implode("
", $lines ?? []));
    }
};
$verify(0);
// Count and stock invariants are identical, but keys now attest the wrong products.
$db->exec("UPDATE reservations SET key='tmp-swap' WHERE key='ledger-test-warm-19'");
$db->exec("UPDATE reservations SET key='ledger-test-warm-19' WHERE key='ledger-test-warm-39'");
$db->exec("UPDATE reservations SET key='ledger-test-warm-39' WHERE key='tmp-swap'");
$verify(1);
file_put_contents("$dir/measure.json", '{}');
$verify(2);
echo "Ledger detects wrong tuples and distinguishes invalid input.
";
