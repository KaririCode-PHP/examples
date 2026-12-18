<?php

declare(strict_types=1);

const ROOT = __DIR__ . '/..';
const SETTLEMENT = ROOT . '/fixtures/settlement.csv';
const OVERLAP = ROOT . '/fixtures/overlap.csv';
const BATCH = 'BATCH-01';

function expect(bool $condition, string $reason): void
{
    if (!$condition) {
        throw new RuntimeException($reason);
    }
}

/** @return array{resource, string, string} */
function start(string $dir, string $name, array $arguments): array
{
    $out = "$dir/$name.out";
    $err = "$dir/$name.err";
    $p = proc_open([PHP_BINARY, ...$arguments], [0 => ['file', '/dev/null', 'r'], 1 => ['file', $out, 'w'],
        2 => ['file', $err, 'w']], $pipes, ROOT);
    expect(is_resource($p), 'Cannot start isolated process');
    $GLOBALS['running'][] = $p;

    return [$p, $out, $err];
}

function finish(array $child, int $expected = 0): array
{
    [$p, $out, $err] = $child;
    $status = proc_close($p);
    $stdout = file_get_contents($out);
    $stderr = file_get_contents($err);
    expect($status === $expected, "Expected exit $expected, got $status: $stderr");
    if ($expected !== 0) {
        expect($stdout === '' && trim($stderr) !== '', 'Failure must not emit a completed report');
    }

    return [$stdout, $stderr];
}

function cli(string $dir, string $name, array $arguments, int $status = 0): array
{
    return finish(start($dir, $name, ['cli.php', ...$arguments]), $status);
}

function import(string $dir, string $name, string $file = SETTLEMENT, string $id = BATCH, int $status = 0): array
{
    [$out, $err] = cli($dir, $name, ['run', "$dir/db.sqlite", $id, $file], $status);

    return $status === 0 ? json_decode($out, true, flags: JSON_THROW_ON_ERROR) : [$err];
}

