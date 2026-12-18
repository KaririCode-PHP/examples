<?php

declare(strict_types=1);

use KaririCode\Examples\CheckoutRecovery\Checkout;
use function KaririCode\Examples\CheckoutRecovery\serve;

require __DIR__ . '/vendor/autoload.php';
require __DIR__ . '/src/Checkout.php';
require __DIR__ . '/src/ConfirmationEndpoint.php';
require __DIR__ . '/src/Http.php';

// Local fixture only: do not expose this listener to external traffic.
serve(new Checkout(Checkout::open(getenv('CHECKOUT_DB') ?: __DIR__ . '/checkout.sqlite')));
