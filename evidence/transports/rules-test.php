<?php

declare(strict_types=1);

require __DIR__ . '/vendor/autoload.php';
require __DIR__ . '/QuoteRules.php';

foreach (['0', 'LIVRO-1', str_repeat('A', 32)] as $sku) {
    foreach ([1, 100] as $quantity) {
        $quote = QuoteRules::decode(compact('sku', 'quantity'));
        $expected = $sku === 'LIVRO-1' ? ['totalCentavos'=>1250 * $quantity] : null;
        if (!$quote || $quote->price() !== $expected) {
            throw new RuntimeException('Valid quote rejected');
        }
    }
}
$good = ['sku'=>'LIVRO-1', 'quantity'=>1];
$bad = [[], ['extra'=>true] + $good];
foreach ([false, null, [], 1, '', "A\n", 'a', ' A', str_repeat('A', 33)] as $sku) {
    $bad[] = compact('sku') + $good;
}
foreach ([0, 101, '1', 1.0, true, null, [], PHP_INT_MAX] as $quantity) {
    $bad[] = compact('quantity') + $good;
}
foreach ($bad as $input) {
    if (QuoteRules::decode($input) !== null) {
        throw new RuntimeException('Invalid quote accepted');
    }
}
echo "Quote boundaries passed\n";
