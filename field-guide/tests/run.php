<?php

declare(strict_types=1);

use FieldGuide\Arfa\{Compiler, Decision};
use FieldGuide\Commerce\{Checkout, PriceBasket, Settle};
use FieldGuide\Flows;
use FieldGuide\Sqlite\{Database, ProjectDirectory, SensorLog, Wallet};
use FieldGuide\Telemetry\{Classify, Journal, Record, Sample, Stream};
use FieldGuide\Workspace\RenameProject;
use KaririCode\Framework\Exception\FlowException;
use KaririCode\Framework\Core\Flow\Flow;
use KaririCode\Validator\Attribute\Validate;

require __DIR__ . '/../bootstrap.php';

function same(mixed $expected, mixed $actual): void
{
    if ($expected !== $actual) {
        throw new RuntimeException(sprintf(
            'Line %d expected %s, received %s',
            debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 1)[0]['line'],
            var_export($expected, true),
            var_export($actual, true),
        ));
    }
}

function decision(Flow $flow, array $wire, array $expected): void
{
    $result = $flow->run($wire);
    same(false, $result->isRejected());
    $run = $result->run;
    same([], $run->state->errors);
    same(count($run->stages) + 1, $run->state->version);
    same([], $run->state->history);
    same($expected, [$run->state->data->status, $run->state->data->value]);
}

function rejected(Flow $flow, mixed $wire): void
{
    $result = $flow->run($wire);
    same(true, $result->isRejected());
    same(null, $result->run);
}

function storageFailure(Flow $flow, array $wire): void
{
    try {
        $flow->run($wire);
    } catch (FlowException $e) {
        same(true, $e->getPrevious() instanceof PDOException);
        return;
    }
    throw new RuntimeException('Storage failure was swallowed');
}

$db = Database::demo();
$wallet = new Wallet($db);
$catalog = new PriceBasket(['BOOK'=>1250]);
$shop = Flows::checkout($catalog, new Settle($wallet, 'ana'));
$basket = ['request'=>'r1', 'sku'=>' book ', 'units'=>2];
foreach ([null, [], true, $basket + ['cents'=>1], $basket + ['buyer'=>'leo']] as $bad) {
    rejected($shop, $bad);
}
foreach ([0, -1, 101, true, 2.0, '2', [], null, PHP_INT_MAX] as $units) {
    rejected($shop, ['units'=>$units] + $basket);
}
same(['request', 'sku', 'units'], array_column(
    $shop->run(['request'=>'!', 'sku'=>'bad/', 'units'=>0])->errors, 'field',
));
same(5, $db->query('SELECT units FROM inventory')->fetchColumn());
decision($shop, $basket, ['paid', 2500]);
decision($shop, ['units'=>1] + $basket, ['conflict', null]);
$changed = Flows::checkout(new PriceBasket(['BOOK'=>2000]), new Settle($wallet, 'ana'));
decision($changed, ['sku'=>'BOOK'] + $basket, ['replayed', 2500]);
decision(Flows::checkout($catalog, new Settle($wallet, 'leo')), $basket, ['insufficient_funds', null]);
decision($shop, ['request'=>'r2', 'units'=>4] + $basket, ['out_of_stock', null]);
decision($shop, ['request'=>'r2', 'sku'=>'OTHER'] + $basket, ['unknown_sku', null]);
$db->query("CREATE TRIGGER fail_receipt BEFORE INSERT ON receipts BEGIN SELECT RAISE(ABORT, 'fault'); END");
storageFailure($shop, ['request'=>'r2'] + $basket);
same(3, $db->query('SELECT units FROM inventory')->fetchColumn());
same(2500, $db->query("SELECT cents FROM wallets WHERE buyer = 'ana'")->fetchColumn());
same(1, $db->query('SELECT COUNT(*) FROM receipts')->fetchColumn());
$db->query('DROP TRIGGER fail_receipt');
decision($shop, ['request'=>'r2'] + $basket, ['paid', 2500]);
// Exercise the same public checkout boundary used by the demo.
$demoDb = Database::demo();
$checkout = new Checkout(Flows::checkout($catalog, new Settle(new Wallet($demoDb), 'ana')));
same(null, $checkout->run(['units'=>0] + $basket));
same(0, $demoDb->query('SELECT COUNT(*) FROM receipts')->fetchColumn());
foreach ([
    [$basket, ['paid', 2500]],
    [$basket, ['replayed', 2500]],
    [['units'=>1] + $basket, ['conflict', null]],
] as [$input, $expected]) {
    $output = $checkout->run($input);
    same(true, $output instanceof Decision);
    same($expected, [$output->status, $output->value]);
}
same(3, $demoDb->query('SELECT units FROM inventory')->fetchColumn());
same(2500, $demoDb->query("SELECT cents FROM wallets WHERE buyer = 'ana'")->fetchColumn());
same(1, $demoDb->query('SELECT COUNT(*) FROM receipts')->fetchColumn());
echo "Commerce passed\n";

