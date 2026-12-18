<?php

declare(strict_types=1);

require __DIR__ . '/Harness.php';

define('ADAPTER', 'kariri');
define('JOURNEY_ROUTER', 'tests/journey-router.php');

check($argc === 2 && preg_match('/\A[0-9a-f]{64}\z/', $argv[1]) === 1, 'Pass the preregistered SHA256');
$protocolPath = ROOT . '/protocolo-002.json';
check(hash_file('sha256', $protocolPath) === $argv[1], 'Protocol differs from preregistration');
$protocol = json_decode(file_get_contents($protocolPath), true, flags: JSON_THROW_ON_ERROR);
check(is_int($protocol['conflictStatus'] ?? null) && $protocol['conflictStatus'] >= 400 && $protocol['conflictStatus'] < 500,
    'The protocol must preregister the conflict status');

function readReceiptByCli(string $dir): array
{
    $log = $dir . '/operator.json';
    $process = localProcess(['demo.php', 'receipt', $dir . '/fixture.sqlite', 'ORDER-01'], $log);
    check(proc_close($process) === 0, 'Operator lookup failed');
    return json_decode(file_get_contents($log), true, flags: JSON_THROW_ON_ERROR);
}

function journeyCase(string $case, string $dir, array $policy, int $conflictStatus): array
{
    $retryStatus = $policy['retryStatus'];
    if ($case === 'before_commit' || $case === 'lost_response') {
        $committed = $case === 'lost_response';
        $phase = $committed ? 'after_commit_before_ack' : 'before_commit';
        [$process, $address] = worker($dir, 'interrupted', $phase);
        $socket = request($address);
        reached($dir, 'interrupted', $phase);
        $state = snapshot($dir);
        $durableReceipt = exactState($state, $committed);
        stop($process);
        check(wire($socket) === '', 'The cut crossed the response boundary');
        check(snapshot($dir) === $state, 'Durable state changed during process restart');
        [, $fresh] = worker($dir, 'fresh');
        $status = $committed ? $retryStatus : 201;
        $reply = response(request($fresh, ['event_id' => 'delivery-restarted']), $status);
        $after = snapshot($dir);
        $receipt = exactState($after, true);
        if (!$committed || $status === 200) {
            check($reply === $receipt, 'Recovered nonidentical receipt');
        } else {
            check($reply === ['error' => 'already_confirmed'], 'Wrong duplicate policy');
        }
        $lookedUp = false;
        if ($committed && $status !== 200 && $policy['operatorCanRecover']) {
            check(readReceiptByCli($dir) === $durableReceipt, 'Operator recovered nonidentical receipt');
            $lookedUp = true;
        }
        if ($committed) {
            check($state === snapshot($dir), 'Recovery altered durable state');
        }
        return ['http_retry' => $status, 'initial_response_bytes' => 0, 'operator_lookup' => $lookedUp,
            'automatic_receipt_recovery' => $committed && $status === 200, 'barrier' => $phase];
    }
    if ($case === 'overlap') {
        [, $a] = worker($dir, 'a', 'before_commit');
        [, $b] = worker($dir, 'b', 'before_begin');
        $first = request($a);
        $markA = reached($dir, 'a', 'before_commit');
        $second = request($b, ['event_id' => 'delivery-overlap']);
        $markB = reached($dir, 'b', 'before_begin');
        check(explode(':', $markA)[1] !== explode(':', $markB)[1], 'Expected distinct processes');
        exactState(snapshot($dir), false);
        touch($dir . '/b/release');
        touch($dir . '/a/release');
        $receipt = response($first, 201);
        $repeated = response($second, $retryStatus);
        check($receipt === exactState(snapshot($dir), true), 'Overlap altered durable receipt');
        check($repeated === ($retryStatus === 200 ? $receipt : ['error' => 'already_confirmed']), 'Bad overlapped response');
        return ['http' => [201, $retryStatus], 'second_process_reached_barrier_while_first_paused' => true];
    }
    [, $address] = worker($dir, 'normal');
    $prior = snapshot($dir);
    exactState($prior, false);
    $receipt = response(request($address), 201);
    $state = snapshot($dir);
    check($receipt === exactState($state, true), 'Initial receipt differs from durable state');
    if ($case === 'different_intent') {
        foreach ([['amount_cents' => 2501], ['currency' => 'USD'], ['order_id' => 'ORDER-02'], ['payment_id' => 'payment-02']] as $change) {
            $reply = response(request($address, $change), $conflictStatus);
            check($reply === ['error' => 'conflicting_confirmation'], 'Changed intent did not yield conflict');
            check(snapshot($dir) === $state, 'Conflicting intent altered durable state');
        }
        return ['http' => [201, ...array_fill(0, 4, $conflictStatus)]];
    }
    check($case === 'normal', 'Unknown experiment case');
    return ['http' => [201], 'stock_before' => 5, 'stock_after' => 3];
}

foreach ($protocol['variants'] as $variant => $policy) {
    putenv('JOURNAL_VARIANT=' . $variant);
    foreach ($protocol['cases'] as $case) {
        $GLOBALS['workers'] = [];
        $dir = sys_get_temp_dir() . '/kc-jrn-' . bin2hex(random_bytes(8));
        check(mkdir($dir, 0700), 'Unable to create fixture directory');
        try {
            $init = localProcess(['demo.php', 'init', $dir . '/fixture.sqlite'], $dir . '/php.log');
            check(proc_close($init) === 0, 'Seed failed');
            $result = journeyCase($case, $dir, $policy, $protocol['conflictStatus']);
            $state = snapshot($dir);
            exactState($state, true);
            echo json_encode(['variant' => $variant, 'case' => $case, 'status' => 'observed_as_expected',
                'final_stock' => $state['stock'][0]['available'], 'receipts' => count($state['receipts']),
                'outbox' => count($state['outbox']), ...$result], JSON_THROW_ON_ERROR) . PHP_EOL;
        } catch (Throwable $error) {
            fwrite(STDERR, file_get_contents($dir . '/php.log'));
            throw $error;
        } finally {
            cleanup($dir);
        }
    }
}
