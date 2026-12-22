<?php

declare(strict_types=1);

// The API keys of the demonstration, by id. The deployment gives each key its
// roles, as 04-auth does, and its tenant. None of them comes from a request.
return [
    'crato-editor' => ['key' => 'crato-editor-demo-key', 'roles' => ['editor'], 'tenant' => '3f0c1a52-7d1e-4c55-9a3e-0f6a2f1c7b01'],
    'crato-reader' => ['key' => 'crato-reader-demo-key', 'roles' => [], 'tenant' => '3f0c1a52-7d1e-4c55-9a3e-0f6a2f1c7b01'],
    'exu-editor' => ['key' => 'exu-editor-demo-key', 'roles' => ['editor'], 'tenant' => 'b81e5d4c-2a6f-4f0d-8c77-51d9e3a4c902'],
];