$log = new SensorLog($db);
$sensor = Flows::telemetry(new Classify(800), new Record($log, 'a'));
foreach ([[1,799,'recorded',1], [2,800,'alert',2], [2,800,'duplicate',2], [2,801,'conflict',2],
    [1,799,'stale',2], [4,900,'gap',2], [3,801,'recorded',3], [4,700,'recorded',4]] as [$seq,$temp,$status,$last]) {
    decision($sensor, ['sequence'=>$seq, 'tenthsC'=>$temp], [$status, $last]);
}
rejected($sensor, ['sequence'=>5, 'tenthsC'=>1501]);
$db->query("CREATE TRIGGER fail_alert BEFORE INSERT ON alerts BEGIN SELECT RAISE(ABORT, 'fault'); END");
storageFailure($sensor, ['sequence'=>5, 'tenthsC'=>900]);
same(4, $db->query('SELECT sequence FROM checkpoints')->fetchColumn());
$db->query('DROP TRIGGER fail_alert');
$resumed = Flows::telemetry(new Classify(800), new Record(new SensorLog($db), 'a'));
decision($resumed, ['sequence'=>5, 'tenthsC'=>900], ['alert', 5]);
same(2, $db->query('SELECT COUNT(*) FROM alerts')->fetchColumn());
$other = Flows::telemetry(new Classify(800), new Record($log, 'b'));
decision($other, ['sequence'=>1, 'tenthsC'=>100], ['recorded', 1]);

// An unbounded source and a second adapter exercise the pull boundary.
final class CountingJournal implements Journal
{
    public int $count = 0;

    public function append(string $device, Sample $sample): Decision
    {
        ++$this->count;
        return new Decision('observed', $sample->reading->sequence);
    }
}

function continuous(): Generator
{
    for ($sequence = 1; ; ++$sequence) {
        yield ['sequence'=>$sequence, 'tenthsC'=>780];
    }
}

$counter = new CountingJournal();
$stream = new Stream(Flows::telemetry(new Classify(800), new Record($counter, 'test')));
foreach ($stream->consume(continuous()) as $index => $result) {
    same($index + 1, $result->run->state->data->value);
    if ($index === 9999) {
        break;
    }
}
same(10000, $counter->count);
$sequence = $stream->consume([['sequence'=>0, 'tenthsC'=>780], ['sequence'=>1, 'tenthsC'=>780]]);
same(true, $sequence->current()->isRejected());
same(10000, $counter->count);
$sequence->next();
same('observed', $sequence->current()->run->state->data->status);
same(10001, $counter->count);
echo "Telemetry passed\n";

$directory = new ProjectDirectory($db);
$edit = Flows::workspace(new RenameProject($directory, 'north', 'ana'));
$foreign = Flows::workspace(new RenameProject($directory, 'south', 'ana'));
$wire = ['project'=>7, 'version'=>1, 'slug'=>'  Solar   Lab '];
rejected($edit, ['tenant'=>'south'] + $wire);
rejected($edit, ['actor'=>'leo'] + $wire);
rejected($edit, ['slug'=>'../../escape'] + $wire);
decision($foreign, $wire, ['unchanged', null]);
decision($edit, $wire, ['renamed', 2]);
decision($edit, ['slug'=>'Lost write'] + $wire, ['unchanged', null]);
$db->query("DELETE FROM editors WHERE tenant = 'north'");
decision($edit, ['version'=>2, 'slug'=>'After revocation'] + $wire, ['unchanged', null]);
same(['solar-lab','second'], $db->query('SELECT slug FROM projects ORDER BY tenant')->fetchAll(PDO::FETCH_COLUMN));
echo "Workspace passed\n";

// A fourth input and handler use the unchanged compiler.
final readonly class StockCount
{
    public function __construct(#[Validate('positive')] public int $count) {}
}

final readonly class AuditStock
{
    public function handle(StockCount $input): Decision
    {
        return new Decision('counted', $input->count);
    }
}

$compiler = new Compiler();
foreach ([[], ['empty'=>[]], ['bad-key'=>['count'=>AuditStock::class]],
    ['decode_audit'=>['count'=>AuditStock::class]],
    ['broken'=>['price'=>PriceBasket::class]], ['broken'=>['price'=>PriceBasket::class, 'record'=>Record::class]],
    ['broken'=>['rename'=>RenameProject::class, 'record'=>Record::class]]] as $broken) {
    try {
        $compiler->emit($broken);
        throw new RuntimeException('Invalid plan accepted');
    } catch (DomainException) {
    }
}
$source = $compiler->emit(['audit'=>['count'=>AuditStock::class]]);
$file = tempnam(sys_get_temp_dir(), 'field-guide-');
try {
    file_put_contents($file, str_replace('namespace FieldGuide;', 'namespace Trial;', $source));
    require $file;
    $audit = Trial\Flows::audit(new AuditStock());
    decision($audit, ['count'=>3], ['counted', 3]);
    rejected($audit, ['count'=>-1]);
} finally {
    unlink($file);
}
echo "Compiler passed\n";

require __DIR__ . '/contention.php';