function readState(string $dir): array
{
    $db = new PDO("sqlite:$dir/db.sqlite", options: [PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    $db->exec('PRAGMA query_only = ON');
    $db->beginTransaction();
    $result = [
        'batches' => $db->query('SELECT * FROM batches ORDER BY id')->fetchAll(),
        'entries' => $db->query('SELECT * FROM entries ORDER BY entry_id')->fetchAll(),
        'rows' => $db->query('SELECT * FROM batch_rows ORDER BY batch_id, row_no')->fetchAll(),
    ];
    $db->commit();

    return $result;
}

function exact(array $state, array $contract): void
{
    $oracle = $contract['fixture'];
    expect(count($state['batches']) === 1 && $state['batches'][0] === ['id' => BATCH, 'digest' => hash_file('sha256', SETTLEMENT),
        'row_count' => $oracle['rows'], 'checkpoint' => $oracle['rows']], 'Batch cursor or identity differs');
    expect(count($state['entries']) === $oracle['unique_entries'], 'Unique entry count changed');
    $outcomes = array_column($state['entries'], 'outcome', 'entry_id');
    expect($outcomes === $oracle['expected_statuses'], 'Business decisions or identities changed');
    $matrix = [['E-01', 1], ['E-02', 1], ['E-01', 0], ['E-03', 1], ['E-04', 1], ['E-05', 1]];
    foreach ($matrix as $i => [$entry, $new]) {
        expect($state['rows'][$i] === ['batch_id' => BATCH, 'row_no' => $i + 1, 'entry_id' => $entry, 'new_entry' => $new],
            'Batch row mapping changed');
    }
    expect(count($state['rows']) === $oracle['rows'], 'Unexpected extra rows');
    $money = [
        'E-01' => ['ORDER-01', 10000, 300, 9700],
        'E-02' => ['ORDER-02', 19000, 500, 18500],
        'E-03' => ['ORDER-03', 5000, 150, 4850],
        'E-04' => ['ORDER-04', 5000, 100, 4900],
        'E-05' => ['ORDER-01', 10000, 300, 9700],
    ];
    foreach ($state['entries'] as $row) {
        expect([$row['order_ref'], $row['gross'], $row['fee'], $row['net']] === $money[$row['entry_id']],
            'Per-entry money or order changed');
    }
}

function totals(array $result, array $contract): array
{
    $f = $contract['fixture'];
    $expected = ['duplicates' => $f['duplicate_rows'], 'unique' => $f['unique_entries'], 'gross_minor' => $f['unique_gross_minor'],
        'fee_minor' => $f['unique_fee_minor'], 'net_minor' => $f['unique_net_minor'], 'matched_net_minor' => $f['matched_net_minor'],
        'review_net_minor' => $f['review_net_minor'], 'review_entries' => 3];
    expect($result['totals'] === $expected, 'Gross, fee, net or review buckets changed');

    return $expected;
}

function pauseAt(string $dir, string $name, string $phase, int $point): array
{
    $marker = "$dir/$name.marker";
    $child = start($dir, $name, ['tests/worker.php', "$dir/db.sqlite", BATCH, SETTLEMENT, $phase, (string) $point, $marker]);
    $until = hrtime(true) + 4_000_000_000;
    while (!is_file($marker) && hrtime(true) < $until) {
        if (!proc_get_status($child[0])['running']) {
            break;
        }
        usleep(2_000);
    }
    expect(is_file($marker), 'Worker did not reach ' . $phase . ': ' . file_get_contents($child[2]));
    expect(file_get_contents($child[1]) === '', 'Worker announced completion before the barrier');

    return [$child, $marker];
}

function crash(string $dir, array $contract, string $phase, int $durableRows): array
{
    [$child, ] = pauseAt($dir, 'interrupted', $phase, 4);
    $state = readState($dir);
    expect($state['batches'][0]['checkpoint'] === $durableRows && count($state['rows']) === $durableRows,
        'Checkpoint and rows are not at the same durable boundary');
    expect(count($state['entries']) === ($durableRows === 2 ? 2 : 3), 'Partial chunk leaked or was lost');
    expect(proc_terminate($child[0], 9), 'Cannot kill parked child');
    proc_close($child[0]);
    expect(file_get_contents($child[1]) === '', 'Interrupted child emitted a report');
    expect(readState($dir) === $state, 'State changed after abrupt termination');
    $resumed = import($dir, 'resume');
    exact(readState($dir), $contract);
    totals($resumed, $contract);

    return ['phase' => $phase, 'checkpoint_before_resume' => $durableRows, 'checkpoint_after_resume' => 6, 'stdout_before_resume_bytes' => 0];
}

function competing(string $dir, array $contract): array
{
    [$a, $markA] = pauseAt($dir, 'a', 'before_commit', 2);
    [$b, $markB] = pauseAt($dir, 'b', 'before_begin', 0);
    expect(file_get_contents($markA) !== file_get_contents($markB), 'Not two distinct workers');
    expect(readState($dir) === ['batches' => [], 'entries' => [], 'rows' => []], 'Uncommitted data visible to another connection');
    touch($markB . '.release');
    touch($markA . '.release');
    [$one] = finish($a);
    [$two] = finish($b);
    expect($one === $two, 'Overlapping workers report different outcomes');
    totals(json_decode($one, true, flags: JSON_THROW_ON_ERROR), $contract);
    exact(readState($dir), $contract);

    return ['distinct_processes' => true, 'barriers' => ['A holds chunk 1 before commit', 'B entered before acquiring transaction'], 'same_report' => true];
}

function invalid(string $dir): array
{
    $data = file_get_contents(SETTLEMENT);
    $changes = ['bad_header' => str_replace('entry_id,', 'id,', $data),
        'bad_currency' => str_replace('BRL', 'USD', $data), 'bad_scale' => str_replace(',10000,', ',100.00,', $data),
        'bad_fields' => str_replace(',300,9700', ',9700', $data), 'bad_net' => str_replace(',9700', ',9701', $data)];
    foreach ($changes as $name => $bytes) {
        file_put_contents("$dir/bad.csv", $bytes);
        import($dir, $name, "$dir/bad.csv", status: 2);
        expect(readState($dir) === ['batches' => [], 'entries' => [], 'rows' => []], 'Rejected format left durable rows');
    }

    return ['rejected_before_writes' => array_keys($changes), 'exit' => 2];
}

function conflictingChunk(string $dir): array
{
    $file = "$dir/conflict.csv";
    $bytes = str_replace("E-01,ORDER-01,BRL,10000,300,9700\nE-03,ORDER-03,BRL,5000,150,4850",
        "E-07,ORDER-03,BRL,5000,150,4850\nE-01,ORDER-01,BRL,9999,300,9699", file_get_contents(SETTLEMENT));
    file_put_contents($file, $bytes);
    import($dir, 'conflict', $file, status: 3);
    $state = readState($dir);
    expect($state['batches'][0]['checkpoint'] === 2 && count($state['rows']) === 2
        && array_column($state['entries'], 'entry_id') === ['E-01', 'E-02'], 'Conflicting chunk not entirely rolled back');
    import($dir, 'same-conflict', $file, status: 3);
    expect(readState($dir) === $state, 'Retry progressed past conflict');

    return ['exit' => 3, 'checkpoint' => 2, 'staged_entry_rolled_back' => 'E-07'];
}

function sealed(string $dir, bool $overlap): array
{
    import($dir, 'first');
    $before = readState($dir);
    if (!$overlap) {
        $replacement = "$dir/repacked.csv";
        file_put_contents($replacement, str_replace("\n", "\r\n", file_get_contents(SETTLEMENT)));
        import($dir, 'changed-bytes', $replacement, status: 3);
        expect(readState($dir) === $before, 'A batch ID was rebound to different bytes');

        return ['exit' => 3, 'checkpoint' => 6, 'same_snapshot' => true];
    }
    import($dir, 'wrong-alias', id: 'BATCH-ALIAS', status: 3);
    expect(readState($dir) === $before, 'An identical report opened a second batch');
    $other = import($dir, 'overlap', OVERLAP, 'BATCH-02');
    $after = readState($dir);
    expect(count($after['entries']) === 6 && array_slice($after['entries'], 0, 5) === $before['entries']
        && array_slice($after['rows'], 0, 6) === $before['rows'], 'Earlier entries or inspection changed');
    expect($other['batch']['checkpoint'] === 2 && $other['totals']['unique'] === 1 && $other['totals']['duplicates'] === 1
        && $other['totals']['net_minor'] === 2400 && $other['rows'][0]['new_entry'] === 0
        && $other['rows'][0]['entry_id'] === 'E-04' && $other['rows'][1]['entry_id'] === 'E-06', 'Overlap was counted twice');

    return ['same_file_new_label' => 3, 'new_batch_unique_net_minor' => 2400, 'replayed_identity' => 'E-04'];
}

function verify(string $case, string $dir, array $contract): array
{
    if ($case === 'B01') {
        $result = import($dir, 'first');
        $initial = readState($dir);
        exact($initial, $contract);
        [$contents] = cli($dir, 'inspect', ['inspect', "$dir/db.sqlite", BATCH]);
        expect(json_decode($contents, true, flags: JSON_THROW_ON_ERROR) === $result, 'Read-only operator view differs');
        expect(import($dir, 'retry') === $result && readState($dir) === $initial, 'Reimport changed the report');
        return totals($result, $contract);
    }

    return match ($case) {
        'B02' => crash($dir, $contract, 'before_commit', 2),
        'B03' => crash($dir, $contract, 'after_commit', 4),
        'B04' => sealed($dir, false),
        'B05' => conflictingChunk($dir),
        'B06' => sealed($dir, true),
        'B07' => invalid($dir),
        'B08' => competing($dir, $contract),
    };
}

function clean(string $dir): void
{
    foreach ($GLOBALS['running'] as $process) {
        if (is_resource($process)) {
            proc_terminate($process, 9);
            proc_close($process);
        }
    }
    foreach (new DirectoryIterator($dir) as $file) {
        if (!$file->isDot()) {
            unlink($file->getPathname());
        }
    }
    rmdir($dir);
}

$hash = hash_file('sha256', ROOT . '/contract.json');
expect($hash === '06a633a0ee036e0833ceb23ec411a1eec1e2ef377ac888bda38461934d6cb935', 'Frozen contract changed');
$contract = json_decode(file_get_contents(ROOT . '/contract.json'), true, flags: JSON_THROW_ON_ERROR);
echo json_encode(['contract_sha256' => $hash, 'php' => PHP_VERSION,
    'sqlite' => (new PDO('sqlite::memory:'))->query('SELECT sqlite_version()')->fetchColumn()], JSON_THROW_ON_ERROR) . PHP_EOL;
foreach ($contract['cases'] as ['id' => $case]) {
    $GLOBALS['running'] = [];
    $dir = sys_get_temp_dir() . '/reconcile-fixture-' . bin2hex(random_bytes(8));
    mkdir($dir, 0700);
    try {
        cli($dir, 'init', ['init', "$dir/db.sqlite"]);
        echo json_encode(['case' => $case, 'result' => 'pass', ...verify($case, $dir, $contract)], JSON_THROW_ON_ERROR) . PHP_EOL;
    } finally {
        clean($dir);
    }
}
