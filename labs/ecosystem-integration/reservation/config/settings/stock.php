<?php

declare(strict_types=1);

// Who may call. Each client has its key, its role and its tenant, and no request
// says any of the three. A key has no default: without it the application does not boot.
return [
    'stock' => [
        'operator' => '${STOCK_OPERATOR_KEY:}',
        'clients' => [
            'crato-clerk' => ['key' => '${STOCK_KEY_CRATO_CLERK}', 'role' => 'clerk', 'tenant' => '3f0c1a52-7d1e-4c55-9a3e-0f6a2f1c7b01'],
            'crato-reader' => ['key' => '${STOCK_KEY_CRATO_READER}', 'role' => 'reader', 'tenant' => '3f0c1a52-7d1e-4c55-9a3e-0f6a2f1c7b01'],
            'exu-clerk' => ['key' => '${STOCK_KEY_EXU_CLERK}', 'role' => 'clerk', 'tenant' => 'b81e5d4c-2a6f-4f0d-8c77-51d9e3a4c902'],
        ],
    ],
];
