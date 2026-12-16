<?php

declare(strict_types=1);

use FieldGuide\Commerce\{Checkout, PriceBasket, Settle};
use FieldGuide\Flows;
use FieldGuide\Sqlite\{Database, Wallet};

require __DIR__ . '/../bootstrap.php';

$db = Database::demo();
$checkout = new Checkout(Flows::checkout(
    price: new PriceBasket(['BOOK' => 1250]),
    settle: new Settle(new Wallet($db), buyer: 'ana'),
));

$order = ['request' => 'purchase-7', 'sku' => ' book ', 'units' => 2];
foreach ([$order, $order, ['units' => 3] + $order] as $input) {
    $decision = $checkout->run($input);
    if ($decision === null) {
        echo "invalid\n";
        continue;
    }
    printf("%s %s\n", $decision->status, $decision->value ?? '-');
}
