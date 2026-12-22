<?php

declare(strict_types=1);

// Overrides of what the packages declare. `logging` and `observability` come from
// their ConfigProvider; `i18n` and `tenancy` read their section with fromConfig(),
// which keeps the defaults in one place.
// No processor is named: kariricode/logging and kariricode/observability redact secrets by themselves.
return [
    'logging' => ['channels' => ['app' => ['level' => 'info', 'handlers' => [['type' => 'null']]]]],
    'observability' => ['service_name' => 'ecosystem-lab', 'logging' => ['level' => 'Warning', 'application_logger' => true]],
    'i18n' => ['default_locale' => 'pt-BR'],
    'tenancy' => ['header' => 'X-Lab-Tenant'],
];
