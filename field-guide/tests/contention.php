<?php

declare(strict_types=1);

use FieldGuide\Commerce\{PriceBasket, Settle};
use FieldGuide\Flows;
use FieldGuide\Sqlite\{Database, ProjectDirectory, SensorLog, Wallet};
use FieldGuide\Telemetry\{Classify, Record};
use FieldGuide\Workspace\RenameProject;
use KaririCode\Framework\Exception\FlowException;
use KaririCode\Framework\Core\Flow\Flow;

/** SQLite counts completed statements even when their transaction rolls back. */
function expectBusy(PDO $connection, Flow $flow, array $input, int $writes): void
{
    $before = $connection->query('SELECT total_changes()')->fetchColumn();
    try {
        $flow->run($input);
    } catch (FlowException $failure) {
        $cause = $failure->getPrevious();
        same(true, $cause instanceof PDOException);
        same(5, $cause->errorInfo[1]); // SQLITE_BUSY
        same(false, $connection->inTransaction());
        same($before + $writes, $connection->query('SELECT total_changes()')->fetchColumn());
        return;
    }
    throw new RuntimeException('Expected an observable storage failure');
}

function verifyContention(string $file): void
{
    $peer = new PDO('sqlite:' . $file);
    same('delete', $peer->query('PRAGMA journal_mode = DELETE')->fetchColumn());
    $peer->exec(file_get_contents(__DIR__ . '/../schema.sql'));
    $connection = new PDO('sqlite:' . $file);
    $db = new Database($connection);
    $connection->exec('PRAGMA busy_timeout = 0');

    $shop = Flows::checkout(new PriceBasket(['BOOK'=>1250]), new Settle(new Wallet($db), 'ana'));
    $order = ['request'=>'purchase-7', 'sku'=>' book ', 'units'=>2];
    $sensor = Flows::telemetry(new Classify(800), new Record(new SensorLog($db), 'oven-3'));
    $reading = ['sequence'=>2, 'tenthsC'=>801];
    decision($sensor, ['sequence'=>1, 'tenthsC'=>795], ['recorded', 1]);

    // A shared lock allows the writes but prevents the exclusive lock at COMMIT.
    $peer->beginTransaction();
    try {
        same(5, $peer->query('SELECT units FROM inventory')->fetchColumn());
        expectBusy($connection, $shop, $order, 3);
        expectBusy($connection, $sensor, $reading, 2);
    } finally {
        $peer->rollBack();
    }

    // Check from a fresh snapshot before any retry can conceal a partial effect.
    same(5, $peer->query('SELECT units FROM inventory')->fetchColumn());
    same(5000, $peer->query("SELECT cents FROM wallets WHERE buyer = 'ana'")->fetchColumn());
    same(0, $peer->query('SELECT COUNT(*) FROM receipts')->fetchColumn());
    same([1,795,0], $peer->query('SELECT sequence, temperature, hot FROM checkpoints')->fetch(PDO::FETCH_NUM));
    same(0, $peer->query('SELECT COUNT(*) FROM alerts')->fetchColumn());

    decision($shop, $order, ['paid', 2500]);
    decision($shop, $order, ['replayed', 2500]);
    decision($sensor, $reading, ['alert', 2]);
    decision($sensor, $reading, ['duplicate', 2]);
    same(3, $peer->query('SELECT units FROM inventory')->fetchColumn());
    same(2500, $peer->query("SELECT cents FROM wallets WHERE buyer = 'ana'")->fetchColumn());
    same(1, $peer->query('SELECT COUNT(*) FROM receipts')->fetchColumn());
    same(2, $peer->query('SELECT sequence FROM checkpoints')->fetchColumn());
    same([2], $peer->query('SELECT sequence FROM alerts')->fetchAll(PDO::FETCH_COLUMN));

    // A competing writer revokes permission before the same operation retries.
    $edit = Flows::workspace(new RenameProject(new ProjectDirectory($db), 'north', 'ana'));
    $input = ['project'=>7, 'version'=>1, 'slug'=>'Solar Lab'];
    $peer->beginTransaction();
    $peer->exec("DELETE FROM editors WHERE tenant = 'north' AND actor = 'ana'");
    expectBusy($connection, $edit, $input, 0);
    $peer->commit();
    decision($edit, $input, ['unchanged', null]);
    same([['north','first',1], ['south','second',1]], $peer->query(
        'SELECT tenant, slug, version FROM projects ORDER BY tenant',
    )->fetchAll(PDO::FETCH_NUM));
}

$databaseFile = tempnam(sys_get_temp_dir(), 'arfa-contention-');
try {
    verifyContention($databaseFile);
} finally {
    unlink($databaseFile);
}
echo "SQLite contention and recovery passed\n";
