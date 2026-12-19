<?php

declare(strict_types=1);

return [
    'environment' => 'local',
    'providers' => [OrdersProvider::class],
    'locale' => 'pt_BR',
    'adapters' => ['routes', 'bindings'],
];
