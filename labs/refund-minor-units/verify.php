<?php

declare(strict_types=1);

require __DIR__ . '/vendor/autoload.php';
require __DIR__ . '/RefundAllocation.php';

function expect(bool $test, string $message): void
{
    if (!$test) {
        throw new RuntimeException($message);
    }
}

function expectRefusal(callable $task): void
{
    try {
        $task();
    } catch (InvalidArgumentException) {
        return;
    }

    throw new RuntimeException('An invalid refund or representation was accepted.');
}

$allocator = new RefundAllocation();
$caps = ['A' => 100, 'B' => 100, 'C' => 100];
foreach (['1.00' => [99, ['A' => 34, 'B' => 33, 'C' => 33]], '1.01' => [102, ['A' => 34, 'B' => 34, 'C' => 33]]] as $amount => [$controlTotal, $expected]) {
    $requested = $allocator->minorUnits($amount);
    $control = $allocator->independentlyRounded($requested, $caps);
    $allocated = $allocator->allocate($requested, $caps);
    expect(array_sum($control) === $controlTotal, 'The independent-rounding control no longer exposes the discrepancy.');
    expect($allocated === $expected && array_sum($allocated) === $requested, 'The residual must be assigned by line identity without changing the total.');
    echo json_encode(['requested' => $requested, 'control_total' => array_sum($control), 'allocated' => $allocated], JSON_THROW_ON_ERROR) . PHP_EOL;
}

foreach (['1.001', '1e-2', '1,00', '-1.00', '10000000.01', ' 1.00', ''] as $amount) {
    expectRefusal(static fn (): int => $allocator->minorUnits($amount));
}
expect($allocator->minorUnits('10000000.00') === 1_000_000_000, 'The configured amount limit must remain exact.');
expectRefusal(static fn (): array => $allocator->allocate(301, $caps));
expectRefusal(static fn (): array => $allocator->allocate(-1, $caps));
expectRefusal(static fn (): array => $allocator->allocate(1, ['A' => -1]));
expectRefusal(static fn (): array => $allocator->allocate(1, ['A' => 1_000_000_000, 'B' => 1]));
expect($allocator->allocate(1_000_000_000, ['A' => 1_000_000_000]) === ['A' => 1_000_000_000], 'The largest in-scope numerator must not overflow.');
expect($allocator->allocate(0, ['A' => 0, 'B' => 0]) === ['A' => 0, 'B' => 0], 'Zero refundable balance must not divide by zero.');

expect($allocator->allocate(2, ['A' => 1, 'B' => 2, 'C' => 3]) === ['A' => 0, 'B' => 1, 'C' => 1], 'The largest remainder must outrank alphabetical order.');

$checked = 0;
for ($a = 0; $a <= 5; ++$a) {
    for ($b = 0; $b <= 5; ++$b) {
        for ($c = 0; $c <= 5; ++$c) {
            $lines = ['A' => $a, 'B' => $b, 'C' => $c];
            $total = array_sum($lines);
            for ($refund = 0; $refund <= $total; ++$refund) {
                $actual = $allocator->allocate($refund, $lines);
                expect(array_sum($actual) === $refund, 'The allocations must conserve the authorized total.');
                foreach ($actual as $id => $part) {
                    expect($part >= 0 && $part <= $lines[$id], 'No line may exceed its refundable cap.');
                    $numerator = $refund * $lines[$id];
                    $denominator = max(1, $total);
                    $floor = intdiv($numerator, $denominator);
                    $ceil = $floor + (int) ($numerator % $denominator !== 0);
                    expect($part >= $floor && $part <= $ceil, 'Each line must stay within one cent of its exact quota.');
                }
                foreach (['ABC', 'ACB', 'BAC', 'BCA', 'CAB', 'CBA'] as $order) {
                    $permuted = [];
                    foreach (str_split($order) as $id) {
                        $permuted[$id] = $lines[$id];
                    }
                    expect($allocator->allocate($refund, $permuted) === $actual, 'Input order must not affect tied lines.');
                }
                ++$checked;
            }
        }
    }
}
expect($checked === 1836, 'The full small-cart grid must run.');
echo json_encode(['small_cart_cases' => $checked, 'orders_per_case' => 6], JSON_THROW_ON_ERROR) . PHP_EOL;
