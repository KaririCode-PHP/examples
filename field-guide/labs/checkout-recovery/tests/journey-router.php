<?php

declare(strict_types=1);

use KaririCode\Examples\CheckoutRecovery\Checkout;
use function KaririCode\Examples\CheckoutRecovery\serve;

require dirname(__DIR__) . '/src/Checkout.php';

$phase = getenv('DEMO_BARRIER_PHASE');
$barrier = getenv('DEMO_BARRIER_DIR');
$observe = static function (string $signal) use ($phase, $barrier): void {
    if ($phase !== $signal) {
        return;
    }

    file_put_contents($barrier . '/reached', $signal . ':' . getmypid());
    $deadline = hrtime(true) + 8_000_000_000;
    do {
        if (is_file($barrier . '/release')) {
            return;
        }
        usleep(2_000);
    } while (hrtime(true) < $deadline);
    throw new RuntimeException('Test barrier expired.');
};
$checkout = new Checkout(Checkout::open(getenv('CHECKOUT_DB')), $observe);
$adapter = getenv('CHECKOUT_ADAPTER');
if (in_array($adapter, ['laravel', 'symfony'], true)) {
    require dirname(__DIR__) . "/adapters/$adapter/index.php";
    return;
}
require dirname(__DIR__) . '/vendor/autoload.php';
require dirname(__DIR__) . '/src/ConfirmationEndpoint.php';
require dirname(__DIR__) . '/tests/VariantHttp.php';
serve($checkout);
