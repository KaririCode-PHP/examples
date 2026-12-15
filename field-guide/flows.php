<?php

declare(strict_types=1);

use FieldGuide\Commerce\{PriceBasket, Settle};
use FieldGuide\Telemetry\{Classify, Record};
use FieldGuide\Workspace\RenameProject;

return [
    'checkout' => ['price' => PriceBasket::class, 'settle' => Settle::class],
    'telemetry' => ['classify' => Classify::class, 'record' => Record::class],
    'workspace' => ['rename' => RenameProject::class],
];
