<?php
declare(strict_types=1);
require __DIR__ . '/Harness.php';
define('ADAPTER', $argv[1] ?? 'kariri');
check(in_array(ADAPTER, ['kariri', 'laravel', 'symfony'], true), 'Unknown adapter');
check(hash_file('sha256', ROOT . '/contract-v2.json') === CONTRACT_V2, 'Preregistered contract changed');
$contract = json_decode(file_get_contents(ROOT . '/contract-v2.json'), true, flags: JSON_THROW_ON_ERROR);
echo json_encode(['adapter' => ADAPTER, 'contract_sha256' => CONTRACT_V2, 'php' => PHP_VERSION,
    'sqlite' => (new PDO('sqlite::memory:'))->query('SELECT sqlite_version()')->fetchColumn()], JSON_THROW_ON_ERROR) . PHP_EOL;
foreach ($contract['tests'] as ['id' => $id]) {
    $GLOBALS['workers'] = [];
    $dir = sys_get_temp_dir() . '/checkout-pilot-' . bin2hex(random_bytes(8));
    mkdir($dir, 0700);
    try {
        $init = localProcess(['demo.php', 'init', $dir . '/fixture.sqlite'], $dir . '/php.log');
        check(proc_close($init) === 0, 'Fixture initialization failed');
        echo json_encode(['case' => $id, 'result' => 'pass', ...run($id, $dir)], JSON_THROW_ON_ERROR) . PHP_EOL;
    } catch (Throwable $error) {
        fwrite(STDERR, file_get_contents($dir . '/php.log'));
        throw $error;
    } finally {
        cleanup($dir);
    }
}
