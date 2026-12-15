<?php

declare(strict_types=1);

use FieldGuide\Commerce\{PriceBasket, Settle};
use FieldGuide\Flows;
use FieldGuide\Sqlite\{Database, Wallet};

require __DIR__ . '/../bootstrap.php';

$db = Database::demo();
$checkout = Flows::checkout(
    price: new PriceBasket(['BOOK' => 1250]),
    settle: new Settle(new Wallet($db), buyer: 'ana'),
);

$order = ['request' => 'purchase-7', 'sku' => ' book ', 'units' => 2];
foreach ([$order, $order, ['units' => 3] + $order] as $input) {
    $result = $checkout->run($input);
    if ($result->isRejected()) {
        echo "invalid\n";
        continue;
    }
    $receipt = $result->run->state->data;
    printf("%s %s\n", $receipt->status, $receipt->value ?? '-');
}
