<?php

declare(strict_types=1);

use App\Flow\PlaceOrder\PlaceOrderConsole;
use App\Flow\Subscribe\SubscribeConsole;

// One line per console edge. kcli make:flow <Name> --console=name writes
// the edge; add its line here.
return [
    SubscribeConsole::create(),
    PlaceOrderConsole::create(),
];
